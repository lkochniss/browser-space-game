<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Integration\ExploresSystems;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tests\Trade\RoundTripWorld;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\StrandedFleetService;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use App\Trade\ValueObject\TradeRouteWaitReason;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-366: Lücken im Notheimflug und die Texte der Ablehnungen. */
final class EmergencyFlightGapsTest extends IntegrationTestCase
{
    use ExploresSystems;
    use KeepsEmptyColonies;
    use RoundTripWorld;
    use WorldSnapshots;

    private const REFUEL_HINT = 'Schiffe tanken nur auf deinen eigenen Planeten';

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->buildWorld();
        $this->fresh($this->home)->markAsHome();
        $this->em->flush();
        $this->explore($this->player());
    }

    // --- AC1 ------------------------------------------------------------------

    /** Die Kolonie bei Schritt 3 liegt näher als die Heimat: wer zum nächsten eigenen Planeten fliegt, landet dort. */
    public function test_a_fleet_formed_at_an_empty_colony_flies_to_the_home_after_96_ticks_not_to_the_nearer_colony(): void
    {
        $colony = $this->planet(2);
        $this->planet(3);
        $ship = $this->ship($colony);
        $this->formFleet($ship);
        self::assertNull($this->fleetOf($ship)->getDepartedAt());

        $this->advance(self::DAY);
        self::assertTrue($this->fleetOf($ship)->isDocked(), 'noch kein voller Tag');
        $this->advance();

        $fleet = $this->fleetOf($ship);
        self::assertSame([true, true], [$fleet->isInTransit(), $fleet->isEmergencyFlight()]);
        self::assertTrue($fleet->getDestination()?->getId()->equals($this->home->getId()));
    }

    // --- AC2 ------------------------------------------------------------------

    public function test_after_an_emergency_flight_to_an_empty_colony_it_flies_home_once_and_then_stays(): void
    {
        $colony = $this->planet(2);
        $neighbour = $this->planet(3);
        $ship = $this->ship($this->home);
        $this->fly($ship, $colony);
        $this->emptyTank($ship);
        // Auch die Heimat ist leer: dort darf trotzdem nichts mehr starten.
        $this->stockUp($this->home, 0);

        $flights = [];
        for ($tick = 0; $tick < 450; ++$tick) {
            $this->advance();
            $fleet = $this->fleetOf($ship);
            if ($fleet->isInTransit()) {
                self::assertTrue($fleet->isEmergencyFlight());
                $flights[$fleet->getDepartedAt()->getTimestamp()] = (string) $fleet->getDestination()?->getId();
            }
        }

        self::assertSame([(string) $neighbour->getId(), (string) $this->home->getId()], array_values($flights));
        self::assertTrue($this->fresh($ship)->getPlanet()?->getId()->equals($this->home->getId()));
        self::assertNull($this->fleetOf($ship)->getStrandedSince());
    }

    // --- AC3 ------------------------------------------------------------------

    /** @return iterable<string, array{string, int, bool}> Woher der Vorrat kommt, Abweichung vom Bedarf, fliegt sie? */
    public static function parked(): iterable
    {
        yield 'Tank reicht genau' => ['tank', 0, false];
        yield 'Tank eins zu wenig' => ['tank', -1, true];
        yield 'Bestand reicht genau' => ['stock', 0, false];
        yield 'Bestand eins zu wenig' => ['stock', -1, true];
    }

    /** Vorrat nur bis zur Nachbarkolonie, nicht bis zur Heimat. */
    #[DataProvider('parked')]
    public function test_a_parked_fleet_flies_only_if_it_cannot_reach_the_nearest_own_planet(string $from, int $offset, bool $leaves): void
    {
        $colony = $this->planet(2);
        $neighbour = $this->planet(3);
        $ship = $this->ship($colony);
        $this->formFleet($ship);
        $leg = $this->supplies($colony, $neighbour, $ship);
        self::assertLessThan($this->supplies($colony, $this->home, $ship), $leg);
        if ($from === 'tank') {
            $this->fresh($ship)->setSupplies($leg + $offset, $leg + $offset, $leg + $offset);
            $this->em->flush();
        } else {
            $this->stockUp($colony, $leg + $offset);
        }

        $this->advance(self::DAY + 1);

        $fleet = $this->fleetOf($ship);
        self::assertSame($leaves, $fleet->isEmergencyFlight());
        self::assertSame($leaves, $fleet->isInTransit());
        self::assertSame(null, self::getContainer()->get(StrandedFleetService::class)->secondsUntilEmergencyFlight($fleet, $this->clock->now()));
    }

    // --- Route: Quelle und Heimat ---------------------------------------------

    /** @return iterable<string, array{bool}> */
    public static function sourceOwnership(): iterable
    {
        yield 'Quelle gehört mir' => [true];
        yield 'Quelle verloren' => [false];
    }

    /** Die Quelle ist weiter weg als die Heimat, die Nachbarkolonie näher als beide. */
    #[DataProvider('sourceOwnership')]
    public function test_a_fresh_route_fleet_flies_to_its_own_source_and_without_it_to_the_home(bool $owned): void
    {
        $colony = $this->planet(2);
        $neighbour = $this->planet(3);
        $source = $this->planet(4);
        $ship = $this->ship($colony);
        $this->routeFleetAt($colony, $source, $neighbour, $ship);
        if (!$owned) {
            $this->fresh($source)->setPlayer(null);
            $this->em->flush();
        }

        $this->advance(self::DAY + 1);

        $fleet = $this->fleetOf($ship);
        self::assertTrue($fleet->isEmergencyFlight());
        self::assertTrue($fleet->getDestination()?->getId()->equals(($owned ? $source : $this->home)->getId()));
    }

    public function test_a_fresh_route_fleet_at_the_empty_home_stays_although_its_source_is_elsewhere(): void
    {
        $source = $this->planet(2);
        $target = $this->planet(3);
        $ship = $this->ship($this->home);
        $this->routeFleetAt($this->home, $source, $target, $ship);
        $this->stockUp($this->home, 0);

        $this->advance(3 * self::DAY);

        self::assertTrue($this->fleetOf($ship)->isDocked());
        self::assertNull($this->fleetOf($ship)->getStrandedSince());
    }

    // --- AC5 ------------------------------------------------------------------

    /** @return iterable<string, array{string, bool}> Liegeplatz, Ziel eigen? */
    public static function refusedHandFlights(): iterable
    {
        yield 'fremder Planet zum eigenen' => ['foreign', true];
        yield 'Systemrand zum eigenen' => ['rim', true];
        yield 'Gegenprobe: fremder Planet zum fremden' => ['foreign', false];
    }

    #[DataProvider('refusedHandFlights')]
    public function test_a_hand_flight_without_supplies_names_the_refuel_rule_only_for_targets_that_are_not_own(string $port, bool $own): void
    {
        $stranger = $this->stranger();
        $target = $own ? $this->home : $this->planet(1, $stranger);
        $ship = $this->ship($this->home);
        if ($port === 'rim') {
            $this->fly($ship, $this->em->find(SolarSystem::class, $this->systems[2]->getId()));
            self::assertTrue($this->fleetOf($ship)->isAtRim());
        } else {
            $colony = $this->planet(2);
            $this->fly($ship, $colony);
            $this->stranger()->claimPlanet($this->fresh($colony));
            $this->em->flush();
        }
        $this->emptyTank($ship);
        $fleetId = $this->fleetOf($ship)->getId();

        $refusals = [
            'Vorschau' => fn () => self::getContainer()->get(MoveFleetCommandService::class)->preview($fleetId, $target->getId()),
            'Start' => fn () => $this->bus->dispatch(new MoveFleetCommand($fleetId, $target->getId())),
        ];
        foreach ($refusals as $path => $action) {
            $e = $this->refusalOf($action);
            self::assertInstanceOf(InsufficientShipSuppliesException::class, $e, $path);
            $text = self::getContainer()->get(RefusalText::class)->for($e);
            self::assertSame($own ? 0 : 1, substr_count($text, self::REFUEL_HINT), "$path: $text");
            self::assertSame($own, str_contains($text, 'Hier wird nicht getankt.'), "$path: $text");
        }
    }

    /** Ein kleiner Tank, die Heimat vier Schritte weit und kein eigener Planet dazwischen. */
    public function test_a_hand_flight_out_of_range_to_an_own_planet_is_marked_and_does_not_name_the_refuel_rule(): void
    {
        $colony = $this->planet(4);
        $ship = $this->ship($colony, ShipType::TRANSPORT_SMALL, 20);
        $this->formFleet($ship);
        $this->stranger()->claimPlanet($this->fresh($colony));
        $this->em->flush();

        $e = $this->refusalOf(fn () => $this->bus->dispatch(new MoveFleetCommand($this->fleetOf($ship)->getId(), $this->home->getId())));

        self::assertInstanceOf(FlightOutOfRangeException::class, $e);
        self::assertTrue($e->ownTarget);
        self::assertStringNotContainsString(self::REFUEL_HINT, self::getContainer()->get(RefusalText::class)->for($e));
    }

    /** Hin- und Rückflug zusammen fehlen an der Quelle: die Reserve ist größer als 0, das Ziel ist eigen. */
    public function test_a_route_short_of_supplies_names_the_reserve_without_the_refuel_rule(): void
    {
        $target = $this->planet(2);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        $ship = $this->ship($this->home);
        $route = $this->route($this->home, $target, $ship);
        $this->stockUp($this->home, 10);

        $wait = self::getContainer()->get(TradeRouteProcessor::class)->waiting($this->fresh($route));

        self::assertSame(TradeRouteWaitReason::SUPPLIES, $wait?->reason);
        self::assertInstanceOf(InsufficientShipSuppliesException::class, $wait->cause);
        self::assertGreaterThan(0, $wait->cause->reserve);
        $text = self::getContainer()->get(RefusalText::class)->forWaitingRoute($wait);
        self::assertStringContainsString(sprintf('davon %d für den Rückweg.', $wait->cause->reserve), $text);
        self::assertStringNotContainsString(self::REFUEL_HINT, $text);
    }

    // --- AC6 ------------------------------------------------------------------

    public function test_a_route_refused_only_for_the_hold_names_the_hold_and_not_the_tank(): void
    {
        // Drei Schritte: der Hinflug passt in den Tank (96), Hin und zurück nicht.
        $target = $this->planet(3);
        $this->set($this->home, ResourceType::IRON_BAR, 1000);
        $small = $this->ship($this->home, ShipType::TRANSPORT_SMALL, 20);
        $this->em->clear();
        $before = $this->dump();

        $e = $this->refusalOf(fn () => $this->route($this->home, $target, $small));

        self::assertInstanceOf(FlightOutOfRangeException::class, $e);
        $text = self::getContainer()->get(RefusalText::class)->for($e);
        self::assertStringContainsString('Der Laderaum (Kleiner Transporter) ist zu klein für den Vorrat für den Rückflug', $text);
        self::assertStringNotContainsString('Tank', $text);
        self::assertStringNotContainsString(self::REFUEL_HINT, $text);
        $this->em->clear();
        self::assertEquals($before, $this->dump(), 'Ablehnung ändert nichts');

        // Gegenprobe: derselbe Tank mit großem Laderaum, es lag nur am Laderaum.
        $big = $this->ship($this->home, ShipType::TRANSPORT_SMALL, 2000);
        self::assertNotNull($this->route($this->home, $target, $big)->getId());
    }

    // --- Helfer ---------------------------------------------------------------

    private function formFleet(Ship $ship): void
    {
        $this->bus->dispatch(new CreateFleetCommand($this->playerId, [$ship->getId()]));
    }

    /** Wie `BindsRoutes`, aber die Flotte liegt nicht an der Quelle. */
    private function routeFleetAt(Planet $at, Planet $source, Planet $target, Ship $ship): void
    {
        $player = $this->player();
        $fleet = new Fleet(id: FleetId::generate(), player: $player, status: FleetStatus::DOCKED, originPlanet: $this->fresh($at));
        $fleet->attachShip($this->fresh($ship));
        $route = TradeRoute::createFixed(TradeRouteId::generate(), $player, $this->fresh($source), $this->fresh($target), $this->fresh($ship), [new RouteGood(ResourceType::IRON_BAR, 500, 0)]);
        $this->em->persist($fleet);
        $this->em->persist($route);
        $this->em->flush();
    }

    private function stranger(): Player
    {
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $this->em->flush();

        return $stranger;
    }

    private function supplies(Planet $from, Planet $to, Ship $ship): int
    {
        return self::getContainer()->get(FlightPlanner::class)
            ->flight($this->fresh($from), $this->fresh($to), $this->player(), $this->fresh($ship)->getType()->getSpeed())->supplies();
    }

    private function refusalOf(callable $action): \DomainException
    {
        try {
            $action();
        } catch (\DomainException $e) {
            return $e;
        }
        self::fail('muss abgelehnt werden');
    }
}
