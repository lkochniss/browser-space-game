<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Exception\PlanetAlreadyClaimedException;
use App\Planet\Exception\ShipNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-227: Mengen, Herkunft und Ablehnung der Ausrüstung einer Kolonie.
 */
final class ColonyProvisionsTest extends IntegrationTestCase
{
    /** HUB 50 + Wasseraufbereiter 100 + Farm 100 + Zusatz 50 (T-284) Eisen, HUB 25 Kohle. */
    private const IRON = 300;
    private const COAL = 25;
    /** T-338: dazu ein Atmosphärenprozessor, wo es keine Atemluft gibt. */
    private const HOSTILE_IRON = 400;

    private ?SolarSystem $system = null;

    /**
     * Wasser und Nahrung: 192 Ticks (T-320) bei 100 Einwohnern, Verbrauch je Tick wie im Tick-Processor
     * (Faktor 1,5 ergibt genau 15, T-325).
     *
     * T-284: Eisen mit dem Zusatz je Typ. T-338: Ohne Atemluft 1920 Sauerstoff und 100 Eisen für den Atmosphärenprozessor.
     *
     * @return iterable<string, array{PlanetType, int, int, int, int}>
     */
    public static function amountsPerPlanetType(): iterable
    {
        yield 'terran' => [PlanetType::TERRAN, 1920, 1920, 300, 0];
        yield 'barren' => [PlanetType::BARREN, 1920, 2880, 400, 1920];
        yield 'ice' => [PlanetType::ICE, 960, 2304, 500, 1920];
        yield 'gas giant' => [PlanetType::GAS_GIANT, 1920, 1920, 600, 1920];
        yield 'ocean' => [PlanetType::OCEAN, 960, 1920, 400, 0];
        yield 'volcanic' => [PlanetType::VOLCANIC, 2496, 2304, 400, 1920];
        yield 'desert' => [PlanetType::DESERT, 2880, 2880, 800, 1920];
    }

