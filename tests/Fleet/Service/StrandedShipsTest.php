<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\DisbandFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\FleetNotAtOwnPlanetException;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Exception\UnloadNotAtOwnPlanetException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-335: Kein Schiff bleibt ohne Flotte auf einem nicht eigenen Planeten, und die Fracht bleibt dort an Bord.
 *
 * "own" ist ein eigener Planet, der nicht die Heimat der Schiffe ist, "foreign" gehört einem anderen Spieler.
 */
final class StrandedShipsTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Player $player;
    private SolarSystem $system;
    private Planet $home;
    /** @var array<string, Planet> */
    private array $places;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $stranger = new Player(PlayerId::generate());
        $this->system = new SolarSystem(SolarSystemId::generate(), 'Heimat');
        $this->em->persist($this->player);
        $this->em->persist($stranger);
        $this->em->persist($this->system);
        $this->home = $this->planet($this->player);
        $this->places = [
            'own' => $this->planet($this->player),
            'free' => $this->planet(null),
            'foreign' => $this->planet($stranger),
        ];
        foreach ([$this->home, $this->places['own']] as $planet) {
            foreach (Ship::TANK_RESOURCES as $type) {
                $planet->ensureResource($type)->setAmount(300);
            }
        }
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);
        (new StockLedger())->growPopulation($this->home, 100);
        $this->em->flush();
    }

    /** @return iterable<string, array{string}> */
    public static function notOwnPlanets(): iterable
    {
        yield 'free' => ['free'];
        yield 'foreign' => ['foreign'];
    }

    #[DataProvider('notOwnPlanets')]
    public function test_disbanding_away_from_own_planets_is_refused_and_changes_nothing(string $place): void
    {
        $ships = [$this->ship(), $this->ship()];
        $fleet = $this->fleet(...$ships);
        $this->fly($fleet, $this->places[$place]);
        $before = $this->snapshot();

        try {
            $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));
            self::fail('Auflösen muss abgelehnt werden');
        } catch (FleetNotAtOwnPlanetException) {
        }

        self::assertSame($before, $this->snapshot());
    }

    public function test_disbanding_at_another_own_planet_works_and_the_ships_can_form_a_fleet_again(): void
    {
        $ships = [$this->ship(), $this->ship()];
        $fleet = $this->fleet(...$ships);
        $this->fly($fleet, $this->places['own']);

        $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));

        self::assertNull($this->em->find(Fleet::class, $fleet->getId()));
        foreach ($ships as $ship) {
            self::assertNull($ship->getFleet());
            self::assertSame($this->places['own'], $ship->getPlanet());
        }
        self::assertCount(2, $this->fleet(...$ships)->getShips());
    }

    /** @return iterable<string, array{string, array<string, int>, int}> */
    public static function refusedUnloads(): iterable
    {
        foreach (['free', 'foreign'] as $place) {
            yield "$place, resources" => [$place, ['iron_ore' => 40], 0];
            yield "$place, people" => [$place, [], 10];
        }
    }

    /** @param array<string, int> $resources */
    #[DataProvider('refusedUnloads')]
    public function test_unloading_away_from_own_planets_is_refused_and_changes_nothing(string $place, array $resources, int $people): void
    {
        $ship = $this->loadedShip();
        $this->fly($this->fleet($ship), $this->places[$place]);
        $before = $this->snapshot();

        try {
            $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), $resources, $people));
            self::fail('Entladen muss abgelehnt werden');
        } catch (UnloadNotAtOwnPlanetException) {
        }

        self::assertSame($before, $this->snapshot());
    }

    public function test_unloading_at_another_own_planet_moves_resources_and_people(): void
    {
        $ship = $this->loadedShip();
        $this->fly($this->fleet($ship), $this->places['own']);
        $port = $this->places['own'];
        $people = $port->getPopulation()->getTotal();

        $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), ['iron_ore' => 40], 10));

        self::assertSame(40, $port->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame($people + 10, $port->getPopulation()->getTotal());
        self::assertSame([0, 0], [$ship->getCargo()->getResource(ResourceType::IRON_ORE), $ship->getCargo()->getPopCount()]);
    }

    public function test_cancelling_a_route_on_an_own_planet_releases_the_ship(): void
    {
        $ship = $this->ship();
        $route = $this->route($ship);
        $fleet = $ship->getFleet();
        $this->fly($fleet, $this->places['own']);

        $this->bus->dispatch(new CancelRouteCommand($route->getId()));

        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertNull($ship->getFleet());
        self::assertSame($this->places['own'], $ship->getPlanet());
        self::assertNull($this->em->find(Fleet::class, $fleet->getId()));
    }

    #[DataProvider('notOwnPlanets')]
    public function test_cancelling_a_route_away_from_own_planets_keeps_the_fleet_so_the_ship_gets_home(string $place): void
    {
        $ship = $this->ship();
        $route = $this->route($ship);
        $fleet = $ship->getFleet();
        $this->fly($fleet, $this->places[$place]);

        $this->bus->dispatch(new CancelRouteCommand($route->getId()));

        self::assertSame(TradeRouteStatus::CANCELLED, $route->getStatus());
        self::assertSame($fleet, $ship->getFleet());
        self::assertNotNull($this->em->find(Fleet::class, $fleet->getId()));
        $this->fly($fleet, $this->home);
        self::assertSame($this->home, $ship->getPlanet());
    }

    /** @return iterable<string, array{string}> */
    public static function elsewhere(): iterable
    {
        yield 'another own planet' => ['own'];
        yield 'free planet' => ['free'];
        yield 'foreign planet' => ['foreign'];
    }

    #[DataProvider('elsewhere')]
    public function test_a_route_waiting_at_the_target_unloads_nothing_after_the_fleet_was_sent_away(string $place): void
    {
        [$ship, $route, $target] = $this->waitingAtTarget();
        $trips = $route->getTripCounter();
        $processor = self::getContainer()->get(TradeRouteProcessor::class);
        $fleet = $ship->getFleet();
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $this->places[$place]->getId()));
        // Jetzt ist am Ziel Platz: ein Entladen aus der Ferne käme an.
        $target->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $processor->runTick();

        self::assertSame(
            [0, 30, $trips, TradeRouteStatus::ACTIVE],
            [$target->getResourceAmount(ResourceType::IRON_ORE), $ship->getCargo()->getResource(ResourceType::IRON_ORE), $route->getTripCounter(), $route->getStatus()],
            'im Flug',
        );

        $this->arrive($fleet);
        $processor->runTick();

        self::assertSame(
            [0, 0, 30, $trips, TradeRouteStatus::PAUSED],
            [
                $target->getResourceAmount(ResourceType::IRON_ORE),
                $this->places[$place]->getResourceAmount(ResourceType::IRON_ORE),
                $ship->getCargo()->getResource(ResourceType::IRON_ORE),
                $route->getTripCounter(),
                $route->getStatus(),
            ],
            'angekommen',
        );
    }

    /** Gegenprobe: bleibt das Schiff liegen, entlädt dieselbe wartende Route den Rest, sobald Platz ist. */
    public function test_a_route_waiting_at_the_target_unloads_the_rest_while_the_ship_stays(): void
    {
        [$ship, $route, $target] = $this->waitingAtTarget();
        $target->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        self::getContainer()->get(TradeRouteProcessor::class)->runTick();

        self::assertSame(30, $target->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(0, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
    }

    /** T-312: Das Erz an Bord kommt an, die Kohle am Liegeplatz bleibt liegen: unterwegs lädt und entlädt die Route nichts. */
    #[DataProvider('elsewhere')]
    public function test_resuming_flies_the_fleet_from_elsewhere_to_the_leg_destination_with_its_cargo(string $place): void
    {
        [$ship, $route, $target, $fleet] = $this->pausedElsewhere($place);
        $port = $this->places[$place];
        $target->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $port->ensureResource(ResourceType::COAL)->setAmount(50);
        $target->ensureResource(ResourceType::COAL)->setAmount(50);
        $this->em->flush();

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));

        self::assertSame([TradeRouteStatus::ACTIVE, true], [$route->getStatus(), $route->isResendingFleet()]);

        $this->processor()->runTick();

        self::assertTrue($fleet->isInTransit());
        self::assertSame($target, $fleet->getDestination());
        self::assertSame(
            [TradeRouteStatus::ACTIVE, TradeRouteLeg::GOING_TO_TARGET, false],
            [$route->getStatus(), $route->getCurrentLeg(), $route->isResendingFleet()],
        );
        self::assertSame(
            [30, 0, 0, 50, 50],
            [
                $ship->getCargo()->getResource(ResourceType::IRON_ORE),
                $ship->getCargo()->getResource(ResourceType::COAL),
                $target->getResourceAmount(ResourceType::IRON_ORE),
                $port->getResourceAmount(ResourceType::COAL),
                $target->getResourceAmount(ResourceType::COAL),
            ],
        );

        $this->arrive($fleet);
        $this->processor()->runTick();

        self::assertSame(30, $target->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(0, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** Auf dem Rückweg umgeleitet: das Ziel der Etappe ist der Start der Route, nicht ihr Ziel. */
    public function test_resuming_on_the_way_back_flies_to_the_source(): void
    {
        [$ship, $route, $target] = $this->waitingAtTarget();
        $target->ensureResource(ResourceType::COAL)->setAmount(10);
        // T-240: Erst mit Platz fürs restliche Erz fliegt die Route zurück.
        $target->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();
        $this->processor()->runTick();
        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $route->getCurrentLeg());
        $fleet = $ship->getFleet();
        $this->arrive($fleet);
        $this->fly($fleet, $this->places['own']);
        $this->processor()->runTick();
        self::assertSame(TradeRouteStatus::PAUSED, $route->getStatus());

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        $this->processor()->runTick();

        self::assertSame($this->home, $fleet->getDestination());
        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $route->getCurrentLeg());
        self::assertSame(10, $ship->getCargo()->getResource(ResourceType::COAL));

        $this->arrive($fleet);
        $this->processor()->runTick();

        self::assertSame(10, $this->home->getResourceAmount(ResourceType::COAL));
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
    }

    public function test_a_resumed_route_waits_for_missing_supplies_without_loss_and_then_flies(): void
    {
        [$ship, $route, $target, $fleet] = $this->pausedElsewhere('own');
        $port = $this->places['own'];
        $ship->setSupplies(0, 0, 0);
        foreach (Ship::TANK_RESOURCES as $type) {
            $port->ensureResource($type)->setAmount(0);
        }
        $this->em->flush();

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
        $this->processor()->runTick();
        $this->processor()->runTick();

        self::assertSame([TradeRouteStatus::ACTIVE, true], [$route->getStatus(), $route->isResendingFleet()]);
        self::assertTrue($fleet->isDocked());
        self::assertSame($port, $ship->getPlanet());
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertInstanceOf(InsufficientShipSuppliesException::class, $this->processor()->waitingCause($route));

        foreach (Ship::TANK_RESOURCES as $type) {
            $port->ensureResource($type)->setAmount(300);
        }
        $this->em->flush();
        self::assertNull($this->processor()->waitingCause($route));
        $this->processor()->runTick();

        self::assertTrue($fleet->isInTransit());
        self::assertSame($target, $fleet->getDestination());
        self::assertSame([TradeRouteStatus::ACTIVE, false], [$route->getStatus(), $route->isResendingFleet()]);
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{bool, class-string<\DomainException>, string}> */
    public static function outOfReach(): iterable
    {
        yield 'kein Hyperantrieb' => [false, InterSystemTravelLockedException::class, 'Flüge in andere Systeme brauchen die Forschung'];
        yield 'außer Sprungweite' => [true, JumpRangeExceededException::class, 'Das Ziel ist 10 Schritte entfernt'];
    }

    /** @param class-string<\DomainException> $refusal */
    #[DataProvider('outOfReach')]
    public function test_resuming_is_refused_in_german_when_the_leg_destination_is_out_of_reach(bool $ftl, string $refusal, string $text): void
    {
        [, $route] = $this->pausedElsewhere('own');
        // Der Liegeplatz rückt in ein fernes System: von dort ist das Ziel nicht mehr erreichbar.
        $far = new SolarSystem(SolarSystemId::generate(), 'Fern');
        $this->system->placeAt(0, 0);
        $far->placeAt(10, 0);
        $far->addPlanet($this->places['own']);
        $this->em->persist($far);
        if ($ftl) {
            $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        }
        $this->em->flush();
        $before = $this->snapshot();

        try {
            $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
            self::fail('Fortsetzen muss abgelehnt werden');
        } catch (\DomainException $e) {
            self::assertInstanceOf($refusal, $e);
            self::assertStringContainsString($text, self::getContainer()->get(RefusalText::class)->for($e));
        }

        $this->em->flush();
        self::assertSame($before, $this->snapshot());
        self::assertSame([TradeRouteStatus::PAUSED, false], [$route->getStatus(), $route->isResendingFleet()]);
    }

    /** @return iterable<string, array{bool}> Pause erst, wenn die Flotte am Ziel wartet (sonst noch im Flug dorthin) */
    public static function onCourse(): iterable
    {
        yield 'im Flug zum Ziel' => [false];
        yield 'liegt am Ziel' => [true];
    }

    #[DataProvider('onCourse')]
    public function test_resuming_a_fleet_on_course_does_not_resend_it(bool $arrived): void
    {
        if ($arrived) {
            [$ship, $route] = $this->waitingAtTarget();
        } else {
            $ship = $this->ship();
            $route = $this->route($ship);
            $this->processor()->runTick();
            self::assertTrue($ship->getFleet()->isInTransit());
        }
        $this->bus->dispatch(new PauseRouteCommand($route->getId()));

        $this->bus->dispatch(new ResumeRouteCommand($route->getId()));

        self::assertSame([TradeRouteStatus::ACTIVE, false], [$route->getStatus(), $route->isResendingFleet()]);
    }

    /** @return array{Ship, TradeRoute, Planet, Fleet} Die wartende Route ist pausiert, die Flotte liegt mit 30 Erz an `$place` */
    private function pausedElsewhere(string $place): array
    {
        [$ship, $route, $target] = $this->waitingAtTarget();
        $fleet = $ship->getFleet();
        $this->fly($fleet, $this->places[$place]);
        $this->processor()->runTick();
        self::assertSame(TradeRouteStatus::PAUSED, $route->getStatus());

        return [$ship, $route, $target, $fleet];
    }

    private function processor(): TradeRouteProcessor
    {
        return self::getContainer()->get(TradeRouteProcessor::class);
    }

    /**
     * Am Ziel passen nur 20 von 50 Erz ins Lager, die Route wartet mit 30 Erz an Bord (T-240), Rückfracht Kohle gibt es keine.
     *
     * @return array{Ship, TradeRoute, Planet}
     */
    private function waitingAtTarget(): array
    {
        $target = $this->planet($this->player);
        BulkShares::set($target, [ResourceType::IRON_ORE->value => 100]);
        foreach (Ship::TANK_RESOURCES as $type) {
            $target->ensureResource($type)->setAmount(300);
        }
        $this->em->flush();
        $ship = $this->ship();
        $route = $this->route($ship, $target, ResourceType::COAL);
        $processor = self::getContainer()->get(TradeRouteProcessor::class);
        $processor->runTick();
        // T-341: Vor dem Abflug hätte die Route nur geladen, was passt.
        $target->ensureResource(ResourceType::IRON_ORE)->setAmount(2480);
        $this->arrive($ship->getFleet());
        $processor->runTick();
        self::assertSame(TradeRouteLeg::AT_TARGET, $route->getCurrentLeg());
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_ORE));

        return [$ship, $route, $target];
    }

    private function route(Ship $ship, ?Planet $target = null, ?ResourceType $return = null): TradeRoute
    {
        return $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->player->getId(), $ship->getId(), $this->home->getId(), ($target ?? $this->places['own'])->getId(),
            [new RouteGood(ResourceType::IRON_ORE, 50, 0)], $return === null ? [] : [new RouteGood($return, 10, 0)],
        ));
    }

    private function loadedShip(): Ship
    {
        $ship = $this->ship();
        $this->bus->dispatch(new LoadCargoCommand($ship->getId(), ['iron_ore' => 40], 10));

        return $ship;
    }

    private function ship(): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_MEDIUM, 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function fleet(Ship ...$ships): Fleet
    {
        return $this->bus->dispatch(new CreateFleetCommand(
            $this->player->getId(),
            array_values(array_map(static fn (Ship $ship): ShipId => $ship->getId(), $ships)),
        ));
    }

    private function fly(Fleet $fleet, Planet $target): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        $this->arrive($fleet);
    }

    private function arrive(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertTrue($fleet->isDocked());
    }

    private function planet(?Player $owner): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->system->addPlanet($planet);
        $owner?->claimPlanet($planet);
        if ($owner !== null) {
            // T-331: Mit Raumhafen kommt alles an.
            $planet->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        }
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    /** @return array<string, list<string>> alle Zeilen aller Tabellen */
    private function snapshot(): array
    {
        $db = $this->em->getConnection();
        $snapshot = [];
        foreach ($db->createSchemaManager()->listTableNames() as $table) {
            $rows = array_map(serialize(...), $db->fetchAllAssociative(sprintf('SELECT * FROM "%s"', $table)));
            sort($rows);
            $snapshot[$table] = $rows;
        }

        return $snapshot;
    }
}
