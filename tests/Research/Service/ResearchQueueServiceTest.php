<?php

declare(strict_types=1);

namespace App\Tests\Research\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Command\ClaimStartPlanetCommand;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\QueueResearchCommand;
use App\Research\Command\RemoveQueuedResearchCommand;
use App\Research\Command\StartResearchCommand;
use App\Research\Exception\InsufficientResearchResourcesException;
use App\Research\Exception\MaxLevelReachedException;
use App\Research\Exception\ResearchLabMissingException;
use App\Research\Exception\ResearchNodeNotFoundException;
use App\Research\Exception\ResearchNotQueuedException;
use App\Research\Exception\ResearchQueueFullException;
use App\Research\Model\ActiveResearch;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\PlayerResearchRepository;
use App\Research\Service\ResearchQueueService;
use App\Research\ValueObject\ResearchId;
use App\Research\ValueObject\ResearchQueueItem;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;

/**
 * T-303: drei Forschungen vormerken, die der Reihe nach starten.
 */
final class ResearchQueueServiceTest extends IntegrationTestCase
{
    private const START = '2030-01-01 12:00:00';

    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::START));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        [$this->playerId, $this->homeId] = $this->newPlayer();
    }

    public function test_three_entries_fit_beside_the_running_research_and_the_fourth_is_rejected(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        self::assertInstanceOf(ActiveResearch::class, $this->queue('basic_mining'), 'ohne laufende Forschung startet sie gleich');
        self::assertSame([900, 500], $this->stock());

        // Voraussetzungen und Bestand dürfen beim Vormerken fehlen, bezahlt wird nichts.
        foreach ([1, 2, 3] as $level) {
            self::assertNull($this->queue('mining_efficiency'));
        }
        self::assertSame([900, 500], $this->stock());
        self::assertSame(
            [['mining_efficiency', 1, null], ['mining_efficiency', 2, null], ['mining_efficiency', 3, null]],
            $this->entries(),
        );

        $this->assertRejected(ResearchQueueFullException::class, fn () => $this->queue('mining_efficiency'));
        self::assertCount(3, $this->entries());
    }

    /** 240 s, 600 s und 960 s: jede beginnt genau, wenn die vorige endet, auch zwischen zwei Ticks. */
    public function test_entries_start_in_order_at_the_finish_of_the_previous_one_during_a_jump(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        $this->queue('basic_mining');
        $this->queue('mining_efficiency');
        $this->queue('mining_efficiency');

        $this->advance(300);
        self::assertSame(['mining_efficiency', 1, 240, 840], $this->active());
        self::assertSame([800, 450], $this->stock());
        self::assertSame([['mining_efficiency', 2, null]], $this->entries());

        $this->advance(1499);
        self::assertSame(['mining_efficiency', 2, 840, 1800], $this->active());
        $this->advance(1);
        self::assertNull($this->active());
        self::assertSame(2, $this->level('mining_efficiency'));
        self::assertSame([], $this->entries());
    }

    public function test_several_short_entries_finish_within_one_tick(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        $this->queue('basic_mining');
        $this->queue('mining_efficiency');
        $this->queue('mining_efficiency');

        // 840 s: basic_mining und Stufe 1 enden beide vor dem ersten Tick
        $this->advance(900);

        self::assertSame([1, 1], [$this->level('basic_mining'), $this->level('mining_efficiency')]);
        self::assertSame(['mining_efficiency', 2, 840, 1800], $this->active());
    }

    /** Ein langer Sprung und viele kurze führen zum selben Stand, auch wenn die Schlange zwischendurch wartet. */
    public function test_one_long_jump_equals_many_short_ones(): void
    {
        $jumps = [];
        foreach ([[40 * 900], array_fill(0, 40, 900), array_fill(0, 80, 450)] as $steps) {
            self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::START));
            $this->em->getConnection()->executeStatement('DELETE FROM world_ticks');
            $this->em->clear();
            [$this->playerId, $this->homeId] = $this->newPlayer();
            // Reicht für die ersten beiden, für Stufe 2 fördern erst die Minen nach.
            $this->setStock(iron: 200, coal: 300);
            foreach (['basic_mining', 'mining_efficiency', 'mining_efficiency', 'mining_efficiency'] as $slug) {
                $this->queue($slug);
            }
            foreach ($steps as $seconds) {
                $this->advance($seconds);
            }
            $jumps[] = [$this->level('mining_efficiency'), $this->active(), $this->stock(), $this->entries()];
        }

        self::assertGreaterThanOrEqual(2, $jumps[0][0]);
        self::assertSame($jumps[0], $jumps[1]);
        self::assertSame($jumps[0], $jumps[2]);
    }

    public function test_a_waiting_entry_names_the_missing_stock_and_starts_at_the_tick_that_brings_it(): void
    {
        $this->setStock(iron: 100, coal: 50);
        $this->queue('basic_mining');
        $this->queue('mining_efficiency');

        // Die Mine Stufe 5 bringt 75 Eisen je Tick, der zweite Tick macht die 100 voll.
        $this->advance(900);
        self::assertNull($this->active());
        self::assertSame([75, 50], $this->stock());
        $entries = $this->entries();
        self::assertSame(['mining_efficiency', 1], [$entries[0][0], $entries[0][1]]);
        self::assertStringContainsString('iron_ore', $entries[0][2]);

        $this->advance(3 * 900);
        // Start am zweiten Tick (1800 s), fertig nach 600 s, also vor dem dritten.
        self::assertSame([1, null, []], [$this->level('mining_efficiency'), $this->active(), $this->entries()]);
        self::assertSame(50 + 105 + 105, $this->stock()[0]);
    }

    public function test_only_the_first_entry_may_start_and_a_missing_prerequisite_is_named(): void
    {
        $this->setStock(iron: 2000, coal: 1000);
        // Metallurgie braucht Grundlagen-Bergbau
        self::assertNull($this->queue('metallurgy'));
        self::assertNull($this->queue('basic_mining'));

        $this->advance(5 * 900);
        self::assertNull($this->active());
        $entries = $this->entries();
        self::assertSame(['metallurgy', 'basic_mining'], array_column($entries, 0));
        self::assertStringContainsString('basic_mining', $entries[0][2]);
        self::assertNull($entries[1][2]);

        // Keine Sackgasse: direkt starten geht weiter, danach läuft die Schlange an oder ihr Kopf wird entfernt.
        $this->bus->dispatch(new RemoveQueuedResearchCommand($this->playerId, $this->items()[0]->id));
        self::assertSame('basic_mining', $this->active()[0], 'der nächste rückt sofort nach');
    }

    public function test_a_direct_start_past_a_waiting_entry_is_possible_and_unblocks_it(): void
    {
        $this->setStock(iron: 2000, coal: 1000);
        $this->queue('mining_efficiency');
        $this->bus->dispatch(new StartResearchCommand($this->playerId, 'basic_mining'));

        $this->advance(240);

        self::assertSame(['mining_efficiency', 1, 240, 840], $this->active());
    }

    /** Wer lange nichts erforscht und dann vormerkt, bekommt die Zeit davor nicht geschenkt. */
    public function test_a_late_entry_does_not_start_in_the_past(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        $this->queue('basic_mining');
        // Ohne Verarbeitung vorspulen: fertig seit langem, aber noch nicht abgeholt.
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(5000);
        self::assertNull($this->queue('mining_efficiency'));

        $this->advance(100);

        self::assertSame(['mining_efficiency', 1, 5000, 5600], $this->active());
    }

    public function test_removing_and_requeueing_costs_nothing(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        $this->queue('basic_mining');
        for ($i = 0; $i < 5; ++$i) {
            $this->queue('mining_efficiency');
            $this->bus->dispatch(new RemoveQueuedResearchCommand($this->playerId, $this->items()[0]->id));
        }

        self::assertSame([900, 500], $this->stock());
        self::assertSame([], $this->entries());
        $this->advance(240);
        self::assertNull($this->active());
    }

    public function test_impossible_entries_are_rejected_when_queued(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        $this->queue('basic_mining');
        // Höchststufe 1 läuft schon
        $this->assertRejected(MaxLevelReachedException::class, fn () => $this->queue('basic_mining'));
        $this->queue('metallurgy');
        $this->assertRejected(MaxLevelReachedException::class, fn () => $this->queue('metallurgy'));
        $this->assertRejected(ResearchNodeNotFoundException::class, fn () => $this->queue('gibt_es_nicht'));
        self::assertCount(1, $this->entries());
    }

    /** Vorgemerkt und trotzdem direkt erforscht: der Eintrag fällt weg, statt die Schlange zu sperren. */
    public function test_an_entry_that_became_impossible_makes_way_for_the_next(): void
    {
        $this->setStock(iron: 0, coal: 0);
        $this->queue('basic_mining');
        $this->queue('mining_efficiency');
        $this->setStock(iron: 1000, coal: 500);
        $this->bus->dispatch(new StartResearchCommand($this->playerId, 'basic_mining'));

        $this->advance(240);

        self::assertSame(['mining_efficiency', 1, 240, 840], $this->active());
        self::assertSame([], $this->entries());
        self::assertSame([800, 450], $this->stock());
    }

    public function test_a_lost_laboratory_makes_the_queue_wait(): void
    {
        $this->setStock(iron: 1000, coal: 500);
        $this->queue('basic_mining');
        $this->queue('mining_efficiency');
        $home = $this->home();
        foreach ($home->getBuildings()->toArray() as $building) {
            if ($building->getType() === BuildingType::RESEARCH_LAB) {
                $home->getBuildings()->removeElement($building);
            }
        }
        $this->em->flush();

        $this->advance(900);

        self::assertNull($this->active());
        self::assertSame((new ResearchLabMissingException())->getMessage(), $this->entries()[0][2]);
        $this->assertRejected(\DomainException::class, fn () => $this->queue('astronomy'));
    }

    public function test_another_player_cannot_remove_my_entry(): void
    {
        $this->queue('metallurgy');
        $id = $this->items()[0]->id;
        [$stranger] = $this->newPlayer();

        $this->assertRejected(ResearchNotQueuedException::class, fn () => $this->bus->dispatch(new RemoveQueuedResearchCommand($stranger, $id)));
        $this->assertRejected(
            ResearchNotQueuedException::class,
            fn () => $this->bus->dispatch(new RemoveQueuedResearchCommand($this->playerId, ResearchId::generate())),
        );
        self::assertCount(1, $this->entries());
    }

    public function test_starting_directly_still_rejects_missing_stock(): void
    {
        $this->setStock(iron: 99, coal: 0);

        $this->assertRejected(
            InsufficientResearchResourcesException::class,
            fn () => $this->bus->dispatch(new StartResearchCommand($this->playerId, 'basic_mining')),
        );
        self::assertSame([99, 0], $this->stock());
    }

    /** @return array{PlayerId, PlanetId} */
    private function newPlayer(): array
    {
        [$playerId, $homeId] = [PlayerId::generate(), PlanetId::generate()];
        $this->bus->dispatch(new ClaimStartPlanetCommand($playerId, $homeId));
        $home = $this->em->find(Planet::class, $homeId);
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 1));
        foreach ([ResourceType::IRON_ORE, ResourceType::COAL] as $type) {
            $home->setStorageLimitPercent($type, 50);
        }
        $this->em->flush();

        return [$playerId, $homeId];
    }

    private function queue(string $slug): ?ActiveResearch
    {
        return $this->bus->dispatch(new QueueResearchCommand($this->playerId, $slug));
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
        $this->em->clear();
    }

    private function player(): Player
    {
        return self::getContainer()->get(PlayerRepository::class)->find($this->playerId);
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function setStock(int $iron, int $coal): void
    {
        $this->home()->ensureResource(ResourceType::IRON_ORE)->setAmount($iron);
        $this->home()->ensureResource(ResourceType::COAL)->setAmount($coal);
        $this->em->flush();
    }

    /** @return array{int, int} Eisen und Kohle */
    private function stock(): array
    {
        return array_map($this->home()->getResourceAmount(...), [ResourceType::IRON_ORE, ResourceType::COAL]);
    }

    /** @return array{string, int, int, int}|null Forschung, Stufe, Start und Ende in Sekunden seit Testbeginn */
    private function active(): ?array
    {
        $active = self::getContainer()->get(ActiveResearchRepository::class)->findActiveForPlayer($this->player());
        if ($active === null) {
            return null;
        }
        $start = (new DateTimeImmutable(self::START))->getTimestamp();

        return [
            $active->getNodeSlug(),
            $active->getTargetLevel(),
            $active->getStartedAt()->getTimestamp() - $start,
            $active->getFinishedAt()->getTimestamp() - $start,
        ];
    }

    private function level(string $slug): int
    {
        return self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->player(), $slug)?->getLevel() ?? 0;
    }

    /** @return list<ResearchQueueItem> */
    private function items(): array
    {
        return self::getContainer()->get(ResearchQueueService::class)->list($this->player());
    }

    /** @return list<array{string, int, string|null}> Forschung, Stufe, Wartegrund */
    private function entries(): array
    {
        return array_map(
            static fn (ResearchQueueItem $item): array => [$item->nodeSlug, $item->targetLevel, $item->blocker],
            $this->items(),
        );
    }

    /** @param class-string<\Throwable> $class */
    private function assertRejected(string $class, \Closure $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e, $e->getMessage());

            return;
        }

        self::fail($class . ' expected');
    }
}
