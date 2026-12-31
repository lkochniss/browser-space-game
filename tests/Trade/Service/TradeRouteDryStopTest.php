<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\GameState\Service\RefusalText;
use App\Planet\Model\Planet;
use App\POI\Model\Wormhole;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Trade\RoundTripWorld;
use App\Trade\Command\CreateSingleTripCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\TradeRouteStatus;
use App\Trade\ValueObject\TradeRouteWait;
use App\Trade\ValueObject\TradeRouteWaitReason;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-379: Handelsrouten halten nur dort, wo das Schiff versorgt werden kann.
 * Welt: Heimat bei Schritt 0, Zwischenstopps bei Schritt 1, Ziel bei Schritt 4. Ohne Stopp geht die Route nicht.
 */
final class TradeRouteDryStopTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use RoundTripWorld;

    /** @var array<string, Planet> Name => Planet, für lesbare Verläufe */
    private array $named = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->named = [];
        $this->buildWorld();
        $this->set($this->home, ResourceType::IRON_BAR, 50_000);
        $this->named['home'] = $this->home;
    }

    /**
     * Ohne Blick auf den Vorrat käme der Stopp mit dem meisten Bestand zuerst: das ist hier der trockene. Der versorgte hat keinen
     * Sauerstoff im Lager, stellt ihn aber her.
     */
    public function test_only_the_supplied_stop_is_used(): void
    {
        $dry = $this->stop('dry', 1);
        $this->stockUp($dry, 5000);
        $this->set($dry, ResourceType::OXYGEN, 40);
        $supplied = $this->stop('supplied', 1);
        $this->stockUp($supplied, 5000);
        $this->set($supplied, ResourceType::OXYGEN, 0);
        $this->produceOxygen($supplied);
        $far = $this->far();
        $ship = $this->transporter();
        $this->route($this->home, $far, $ship);

        $seen = $this->watch($ship, self::DAY);

        self::assertContains('home>supplied', $seen);
        self::assertContains('supplied>far', $seen);
        self::assertSame([], array_values(array_filter($seen, static fn (string $leg): bool => str_contains($leg, 'dry'))));
        self::assertGreaterThan(0, $this->amount($far, ResourceType::IRON_BAR));
    }

    public function test_refusal_names_the_planet_and_the_missing_supply(): void
    {
        $near = $this->stop('near', 1);
        $this->set($near, ResourceType::WATER, 500);
        $this->set($near, ResourceType::FOOD, 500);
        $ship = $this->transporter();

        try {
            $this->route($this->home, $this->far(), $ship);
            self::fail('Die Route über den trockenen Stopp muss abgelehnt werden');
        } catch (StopoverSuppliesMissingException $e) {
            self::assertTrue($near->getId()->equals($e->planet->getId()));
            self::assertSame(['oxygen'], array_keys($e->missing));
            $text = self::getContainer()->get(RefusalText::class)->for($e);
            self::assertStringContainsString('System 1', $text);
            self::assertStringContainsString($e->missing['oxygen'] . ' Sauerstoff', $text);
        }
        $this->em->clear();
        self::assertSame([], self::getContainer()->get(TradeRouteRepository::class)->findAll());
        self::assertNull($this->fresh($ship)->getFleet());
        self::assertSame(50_000, $this->amount($this->home, ResourceType::IRON_BAR));
    }

    public function test_a_running_route_waits_without_loading_and_restarts_by_itself(): void
    {
        $near = $this->stop('near', 1);
        $this->stockUp($near, 5000);
        $ship = $this->transporter();
        $route = $this->route($this->home, $this->far(), $ship);
        $this->set($near, ResourceType::OXYGEN, 0);

        $seen = $this->watch($ship, self::DAY);

        self::assertSame(['home>-'], $seen);
        $this->assertWaitsForStop($route, $near);
        self::assertSame(TradeRouteStatus::ACTIVE, $this->fresh($route)->getStatus());
        self::assertSame(50_000, $this->amount($this->home, ResourceType::IRON_BAR));

        $this->set($near, ResourceType::OXYGEN, 5000);
        self::assertContains('home>near', $this->watch($ship, 3));
    }

    /** @return iterable<string, array{int, bool}> Einwohner am Stopp, Route erlaubt */
    public static function producers(): iterable
    {
        yield 'no inhabitants' => [0, true];
        yield 'produces more than consumed (10 > 5)' => [50, true];
        yield 'consumes all it produces (10 = 10)' => [100, false];
        yield 'consumes more than it produces (10 < 15)' => [150, false];
    }

    /** Ohne Bestand zählt die eigene Herstellung nur, wenn sie den Verbrauch übersteigt. */
    #[DataProvider('producers')]
    public function test_a_producer_without_stock_counts_only_above_consumption(int $people, bool $allowed): void
    {
        $near = $this->stop('near', 1);
        $this->set($near, ResourceType::FOOD, 5000);
        $this->set($near, ResourceType::OXYGEN, 5000);
        $planet = $this->fresh($near);
        // Der Hub liefert den Strom für die Wasseraufbereitung.
        $planet->addBuilding(Building::createNewBuilding(BuildingType::WATER_RECLAIMER));
        $planet->addBuilding(Building::createNewBuilding(BuildingType::HUB));
        $planet->getPopulation()->setCap(200);
        $planet->getPopulation()->grow($people);
        $this->em->flush();
        self::assertSame($people, $this->fresh($near)->getPopulation()->getTotal());

        if (!$allowed) {
            $this->expectException(StopoverSuppliesMissingException::class);
        }
        $ship = $this->transporter();
        $this->route($this->home, $this->far(), $ship);

        self::assertContains('home>near', $this->watch($ship, 3));
    }

    public function test_a_stop_running_dry_during_the_trip_makes_the_ship_wait_there_until_refilled(): void
    {
        $near = $this->stop('near', 1);
        $this->stockUp($near, 5000);
        $ship = $this->transporter();
        $route = $this->route($this->home, $this->far(), $ship);
        self::assertContains('home>near', $this->watch($ship, 1));
        $this->set($near, ResourceType::OXYGEN, 0);

        $seen = $this->watch($ship, 30);

        self::assertNotContains('near>far', $seen);
        $fleet = $this->fleetOf($ship);
        self::assertTrue($fleet->isWaitingAtStopover());
        self::assertTrue($near->getId()->equals($fleet->getOriginPlanet()?->getId()));
        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::SUPPLIES, $wait?->reason);

        $this->set($near, ResourceType::OXYGEN, 5000);
        self::assertContains('near>far', $this->watch($ship, 3));
    }

    public function test_dry_only_on_the_way_back_keeps_the_route_at_the_target(): void
    {
        $near = $this->stop('near', 1);
        $this->stockUp($near, 5000);
        $far = $this->far();
        $ship = $this->transporter();
        $route = $this->route($this->home, $far, $ship);
        $this->advanceUntilLeg($ship, 'near>far');
        // Der Hinflug hat den Stopp schon passiert.
        $this->set($near, ResourceType::OXYGEN, 0);

        $seen = $this->watch($ship, 40);

        self::assertNotContains('far>near', $seen);
        self::assertTrue($this->fleetOf($ship)->isDocked());
        self::assertFalse($this->fleetOf($ship)->isWaitingAtStopover());
        self::assertTrue($far->getId()->equals($this->fleetOf($ship)->getOriginPlanet()?->getId()));
        self::assertGreaterThan(0, $this->amount($far, ResourceType::IRON_BAR));
        $this->assertWaitsForStop($route, $near);

        $this->set($near, ResourceType::OXYGEN, 5000);
        self::assertContains('far>near', $this->watch($ship, 3));
    }

    /** @return iterable<string, array{bool}> */
    public static function stopAmounts(): iterable
    {
        yield 'stocked stop' => [true];
        yield 'dry stop' => [false];
    }

    #[DataProvider('stopAmounts')]
    public function test_a_single_trip_follows_the_same_rule(bool $stocked): void
    {
        $near = $this->stop('near', 2);
        $this->stockUp($near, 5000);
        if (!$stocked) {
            $this->set($near, ResourceType::OXYGEN, 0);
        }
        $far = $this->far();
        $ship = $this->smallTransporter();
        if (!$stocked) {
            $this->expectException(StopoverSuppliesMissingException::class);
        }
        $this->bus->dispatch(new CreateSingleTripCommand($this->playerId, $ship->getId(), $this->home->getId(), $far->getId(), ResourceType::IRON_BAR, 5));

        $seen = $this->watch($ship, self::DAY);

        self::assertContains('near>far', $seen);
        self::assertSame(5, $this->amount($far, ResourceType::IRON_BAR));
    }

    /**
     * Ziel bei Schritt 6: mit kleinem Laderaum geht es nur über den Stopp, mit größerem auch ohne ihn. Der Laderaum wächst wie bei
     * Sternentor-Stufe 2.
     */
    public function test_a_waiting_route_starts_when_the_hold_grows(): void
    {
        [$near, $far] = $this->longWay();
        $ship = $this->ship($this->home, ShipType::TRANSPORT_MEDIUM, 500);
        $route = $this->route($this->home, $far, $ship);
        $this->set($near, ResourceType::OXYGEN, 0);
        self::assertSame(['home>-'], $this->watch($ship, 3));
        $this->assertWaitsForStop($route, $near);

        $this->fresh($ship)->enlargeHold(625);
        $this->em->flush();

        self::assertContains('home>far', $this->watch($ship, 3));
    }

    /** Neue Systeme kommen mit Wurmlöchern, die den Weg verkürzen. */
    public function test_a_waiting_route_starts_when_a_new_system_shortens_the_way(): void
    {
        [$near, $far] = $this->longWay();
        $ship = $this->ship($this->home, ShipType::TRANSPORT_MEDIUM, 500);
        $route = $this->route($this->home, $far, $ship);
        $this->set($near, ResourceType::OXYGEN, 0);
        self::assertSame(['home>-'], $this->watch($ship, 3));
        $this->assertWaitsForStop($route, $near);

        $this->system(7);
        // Der erste Sprung geht zwei Schritte weit, zu System 2.
        $ends = [];
        foreach ([0, 2] as $step) {
            $system = $this->em->find(SolarSystem::class, $this->systems[$step]->getId());
            $ends[] = $end = new Wormhole(PoiId::generate(), $system, 'Wurmloch', null);
            $system->addPoi($end);
        }
        $ends[0]->pairWith($ends[1]);
        $this->em->flush();

        self::assertContains('home>far', $this->watch($ship, 3));
    }

    /** @return array{Planet, Planet} versorgter Stopp bei Schritt 3, Ziel bei Schritt 6 */
    private function longWay(): array
    {
        $this->system(5);
        $this->system(6);
        $near = $this->stop('near', 3);
        $this->stockUp($near, 5000);

        return [$near, $this->stop('far', 6)];
    }

    private function system(int $step): void
    {
        $system = new SolarSystem(SolarSystemId::generate(), 'System ' . $step);
        $system->placeAt(10 + $step, 10);
        $this->em->persist($system);
        $this->em->flush();
        $this->systems[$step] = $system;
    }

    public function test_a_scarce_source_keeps_the_route_at_home_instead_of_stranding_at_the_stop(): void
    {
        $near = $this->stop('near', 1);
        $this->stockUp($near, 5000);
        // Der Stopp hat zu wenig für den ganzen Weg, die Quelle zu wenig für den Rest.
        $this->set($near, ResourceType::OXYGEN, 60);
        $ship = $this->transporter();
        $route = $this->route($this->home, $this->far(), $ship);
        $this->set($this->home, ResourceType::OXYGEN, 120);

        $seen = $this->watch($ship, 30);

        self::assertSame(['home>-'], $seen);
        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::SUPPLIES, $wait?->reason);
        self::assertInstanceOf(InsufficientShipSuppliesException::class, $wait->cause);
        self::assertArrayHasKey('oxygen', $wait->cause->missing);
        self::assertSame(50_000, $this->amount($this->home, ResourceType::IRON_BAR));

        $this->set($this->home, ResourceType::OXYGEN, 5000);
        self::assertContains('home>near', $this->watch($ship, 3));
    }

    /** @return iterable<string, array{string}> */
    public static function dryNextStop(): iterable
    {
        yield 'first candidate dries' => ['mid1'];
        yield 'second candidate dries' => ['mid2'];
    }

    /**
     * Kleiner Transporter, Ziel bei Schritt 7: hin über Schritt 2 und Schritt 4. Bei Schritt 4 liegen zwei Stopps: der eine hat
     * Bestand und wird dann leer, der andere stellt Sauerstoff her. Ohne Blick auf den Bedarf käme der mit dem meisten Bestand
     * zuerst, also der leere (40 gegen 0).
     */
    #[DataProvider('dryNextStop')]
    public function test_from_a_stop_the_ship_takes_another_way_when_the_next_stop_is_dry(string $dry): void
    {
        foreach ([5, 6, 7] as $step) {
            $system = new SolarSystem(SolarSystemId::generate(), 'System ' . $step);
            $system->placeAt(10 + $step, 10);
            $this->em->persist($system);
            $this->systems[$step] = $system;
        }
        $this->em->flush();
        foreach (['first' => 2, 'mid1' => 4, 'mid2' => 4, 'back' => 6] as $name => $step) {
            $this->stockUp($this->stop($name, $step), 5000);
        }
        $other = $dry === 'mid1' ? 'mid2' : 'mid1';
        $this->produceOxygen($this->named[$other]);
        $far = $this->stop('far', 7);
        $ship = $this->smallTransporter();
        $this->route($this->home, $far, $ship);
        $this->advanceUntilLeg($ship, 'home>first');
        $this->set($this->named[$dry], ResourceType::OXYGEN, 40);

        $seen = [];
        for ($tick = 0; $tick < self::DAY && !in_array($other . '>far', $seen, true); ++$tick) {
            if (!in_array('first>' . $other, $seen, true)) {
                $this->set($this->named[$other], ResourceType::OXYGEN, 0);
            }
            $this->advance();
            $seen[] = $this->leg($ship);
        }

        // Am ersten Stopp wartet es nicht. Am herstellenden darf es, bis genug da ist.
        self::assertNotContains('first>-', $seen);
        self::assertContains('first>' . $other, $seen);
        self::assertContains($other . '>far', $seen);
        self::assertNotContains('first>' . $dry, $seen);
    }

    public function test_one_long_jump_equals_many_ticks(): void
    {
        $single = $this->drainingRun(static fn (self $test) => $test->advanceSingleTicks(150));
        $this->tearDown();
        $this->setUp();
        $jump = $this->drainingRun(static fn (self $test) => $test->advance(150));

        // Vorbedingung: der Stopp ist im Lauf leer geworden, die Route wartet.
        self::assertSame('SUPPLIES', $single['wait']);
        self::assertGreaterThan(0, $single['far']);
        self::assertSame($single, $jump);
    }

    private function advanceSingleTicks(int $ticks): void
    {
        for ($tick = 0; $tick < $ticks; ++$tick) {
            $this->advance();
        }
    }

    /**
     * Ein Stopp mit Sauerstoff für nur wenige Fahrten, dazu ein trockener.
     *
     * @param \Closure(self): void $run
     *
     * @return array<string, int|string|null>
     */
    private function drainingRun(\Closure $run): array
    {
        $dry = $this->stop('dry', 1);
        $this->set($dry, ResourceType::WATER, 5000);
        $this->set($dry, ResourceType::FOOD, 5000);
        $near = $this->stop('near', 1);
        $this->stockUp($near, 5000);
        $this->set($near, ResourceType::OXYGEN, 400);
        $far = $this->far();
        $ship = $this->transporter();
        $route = $this->route($this->home, $far, $ship);

        $run($this);

        return [
            'leg' => $this->leg($ship),
            'wait' => $this->waiting($route)?->reason->name,
            'home' => $this->amount($this->home, ResourceType::OXYGEN),
            'near' => $this->amount($near, ResourceType::OXYGEN),
            'dry' => $this->amount($dry, ResourceType::WATER),
            'far' => $this->amount($far, ResourceType::IRON_BAR),
            'tank' => $this->fresh($ship)->getSupply(ResourceType::OXYGEN),
        ];
    }

    public function test_a_manual_flight_still_waits_at_a_dry_stop(): void
    {
        $near = $this->stop('near', 2);
        $this->set($near, ResourceType::WATER, 5000);
        $this->set($near, ResourceType::FOOD, 5000);
        $far = $this->far();
        $ship = $this->smallTransporter();
        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->playerId, [$ship->getId()]));

        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $far->getId()));
        $seen = $this->watch($ship, 30);

        self::assertContains('home>near', $seen);
        self::assertTrue($this->fleetOf($ship)->isWaitingAtStopover());
        self::assertTrue($near->getId()->equals($this->fleetOf($ship)->getOriginPlanet()?->getId()));
    }

    private function stop(string $name, int $step): Planet
    {
        return $this->named[$name] = $this->planet($step);
    }

    /** Fertiger Luftaufbereiter, der Hub liefert ihm den Strom. */
    private function produceOxygen(Planet $planet): void
    {
        $planet = $this->fresh($planet);
        $planet->addBuilding(Building::createNewBuilding(BuildingType::ATMOSPHERIC_PROCESSOR));
        $planet->addBuilding(Building::createNewBuilding(BuildingType::HUB));
        $this->em->flush();
    }

    private function far(): Planet
    {
        return $this->stop('far', 4);
    }

    private function transporter(): Ship
    {
        return $this->ship($this->home, ShipType::TRANSPORT_MEDIUM, 200);
    }

    private function smallTransporter(): Ship
    {
        return $this->ship($this->home, ShipType::TRANSPORT_SMALL, 200);
    }

    /** "Abflug>Ziel", angedockt "Ort>-". */
    private function leg(Ship $ship): string
    {
        $fleet = $this->fleetOf($ship);

        return $this->nameOf($fleet->getOriginPlanet()) . '>' . $this->nameOf($fleet->getTargetPlanet());
    }

    private function nameOf(?Planet $planet): string
    {
        foreach ($this->named as $name => $candidate) {
            if ($planet !== null && $candidate->getId()->equals($planet->getId())) {
                return $name;
            }
        }

        return $planet === null ? '-' : '?';
    }

    /** @return list<string> die Etappen der nächsten Ticks, jede einmal */
    private function watch(Ship $ship, int $ticks): array
    {
        $seen = [];
        for ($tick = 0; $tick < $ticks; ++$tick) {
            $this->advance();
            if ($this->fresh($ship)->getFleet() !== null) {
                $seen[$this->leg($ship)] = true;
            }
        }

        return array_keys($seen);
    }

    private function advanceUntilLeg(Ship $ship, string $leg): void
    {
        for ($tick = 0; $tick < self::DAY; ++$tick) {
            $this->advance();
            if ($this->leg($ship) === $leg) {
                return;
            }
        }
        self::fail('Etappe ' . $leg . ' kommt nicht');
    }

    private function waiting(TradeRoute $route): ?TradeRouteWait
    {
        return self::getContainer()->get(TradeRouteProcessor::class)->waiting($this->fresh($route));
    }

    private function assertWaitsForStop(TradeRoute $route, Planet $stop): void
    {
        $wait = $this->waiting($route);
        self::assertSame(TradeRouteWaitReason::SUPPLIES, $wait?->reason);
        self::assertInstanceOf(StopoverSuppliesMissingException::class, $wait->cause);
        self::assertTrue($stop->getId()->equals($wait->cause->planet->getId()));
        self::assertArrayHasKey('oxygen', $wait->cause->missing);
    }
}
