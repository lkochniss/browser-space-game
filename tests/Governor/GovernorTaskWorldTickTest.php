<?php

declare(strict_types=1);

namespace App\Tests\Governor;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\GovernorOverviewService;
use App\GameState\ValueObject\GovernorTaskStatus;
use App\Governor\Command\ClearGovernorTaskCommand;
use App\Governor\Command\RecallGovernorCommand;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Model\GovernorPost;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipCargoVolumeConfig;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-349: Gouverneure erfüllen Lieferaufgaben im Welt-Tick. */
final class GovernorTaskWorldTickTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use GovernedColonies;
    use WorldSnapshots;

    private const TICK = 900;
    private const DAY = 86_400;
    private const SUPPLIED = ['water' => 2000, 'food' => 2000, 'oxygen' => 3000];

    private AdjustableClock $clock;
    private PlayerId $playerId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = self::getContainer()->get(DemoSession::class)->reset()->getId();
        // T-357: Sonst fasst das Lager zu Hause kaum eine Tagesmenge.
        $this->home()->setBulkShares(['iron_ore' => 90, 'copper_ore' => 10]);
        foreach ($this->home()->getResources() as $stock) {
            if ($stock->getType()->getStorageKind() === StorageKind::BULK) {
                $stock->setAmount(0);
            }
        }
        foreach (['basic_mining', 'advanced_mining'] as $slug) {
            $this->em->persist(PlayerResearch::generate($this->player(), $slug));
        }
        $this->em->flush();
    }

    // --- Spiellauf (AC 5) ----------------------------------------------------

    /** Frisch gegründet, ein kleiner Transporter, danach kein Zutun des Spielers. */
    #[DataProvider('foundings')]
    public function test_a_new_colony_fulfils_its_task_day_after_day_and_stays_alive(PlanetType $type, ResourceType $resource, int $perDay): void
    {
        $colony = $this->founded($type);
        $this->ship($colony);
        $this->order($this->govern($colony), $resource, $perDay);

        $this->advance(3 * self::DAY);
        for ($day = 4; $day <= 7; ++$day) {
            for ($part = 0; $part < 4; ++$part) {
                $this->consumeAtHome($resource);
                $this->advance(self::DAY / 4);
            }
            if ($day === 4) {
                continue;
            }
            $status = $this->task($colony);
            self::assertSame($perDay, $status->yesterday, "Tag $day");
            self::assertTrue($status->isReached);
            self::assertGreaterThanOrEqual(190, $this->fresh($colony)->getPopulation()->getTotal(), "Tag $day: die Kolonie hungert nicht für die Lieferung");
        }
    }

    /** @return iterable<string, array{PlanetType, ResourceType, int}> */
    public static function foundings(): iterable
    {
        yield 'Vorkommen' => [PlanetType::VOLCANIC, ResourceType::IRON_ORE, 1000];
        yield 'Versorger einer Welt mit Atemluft' => [PlanetType::TERRAN, ResourceType::WATER, 300];
        yield 'Versorger einer feindlichen Welt' => [PlanetType::BARREN, ResourceType::OXYGEN, 300];
    }

    /**
     * QA: Ein großer Frachter fasst mehr, als das Lager der Quelle über dem Mindestbestand je hergibt. Er führe nie, gälte die Startgrenze
     * nur für den Laderaum.
     */
    #[DataProvider('largeFreighter')]
    public function test_a_large_freighter_reaches_the_amount_and_keeps_it(PlanetType $type, ResourceType $resource, int $perDay): void
    {
        $ship = ShipType::TRANSPORT_LARGE;
        $colony = $this->founded($type);
        $this->ship($colony, $ship, (new ShipCargoVolumeConfig())->getCargoVolume($ship));
        $this->order($this->govern($colony), $resource, $perDay);

        // Acht Tage mit allen Frachtergrößen prüft die Matrix (`GovernorTaskMatrixTestCase`), hier zählt die volle Menge.
        for ($day = 1; $day <= 6; ++$day) {
            // Zu Hause wird das Gelieferte über den Tag verbraucht.
            for ($part = 0; $part < 8; ++$part) {
                $this->consumeAtHome($resource);
                $this->advance(self::DAY / 8);
            }
            if ($day >= 4) {
                $this->assertAllButARest($perDay, $colony, $resource, $ship, "Tag $day");
            }
        }
        self::assertSame(200, $this->fresh($colony)->getPopulation()->getTotal());
    }

    /** @return iterable<string, array{PlanetType, ResourceType, int}> */
    public static function largeFreighter(): iterable
    {
        yield '4000 Sauerstoff' => [PlanetType::BARREN, ResourceType::OXYGEN, 4000];
        yield '4000 Eisenerz, feindliche Welt' => [PlanetType::BARREN, ResourceType::IRON_ORE, 4000];
        yield '1000 Eisenerz' => [PlanetType::VOLCANIC, ResourceType::IRON_ORE, 1000];
        yield '1500 Wasser' => [PlanetType::TERRAN, ResourceType::WATER, 1500];
    }

    /**
     * QA: Ein knappes Ziel ließ das Schiff mit jeder Menge starten. Sauerstoff ist auch Vorrat der Schiffe: bis zu 48 Flüge am Tag fraßen den
     * Überschuss auf, die Menge wurde nie erreicht. Das Ziel verbraucht hier selbst und bleibt durchgehend knapp.
     */
    #[DataProvider('shortTargets')]
    public function test_a_target_in_need_gets_the_amount_without_a_swarm_of_tiny_flights(
        PlanetType $type,
        ResourceType $resource,
        ShipType $ship,
        int $perDay,
        int $fromDay,
        int $maxFlights,
    ): void {
        $colony = $this->founded($type);
        $supplies = ['water' => 1000, 'food' => 800, 'oxygen' => 2000];
        $target = $this->colony($this->player(), PlanetType::VOLCANIC, people: 200, stock: $supplies);
        $this->built($target, BuildingType::HUB);
        $this->built($target, BuildingType::SPACEPORT);
        $this->ship($colony, $ship, (new ShipCargoVolumeConfig())->getCargoVolume($ship));
        $this->order($this->govern($colony), $resource, $perDay, $target);
        unset($supplies[$resource->value]);

        $this->advance(self::DAY / 2);
        $trips = 0;
        for ($day = 1; $day <= $fromDay + 3; ++$day) {
            for ($hour = 0; $hour < 24; ++$hour) {
                foreach ($supplies as $other => $amount) {
                    $this->fresh($target)->ensureResource(ResourceType::from($other))->setAmount($amount);
                }
                $this->em->flush();
                $this->advance(self::DAY / 24);
            }
            // Ankunft am Ziel und Rückkehr zählen je einmal.
            [$before, $trips] = [$trips, $this->openRoute()->getTripCounter()];
            self::assertLessThanOrEqual($maxFlights, intdiv($trips - $before + 1, 2), "Tag $day");
            if ($day >= $fromDay) {
                $this->assertAllButARest($perDay, $colony, $resource, $ship, "Tag $day");
            }
        }
        self::assertLessThan(100, $this->fresh($target)->getResourceAmount($resource), 'das Ziel blieb knapp');
    }

    /** @return iterable<string, array{PlanetType, ResourceType, ShipType, int, int, int}> */
    public static function shortTargets(): iterable
    {
        // Der kleinste und der größte Frachter, dazwischen liegt nichts Eigenes.
        foreach ([ShipType::TRANSPORT_SMALL, ShipType::TRANSPORT_LARGE] as $ship) {
            yield "300 Sauerstoff, {$ship->value}" => [PlanetType::BARREN, ResourceType::OXYGEN, $ship, 300, 2, 8];
            yield "1000 Sauerstoff, {$ship->value}" => [PlanetType::BARREN, ResourceType::OXYGEN, $ship, 1000, 4, 18];
        }
        yield '300 Wasser' => [PlanetType::TERRAN, ResourceType::WATER, ShipType::TRANSPORT_SMALL, 300, 2, 4];
        yield '300 Nahrung' => [PlanetType::TERRAN, ResourceType::FOOD, ShipType::TRANSPORT_LARGE, 300, 2, 4];
    }

    /** T-353: Für einen Rest unter 10 % des Laderaums startet die Route nicht am selben Tag, das nennt die Karte. */
    private function assertAllButARest(int $perDay, Planet $colony, ResourceType $resource, ShipType $ship, string $message): void
    {
        $status = $this->task($colony);
        $rest = 0.1 * (new ShipCargoVolumeConfig())->getCargoVolume($ship) / ResourceVolumeConfig::getMultiForResource($resource);
        self::assertLessThanOrEqual($perDay, $status->yesterday, $message);
        self::assertGreaterThan($perDay - $rest, $status->yesterday, $message);
        self::assertTrue($status->isReached || $status->reasons !== [], $message);
        self::assertStringNotContainsString('größeren Transporter', implode(' ', $status->reasons), $message);
    }

    /** Hier entsteht kein Kupfererz: auf mehr als den Bestand zu warten wäre für immer. */
    public function test_a_stock_that_does_not_grow_is_delivered_by_a_large_ship_too(): void
    {
        $colony = $this->richWorld();
        $colony->ensureResource(ResourceType::COPPER_ORE)->setAmount(200);
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $target->setBulkShares(['copper_ore' => 100]);
        $this->ship($colony, ShipType::TRANSPORT_LARGE, 2000);
        $this->order($this->govern($colony), ResourceType::COPPER_ORE, 400, $target);

        $this->advance(2 * self::DAY);

        self::assertSame(160, $this->fresh($target)->getResourceAmount(ResourceType::COPPER_ORE), '80 % ohne Raumhafen');
    }

    // --- Tagesmenge ----------------------------------------------------------

    /** Gemessen am Lager des Ziels, über jede Mitternacht. Ohne Raumhafen am Ziel gehen 20 % verloren, die Menge zählt danach. */
    #[DataProvider('spaceports')]
    public function test_never_more_than_the_daily_amount_lands_on_a_day(bool $hasSpaceport): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->built($target, BuildingType::DEPOT, 5);
        if ($hasSpaceport) {
            $this->built($target, BuildingType::SPACEPORT);
        }
        $this->ship($colony);
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 300, $target);

        $landed = [];
        for ($tick = 0; $tick < 5 * 96; ++$tick) {
            $before = $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE);
            $this->advance(self::TICK);
            $day = $this->clock->now()->format('Y-m-d');
            $landed[$day] = ($landed[$day] ?? 0) + $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE) - $before;
        }

        self::assertLessThanOrEqual(300, max($landed));
        foreach (['2030-01-03', '2030-01-04', '2030-01-05'] as $day) {
            self::assertSame(300, $landed[$day], $day);
        }
        self::assertCount(1, $this->routes(), 'auch mit zwei Schiffen eine Route');
    }

    /** @return iterable<string, array{bool}> */
    public static function spaceports(): iterable
    {
        yield 'mit Raumhafen' => [true];
        yield 'ohne Raumhafen' => [false];
    }

    /** Das Ziel ist längst versorgt: eine Route mit Zielmenge führe nicht, die Aufgabe schon. */
    public function test_the_amount_counts_per_day_and_not_as_a_stock(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC, stock: ['iron_ore' => 300]);
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 100, $target);

        $this->advance(self::DAY);

        self::assertSame(500, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE));
    }

    // --- Ändern und löschen --------------------------------------------------

    public function test_a_new_amount_keeps_the_route(): void
    {
        $colony = $this->richWorld();
        // Die Heimat fördert selbst Eisenerz, ihr Lager wäre gleich voll.
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(self::DAY);
        [$route] = $this->routes();

        $this->order($post, ResourceType::IRON_ORE, 400, $target);
        $this->advance(2 * self::DAY);

        self::assertSame([(string) $route->getId()], array_map(static fn (TradeRoute $r): string => (string) $r->getId(), $this->routes()));
        self::assertSame(400, $this->task($colony)->yesterday);
    }

    public function test_a_new_target_sends_the_ship_there_once_the_old_route_is_done(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $ship = $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100);
        $this->advance(2 * self::TICK);
        [$old] = $this->routes();
        self::assertSame(TradeRouteLeg::GOING_TO_TARGET, $old->getCurrentLeg());

        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        self::assertTrue($this->fresh($old)->isEnding());
        $this->advance(2 * self::DAY);

        self::assertSame(TradeRouteStatus::CANCELLED, $this->fresh($old)->getStatus());
        self::assertCount(2, $this->routes());
        self::assertSame(100, $this->task($colony)->yesterday);
        self::assertSame((string) $ship->getId(), (string) $this->openRoute()->getBoundShip()->getId());
        self::assertSame((string) $target->getId(), (string) $this->openRoute()->getTargetPlanet()->getId());
    }

    public function test_deleting_the_task_brings_the_ship_home_and_frees_it(): void
    {
        $colony = $this->richWorld();
        $ship = $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100);
        $this->advance(2 * self::TICK);

        $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
        self::assertNull($this->fresh($post)->getTask());
        $this->advance(self::DAY);

        self::assertSame(TradeRouteStatus::CANCELLED, $this->routes()[0]->getStatus());
        self::assertNull($this->fresh($ship)->getFleet());
        self::assertSame((string) $colony->getId(), (string) $this->fresh($ship)->getPlanet()?->getId());
        self::assertTrue($this->fresh($ship)->getCargo()->isEmpty());
    }

    /** @return iterable<string, array{bool}> */
    public static function endings(): iterable
    {
        yield 'gelöscht' => [false];
        yield 'anderes Ziel' => [true];
    }

    /** QA: Das Ziel ist voll, das Schiff wartet dort mit Fracht. Ohne Aufgabe wartete es für immer. */
    #[DataProvider('endings')]
    public function test_a_ship_waiting_at_a_full_target_comes_home_when_its_task_ends(bool $hasNewTarget): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $ship = $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 200, $target);
        while ($this->routes() === [] || $this->openRoute()->getCurrentLeg() !== TradeRouteLeg::GOING_TO_TARGET) {
            $this->advance(self::TICK);
        }
        $this->fresh($target)->ensureResource(ResourceType::IRON_ORE)->setAmount($target->getStorageCapacityQuantity(ResourceType::IRON_ORE));
        $this->em->flush();
        $this->advance(20 * self::TICK);
        $route = $this->openRoute();
        self::assertSame(TradeRouteLeg::AT_TARGET, $route->getCurrentLeg());
        self::assertFalse($this->fresh($ship)->getCargo()->isEmpty());
        if (!$hasNewTarget) {
            // Sonst ist auch das Lager der Quelle voll, und der Rest bliebe im Schiff.
            $this->fresh($colony)->getResource(ResourceType::IRON_ORE)->setAmount(100);
            $this->em->flush();
        }

        if ($hasNewTarget) {
            $this->order($post, ResourceType::IRON_ORE, 100);
        } else {
            $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
        }
        self::assertNull(self::getContainer()->get(TradeRouteProcessor::class)->waiting($route));
        $this->advance(self::DAY);

        self::assertSame(TradeRouteStatus::CANCELLED, $this->fresh($route)->getStatus());
        if ($hasNewTarget) {
            self::assertCount(2, $this->routes(), 'dasselbe Schiff fährt die neue Aufgabe');
            self::assertGreaterThan(0, $this->task($colony)->yesterday + $this->task($colony)->today);

            return;
        }
        self::assertNull($this->fresh($ship)->getFleet());
        self::assertSame((string) $colony->getId(), (string) $this->fresh($ship)->getPlanet()?->getId());
        self::assertTrue($this->fresh($ship)->getCargo()->isEmpty());
    }

    /** Die Ladung ist schon unterwegs: sie kommt an, danach gilt die neue Menge. */
    public function test_a_lowered_amount_still_lands_what_is_in_flight(): void
    {
        $this->advance(self::DAY / 2);
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 80, $target);
        while ($this->routes() === [] || $this->openRoute()->getCurrentLeg() !== TradeRouteLeg::GOING_TO_TARGET) {
            $this->advance(self::TICK);
        }

        $this->order($post, ResourceType::IRON_ORE, 40, $target);
        $this->advance(self::DAY / 2);

        self::assertSame(80, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE));
        $this->advance(self::DAY);
        self::assertSame([80, 40], [$this->task($colony)->yesterday, $this->task($colony)->today]);
    }

    /** Pausen des Spielers löst nur er selbst, auch wenn die Aufgabe gelöscht ist. */
    public function test_deleting_the_task_leaves_a_route_the_player_paused_paused(): void
    {
        $colony = $this->richWorld();
        $ship = $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100);
        $this->advance(2 * self::TICK);
        $route = $this->openRoute();
        $this->bus(new PauseRouteCommand($route->getId()));
        $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
        $this->advance(self::DAY);
        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLAYER], [$this->fresh($route)->getStatus(), $this->fresh($route)->getPauseReason()]);

        $this->bus(new ResumeRouteCommand($route->getId()));
        $this->advance(self::DAY);
        self::assertSame(TradeRouteStatus::CANCELLED, $this->fresh($route)->getStatus());
        self::assertNull($this->fresh($ship)->getFleet());
    }

    /** Sonst gäbe es mit jedem Löschen und Neuanlegen eine weitere Tagesmenge. */
    public function test_a_task_given_again_counts_what_already_landed_today(): void
    {
        $this->advance(self::DAY / 2);
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(40 * self::TICK);
        self::assertSame(100, $this->task($colony)->today);
        self::assertSame(100, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE));

        $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
        $this->advance(10 * self::TICK);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(20 * self::TICK);

        self::assertCount(2, $this->routes());
        self::assertSame(100, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(100, $this->task($colony)->today);
    }

    public function test_a_successor_with_the_same_task_takes_the_route_over(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(self::DAY);
        $this->bus(new RecallGovernorCommand($this->playerId, $post->getGovernor()->getId()));
        $this->em->clear();

        $this->order($this->govern($this->fresh($colony)), ResourceType::IRON_ORE, 200, $this->fresh($target));
        $this->advance(2 * self::DAY);

        self::assertCount(1, $this->routes());
        self::assertSame(200, $this->task($colony)->yesterday);
    }

    // --- Der Spieler hat das letzte Wort -------------------------------------

    public function test_a_route_the_player_ended_stays_ended_and_the_page_says_so(): void
    {
        $colony = $this->richWorld();
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 100);
        $this->advance(self::TICK);
        $this->bus(new CancelRouteCommand($this->routes()[0]->getId()));
        $this->advance(self::DAY);

        self::assertCount(1, $this->routes());
        self::assertStringContainsString('Du hast seine Route für Eisenerz beendet', $this->task($colony)->reasons[0]);
    }

    /** T-348-QA: Die Pause des Spielers löst die des Gouverneurs ab, sonst führe die Route weiter, sobald der Vorrat reicht. */
    public function test_the_players_pause_wins_over_the_governors(): void
    {
        $colony = $this->richWorld();
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 100);
        // Bis die Tagesmenge geliefert ist und das Schiff wieder zu Hause liegt.
        $this->advance(40 * self::TICK);
        $this->setSupplies($colony, 60);
        $this->advance(self::TICK);
        self::assertSame(TradeRoutePauseReason::GOVERNOR, $this->routes()[0]->getPauseReason());

        $this->bus(new PauseRouteCommand($this->routes()[0]->getId()));
        self::assertSame(TradeRoutePauseReason::PLAYER, $this->routes()[0]->getPauseReason());
        $this->setSupplies($colony, 2000);
        $this->advance(self::DAY);

        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLAYER], [$this->routes()[0]->getStatus(), $this->routes()[0]->getPauseReason()]);
        self::assertNotSame([], $this->task($colony)->reasons, 'die Seite nennt die Pause als Grund');
    }

    // --- Gründe (AC 4) -------------------------------------------------------

    public function test_reason_no_deposit(): void
    {
        $colony = $this->richWorld();
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::COPPER_ORE, 100);
        $this->advance(self::DAY);

        self::assertStringContainsString('Kupfererz hat hier kein Vorkommen', implode(' ', $this->task($colony)->reasons));
        self::assertSame([0, 0, false], [$this->task($colony)->today, $this->task($colony)->yesterday, $this->task($colony)->isReached]);
    }

    public function test_reason_no_ship(): void
    {
        $colony = $this->richWorld();
        $this->ship($colony, ShipType::SALVAGE);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 100);
        $this->advance(self::DAY);

        self::assertStringContainsString('kein leerer Transporter', $this->task($colony)->reasons[0]);
    }

    public function test_reason_no_spaceport_at_the_target_until_there_is_one(): void
    {
        $colony = $this->richWorld();
        $colony->ensureResource(ResourceType::IRON_BAR)->setAmount(400);
        $this->ship($colony);
        $target = $this->colony($this->player(), PlanetType::VOLCANIC, stock: self::SUPPLIED);
        $this->order($this->govern($colony), ResourceType::IRON_BAR, 50, $target);
        $this->advance(self::DAY);
        self::assertStringContainsString('fertigem Raumhafen', $this->task($colony)->reasons[0]);
        self::assertSame([], $this->routes());

        $this->built($this->fresh($target), BuildingType::SPACEPORT);
        $this->advance(self::DAY);

        self::assertGreaterThan(0, $this->fresh($target)->getResourceAmount(ResourceType::IRON_BAR));
        self::assertStringNotContainsString('Raumhafen', implode(' ', $this->task($colony)->reasons));
    }

    public function test_reason_missing_raw_material(): void
    {
        $this->em->persist(PlayerResearch::generate($this->player(), 'metallurgy'));
        $colony = $this->richWorld();
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_BAR, 100);
        $this->advance(self::DAY);

        self::assertStringContainsString('Rohstoffmangel: Kohle fehlt', implode(' ', $this->task($colony)->reasons));
    }

    public function test_reason_target_lost_and_its_route_ends_nothing_else(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 100, $target);
        $this->fresh($target)->setPlayer(null);
        $this->em->flush();
        $this->em->clear();
        $this->advance(4 * self::TICK);

        self::assertStringContainsString('gehört dir nicht mehr', $this->task($colony)->reasons[0]);
    }

    public function test_reason_too_small_a_ship_names_what_arrives(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony, cargo: 20);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 400, $target);
        $this->advance(2 * self::DAY);

        $status = $this->task($colony);
        self::assertGreaterThan(0, $status->yesterday, implode(' | ', $status->reasons));
        self::assertLessThan(400, $status->yesterday);
        self::assertStringContainsString('größeren Transporter', implode(' ', $status->reasons));
    }

    /** QA: Ein größeres Schiff brächte nichts, wenn hier nichts mehr zu laden ist oder am Ziel kein Platz. */
    #[DataProvider('limitsInFlight')]
    public function test_a_larger_ship_is_only_advised_when_it_would_help(int $atSource, int $freeAtTarget, string $expected): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        // Mehr erreicht er nicht: so bleibt kein Vorhaben als Grund.
        $this->built($colony, BuildingType::IRON_MINE, 12);
        $this->ship($colony, cargo: 20);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 400, $target);
        $this->advance(2 * self::DAY);
        while ($this->openRoute()->getCurrentLeg() !== TradeRouteLeg::GOING_TO_TARGET || $this->fresh($colony)->countActiveBuildJobs($this->clock->now()) > 0) {
            $this->advance(self::TICK);
        }
        $route = $this->openRoute();
        $this->fresh($colony)->getResource(ResourceType::IRON_ORE)->setAmount($route->getOutboundGoods()[0]->reserve + $atSource);
        $stock = $this->fresh($target)->ensureResource(ResourceType::IRON_ORE);
        $stock->setAmount(0);
        $stock->setAmount($this->fresh($target)->maxAddableQuantity(ResourceType::IRON_ORE, PHP_INT_MAX, $this->clock->now()) - $freeAtTarget);
        $this->em->flush();

        self::assertNull(self::getContainer()->get(TradeRouteProcessor::class)->waiting($route));
        self::assertStringContainsString($expected, implode(' ', $this->task($colony)->reasons));
    }

    /** @return iterable<string, array{int, int, string}> */
    public static function limitsInFlight(): iterable
    {
        yield 'genug hier, Platz dort' => [200, 400, 'größeren Transporter'];
        yield 'hier fast nichts über dem Mindestbestand' => [2, 400, 'zu wenig Eisenerz für volle Fahrten'];
        yield 'dort kein Platz' => [200, 2, 'kaum Platz für Eisenerz'];
    }

    // --- Langer Sprung -------------------------------------------------------

    /** @return iterable<string, array{list<int>}> */
    public static function splits(): iterable
    {
        yield 'einzelne Ticks' => [array_fill(0, 144, self::TICK)];
        yield 'ungleiche Schritte neben der Tick-Grenze' => [[60, 840, 1, 899, 7200, 13, 43_187, 60_000, 17_400]];
    }

    /** @param list<int> $steps */
    #[DataProvider('splits')]
    public function test_one_long_jump_equals_many_short_ones(array $steps): void
    {
        self::assertSame(144 * self::TICK, array_sum($steps));
        $colony = $this->founded(PlanetType::VOLCANIC);
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 1000);
        $terran = $this->founded(PlanetType::TERRAN);
        $this->ship($terran);
        $this->order($this->govern($terran), ResourceType::WATER, 300);
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(array_sum($steps));
        $atOnce = $this->comparable($this->dump());
        self::assertCount(2, $atOnce['trade_routes']);
        $this->restore($save, $start);
        foreach ($steps as $seconds) {
            $this->advance($seconds);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
    }

    // --- Aufbau --------------------------------------------------------------

    private function richWorld(): Planet
    {
        $colony = $this->colony($this->player(), PlanetType::VOLCANIC, people: 100, stock: ['iron_ore' => 600, ...self::SUPPLIED]);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::IRON_MINE, 2);

        return $colony;
    }

    /** Mit der Mitgift einer Gründung, ohne ein Gebäude. */
    private function founded(PlanetType $type): Planet
    {
        $stock = ['iron_ore' => $type === PlanetType::TERRAN ? 300 : 400, 'coal' => 25];
        $consumption = new PopulationConsumptionConfig();
        foreach ($consumption->getSupplies($type) as $supply) {
            $stock[$supply->value] = 192 * $consumption->getDemandPerTick($supply, $type, 100);
        }

        return $this->colony($this->player(), $type, people: 50, stock: $stock);
    }

    private function order(GovernorPost $post, ResourceType $resource, int $perDay, ?Planet $target = null): void
    {
        $this->bus(new SetGovernorTaskCommand($this->playerId, $post->getGovernor()->getId(), ($target ?? $this->home())->getId(), $resource, $perDay));
    }

    private function task(Planet $planet): GovernorTaskStatus
    {
        return self::getContainer()->get(GovernorOverviewService::class)->governors($this->player())[(string) $planet->getId()]->task;
    }

    private function home(): Planet
    {
        return $this->player()->getPlanets()->first();
    }

    /** Sonst läuft das Lager zu Hause voll und die Ladung bleibt an Bord. */
    private function consumeAtHome(ResourceType $resource): void
    {
        $stock = $this->fresh($this->home())->ensureResource($resource);
        $stock->setAmount(min(200, $stock->getAmount()));
        $this->em->flush();
    }

    private function setSupplies(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->fresh($planet)->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }

    private function ship(Planet $planet, ShipType $type = ShipType::TRANSPORT_SMALL, int $cargo = 200): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $cargo);
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /** @return list<TradeRoute> */
    private function routes(): array
    {
        return self::getContainer()->get(TradeRouteRepository::class)->findAll();
    }

    private function openRoute(): TradeRoute
    {
        return self::getContainer()->get(TradeRouteRepository::class)->findOpenByPlayer($this->player())[0];
    }

    private function bus(object $command): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }
}
