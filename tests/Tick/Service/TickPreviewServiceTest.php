<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use App\GameState\ValueObject\StorageLimitStatus;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ProductionPause;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;

/**
 * T-310: Die Vorschau "je Tick" gegen einen wirklich ausgeführten Tick.
 */
final class TickPreviewServiceTest extends IntegrationTestCase
{
    private const START = '2030-01-01 12:00:00';

    private AdjustableClock $clock;
    private PlayerId $playerId;
    private string $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable(self::START));
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $this->homeId = (string) $player->getPlanets()->first()->getId();
    }

    public function test_change_equals_the_real_tick_with_mine_supplier_consumption_and_smelter(): void
    {
        $this->buildEconomy($this->home());
        BulkShares::set($this->home(), [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->save();

        $preview = $this->previewChanges();
        $real = $this->realTick();

        self::assertSame($real, $preview);
        $home = $preview[$this->homeId];
        // Ohne diese Werte wäre der Vergleich leer: Förderung minus Einsatz, Ertrag, Verbrauch.
        self::assertGreaterThan(0, $home['iron_ore']);
        self::assertGreaterThan(0, $home['coal']);
        self::assertSame(3, $home['iron_bar']);
        self::assertNotSame(0, $home['water']);
        self::assertNotSame(0, $home['food']);
        self::assertSame(6, $home['oxygen']);
        // Netto, nicht die Förderung allein: ohne Hütte käme mehr Erz dazu (3 Barren × 2 Erz).
        $this->home()->getResource(ResourceType::IRON_ORE)->setAmount(100);
        $this->save();
        $withSmelter = $this->previewChanges()[$this->homeId]['iron_ore'];
        $this->removeBuilding(BuildingType::IRON_SMELTER);
        self::assertSame($withSmelter + 6, $this->previewChanges()[$this->homeId]['iron_ore']);
    }

    public function test_every_following_tick_matches_including_random_recycling_on_two_planets(): void
    {
        $this->buildEconomy($this->home());
        $second = $this->claimSecondPlanet();
        foreach ([$this->home(), $second] as $planet) {
            $this->addBuilding($planet, BuildingType::RECYCLING_PLANT, 3);
            foreach ([ResourceType::DEBRIS_LOW, ResourceType::DEBRIS_MEDIUM, ResourceType::DEBRIS_HIGH] as $debris) {
                $planet->ensureResource($debris)->setAmount(10);
            }
        }
        $this->save();

        $recycled = 0;
        for ($tick = 1; $tick <= 6; ++$tick) {
            $preview = $this->previewChanges();
            self::assertSame($preview, $this->previewChanges(), "Vorschau wiederholbar, Tick $tick");
            $real = $this->realTick();
            self::assertSame($real, $preview, "Tick $tick");
            // Der zweite Planet hat keine Erzeuger: was dort dazukommt, ist Recycling.
            foreach (['iron_ore', 'coal', 'iron_bar', 'silicon', 'titanium_ore', 'uranium_ore', 'aluminum_ore'] as $type) {
                $recycled += max(0, $preview[(string) $second->getId()][$type]);
            }
        }
        self::assertGreaterThan(0, $recycled);
    }

    public function test_each_planet_gets_its_own_values(): void
    {
        $this->buildEconomy($this->home());
        $second = $this->claimSecondPlanet();
        $this->addBuilding($second, BuildingType::HUB, 3);
        $this->addBuilding($second, BuildingType::WATER_RECLAIMER, 4);
        $secondId = (string) $second->getId();
        $this->save();

        $preview = $this->previewChanges();

        self::assertSame($this->realTick(), $preview);
        self::assertNotSame($preview[$this->homeId]['water'], $preview[$secondId]['water']);
        self::assertSame(0, $preview[$secondId]['iron_bar']);
        self::assertSame(3, $preview[$this->homeId]['iron_bar']);
    }

    public function test_power_shortage_is_included(): void
    {
        $this->buildEconomy($this->home());
        BulkShares::set($this->home(), [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->save();
        $supplied = $this->previewChanges()[$this->homeId];
        // Werft Stufe 40 braucht 600 Strom, der HUB liefert viel weniger.
        $this->addBuilding($this->home(), BuildingType::SHIPYARD, 40);
        $this->save();
        self::assertLessThan(1.0, $this->home()->getPowerThrottleRatio($this->clock->now()));

        $preview = $this->previewChanges();

        self::assertSame($this->realTick(), $preview);
        self::assertLessThan($supplied['oxygen'], $preview[$this->homeId]['oxygen']);
        self::assertLessThan($supplied['coal'], $preview[$this->homeId]['coal']);
    }

    public function test_limit_reached_shows_zero_with_reason_also_without_a_producer(): void
    {
        $this->buildEconomy($this->home());
        $home = $this->home();
        // Sauerstoff: Erzeuger, kein Verbrauch. Kupfer: kein Erzeuger.
        $home->setStorageLimitPercent(ResourceType::OXYGEN, 0);
        BulkShares::set($home, [ResourceType::COPPER_ORE->value => 0]);
        $this->save();

        $oxygen = $this->limitOf(ResourceType::OXYGEN);
        $copper = $this->limitOf(ResourceType::COPPER_ORE);

        self::assertSame([0, ProductionPause::LIMIT_REACHED], [$oxygen->changePerTick, $oxygen->pause]);
        self::assertSame([0, ProductionPause::LIMIT_REACHED], [$copper->changePerTick, $copper->pause]);
        self::assertNull($this->limitOf(ResourceType::FOOD)->pause);
        self::assertSame($this->previewChanges(), $this->realTick());
    }

    public function test_full_storage_shows_zero_with_reason(): void
    {
        $home = $this->home();
        $this->addBuilding($home, BuildingType::IRON_MINE, 3);
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 100]);
        $this->fill($home, ResourceType::COAL);
        $this->save();

        $iron = $this->limitOf(ResourceType::IRON_ORE);

        // Der Bestand liegt weit unter der Grenze: nur das Lager hält auf.
        self::assertLessThan($iron->limit, $iron->amount);
        self::assertSame([0, ProductionPause::STORAGE_FULL], [$iron->changePerTick, $iron->pause]);
        self::assertSame($this->previewChanges(), $this->realTick());
    }

    public function test_consumption_at_the_limit_is_negative_and_keeps_the_reason(): void
    {
        $this->buildEconomy($this->home());
        $this->home()->setStorageLimitPercent(ResourceType::WATER, 0);
        $this->save();

        $water = $this->limitOf(ResourceType::WATER);

        self::assertLessThan(0, $water->changePerTick);
        self::assertSame(ProductionPause::LIMIT_REACHED, $water->pause);
        self::assertSame($this->previewChanges(), $this->realTick());
    }

    public function test_product_without_a_stock_row_is_shown_with_its_gain(): void
    {
        $home = $this->home();
        $this->addBuilding($home, BuildingType::HUB, 10);
        $this->addBuilding($home, BuildingType::ALUMINUM_REFINERY, 1);
        $home->ensureResource(ResourceType::ALUMINUM_ORE)->setAmount(100);
        $this->save();
        self::assertNotContains(
            ResourceType::ALUMINUM_BAR,
            array_map(static fn ($resource) => $resource->getType(), $this->home()->getResources()->toArray()),
        );

        $preview = $this->previewChanges();

        self::assertGreaterThan(0, $preview[$this->homeId]['aluminum_bar']);
        self::assertLessThan(0, $preview[$this->homeId]['aluminum_ore']);
        self::assertSame($this->realTick(), $preview);
    }

    public function test_only_buildings_finished_by_the_next_tick_count(): void
    {
        $home = $this->home();
        $this->addBuilding($home, BuildingType::HUB, 10);
        // Nächster Tick in 900 s: Wasser wird vorher fertig, Sauerstoff erst danach.
        $this->addBuilding($home, BuildingType::WATER_RECLAIMER, 5, $this->clock->now()->modify('+600 seconds'), true);
        $this->addBuilding($home, BuildingType::ATMOSPHERIC_PROCESSOR, 5, $this->clock->now()->modify('+1200 seconds'), true);
        $this->save();

        $preview = $this->previewChanges();

        // Ausbau wirkt bis zur Fertigstellung mit Stufe 4.
        self::assertSame(24, $preview[$this->homeId]['oxygen']);
        self::assertSame($this->realTick(), $preview);
    }

    public function test_with_overdue_ticks_the_first_tick_after_now_is_shown(): void
    {
        $home = $this->home();
        $this->addBuilding($home, BuildingType::HUB, 10);
        // Zwei Ticks offen, jetzt ist +2000 s. Fertig bei +2500 s, der nächste Tick danach bei +2700 s.
        $this->addBuilding($home, BuildingType::ATMOSPHERIC_PROCESSOR, 5, $this->clock->now()->modify('+2500 seconds'), true);
        $this->save();
        $this->clock->advanceSeconds(2000);

        self::assertSame(30, $this->previewChanges()[$this->homeId]['oxygen']);
    }

    public function test_demolition_refund_counts_and_the_preview_logs_no_overflow(): void
    {
        $home = $this->home();
        $mine = $this->addBuilding($home, BuildingType::IRON_MINE, 3);
        $mine->recordPaidLevel();
        $mine->recordPaidLevel();
        $mine->startDemolition($this->clock->now()->modify('+600 seconds'));
        $this->save();

        $preview = $this->previewChanges()[$this->homeId];
        // Weder Mine noch Hütte wirken: ein Plus bei Eisenbarren oder Erzen kann nur die Erstattung sein.
        $refund = array_diff_key($preview, ['water' => 0, 'food' => 0, 'oxygen' => 0]);
        self::assertGreaterThan(0, array_sum($refund), 'Erstattung');
        self::assertSame($this->previewChanges(), $this->realTick());
    }

    public function test_preview_leaves_no_overflow_notice_and_keeps_earlier_ones(): void
    {
        $home = $this->home();
        $mine = $this->addBuilding($home, BuildingType::IRON_MINE, 3);
        $mine->recordPaidLevel();
        $mine->recordPaidLevel();
        $mine->startDemolition($this->clock->now()->modify('+600 seconds'));
        // Volles Schüttgutlager: die Erstattung verfällt beim Tick.
        $this->fill($home, ResourceType::COAL);
        $this->save();
        $ledger = self::getContainer()->get(StockLedger::class);
        $ledger->pullOverflow();
        $ledger->credit($this->home(), ResourceType::IRON_ORE, 7, $this->clock->now());
        $earlier = $ledger->pullOverflow();
        self::assertNotEmpty($earlier);
        $ledger->credit($this->home(), ResourceType::IRON_ORE, 7, $this->clock->now());

        $this->previewChanges();
        $this->previewChanges();

        self::assertEquals($earlier, $ledger->pullOverflow());
        // Der Tick selbst verwirft wirklich etwas, sonst bewiese das Obige nichts.
        $this->realTick();
        self::assertNotEmpty($ledger->pullOverflow());
    }

    public function test_preview_changes_neither_entities_nor_database(): void
    {
        $this->buildBusyPlanet();
        $before = $this->dump();
        $player = self::getContainer()->get(PlayerRepository::class)->find($this->playerId);

        self::getContainer()->get(PlayerStatusService::class)->getStatus($this->playerId);

        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();
        self::assertSame([], $unitOfWork->getScheduledEntityInsertions());
        self::assertSame([], $unitOfWork->getScheduledEntityUpdates());
        self::assertSame([], $unitOfWork->getScheduledEntityDeletions());
        self::assertSame([], $unitOfWork->getScheduledCollectionUpdates());
        self::assertSame([], $unitOfWork->getScheduledCollectionDeletions());
        self::assertCount(1, $player->getPlanets());
        $this->em->flush();
        self::assertSame($before, $this->dump());
    }

    public function test_the_following_tick_is_the_same_with_and_without_preview(): void
    {
        $this->buildBusyPlanet();
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(900);
        $without = $this->comparable($this->dump());

        $this->restore($save, $start);
        $this->previewChanges();
        $this->advance(900);

        self::assertSame($without, $this->comparable($this->dump()));
        self::assertNotSame($this->comparable($save)['resources'], $without['resources']);
    }

    private function buildBusyPlanet(): void
    {
        $home = $this->home();
        $this->buildEconomy($home);
        $this->addBuilding($home, BuildingType::RECYCLING_PLANT, 3);
        $home->ensureResource(ResourceType::DEBRIS_HIGH)->setAmount(20);
        $mine = $this->addBuilding($home, BuildingType::COPPER_MINE, 2);
        $mine->recordPaidLevel();
        $mine->startDemolition($this->clock->now()->modify('+600 seconds'));
        $this->save();
    }

    /** Mine, Kohlemine, Hütte, drei Versorger, genug Strom und Arbeiter. */
    private function buildEconomy(Planet $planet): void
    {
        $this->addBuilding($planet, BuildingType::HUB, 10);
        $planet->getPopulation()->grow(100); // T-271: genug Arbeiter
        $this->addBuilding($planet, BuildingType::IRON_MINE, 3);
        $this->addBuilding($planet, BuildingType::COAL_MINE, 1);
        $this->addBuilding($planet, BuildingType::IRON_SMELTER, 1);
        $this->addBuilding($planet, BuildingType::WATER_RECLAIMER, 2);
        $this->addBuilding($planet, BuildingType::AGRI_DOME, 2);
        $this->addBuilding($planet, BuildingType::ATMOSPHERIC_PROCESSOR, 1);
    }

    private function addBuilding(
        Planet $planet,
        BuildingType $type,
        int $level,
        ?DateTimeImmutable $finishedAt = null,
        bool $upgrade = false,
    ): Building {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt($finishedAt ?? new DateTimeImmutable('2000-01-01'));
        $planet->addBuilding($building, $this->clock->now());

        return $building;
    }

    private function removeBuilding(BuildingType $type): void
    {
        $home = $this->home();
        foreach ($home->getBuildings()->toArray() as $building) {
            if ($building->getType() === $type) {
                $home->getBuildings()->removeElement($building);
            }
        }
        $this->save();
    }

    private function fill(Planet $planet, ResourceType $type): void
    {
        $stock = $planet->ensureResource($type);
        $now = $this->clock->now();
        $stock->setAmount($stock->getAmount() + $planet->physicalRoom($type, $now));
        self::assertSame(0, $planet->maxAddableQuantity($type, 1, $now));
    }

    private function claimSecondPlanet(): Planet
    {
        $player = self::getContainer()->get(PlayerRepository::class)->find($this->playerId);
        foreach (self::getContainer()->get(PlanetRepository::class)->findAll() as $candidate) {
            if ($candidate->getPlayer() === null) {
                $player->claimPlanet($candidate);
                $candidate->getPopulation()->grow(60);
                $candidate->ensureResource(ResourceType::WATER)->setAmount(200);
                $candidate->ensureResource(ResourceType::FOOD)->setAmount(200);

                return $candidate;
            }
        }
        self::fail('Kein freier Planet.');
    }

    private function save(): void
    {
        $this->em->flush();
        $this->em->clear();
    }

    private function home(): Planet
    {
        return self::getContainer()->get(PlanetRepository::class)->findOneBy(['isHomePlanet' => true]);
    }

    private function limitOf(ResourceType $type): StorageLimitStatus
    {
        foreach (self::getContainer()->get(PlayerStatusService::class)->getStatus($this->playerId)->planets as $planet) {
            if ($planet->id !== $this->homeId) {
                continue;
            }
            foreach ($planet->storageLimits as $limit) {
                if ($limit->resource === $type) {
                    return $limit;
                }
            }
        }
        self::fail('Rohstoff fehlt im Status.');
    }

    /** @return array<string, array<string, int>> Planet-ID => Rohstoff => Änderung laut Anzeige */
    private function previewChanges(): array
    {
        $changes = [];
        foreach (self::getContainer()->get(PlayerStatusService::class)->getStatus($this->playerId)->planets as $planet) {
            foreach ($planet->storageLimits as $limit) {
                $changes[$planet->id][$limit->resource->value] = $limit->changePerTick;
            }
        }
        ksort($changes);

        return $changes;
    }

    /** @return array<string, array<string, int>> Planet-ID => Rohstoff => Änderung durch den ausgeführten Tick */
    private function realTick(): array
    {
        $before = $this->amounts();
        $this->advance(900);
        $changes = [];
        foreach ($this->amounts() as $planetId => $amounts) {
            foreach ($amounts as $type => $amount) {
                $changes[$planetId][$type] = $amount - $before[$planetId][$type];
            }
        }

        return $changes;
    }

    private function advance(int $seconds): void
    {
        $result = self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
        self::assertSame(1, $result->ticksProcessed);
        $this->em->clear();
    }

    /** @return array<string, array<string, int>> */
    private function amounts(): array
    {
        $this->em->clear();
        $amounts = [];
        foreach (self::getContainer()->get(PlayerRepository::class)->find($this->playerId)->getPlanets() as $planet) {
            foreach (ResourceType::cases() as $type) {
                $amounts[(string) $planet->getId()][$type->value] = $planet->getResourceAmount($type);
            }
        }
        ksort($amounts);
        $this->em->clear();

        return $amounts;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function dump(): array
    {
        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        sort($tables);
        $dump = [];
        foreach ($tables as $table) {
            $dump[$table] = $connection->fetchAllAssociative('SELECT * FROM ' . $table);
        }

        return $dump;
    }

    /** @param array<string, list<array<string, mixed>>> $dump */
    private function restore(array $dump, DateTimeImmutable $now): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('PRAGMA foreign_keys = OFF');
        foreach ($dump as $table => $rows) {
            $connection->executeStatement('DELETE FROM ' . $table);
            foreach ($rows as $row) {
                $connection->insert($table, $row);
            }
        }
        $this->em->clear();
        $this->clock->reset($now);
    }

    /**
     * Ohne die zufälligen IDs neu angelegter Zeilen.
     *
     * @param array<string, list<array<string, mixed>>> $dump
     *
     * @return array<string, list<string>>
     */
    private function comparable(array $dump): array
    {
        $result = [];
        foreach ($dump as $table => $rows) {
            $result[$table] = array_map(static function (array $row) use ($table): string {
                if (in_array($table, ['resources', 'player_system_discoveries', 'pois'], true)) {
                    unset($row['id']);
                }

                return json_encode($row, JSON_THROW_ON_ERROR);
            }, $rows);
            sort($result[$table]);
        }

        return $result;
    }
}
