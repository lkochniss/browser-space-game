<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Command\DemolishBuildingCommand;
use App\Building\Model\Building;
use App\Building\Service\DemolitionRefund;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\QueueResearchCommand;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\CreateSingleTripCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-290: ein langer Sprung gleich viele kurze, mit Forschung, Hunger, vollem Lager und Bauaufträgen.
 */
final class TradeRouteWorldTickGapTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use WorldSnapshots;

    private const TICK = 900;
    private const DISTANCE = 5;

    private AdjustableClock $clock;
    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $homeId;
    private PlanetId $colonyId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $home = $player->getPlanets()->first();
        $this->homeId = $home->getId();

        $colony = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($colony);
        $home->getSolarSystem()->addPlanet($colony);
        $colony->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $this->em->persist($colony);
        $this->colonyId = $colony->getId();
        foreach ([$home, $colony] as $planet) {
            foreach (Ship::TANK_RESOURCES as $supply) {
                $planet->ensureResource($supply)->setAmount(500);
            }
        }
        $home->ensureResource(ResourceType::COAL)->setAmount(400);
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        BulkShares::set($colony, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->em->flush();
    }

    /** @return iterable<string, array{string, list<int>}> */
    public static function situations(): iterable
    {
        $splits = [
            'einzelne Ticks' => array_fill(0, 40, self::TICK),
            'kurze Schritte' => array_fill(0, 360, 100),
            'ungleiche Schritte' => [60, 840, 1, 899, 7200, 13, 5000, 20_000, 1987],
        ];
        foreach (['research', 'starvation', 'fullStorage', 'fullStorageWithoutSpaceport', 'spaceportFinishes', 'depotFinishes'] as $situation) {
            foreach ($splits as $name => $steps) {
                yield "$situation, $name" => [$situation, $steps];
            }
        }
    }

    /** @param list<int> $steps */
    #[DataProvider('situations')]
    public function test_one_long_jump_equals_many_short_ones(string $situation, array $steps): void
    {
        $this->$situation();
        $this->em->flush();

        $this->assertSameBothWays($steps);
    }

    /** @param list<int> $steps */
    private function assertSameBothWays(array $steps): void
    {
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(array_sum($steps));
        $atOnce = $this->comparable($this->dump());
        $this->restore($save, $start);
        foreach ($steps as $seconds) {
            $this->advance($seconds);
        }

        $stepped = $this->comparable($this->dump());
        foreach (self::getContainer()->get(TradeRouteRepository::class)->findAll() as $route) {
            self::assertGreaterThan(0, $route->getTripCounter(), 'die Route muss gefahren sein');
        }
        self::assertNotSame($this->comparable($save)['resources'], $atOnce['resources']);
        self::assertSame($atOnce, $stepped);
    }

    private function research(): void
    {
        $this->home()->addBuilding(new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 1));
        BulkShares::set($this->home(), [ResourceType::IRON_ORE->value => 50]);
        $this->home()->ensureResource(ResourceType::IRON_ORE)->setAmount(230);
        $this->em->flush();
        $this->route(ResourceType::IRON_ORE, 60);
        $this->bus->dispatch(new QueueResearchCommand($this->playerId, 'basic_mining'));
        $this->bus->dispatch(new QueueResearchCommand($this->playerId, 'mining_efficiency'));
        $this->bus->dispatch(new QueueResearchCommand($this->playerId, 'metallurgy'));
    }

    private function starvation(): void
    {
        $this->colony()->getPopulation()->grow(400);
        $this->colony()->ensureResource(ResourceType::WATER)->setAmount(30);
        $this->colony()->ensureResource(ResourceType::FOOD)->setAmount(30);
        $this->home()->ensureResource(ResourceType::WATER)->setAmount(260);
        $this->em->flush();
        $this->route(ResourceType::WATER, 100);
        $this->route(ResourceType::FOOD, 40);
    }

    private function fullStorage(): void
    {
        $this->colony()->getPopulation()->grow(200);
        $colony = $this->colony();
        $stock = $colony->ensureResource(ResourceType::FOOD);
        $stock->setAmount($stock->getAmount() + $colony->maxAddableQuantity(ResourceType::FOOD, PHP_INT_MAX, $this->clock->now()));
        $this->home()->ensureResource(ResourceType::FOOD)->setAmount(900);
        $this->em->flush();
        $this->route(ResourceType::FOOD, 5000);
        $this->route(ResourceType::COAL, 30);
    }

    private function fullStorageWithoutSpaceport(): void
    {
        foreach ($this->colony()->getBuildings()->toArray() as $building) {
            $this->colony()->getBuildings()->removeElement($building);
        }
        $this->em->flush();
        $this->fullStorage();
    }

    /** Die Route wartet am Start, bis der Raumhafen mitten im Sprung fertig wird. */
    private function spaceportFinishes(): void
    {
        foreach ($this->colony()->getBuildings()->toArray() as $building) {
            $this->colony()->getBuildings()->removeElement($building);
        }
        $port = Building::createNewBuilding(BuildingType::SPACEPORT);
        $port->setFinishedAt($this->clock->now()->modify('+4000 seconds'));
        $this->colony()->addBuilding($port);
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(300);
        $this->em->flush();
        $this->route(ResourceType::IRON_BAR, 40);
    }

    private function depotFinishes(): void
    {
        $colony = $this->colony();
        $stock = $colony->ensureResource(ResourceType::COAL);
        $stock->setAmount($colony->maxAddableQuantity(ResourceType::COAL, PHP_INT_MAX, $this->clock->now()));
        $depot = Building::createNewBuilding(BuildingType::DEPOT, StorageKind::BULK);
        $depot->setFinishedAt($this->clock->now()->modify('+4000 seconds'));
        $colony->addBuilding($depot);
        $this->em->flush();
        $this->route(ResourceType::COAL, 5000);
    }

    /**
     * Abriss fällig zwischen zwei Ticks, die Erstattung ist die Ladung der Route: in kurzen Schritten bucht sie der
     * Bauabschluss vor dem nächsten Tick, im langen Sprung läuft die Route vor dem Bauabschluss.
     */
    public function test_a_demolition_refund_due_between_two_ticks_is_loaded_at_the_same_tick(): void
    {
        $home = $this->home();
        // Ohne Förderung: sonst lädt die Route Gefördertes statt der Erstattung.
        foreach ($home->getBuildings()->toArray() as $building) {
            $home->getBuildings()->removeElement($building);
        }
        $depot = Building::createNewBuilding(BuildingType::DEPOT, StorageKind::BULK);
        $depot->recordPaidLevel();
        $depot->startDemolition($this->clock->now()->modify('+1000 seconds'));
        $home->addBuilding($depot);
        $refund = iterator_to_array((new DemolitionRefund())->of($depot)->iterateResources(), false);
        self::assertNotSame([], $refund);
        [$type, $amount] = $refund[0];
        $home->ensureResource($type)->setAmount(0);
        $this->em->flush();
        $route = $this->route($type, $amount);
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(2 * self::TICK);
        $atOnce = $this->reload($route)->getBoundShip()->getCargo()->getResource($type);
        $this->restore($save, $start);
        $this->advance(self::TICK);
        $this->advance(100);
        $this->advance(800);

        $stepped = $this->reload($route)->getBoundShip()->getCargo()->getResource($type);
        self::assertSame($amount, $stepped, 'in kurzen Schritten ist die Erstattung beim zweiten Tick an Bord');
        self::assertSame($stepped, $atOnce);
    }

    /**
     * Ein Datenbankfehler beim Abflug schließt den EntityManager. Ohne Weiterwerfen käme statt seiner die Meldung
     * „EntityManager is closed“, und die Ursache wäre weg.
     */
    public function test_a_database_error_is_rethrown_and_rolls_the_tick_back(): void
    {
        $this->route(ResourceType::COAL, 50);
        $this->route(ResourceType::COAL, 50);
        $connection = $this->em->getConnection();
        $before = $this->dump();
        $connection->executeStatement("CREATE TRIGGER fleet_boom BEFORE UPDATE ON fleets BEGIN SELECT RAISE(ABORT, 'platte kaputt'); END");

        try {
            $this->advance(self::TICK);
            self::fail('der Tick muss abbrechen');
        } catch (DbalException $e) {
            self::assertStringContainsString('platte kaputt', $e->getMessage());
            self::assertStringContainsString('TradeRouteProcessor', $e->getTraceAsString());
        }

        $connection->executeStatement('DROP TRIGGER fleet_boom');
        $after = $this->dump();
        // Die Weltuhr ist schon vorgespult (tick.md), alles andere bleibt: kein Tick, keine Ladung, keine Pause.
        unset($before['world_clock'], $after['world_clock']);
        self::assertSame($before, $after);
    }

    /**
     * Fünf Systeme Abstand mit Hyperantrieb (vier passen noch in den Tank): jeder Sprung liegt in Sprungweite, die ganze Strecke fasst kein Tank.
     */
    public function test_a_route_longer_than_the_tank_is_refused_without_a_trace(): void
    {
        [$ship] = $this->farColony();
        $before = $this->dump();

        foreach ([
            new CreateFixedRouteCommand($this->playerId, $ship->getId(), $this->homeId, $this->colonyId, [new RouteGood(ResourceType::COAL, 50, 0)]),
            new CreateSingleTripCommand($this->playerId, $ship->getId(), $this->homeId, $this->colonyId, ResourceType::COAL, 50),
        ] as $command) {
            try {
                $this->bus->dispatch($command);
                self::fail('Das Anlegen muss abgelehnt werden');
            } catch (FlightOutOfRangeException $e) {
                self::assertGreaterThan($e->capacity, $e->supplies);
                self::assertNotSame(RefusalText::FALLBACK, self::getContainer()->get(RefusalText::class)->for($e));
            }
        }

        $this->em->flush();
        self::assertSame($before, $this->dump());
        self::assertNull($ship->getFleet());
    }

    /** Gegenprobe: dieselbe Strecke mit eigenem Zwischenstopp geht, nur der Tank war das Hindernis. */
    public function test_the_same_distance_with_an_own_stopover_is_accepted(): void
    {
        [$ship, $middle] = $this->farColony();
        foreach ($middle as $system) {
            $depot = Planet::generatePlanet(PlanetId::generate());
            $this->em->find(Player::class, $this->playerId)->claimPlanet($depot);
            $system->addPlanet($depot);
            $this->em->persist($depot);
        }
        $this->em->flush();

        self::assertSame(TradeRouteStatus::ACTIVE, $this->route(ResourceType::COAL, 50, $ship)->getStatus());
    }

    /** @return array{Ship, list<SolarSystem>} Schiff zu Hause und die leeren Systeme dazwischen */
    private function farColony(): array
    {
        $home = $this->home()->getSolarSystem();
        $home->placeAt(10, 10);
        $systems = [];
        foreach (range(1, self::DISTANCE) as $step) {
            $system = new SolarSystem(SolarSystemId::generate(), 'Fern ' . $step);
            $system->placeAt(10 + $step, 10);
            $this->em->persist($system);
            $systems[] = $system;
        }
        array_pop($systems)->addPlanet($this->colony());
        $this->em->persist(PlayerResearch::generate($this->em->find(Player::class, $this->playerId), 'ftl_hyperdrive', 1));
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 1000);
        $ship->setPlanet($this->home());
        $this->em->persist($ship);
        $this->em->flush();

        return [$ship, $systems];
    }

    private function route(ResourceType $type, int $qty, ?Ship $ship = null): TradeRoute
    {
        if ($ship === null) {
            $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 1000);
            $ship->setPlanet($this->home());
            $this->em->persist($ship);
            $this->em->flush();
        }

        return $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $ship->getId(), $this->homeId, $this->colonyId, [new RouteGood($type, $qty, 0)]));
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function colony(): Planet
    {
        return $this->em->find(Planet::class, $this->colonyId);
    }

    private function reload(TradeRoute $route): TradeRoute
    {
        return $this->em->find(TradeRoute::class, $route->getId());
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }
}
