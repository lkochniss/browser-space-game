<?php

declare(strict_types=1);

namespace App\Tests\Resource\Service;

use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\POI\Model\SpaceStation;
use App\POI\ValueObject\PoiId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Exception\InsufficientStockException;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\RefinementRecipe;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-213. Ein leerer Planet fasst 5000 m³, eine Person belegt 10 m³, das Limit ist 100 Personen.
 */
final class StockLedgerTest extends TestCase
{
    private StockLedger $ledger;

    protected function setUp(): void
    {
        $this->ledger = new StockLedger();
    }

    public function test_debit_above_stock_throws_and_changes_nothing(): void
    {
        $planet = $this->planet(water: 5);

        try {
            $this->ledger->debit($planet, ResourceType::WATER, 6);
            self::fail('Abbuchung über Bestand muss werfen');
        } catch (InsufficientStockException) {
        }

        self::assertSame(5, $planet->getResource(ResourceType::WATER)->getAmount());
    }

    public function test_creating_a_deposit_adds_an_empty_stock_row_and_keeps_an_existing_one(): void
    {
        // T-262
        $planet = $this->planet();
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 7));

        $this->ledger->createDeposit($planet, ResourceType::ALUMINUM_ORE, 100);
        $this->ledger->createDeposit($planet, ResourceType::COAL, 100);

        self::assertSame(0, $planet->getResource(ResourceType::ALUMINUM_ORE)->getAmount());
        self::assertSame(7, $planet->getResource(ResourceType::COAL)->getAmount());
        $coalRows = $planet->getResources()->filter(
            static fn (Resource $resource): bool => $resource->getType() === ResourceType::COAL,
        );
        self::assertCount(1, $coalRows);
    }

    public function test_debit_across_planets_is_all_or_nothing(): void
    {
        $player = new Player(PlayerId::generate());
        [$first, $second] = [$this->planet(water: 5), $this->planet(water: 7)];
        $player->claimPlanet($first);
        $player->claimPlanet($second);

        try {
            $this->ledger->debitPlayer($player, ResourceType::WATER, 13);
            self::fail('Abbuchung über Bestand muss werfen');
        } catch (InsufficientStockException) {
        }
        self::assertSame(5, $first->getResource(ResourceType::WATER)->getAmount());

        $this->ledger->debitPlayer($player, ResourceType::WATER, 11);
        self::assertSame(0, $first->getResource(ResourceType::WATER)->getAmount());
        self::assertSame(1, $second->getResource(ResourceType::WATER)->getAmount());
    }

    public function test_discarding_drops_only_the_surplus_that_is_not_booked_yet(): void
    {
        $planet = $this->planet(water: 2100);
        $this->ledger->credit($planet, ResourceType::WATER, 5, null);
        $this->ledger->keepOverflow();
        $this->ledger->credit($planet, ResourceType::WATER, 3, null);

        $this->ledger->discardOverflow();

        $overflow = $this->ledger->pullOverflow();
        self::assertCount(1, $overflow);
        self::assertSame(5, $overflow[0]->amount);
        self::assertSame([], $this->ledger->pullOverflow());
    }

    public function test_credit_stops_at_the_storage_limit_and_reports_the_surplus_once(): void
    {
        $planet = $this->planet(water: 2090);

        self::assertSame(10, $this->ledger->credit($planet, ResourceType::WATER, 15, null));
        self::assertSame(0, $this->ledger->credit($planet, ResourceType::WATER, 3, null));

        self::assertSame(2100, $planet->getStorageVolumeUsed(StorageKind::WATER_TANK));
        $overflow = $this->ledger->pullOverflow();
        self::assertCount(1, $overflow);
        self::assertSame(8, $overflow[0]->amount);
        self::assertSame(ResourceType::WATER, $overflow[0]->resource);
        self::assertSame([], $this->ledger->pullOverflow());
    }

    public function test_an_overfull_storage_keeps_its_stock(): void
    {
        $planet = $this->planet(water: 9000);

        self::assertSame(0, $this->ledger->credit($planet, ResourceType::WATER, 1, null));

        self::assertSame(9000, $planet->getResource(ResourceType::WATER)->getAmount());
    }

    public function test_mining_takes_only_what_fits_and_loses_nothing(): void
    {
        $planet = $this->planet();
        $planet->addResource(Resource::generateWithAmount(ResourceType::DEBRIS_LOW, 4995));
        $deposit = ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 100);

        // 5 m³ frei, Erz braucht 2 m³.
        self::assertSame(2, $this->ledger->mine($planet, $deposit, 10, null));
        self::assertSame(0, $this->ledger->mine($planet, $deposit, 10, null));

        self::assertSame(98, $deposit->getAmount());
        self::assertSame(2, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame([], $this->ledger->pullOverflow());
    }

    public function test_producing_stops_at_the_storage_limit_without_a_notice(): void
    {
        $planet = $this->planet(water: 2090);

        self::assertSame(10, $this->ledger->produce($planet, ResourceType::WATER, 15, null));

        self::assertSame(2100, $planet->getResource(ResourceType::WATER)->getAmount());
        self::assertSame([], $this->ledger->pullOverflow());
    }

    /**
     * @return iterable<string, array{int, int}> Titanbarren im Lager, erzeugte Einheiten
     */
    public static function refineryRoom(): iterable
    {
        // 10 Eisenbarren belegen 15 von 2000 m³. Aus 1 Barren (1,5 m³) wird hier 1 Rumpfplatte (2,5 m³).
        yield 'room for all' => [1900, 4];
        yield 'room for two' => [1983, 2];
        yield 'no room' => [1985, 0];
        yield 'over the limit' => [3000, 0];
    }

    #[DataProvider('refineryRoom')]
    public function test_refining_consumes_input_only_for_output_that_fits(int $stored, int $refined): void
    {
        $planet = $this->planet();
        $planet->addResource(Resource::generateWithAmount(ResourceType::TITANIUM_BAR, $stored));
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 10));
        $recipe = new RefinementRecipe(
            ResourceType::HULL_PLATE,
            1,
            [ResourceType::IRON_BAR->value => 1],
            BuildingType::IRON_SMELTER,
        );

        self::assertSame($refined, $this->ledger->refine($planet, $recipe, 4, null));

        self::assertSame(10 - $refined, $planet->getResource(ResourceType::IRON_BAR)->getAmount());
        self::assertSame($refined, $planet->ensureResource(ResourceType::HULL_PLATE)->getAmount());
        self::assertSame([], $this->ledger->pullOverflow());
    }

    public function test_refining_more_than_the_input_throws_and_changes_nothing(): void
    {
        $planet = $this->planet();
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 3));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 0));
        $recipe = new RefinementRecipe(
            ResourceType::IRON_BAR,
            1,
            [ResourceType::IRON_ORE->value => 2, ResourceType::COAL->value => 1],
            BuildingType::IRON_SMELTER,
        );

        try {
            $this->ledger->refine($planet, $recipe, 1, null);
            self::fail('Fehlender Einsatz muss gemeldet werden.');
        } catch (InsufficientStockException) {
            self::assertSame(3, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        }
    }

    public function test_mining_more_than_the_deposit_throws(): void
    {
        $planet = $this->planet();
        $deposit = ResourceDeposit::generateDepositWithAmount(ResourceType::COAL, 3);

        $this->expectException(InsufficientStockException::class);
        $this->ledger->mine($planet, $deposit, 4, null);
    }

    public function test_loading_and_unloading_at_home_does_not_create_population(): void
    {
        $home = $this->planet(population: 50);
        $ship = $this->ship($home);

        $this->ledger->loadPopulationFromPlanet($home, $ship, 10);
        self::assertSame(10, $home->getPopulation()->getAssigned());
        $this->ledger->unloadPopulationToPlanet($ship, $home, 10);

        self::assertSame([50, 0], [$home->getPopulation()->getTotal(), $home->getPopulation()->getAssigned()]);
        self::assertSame(0, $ship->getCargo()->getPopCount());
    }

    public function test_population_without_room_stays_aboard_and_bound_at_home(): void
    {
        $home = $this->planet(population: 50);
        $target = $this->planet(population: 96);
        $ship = $this->ship($home);
        $this->ledger->loadPopulationFromPlanet($home, $ship, 10);

        self::assertSame(4, $this->ledger->unloadPopulationToPlanet($ship, $target, 10));

        self::assertSame(100, $target->getPopulation()->getTotal());
        self::assertSame([(string) $home->getId() => 6], $ship->getCargo()->getPopOrigins());
        self::assertSame(6, $ship->getCargo()->getPopCount());
        self::assertSame([46, 6], [$home->getPopulation()->getTotal(), $home->getPopulation()->getAssigned()]);
    }

    public function test_population_needs_no_storage_volume(): void
    {
        $home = $this->planet(population: 50);
        $target = $this->planet(water: 9000);
        $target->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 9000));
        $ship = $this->ship($home);
        $this->ledger->loadPopulationFromPlanet($home, $ship, 10);

        self::assertSame(10, $this->ledger->unloadPopulationToPlanet($ship, $target, 10));

        self::assertSame(0, $ship->getCargo()->getPopCount());
        self::assertSame(10, $target->getPopulation()->getTotal());
    }

    public function test_passengers_from_two_planets_leave_their_own_homes(): void
    {
        [$first, $second, $target] = [$this->planet(population: 50), $this->planet(population: 50), $this->planet()];
        $planets = $this->createStub(PlanetRepository::class);
        $planets->method('find')->willReturn($second);
        $ledger = new StockLedger($planets);
        $ship = $this->ship($first);
        $ledger->loadPopulationFromPlanet($first, $ship, 3);
        $ledger->loadPopulationFromPlanet($second, $ship, 5);

        $ledger->unloadPopulationToPlanet($ship, $target, 8);

        self::assertSame(8, $target->getPopulation()->getTotal());
        self::assertSame([47, 0], [$first->getPopulation()->getTotal(), $first->getPopulation()->getAssigned()]);
        self::assertSame([45, 0], [$second->getPopulation()->getTotal(), $second->getPopulation()->getAssigned()]);
    }

    public function test_passengers_leave_home_when_moving_to_a_station(): void
    {
        $home = $this->planet(population: 50);
        $ship = $this->ship($home);
        $station = new SpaceStation(
            PoiId::generate(),
            new SolarSystem(SolarSystemId::generate(), 'Test'),
            new Player(PlayerId::generate()),
            populationOnStation: 1,
        );
        $this->ledger->loadPopulationFromPlanet($home, $ship, 10);

        $this->ledger->unloadPopulationToStation($ship, $station, 10);

        self::assertSame(11, $station->getPopulationOnStation());
        self::assertSame([40, 0], [$home->getPopulation()->getTotal(), $home->getPopulation()->getAssigned()]);
    }

    public function test_a_ship_lost_far_away_costs_population_at_home(): void
    {
        $home = $this->planet(population: 50);
        $berth = $this->planet(population: 20);
        $ship = $this->ship($home, crew: 15);
        $this->ledger->bindPopulation($home, 15);
        $this->ledger->loadPopulationFromPlanet($home, $ship, 5);
        $ship->setPlanet($berth);

        $this->ledger->loseShipPopulation($ship);

        self::assertSame([30, 0], [$home->getPopulation()->getTotal(), $home->getPopulation()->getAssigned()]);
        self::assertSame(20, $berth->getPopulation()->getTotal());
    }

    public function test_a_starved_home_does_not_go_negative_when_the_ship_is_lost(): void
    {
        $home = $this->planet(population: 20);
        $ship = $this->ship($home, crew: 15);
        $this->ledger->bindPopulation($home, 15);
        $this->ledger->killPopulation($home, 12);

        $this->ledger->loseShipPopulation($ship);

        self::assertSame([0, 0], [$home->getPopulation()->getTotal(), $home->getPopulation()->getAssigned()]);
    }

    private function planet(int $water = 0, int $population = 0): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, $water));
        $planet->getPopulation()->grow($population);

        return $planet;
    }

    private function ship(Planet $home, int $crew = 0): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, $crew, cargoVolumeCapacity: 100);
        $ship->setPlanet($home);

        return $ship;
    }
}
