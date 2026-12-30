<?php

declare(strict_types=1);

namespace App\Tests\Ship\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\DisbandFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FleetMovementConfig;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-287, T-306: Tank und Reichweite. Ein Flug im System kostet je nach Schiff 2 bis 4 Ticks.
 */
final class ShipTankTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private SolarSystem $system;
    private Player $player;
    private Planet $home;
    private Planet $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));

        $this->system = new SolarSystem(SolarSystemId::generate(), 'Sol');
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->system);
        $this->home = $this->planet($this->player, 300, 300, 300);
        $this->target = $this->planet($this->player, 0, 0, 0);
        $this->em->persist($this->player);
        $this->em->flush();
    }

    public function test_departure_fuels_flight_and_way_back_and_counts_what_is_in_the_tank(): void
    {
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $fleet = $this->fleet($ship);
        self::assertSame(0, $ship->getTankTicks(), 'Fleet gebildet, noch nicht gestartet');

        $this->move($fleet, $this->target);

        // 2 Ticks hin, 2 zurück, obwohl der Tank 96 fasst
        self::assertSame([4, 4, 4], $this->tank($ship));
        self::assertSame([296, 296, 296], $this->stock($this->home));
        self::assertSame([], $ship->getCargo()->getResources(), 'Tank und Fracht sind getrennt');

        // 1500 s sind 2 Ticks, angebrochene zählen voll.
        $this->arrive($fleet);
        self::assertSame($this->target, $ship->getPlanet());
        self::assertSame([2, 2, 2], $this->tank($ship));
        self::assertSame([0, 0, 0], $this->stock($this->target));

        // Zurück ohne jeden Bestand am Ziel, zu Hause zählt, was noch im Tank ist.
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame([0, 0, 0], $this->tank($ship));
        $ship->setSupplies(3, 0, 10);
        $this->move($fleet, $this->target);
        self::assertSame([4, 4, 10], $this->tank($ship));
        self::assertSame([295, 292, 296], $this->stock($this->home));
    }

    /** T-306: auf Wunsch ganz voll, für weitere Ziele ohne eigenen Planeten dazwischen. */
    public function test_a_full_tank_can_be_ordered_and_is_never_a_reason_to_reject(): void
    {
        $this->setStock($this->home, 300, 10, 4);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);

        $this->bus->dispatch(new MoveFleetCommand($this->fleet($ship)->getId(), $this->otherPort(false)->getId(), fullTank: true));

        self::assertSame([96, 10, 4], $this->tank($ship));
        self::assertSame([204, 0, 0], $this->stock($this->home));
    }

    /** T-306: Hin und zurück 6 Ticks, dazwischen 48 Ticks bergen. */
    public function test_a_salvager_is_fuelled_for_48_ticks_of_work_and_the_way_back(): void
    {
        $port = $this->otherPort(false);
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $port);
        self::assertSame([54, 54, 54], $this->tank($ship));
        $this->arrive($fleet);
        $this->startSalvage($ship);

        for ($tick = 1; $tick <= 48; ++$tick) {
            self::assertTrue($ship->isSalvaging(), "Tick $tick");
            // Umladen, sonst endet die Arbeit am vollen Frachtraum.
            if ($tick > 1) {
                $ship->unloadResourceCargo(ResourceType::IRON_ORE, 750);
            }
            $this->salvageTick();
        }
        self::assertFalse($ship->isSalvaging());
        self::assertSame([3, 3, 3], $this->tank($ship));

        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());
    }

    public function test_salvaging_at_home_fuels_48_ticks(): void
    {
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $this->startSalvage($ship);

        self::assertSame([48, 48, 48], $this->tank($ship));
        self::assertSame([252, 252, 252], $this->stock($this->home));
    }

    public function test_short_flights_between_two_ticks_are_not_free(): void
    {
        $start = $this->clock->now();
        $fleet = new Fleet(FleetId::generate(), $this->player, FleetStatus::IN_TRANSIT, departedAt: $start, arrivedAt: $start->modify('+600 seconds'));

        self::assertSame(0, $fleet->getUsedSupplies($start));
        self::assertSame(1, $fleet->getUsedSupplies($start->modify('+600 seconds')));
        self::assertSame(1, $fleet->getUsedSupplies($start->modify('+1 day')), 'nach der Ankunft zählt nichts mehr');

        // T-333: Ein Flug von vor der Verkürzung hat keinen Satz und zahlt weiter 1 je Tick.
        $old = new Fleet(FleetId::generate(), $this->player, FleetStatus::IN_TRANSIT, departedAt: $start, arrivedAt: $start->modify('+54000 seconds'));
        self::assertSame(60, $old->getUsedSupplies($old->getArrivedAt()));
    }

    public function test_a_small_stock_fills_the_tank_partly(): void
    {
        $this->setStock($this->home, 300, 10, 2);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);

        $this->move($this->fleet($ship), $this->target);

        self::assertSame([4, 4, 2], $this->tank($ship));
        self::assertSame([296, 6, 0], $this->stock($this->home));
    }

    public function test_a_flight_not_covered_is_rejected_with_the_missing_amount_and_changes_nothing(): void
    {
        $this->setStock($this->home, 1, 300, 0);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $fleet = $this->fleet($ship);

        $message = $this->rejection(fn () => $this->move($fleet, $this->target), InsufficientShipSuppliesException::class);

        self::assertStringContainsString('missing 1 water, 2 oxygen', $message);
        self::assertStringNotContainsString('food', $message);
        $this->assertStillDocked($fleet, $ship);
        self::assertSame([0, 0, 0], $this->tank($ship));
        self::assertSame([1, 300, 0], $this->stock($this->home));
    }

    public function test_a_flight_beyond_the_range_is_rejected_and_changes_nothing(): void
    {
        // Kein Flug zwischen den Systemen braucht genau 97.
        $config = $this->createStub(FleetMovementConfig::class);
        $config->method('exactSupplies')->willReturn(96.01);
        $config->method('exactSeconds')->willReturn(11_520.0);
        self::getContainer()->set(FleetMovementConfig::class, $config);
        $small = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $large = $this->ship($this->home, ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($large, $small);

        $message = $this->rejection(fn () => $this->move($fleet, $this->target), FlightOutOfRangeException::class);

        self::assertStringContainsString('needs 97 of each supply', $message);
        self::assertStringContainsString('tank of transport_small holds only 96', $message);
        $this->assertStillDocked($fleet, $small);
        self::assertSame([0, 0, 0], $this->tank($large));
        self::assertSame([300, 300, 300], $this->stock($this->home));

        $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));
        $this->move($this->fleet($large), $this->target);
        self::assertSame([192, 192, 192], $this->tank($large));
    }

    public function test_every_ship_of_a_fleet_gets_the_flight_before_the_first_one_is_full(): void
    {
        // Der große Transporter bremst beide auf Tempo 0,6: 2 / 0,6 sind aufgerundet 4.
        $this->setStock($this->home, 10, 7, 300);
        $large = $this->ship($this->home, ShipType::TRANSPORT_LARGE);
        $small = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $fleet = $this->fleet($large, $small);

        $message = $this->rejection(fn () => $this->move($fleet, $this->target), InsufficientShipSuppliesException::class);
        self::assertStringContainsString('missing 1 food', $message);
        self::assertSame([10, 7, 300], $this->stock($this->home));

        $this->setStock($this->home, 10, 8, 300);
        $this->move($fleet, $this->target);

        self::assertSame([6, 4, 8], $this->tank($large));
        self::assertSame([4, 4, 8], $this->tank($small));
        self::assertSame([0, 0, 284], $this->stock($this->home));
    }

    /** @return iterable<string, array{bool}> */
    public static function portsWithoutRefuelling(): iterable
    {
        yield 'free planet' => [false];
        yield 'planet of another player' => [true];
    }

    /** Hin und zurück sind es je 2 / 0,8, also 3 + 3. */
    #[DataProvider('portsWithoutRefuelling')]
    public function test_a_flight_to_a_planet_that_is_not_own_needs_the_way_back(bool $foreign): void
    {
        $port = $this->otherPort($foreign);
        $this->setStock($this->home, 5, 300, 300);
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $fleet = $this->fleet($ship);

        $message = $this->rejection(fn () => $this->move($fleet, $port), InsufficientShipSuppliesException::class);
        self::assertStringContainsString('needed are 6 of each including 3 for the way back', $message);
        self::assertStringContainsString('missing 1 water', $message);
        self::assertStringContainsString('only at your own planets', $message);
        $this->assertStillDocked($fleet, $ship);
        self::assertSame([5, 300, 300], $this->stock($this->home));

        $this->setStock($this->home, 6, 6, 6);
        $this->move($fleet, $port);
        $this->arrive($fleet);
        self::assertSame([3, 3, 3], $this->tank($ship));

        // Bergen und Weiterflug würden den Heimweg kosten.
        $message = $this->rejection(fn () => $this->startSalvage($ship), InsufficientShipSuppliesException::class);
        self::assertStringContainsString('needed are 4 of each including 3 for the way back', $message);
        self::assertFalse($ship->isSalvaging());
        // T-307: Weiter geht es nur über einen eigenen Planeten, mit dem Tank für den Heimweg.
        $next = $this->planet(null, 0, 0, 0);
        $route = self::getContainer()->get(MoveFleetCommandService::class)->preview($fleet->getId(), $next->getId());
        self::assertCount(1, $route->stops());
        self::assertTrue($route->stops()[0]->isOwnedBy($this->player));
        self::assertSame([300, 300, 300], $this->stock($port), 'dort wird nie getankt');

        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());
    }

    #[DataProvider('portsWithoutRefuelling')]
    public function test_salvaging_away_from_own_planets_stops_before_the_way_home_is_gone(bool $foreign): void
    {
        $port = $this->otherPort($foreign);
        $this->setStock($this->home, 8, 8, 8);
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $port);
        $this->arrive($fleet);
        self::assertSame([5, 5, 5], $this->tank($ship));
        $this->startSalvage($ship);

        $this->salvageTick();
        self::assertTrue($ship->isSalvaging());
        $this->salvageTick();
        self::assertFalse($ship->isSalvaging());
        self::assertSame([3, 3, 3], $this->tank($ship));
        self::assertSame(1500, $ship->getCargo()->getResource(ResourceType::IRON_ORE));

        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame([0, 0, 0], $this->tank($ship));
    }

    /** In einer Flotte zählt das langsamste Schiff: der große Transporter braucht 4 zurück. */
    public function test_a_salvager_in_a_slower_fleet_keeps_the_way_home_of_the_fleet(): void
    {
        $port = $this->otherPort(false);
        $salvager = $this->ship($this->home, ShipType::SALVAGE);
        $fleet = $this->fleet($salvager, $this->ship($this->home, ShipType::TRANSPORT_LARGE));
        $this->move($fleet, $port);
        $this->arrive($fleet);
        $salvager->setSupplies(5, 5, 5);
        $this->startSalvage($salvager);

        $this->salvageTick();

        self::assertFalse($salvager->isSalvaging());
        $this->move($fleet, $this->home);
    }

    /** Mit einem großen Transporter braucht ein Schritt samt den Wegen zu und von den Rändern 74 Vorrat, der kleine fasst 96. */
    public function test_range_of_the_smallest_ship_must_cover_the_way_back_from_another_system(): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $otherSystem = new SolarSystem(SolarSystemId::generate(), 'Fern');
        $free = Planet::generatePlanet(PlanetId::generate());
        $otherSystem->addPlanet($free);
        $this->system->placeAt(0, 0);
        $otherSystem->placeAt(1, 0);
        $this->em->persist($otherSystem);
        $this->em->persist($free);
        $this->explore($this->player, $otherSystem);
        $small = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $large = $this->ship($this->home, ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($small, $large);

        $message = $this->rejection(fn () => $this->move($fleet, $free), FlightOutOfRangeException::class);
        self::assertStringContainsString('needs 148 of each supply including 74 for the way back', $message);
        $this->assertStillDocked($fleet, $small);

        // Eine eigene Kolonie dort ist ein Zwischenstopp.
        $this->player->claimPlanet($free);
        $this->move($fleet, $free);
        $this->arrive($fleet);
        self::assertSame([22, 22, 22], $this->tank($small));
    }

    /** Das Ziel geht während des Flugs verloren: niemand stirbt, der Resttank entscheidet über den Heimweg. */
    public function test_losing_the_target_in_flight_lets_the_ship_arrive_and_return_from_its_tank(): void
    {
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $fleet = $this->fleet($ship);
        $this->setStock($this->home, 5, 5, 5);
        $this->move($fleet, $this->target);
        $this->target->setPlayer(null);
        $this->em->flush();

        $this->arrive($fleet);
        self::assertSame($this->target, $ship->getPlanet());
        self::assertSame([2, 2, 2], $this->tank($ship));

        // Nur weil es zu Hause knapp war, reicht der Rest nicht: es liegt fest, lebt und verliert nichts.
        $this->rejection(fn () => $this->move($fleet, $this->home), InsufficientShipSuppliesException::class);
        $this->rejection(fn () => $this->startSalvage($ship), InsufficientShipSuppliesException::class);
        self::assertSame([2, 2, 2], $this->tank($ship));

        // Mit mehr im Tank kommt es zurück.
        $ship->setSupplies(93, 93, 93);
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame([90, 90, 90], $this->tank($ship));
    }

    public function test_a_route_to_a_lost_target_waits_until_the_way_back_is_covered(): void
    {
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(100);
        $this->setStock($this->home, 3, 3, 3);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $route = $this->route($ship, ResourceType::IRON_ORE, 10);
        $this->target->setPlayer(null);

        $this->routeTick();
        self::assertSame([TradeRouteStatus::ACTIVE, TradeRouteLeg::AT_SOURCE], [$route->getStatus(), $route->getCurrentLeg()]);
        self::assertSame([], $ship->getCargo()->getResources());

        $this->setStock($this->home, 4, 4, 4);
        $this->routeTick();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
    }

    public function test_forming_and_disbanding_a_fleet_moves_no_supplies(): void
    {
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $ship->setSupplies(7, 8, 9);

        $this->bus->dispatch(new DisbandFleetCommand($this->fleet($ship)->getId()));

        self::assertSame([7, 8, 9], $this->tank($ship));
        self::assertSame([300, 300, 300], $this->stock($this->home));
    }

    /** Spielstände von vorher: unterwegs mit leerem Tank. */
    public function test_a_ship_already_flying_with_an_empty_tank_arrives_alive(): void
    {
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $this->target);
        $ship->setSupplies(0, 0, 0);
        // Alte Zeilen haben hier 30, gelesen wird die Reichweite des Typs.
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE ships SET supply_capacity = 30');
        $this->em->refresh($ship);

        $this->arrive($fleet);
        self::assertSame($this->target, $ship->getPlanet());
        self::assertSame([0, 0, 0], $this->tank($ship));

        // Ist am Ziel etwas da, geht es weiter.
        $this->setStock($this->target, 100, 100, 100);
        $this->move($fleet, $this->home);
        self::assertSame([4, 4, 4], $this->tank($ship));
    }

    public function test_salvaging_fills_the_tank_and_consumes_it_per_tick_until_the_work_stops(): void
    {
        $this->setStock($this->home, 2, 2, 2);
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $this->startSalvage($ship);
        self::assertSame([2, 2, 2], $this->tank($ship));
        self::assertSame([0, 0, 0], $this->stock($this->home));

        $this->salvageTick();
        self::assertSame([1, 1, 1], $this->tank($ship));
        self::assertTrue($ship->isSalvaging());
        $this->salvageTick();
        self::assertSame([0, 0, 0], $this->tank($ship));
        self::assertFalse($ship->isSalvaging());
        self::assertSame(1500, $ship->getCargo()->getResource(ResourceType::IRON_ORE));

        $this->salvageTick();
        self::assertSame(1500, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame($this->home, $ship->getPlanet());

        $message = $this->rejection(fn () => $this->startSalvage($ship), InsufficientShipSuppliesException::class);
        self::assertStringContainsString('missing 1 water, 1 food, 1 oxygen', $message);
        self::assertFalse($ship->isSalvaging());
    }

    public function test_one_late_salvage_run_yields_only_what_the_tank_covers(): void
    {
        $this->setStock($this->home, 2, 2, 2);
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $this->startSalvage($ship);

        $this->clock->advanceSeconds(10 * 900);
        self::getContainer()->get(SalvageProcessor::class)->runTick();

        self::assertSame(1500, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertFalse($ship->isSalvaging());
    }

    /** Spielstände von vorher: Bergung läuft mit leerem Tank. */
    public function test_a_running_salvage_with_an_empty_tank_stops_and_the_ship_stays(): void
    {
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $this->startSalvage($ship);
        $ship->setSupplies(0, 0, 0);

        $this->salvageTick();

        self::assertFalse($ship->isSalvaging());
        self::assertSame(0, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame($this->home, $ship->getPlanet());
    }

    public function test_departure_ends_a_running_salvage(): void
    {
        $ship = $this->ship($this->home, ShipType::SALVAGE);
        $fleet = $this->fleet($ship);
        $this->startSalvage($ship);

        $this->move($fleet, $this->target);
        $this->salvageTick();

        self::assertFalse($ship->isSalvaging());
        self::assertSame(0, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame([54, 54, 54], $this->tank($ship));
    }

    public function test_a_route_waits_unloaded_until_the_flight_is_covered(): void
    {
        $this->setStock($this->home, 300, 300, 1);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $route = $this->route($ship, ResourceType::WATER, 280);

        $this->routeTick();
        self::assertSame([TradeRouteStatus::ACTIVE, TradeRouteLeg::AT_SOURCE], [$route->getStatus(), $route->getCurrentLeg()]);
        self::assertSame([], $ship->getCargo()->getResources());
        self::assertSame([300, 300, 1], $this->stock($this->home));

        // Der Tank geht vor der Fracht.
        $this->setStock($this->home, 300, 300, 100);
        $this->routeTick();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $route->getCurrentLeg());
        self::assertSame([4, 4, 4], $this->tank($ship));
        self::assertSame(280, $ship->getCargo()->getResource(ResourceType::WATER));
        self::assertSame([16, 296, 96], $this->stock($this->home));

        // Am Ziel ohne Bestand reicht der Tank für den Rückweg.
        $this->arrive($ship->getFleet());
        $this->routeTick();
        self::assertSame(TradeRouteLeg::GOING_TO_SOURCE, $route->getCurrentLeg());
    }

    public function test_a_route_cancelled_in_flight_lets_the_ship_arrive(): void
    {
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(100);
        $ship = $this->ship($this->home, ShipType::TRANSPORT_SMALL);
        $route = $this->route($ship, ResourceType::IRON_ORE, 10);
        $this->routeTick();
        $fleet = $ship->getFleet();

        $this->bus->dispatch(new CancelRouteCommand($route->getId()));
        $this->arrive($fleet);

        self::assertSame($this->target, $ship->getPlanet());
        self::assertSame([2, 2, 2], $this->tank($ship));
        $this->bus->dispatch(new DisbandFleetCommand($fleet->getId()));
        self::assertNull($ship->getFleet());
    }

    private function otherPort(bool $foreign): Planet
    {
        $stranger = null;
        if ($foreign) {
            $stranger = new Player(PlayerId::generate());
            $this->em->persist($stranger);
        }

        return $this->planet($stranger, 300, 300, 300);
    }

    private function planet(?Player $owner, int $water, int $food, int $oxygen): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $this->system->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->setStock($planet, $water, $food, $oxygen);

        return $planet;
    }

    private function setStock(Planet $planet, int $water, int $food, int $oxygen): void
    {
        $planet->ensureResource(ResourceType::WATER)->setAmount($water);
        $planet->ensureResource(ResourceType::FOOD)->setAmount($food);
        $planet->ensureResource(ResourceType::OXYGEN)->setAmount($oxygen);
    }

    private function ship(Planet $planet, ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 5000);
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function fleet(Ship ...$ships): Fleet
    {
        return $this->bus->dispatch(new CreateFleetCommand(
            $this->player->getId(),
            array_map(static fn (Ship $ship): ShipId => $ship->getId(), array_values($ships)),
        ));
    }

    private function move(Fleet $fleet, Planet $target): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
    }

    private function arrive(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::assertSame(1, self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets());
    }

    private function startSalvage(Ship $ship): void
    {
        $field = new AsteroidField(PoiId::generate(), $this->system, 'Feld', [ResourceType::IRON_ORE->value => 100_000]);
        $this->em->persist($field);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
    }

    private function salvageTick(): void
    {
        $this->clock->advanceSeconds(900);
        self::getContainer()->get(SalvageProcessor::class)->runTick();
    }

    private function route(Ship $ship, ResourceType $resource, int $quantity): TradeRoute
    {
        return $this->bus->dispatch(new CreateFixedRouteCommand(
            playerId: $this->player->getId(),
            shipId: $ship->getId(),
            sourcePlanetId: $this->home->getId(),
            targetPlanetId: $this->target->getId(),
            outbound: [new RouteGood($resource, $quantity, 0)],
        ));
    }

    private function routeTick(): void
    {
        self::getContainer()->get(TradeRouteProcessor::class)->runTick();
    }

    private function assertStillDocked(Fleet $fleet, Ship $ship): void
    {
        $this->em->flush();
        $this->em->refresh($fleet);
        $this->em->refresh($ship);
        self::assertSame(FleetStatus::DOCKED, $fleet->getStatus());
        self::assertNull($fleet->getArrivedAt());
        self::assertSame($this->home, $ship->getPlanet());
    }

    /** @param class-string<\Throwable> $class */
    private function rejection(\Closure $action, string $class): string
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e, $e->getMessage());

            return $e->getMessage();
        }

        self::fail($class . ' expected');
    }

    /** @return array{int, int, int} */
    private function tank(Ship $ship): array
    {
        return array_map($ship->getSupply(...), Ship::TANK_RESOURCES);
    }

    /** @return array{int, int, int} */
    private function stock(Planet $planet): array
    {
        return array_map($planet->getResourceAmount(...), Ship::TANK_RESOURCES);
    }
}