    #[DataProvider('amountsPerPlanetType')]
    public function test_moves_exact_amounts_from_home_to_colony(PlanetType $type, int $water, int $food, int $iron, int $oxygen): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(3700, 3600, 877, 77) + ['copper_ore' => 40, 'oxygen' => 2000]);
        $target = $this->freePlanet($type);
        $ship = $this->colonyShip($home);
        $this->em->flush();

        $this->colonize($ship->getId(), $target->getId());

        $this->assertStock(
            $this->stock(3700 - $water, 3600 - $food, 877 - $iron, 77 - self::COAL) + ['copper_ore' => 40, 'oxygen' => 2000 - $oxygen],
            $home->getId(),
        );
        $this->assertStock($this->stock($water, $food, $iron, self::COAL) + ($oxygen > 0 ? ['oxygen' => $oxygen] : []), $target->getId());
    }

    /**
     * T-264, T-338: So viele Einwohner tragen je ein Versorger der Stufe 1 (docs/wiki/Kolonisationsschiff.md). Keine Kolonie stirbt
     * aus. Der Ertrag je Tick ist abgerundet: 2 Wasser in der Wüste tragen 13.
     *
     * @return iterable<string, array{PlanetType, int, int}>
     */
    public static function capacityPerPlanetType(): iterable
    {
        yield 'terran' => [PlanetType::TERRAN, 100, 300];
        yield 'ocean' => [PlanetType::OCEAN, 120, 400];
        yield 'barren' => [PlanetType::BARREN, 30, 400];
        yield 'gas giant' => [PlanetType::GAS_GIANT, 30, 600];
        yield 'volcanic' => [PlanetType::VOLCANIC, 25, 400];
        yield 'ice' => [PlanetType::ICE, 25, 500];
        yield 'desert' => [PlanetType::DESERT, 13, 800];
    }

    #[DataProvider('capacityPerPlanetType')]
    public function test_colony_with_one_supplier_each_levels_off_at_its_capacity(PlanetType $type, int $capacity, int $iron): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(3100, 3100, $iron, self::COAL) + ['oxygen' => 1920]);
        $target = $this->freePlanet($type);
        $ship = $this->colonyShip($home);
        $this->em->flush();
        $this->colonize($ship->getId(), $target->getId());
        $playerId = $player->getId();
        $targetId = $target->getId();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        foreach ([BuildingType::HUB, BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME] as $building) {
            $bus->dispatch(new BuildBuildingCommand($targetId, $building));
        }

        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($playerId, 7200);
        if (!$type->hasBreathableAir()) {
            // Allein vom mitgebrachten Material
            $bus->dispatch(new BuildBuildingCommand($targetId, BuildingType::ATMOSPHERIC_PROCESSOR));
        }
        $late = [];
        for ($tick = 1; $tick <= 700; $tick++) {
            $time->advance($playerId, 900);
            // Query-Log leeren, sonst läuft der Speicher bei vielen Ticks voll
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
            if ($tick > 600) {
                $late[] = $this->em->find(Planet::class, $targetId)->getPopulation()->getTotal();
            }
        }

        // Wachstum und Mangel pendeln um die Grenze, darum der Mittelwert über 100 Ticks
        self::assertEqualsWithDelta($capacity, array_sum($late) / count($late), 6);
        self::assertGreaterThan(0, min($late));
    }

    /** T-284: Wer die Farm vor der Mine baut, behält genug Eisen für die Mine. */
    public function test_farm_before_iron_mine_is_no_dead_end(): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(1920, 1920, self::IRON, self::COAL));
        $target = $this->freePlanet(PlanetType::TERRAN);
        $ship = $this->colonyShip($home);
        $this->em->flush();
        $this->colonize($ship->getId(), $target->getId());
        $targetId = $target->getId();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $bus = self::getContainer()->get(CommandBusInterface::class);

        foreach ([BuildingType::HUB, BuildingType::AGRI_DOME, BuildingType::WATER_RECLAIMER, BuildingType::IRON_MINE] as $building) {
            $bus->dispatch(new BuildBuildingCommand($targetId, $building));
            $time->advance($player->getId(), 7200);
        }
        $this->em->clear();

        self::assertCount(4, $this->em->find(Planet::class, $targetId)->getBuildings());
    }

    public function test_exactly_the_required_stock_is_enough(): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(2496, 2304, self::HOSTILE_IRON, self::COAL) + ['oxygen' => 1920]);
        $target = $this->freePlanet(PlanetType::VOLCANIC);
        $ship = $this->colonyShip($home);
        $this->em->flush();

        $this->colonize($ship->getId(), $target->getId());

        $this->assertStock($this->stock(0, 0, 0, 0) + ['oxygen' => 0], $home->getId());
        $this->assertStock($this->stock(2496, 2304, self::HOSTILE_IRON, self::COAL) + ['oxygen' => 1920], $target->getId());
    }

    /**
     * @return iterable<string, array{ResourceType, int}>
     */
    public static function shortResources(): iterable
    {
        yield 'water' => [ResourceType::WATER, 2496];
        yield 'food' => [ResourceType::FOOD, 2304];
        yield 'oxygen' => [ResourceType::OXYGEN, 1920];
        yield 'iron' => [ResourceType::IRON_ORE, self::HOSTILE_IRON];
        yield 'coal' => [ResourceType::COAL, self::COAL];
    }

    #[DataProvider('shortResources')]
    public function test_one_unit_short_rejects_and_changes_nothing(ResourceType $short, int $required): void
    {
        $player = $this->player();
        $stock = $this->stock(2496, 2304, self::HOSTILE_IRON, self::COAL) + ['oxygen' => 1920];
        $stock[$short->value] = $required - 1;
        $home = $this->ownPlanet($player, $stock);
        $target = $this->freePlanet(PlanetType::VOLCANIC);
        $ship = $this->colonyShip($home);
        $this->em->flush();

        try {
            $this->colonize($ship->getId(), $target->getId());
            self::fail('Kolonisation ohne ' . $short->value);
        } catch (InsufficientColonyProvisionsException $e) {
            self::assertSame([$short, $required, $required - 1], [$e->resource, $e->required, $e->available]);
        }

        // Auch ein späterer Flush darf nichts Halbes speichern
        $this->em->flush();
        $this->em->clear();

        $this->assertStock($stock, $home->getId());
        $this->assertStock([], $target->getId());
        $reloadedHome = $this->em->find(Planet::class, $home->getId());
        self::assertSame(100, $reloadedHome->getPopulation()->getTotal());
        self::assertSame(50, $reloadedHome->getPopulation()->getAssigned());
        $reloadedTarget = $this->em->find(Planet::class, $target->getId());
        self::assertNull($reloadedTarget->getPlayer());
        self::assertSame(0, $reloadedTarget->getPopulation()->getTotal());
        $reloadedShip = $this->em->find(Ship::class, $ship->getId());
        self::assertNotNull($reloadedShip);
        self::assertSame(50, $reloadedShip->getPopulationAssigned());
        self::assertEquals($home->getId(), $reloadedShip->getPlanet()?->getId());
        self::assertEquals($home->getId(), $reloadedShip->getHomePlanet()?->getId());
        self::assertCount(1, $this->em->find(Player::class, $player->getId())->getPlanets());
    }

    /** T-294: Bezahlt der Abflugplanet, sind Kolonien Zwischenstopps. */
    public function test_the_planet_of_departure_pays_not_the_home_of_the_ship(): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(1000, 1000, 350, 30));
        $berth = $this->ownPlanet($player, $this->stock(2500, 2400, 500, 60));
        $target = $this->freePlanet(PlanetType::TERRAN);
        $ship = $this->colonyShip($home);
        $ship->setPlanet($berth);
        $this->em->flush();

        $this->colonize($ship->getId(), $target->getId());

        $this->assertStock($this->stock(1000, 1000, 350, 30), $home->getId());
        $this->assertStock($this->stock(580, 480, 200, 35), $berth->getId());
    }

    public function test_a_rich_home_does_not_make_up_for_a_short_berth(): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(2500, 2400, 500, 60));
        $berth = $this->ownPlanet($player, $this->stock(1920, 1920, 300, self::COAL - 1));
        $target = $this->freePlanet(PlanetType::TERRAN);
        $ship = $this->colonyShip($home);
        $ship->setPlanet($berth);
        $this->em->flush();

        try {
            $this->colonize($ship->getId(), $target->getId());
            self::fail('Die Heimat darf nicht zahlen');
        } catch (InsufficientColonyProvisionsException $e) {
            self::assertSame(ResourceType::COAL, $e->resource);
        }
        $this->em->flush();

        $this->assertStock($this->stock(2500, 2400, 500, 60), $home->getId());
        $this->assertStock($this->stock(1920, 1920, 300, self::COAL - 1), $berth->getId());
        $this->assertStock([], $target->getId());
    }

    public function test_repeating_colonize_does_not_move_or_create_stock_again(): void
    {
        $player = $this->player();
        $home = $this->ownPlanet($player, $this->stock(2600, 2650, 650, 60));
        $target = $this->freePlanet(PlanetType::TERRAN);
        $ship = $this->colonyShip($home);
        $second = $this->colonyShip($home);
        $this->em->flush();
        $this->colonize($ship->getId(), $target->getId());

        foreach ([[$ship, ShipNotFoundException::class], [$second, PlanetAlreadyClaimedException::class]] as [$again, $expected]) {
            try {
                $this->colonize($again->getId(), $target->getId());
                self::fail($expected);
            } catch (ShipNotFoundException | PlanetAlreadyClaimedException $e) {
                self::assertInstanceOf($expected, $e);
            }
        }
        $this->em->flush();

        $this->assertStock($this->stock(680, 730, 350, 35), $home->getId());
        $this->assertStock($this->stock(1920, 1920, self::IRON, self::COAL), $target->getId());
    }

    /** Kolonisieren, alles zurückfahren, mit demselben Material erneut kolonisieren. */
    public function test_colonize_load_and_unload_in_a_loop_never_gains_stock(): void
    {
        $player = $this->player();
        $start = $this->stock(2000, 2000, 300, 30);
        $home = $this->ownPlanet($player, $start);
        $home->markAsHome(); // T-331: sonst ginge beim Entladen etwas verloren
        $freighter = new Ship(
            id: ShipId::generate(),
            type: ShipType::GENERIC,
            populationAssigned: 0,
            cargoVolumeCapacity: 1_000_000,
        );
        $freighter->setPlanet($home);
        $this->em->persist($freighter);
        $cargo = $this->stock(1920, 1920, self::IRON, self::COAL);
        $targets = [];
        $ships = [];
        for ($i = 0; $i < 3; $i++) {
            $targets[] = $this->freePlanet(PlanetType::TERRAN);
            $ships[] = $this->colonyShip($home);
        }
        $this->em->flush();
        $bus = self::getContainer()->get(CommandBusInterface::class);

        foreach ($targets as $i => $target) {
            $this->colonize($ships[$i]->getId(), $target->getId());

            $this->em->find(Ship::class, $freighter->getId())->setPlanet($this->em->find(Planet::class, $target->getId()));
            $this->em->flush();
            $bus->dispatch(new LoadCargoCommand($freighter->getId(), $cargo));
            $this->em->find(Ship::class, $freighter->getId())->setPlanet($this->em->find(Planet::class, $home->getId()));
            $this->em->flush();
            $bus->dispatch(new UnloadCargoCommand($freighter->getId(), $cargo));
            // Zusätzlich mehrfach am selben Planeten hin und her
            for ($n = 0; $n < 3; $n++) {
                $bus->dispatch(new LoadCargoCommand($freighter->getId(), $cargo));
                $bus->dispatch(new UnloadCargoCommand($freighter->getId(), $cargo));
            }

            $this->assertStock($start, $home->getId());
            $this->assertStock($this->stock(0, 0, 0, 0), $target->getId());
        }
        foreach ($cargo as $resource => $amount) {
            self::assertSame(
                0,
                $this->em->find(Ship::class, $freighter->getId())->getCargo()->getResource(ResourceType::from($resource)),
            );
        }
    }

    public function test_copper_mine_without_stock_row_produces_and_the_row_is_saved(): void
    {
        $playerId = PlayerId::generate();
        $planetId = PlanetId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($playerId, $planetId));
        $planet = $this->em->find(Planet::class, $planetId);
        $planet->getResources()->removeElement($planet->getResource(ResourceType::COPPER_ORE));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::COPPER_MINE, 1));
        $deposit = $planet->getResourceDeposit(ResourceType::COPPER_ORE)->getAmount();
        $this->em->flush();
        $this->em->clear();
        self::assertNotContains('copper_ore', array_keys($this->stockOf($planetId)));

        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, 900);
        $this->em->clear();

        $mined = $this->stockOf($planetId)['copper_ore'] ?? 0;
        self::assertGreaterThan(0, $mined);
        self::assertSame(
            $deposit - $mined,
            $this->em->find(Planet::class, $planetId)->getResourceDeposit(ResourceType::COPPER_ORE)->getAmount(),
        );
    }

    /** @return array<string, int> */
    private function stock(int $water, int $food, int $iron, int $coal): array
    {
        return ['water' => $water, 'food' => $food, 'iron_ore' => $iron, 'coal' => $coal];
    }

    private function player(): Player
    {
        $player = new Player(PlayerId::generate());
        $this->em->persist($player);

        return $player;
    }

    /**
     * Der erste eigene Planet bekommt 100 Einwohner, davon 50 je Kolonieschiff gebunden
     * (siehe colonyShip()).
     *
     * @param array<string, int> $stock
     */
    private function ownPlanet(Player $player, array $stock): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->system()->addPlanet($planet);
        $first = $player->getPlanets()->isEmpty();
        $player->claimPlanet($planet);
        // T-320: direkt gesetzt, der 2-Tage-Vorrat mancher Ziele ist größer als das Grundlager.
        foreach ($stock as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        if ($first) {
            $planet->getPopulation()->grow(100);
        }
        $this->em->persist($planet);

        return $planet;
    }

    private function freePlanet(PlanetType $type): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        $this->system()->addPlanet($planet);
        $this->em->persist($planet);

        return $planet;
    }

    private function colonyShip(Planet $home): Ship
    {
        $crew = min(50, $home->getPopulation()->getFree());
        $home->getPopulation()->assign($crew);
        $ship = new Ship(id: ShipId::generate(), type: ShipType::COLONY_SHIP, populationAssigned: $crew);
        $ship->setPlanet($home);
        // Der Tank reicht schon (3 Ticks), so zählen hier nur die Vorräte der Siedler.
        $ship->setSupplies(3, 3, 3);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));
        $this->em->persist($ship);

        return $ship;
    }

    private function colonize(ShipId $shipId, PlanetId $targetId): void
    {
        $fleet = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ColonizePlanetCommand($shipId, $targetId));
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets($fleet->getArrivedAt());
    }

    private function system(): SolarSystem
    {
        if ($this->system === null) {
            $this->system = SolarSystem::generate(SolarSystemId::generate());
            $this->em->persist($this->system);
        }

        return $this->system;
    }

    /** @return array<string, int> */
    private function stockOf(PlanetId $planetId): array
    {
        $stock = [];
        foreach ($this->em->find(Planet::class, $planetId)->getResources() as $resource) {
            $stock[$resource->getType()->value] = $resource->getAmount();
        }

        return $stock;
    }

    /**
     * Vergleicht die gespeicherten Bestände vollständig: kein Rohstoff zu viel oder zu wenig.
     *
     * @param array<string, int> $expected
     */
    private function assertStock(array $expected, PlanetId $planetId): void
    {
        $this->em->clear();
        $actual = $this->stockOf($planetId);
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual);
    }
}
