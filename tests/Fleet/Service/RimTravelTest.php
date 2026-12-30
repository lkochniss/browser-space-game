<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\AbortFlightCommand;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\NoFlightToAbortException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FlightSegmentKind;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\ValueObject\RouteGood;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-333: Umlaufbahnen, Sprungketten, Begleiter und Handel am Rand, und dass eine Flotte von überall nach Hause kommt.
 */
final class RimTravelTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private FlightPlanner $planner;
    private Player $player;
    private Planet $home;
    /** @var array<int, SolarSystem> */
    private array $systems = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->planner = self::getContainer()->get(FlightPlanner::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, 4, $this->player);
        $this->stock($this->home, 1000);
        $this->research('ftl_hyperdrive');
    }

    /** @return iterable<string, array{int, int}> Umlaufbahn, Vorrat zum Rand */
    public static function orbits(): iterable
    {
        foreach ([1 => 16, 2 => 14, 3 => 12, 4 => 10, 5 => 8, 6 => 6, 7 => 4] as $orbit => $supplies) {
            yield 'orbit ' . $orbit => [$orbit, $supplies];
        }
    }

    #[DataProvider('orbits')]
    public function test_the_way_from_the_rim_depends_on_the_orbit_and_only_the_system_drive_shortens_it(int $orbit, int $supplies): void
    {
        $target = $this->planet(1, $orbit);
        $segments = fn (): array => $this->planner->flight($this->home, $target, $this->player, 1.0)->segments;
        $seconds = $supplies * 120;

        self::assertSame(
            [FlightSegmentKind::TO_RIM, FlightSegmentKind::JUMP, FlightSegmentKind::TO_PLANET],
            array_column($segments(), 'kind'),
        );
        self::assertSame([1200, 2880, $seconds], array_column($segments(), 'seconds'));
        self::assertSame($supplies, $segments()[2]->supplies());
        // Zurück gleich lang.
        self::assertSame($seconds, $this->planner->flight($target, $this->home, $this->player, 1.0)->segments[0]->seconds);

        $this->research('ftl_warp');
        self::assertSame([1200, 2215, $seconds], array_column($segments(), 'seconds'), 'Sternenantrieb');
        $this->research('propulsion_ion');
        self::assertSame([1000, 2215, (int) round($seconds / 1.2)], array_column($segments(), 'seconds'), 'Systemantrieb');
    }

    public function test_flights_inside_a_system_do_not_depend_on_the_orbits(): void
    {
        foreach ([1, 7] as $orbit) {
            $flight = $this->planner->flight($this->home, $this->planet(0, $orbit), $this->player, 1.0);
            self::assertSame([240, 2], [$flight->seconds, $flight->supplies()]);
            self::assertSame([FlightSegmentKind::IN_SYSTEM], array_column($flight->segments, 'kind'));
        }
    }

    /** @return iterable<string, array{ShipType}> */
    public static function shipTypes(): iterable
    {
        foreach (ShipType::cases() as $type) {
            yield $type->value => [$type];
        }
    }

    /** AC6: Der schlechteste Fall, innerste Bahn an beiden Enden und nur Wasserstoffantrieb, mit genau einer Tankfüllung im Lager. */
    #[DataProvider('shipTypes')]
    public function test_a_full_tank_reaches_the_edge_of_the_range_between_innermost_orbits(ShipType $type): void
    {
        $this->home->setOrbit(1);
        foreach ([['ftl_hyperdrive', 2, 1.0], ['ftl_warp', 4, 1.5], ['ftl_jumpdrive', 10, 3.0]] as [$slug, $range, $tankFactor]) {
            if ($slug !== 'ftl_hyperdrive') {
                $this->research($slug);
            }
            $this->stock($this->home, (int) ($type->getRangeTicks() * $tankFactor));
            $target = $this->planet($range, 1, $this->player);
            $ship = $this->ship($type);
            $fleet = $this->fleet($ship);

            self::assertSame([], self::getContainer()->get(MoveFleetCommandService::class)->preview($fleet->getId(), $target->getId())->stops(), $slug);
            $this->move($fleet, $target);
            $this->arrive($fleet);
            self::assertSame($target, $ship->getPlanet(), $slug);
        }
    }

    /**
     * 4 Schritte in 2 Sprüngen über ein System ohne eigenen Planeten: bei Tempo 0,6 sind es 160 + 2 × 17 = 194 Vorrat. Dem Kolonieschiff
     * (Tank 120) fehlen 74, dem Transporter (192) 2.
     */
    public function test_a_colony_ship_jumps_over_a_foreign_rim_with_just_enough_escort_cargo(): void
    {
        $this->planet(2, 4);
        $target = $this->planet(4, 4);
        foreach (['water' => 3000, 'food' => 3000, 'iron_ore' => 1000, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        (new StockLedger())->growPopulation($this->home, 100);
        $colony = $this->ship(ShipType::COLONY_SHIP);
        $escort = $this->ship(ShipType::TRANSPORT_LARGE, 75);
        $command = new ColonizePlanetCommand($colony->getId(), $target->getId(), [$escort->getId()]);
        try {
            $this->bus->dispatch($command);
            self::fail('eine Einheit zu wenig');
        } catch (DomainException) {
        }
        self::assertSame([$this->home, 3000], [$colony->getPlanet(), $this->home->getResourceAmount(ResourceType::WATER)]);

        $this->load($escort, 1);
        $fleet = $this->bus->dispatch($command);
        self::assertFalse($fleet->isFlyingToStopover());
        self::assertSame(19_200 + 2 * 2000, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();

        self::assertSame($this->player, $target->getPlayer());
        self::assertSame($target, $escort->getPlanet());
        self::assertSame([0, 0], [$escort->getTankTicks(), $escort->getCargo()->getResource(ResourceType::OXYGEN)]);
    }

    /** Tempo 0,6: zum Rand 17 + 40 = 57, zurück ebenso. Dem kleinen Schiff (Tank 96) fehlen für beides 18. */
    public function test_an_escorted_fleet_waits_at_a_rim_and_gets_home_from_the_cargo(): void
    {
        $this->planet(1, 4);
        $small = $this->ship(ShipType::GENERIC);
        $transport = $this->ship(ShipType::TRANSPORT_LARGE, 17);
        $fleet = $this->fleet($small, $transport);
        try {
            $this->move($fleet, $this->systems[1]);
            self::fail('eine Einheit zu wenig');
        } catch (DomainException) {
        }
        self::assertTrue($fleet->isDocked());
        self::assertSame($this->home, $small->getPlanet());

        $this->load($transport, 1);
        $this->move($fleet, $this->systems[1]);
        $this->arrive($fleet);
        self::assertTrue($fleet->isAtRim());
        self::assertSame([96 - 57, 18], [$small->getTankTicks(), $transport->getCargo()->getResource(ResourceType::WATER)]);

        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame([$this->home, $this->home], [$small->getPlanet(), $transport->getPlanet()]);
        self::assertSame([0, 0], [$small->getTankTicks(), $transport->getCargo()->getResource(ResourceType::WATER)]);
    }

    /** Zum Rand bei 3 und zurück bis 2: direkt 137 + 57 = 194 Vorrat, der Tank fasst 192. Also über die Kolonie bei 2. */
    public function test_a_route_over_a_stopover_can_end_at_a_rim_and_wait_or_be_aborted_there(): void
    {
        $stop = $this->planet(2, 4, $this->player);
        $this->planet(3, 4);
        $rim = $this->systems[3];
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);

        $this->move($fleet, $rim);
        self::assertSame([$stop, $rim], [$fleet->getTarget(), $fleet->getDestination()]);
        $this->reset($fleet);
        // 192 - 114 = 78 im Tank, nötig sind 57 + 57, der Stopp ist leer.
        self::assertTrue($fleet->isWaitingAtStopover());
        $cause = self::getContainer()->get(FleetRouteService::class)->waitingCause($fleet);
        self::assertInstanceOf(InsufficientShipSuppliesException::class, $cause);
        self::assertSame(['water' => 36, 'food' => 36, 'oxygen' => 36], $cause->missing);

        $this->stock($stop, 36);
        self::getContainer()->get(FleetArrivalService::class)->retryWaitingFleets($this->player, $this->clock->now());
        $this->arrive($fleet);
        self::assertSame($rim, $fleet->getOrigin());
        self::assertNull($fleet->getRouteDestination());
        self::assertSame(57, $ship->getTankTicks());
        $this->move($fleet, $stop);
        $this->arrive($fleet);
        self::assertSame($stop, $ship->getPlanet());
    }

    public function test_a_trade_route_cancelled_on_the_way_to_a_rim_still_brings_the_ship_back(): void
    {
        $target = $this->planet(1, 4, $this->player);
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $route = $this->bus->dispatch(new CreateFixedRouteCommand(
            $this->player->getId(), $ship->getId(), $this->home->getId(), $target->getId(), [new RouteGood(ResourceType::IRON_ORE, 10, 0)],
        ));
        $fleet = $ship->getFleet();
        $this->move($fleet, $this->systems[1]);
        $this->bus->dispatch(new CancelRouteCommand($route->getId()));
        self::assertSame($fleet, $ship->getFleet());

        $this->arrive($fleet);
        self::assertTrue($fleet->isAtRim());
        $this->abort($fleet);
        $this->arrive($fleet);
        self::assertSame($target, $ship->getPlanet());
    }

    /** Die Umkehr klappt mit leerem Tank, führt aber nur zu eigenen Planeten: kein Freiflug in fremde Systeme, keine für andere Spieler. */
    public function test_the_free_way_from_a_rim_leads_only_to_an_own_planet_and_only_for_the_owner(): void
    {
        $free = $this->planet(1, 7);
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $this->systems[1]);
        $this->arrive($fleet);
        $ship->setSupplies(0, 0, 0);
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $this->em->flush();

        try {
            $this->bus->dispatch(new AbortFlightCommand($stranger->getId(), $fleet->getId()));
            self::fail('fremde Flotte');
        } catch (NoFlightToAbortException) {
        }
        try {
            $this->move($fleet, $free);
            self::fail('leerer Tank');
        } catch (InsufficientShipSuppliesException) {
        }
        self::assertTrue($fleet->isAtRim());

        $this->abort($fleet);
        self::assertSame($this->home, $fleet->getTarget());
    }

    /** @return iterable<string, array{int}> */
    public static function seeds(): iterable
    {
        foreach (range(1, 12) as $seed) {
            yield 'seed ' . $seed => [$seed];
        }
    }

    /**
     * Zufällige Flüge, Umkehren, Forschungen und Bestände mit festem Startwert. Nach jeder Ankunft, die nicht auf einem eigenen Planeten
     * endet, muss es einen Weg nach Hause geben: am Rand die Umkehr, auf einem freien Planeten ein regulärer Start.
     */
    #[DataProvider('seeds')]
    public function test_no_sequence_of_flights_leaves_a_fleet_without_a_way_home(int $seed): void
    {
        mt_srand($seed);
        $planets = [$this->home, $this->planet(0, mt_rand(1, 7))];
        foreach ([1, 2, 3, 5, 6, 8] as $x) {
            $planets[] = $this->planet($x, mt_rand(1, 7), mt_rand(0, 3) === 0 ? $this->player : null);
        }
        $research = ['propulsion_ion', 'ftl_efficiency', 'ftl_warp', 'propulsion_efficiency', 'ftl_jumpdrive'];
        $places = [...$planets, ...array_values($this->systems)];
        $types = ShipType::cases();
        $fleet = $this->fleet(
            $this->ship($types[mt_rand(0, count($types) - 1)]),
            $this->ship($types[mt_rand(0, count($types) - 1)]),
            $this->ship(ShipType::TRANSPORT_LARGE, mt_rand(0, 1) * mt_rand(1, 200)),
        );
        $away = $rims = 0;

        for ($step = 0; $step < 60; $step++) {
            if (mt_rand(0, 14) === 0 && $research !== []) {
                $this->research(array_shift($research), 3);
            }
            foreach ($this->planner->ownPlanets($this->player) as $own) {
                $this->stock($own, mt_rand(0, 2) === 0 ? mt_rand(0, 60) : 2000);
            }
            if ($fleet->isInTransit()) {
                if (mt_rand(0, 3) === 0) {
                    $this->clock->advanceSeconds(mt_rand(1, max(1, $fleet->getArrivedAt()->getTimestamp() - $this->clock->now()->getTimestamp() - 1)));
                    $this->tryTo(fn () => $this->abort($fleet));
                }
                $this->reset($fleet);
            } else {
                $this->tryTo(fn () => $this->move($fleet, $places[mt_rand(0, count($places) - 1)]));
            }
            if (!$fleet->isDocked()) {
                continue;
            }

            $where = sprintf('Schritt %d', $step);
            if ($fleet->isAtRim()) {
                ++$rims;
                self::assertTrue(self::getContainer()->get(FleetRouteService::class)->canLeaveRim($fleet, $this->clock->now()), $where);
                self::assertNotNull($this->planner->nearestOwnPlanet($fleet->getOrigin(), $this->player, $fleet->getMinSpeed()), $where);
            } elseif (!$fleet->getOriginPlanet()->isOwnedBy($this->player)) {
                ++$away;
                self::assertNotSame([], $this->waysHome($fleet), $where);
            }
        }
        self::assertGreaterThan(0, $rims + $away, 'der Lauf muss etwas prüfen');

        // Und sie kommt wirklich an.
        for ($i = 0; $i < 10 && !($fleet->isDocked() && $fleet->getOriginPlanet()?->isOwnedBy($this->player) === true); $i++) {
            if ($fleet->isInTransit()) {
                $this->reset($fleet);
            } elseif ($fleet->isAtRim()) {
                $this->abort($fleet);
            } else {
                $this->move($fleet, $this->waysHome($fleet)[0]);
            }
        }
        self::assertTrue($fleet->getOriginPlanet()?->isOwnedBy($this->player));
    }

    /** @return list<Planet> eigene Planeten, zu denen der Start jetzt angenommen würde */
    private function waysHome(Fleet $fleet): array
    {
        $preview = self::getContainer()->get(MoveFleetCommandService::class);

        return array_values(array_filter($this->planner->ownPlanets($this->player), static function (Planet $own) use ($fleet, $preview): bool {
            try {
                $preview->preview($fleet->getId(), $own->getId());
            } catch (DomainException) {
                return false;
            }

            return true;
        }));
    }

    private function tryTo(\Closure $action): void
    {
        try {
            $action();
        } catch (DomainException) {
        }
    }

    private function move(Fleet $fleet, Planet|SolarSystem $target): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
    }

    private function abort(Fleet $fleet): void
    {
        $this->bus->dispatch(new AbortFlightCommand($this->player->getId(), $fleet->getId()));
    }

    private function reset(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
    }

    private function arrive(Fleet $fleet): void
    {
        $this->reset($fleet);
        self::assertTrue($fleet->isDocked());
    }

    private function fleet(Ship ...$ships): Fleet
    {
        return $this->bus->dispatch(new CreateFleetCommand(
            $this->player->getId(),
            array_values(array_map(static fn (Ship $ship): ShipId => $ship->getId(), $ships)),
        ));
    }

    private function ship(ShipType $type, int $cargo = 0): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 5000);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->load($ship, $cargo);

        return $ship;
    }

    private function load(Ship $ship, int $amount): void
    {
        foreach ($amount > 0 ? Ship::TANK_RESOURCES : [] as $type) {
            $ship->loadResourceCargo($type, $amount);
        }
        $this->em->flush();
    }

    private function planet(int $x, int $orbit, ?Player $owner = null): Planet
    {
        if (!isset($this->systems[$x])) {
            $this->systems[$x] = SolarSystem::generate(SolarSystemId::generate());
            $this->systems[$x]->placeAt($x, 0);
            $this->em->persist($this->systems[$x]);
        }
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit($orbit);
        $this->systems[$x]->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();
        if ($owner !== $this->player) {
            $this->explore($this->player, $planet->getSolarSystem());
        }

        return $planet;
    }

    private function research(string $slug, int $level = 1): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, $slug, $level));
        $this->em->flush();
    }

    private function stock(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $planet->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }
}
