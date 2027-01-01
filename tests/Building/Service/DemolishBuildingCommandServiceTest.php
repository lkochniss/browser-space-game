<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingBeingDemolishedException;
use App\Building\Exception\BuildingNotDemolishableException;
use App\Building\Exception\BuildingNotInProgressException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\DemolitionRefund;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StockOverflow;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tick\Processor\ConstructionCompletionProcessor;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-261: Gebäude abreißen, vom echten Spielstart aus. */
final class DemolishBuildingCommandServiceTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Planet $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        self::getContainer()->get(FactionSeedService::class)->seed();
        $planetId = PlanetId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $planetId));
        $this->planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount(600);
        $this->planet->ensureResource(ResourceType::COAL)->setAmount(300);
        BulkShares::set($this->planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $this->em->flush();
    }

    public function test_demolition_takes_half_the_build_time_and_frees_slot_and_population(): void
    {
        $slots = $this->planet->getBuildingSlotsUsed();
        $assigned = $this->planet->getPopulation()->getAssigned();
        $start = $this->clock->now();
        $hub = $this->build(BuildingType::HUB);
        $buildSeconds = $hub->getFinishedAt()->getTimestamp() - $start->getTimestamp();
        $this->finishJobs();

        $now = $this->clock->now();
        $this->demolish($hub);
        $seconds = $hub->getDemolishAt()->getTimestamp() - $now->getTimestamp();
        self::assertEqualsWithDelta($buildSeconds / 2, $seconds, 1);

        $this->clock->advanceSeconds($seconds - 1);
        $this->complete();
        self::assertSame($slots + BuildingType::HUB->getSlotSize(), $this->planet->getBuildingSlotsUsed());
        // T-285: der HUB bindet niemanden
        self::assertSame($assigned, $this->planet->getPopulation()->getAssigned());

        $this->clock->advanceSeconds(1);
        $this->complete();
        self::assertSame($slots, $this->planet->getBuildingSlotsUsed());
        self::assertSame($assigned, $this->planet->getPopulation()->getAssigned());
        $this->em->clear();
        self::assertNull($this->em->find(Building::class, $hub->getId()));
    }

    public function test_demolished_building_has_no_effect_while_it_is_torn_down(): void
    {
        $mine = $this->mineNextToASecondOne();
        $power = $this->planet->getPowerConsumed($this->clock->now());

        $this->demolish($mine);

        self::assertSame(0, $mine->getEffectiveLevel($this->clock->now()));
        self::assertLessThan($power, $this->planet->getPowerConsumed($this->clock->now()));
        self::assertSame(1, $this->planet->countActiveBuildJobs($this->clock->now()));
    }

    public function test_half_of_all_paid_levels_is_refunded(): void
    {
        $iron = $this->iron();
        $coal = $this->coal();
        $hub = $this->build(BuildingType::HUB); // 50 Eisen, 25 Kohle
        $this->finishJobs();
        $this->bus->dispatch(new UpgradeBuildingCommand($this->planet->getId(), $hub->getId())); // 75 / 38
        $this->finishJobs();

        $this->demolish($hub);
        $this->finishJobs();

        self::assertSame($iron - 125 + 62, $this->iron());
        self::assertSame($coal - 63 + 31, $this->coal());
    }

    public function test_free_start_levels_and_cancelled_upgrades_refund_nothing(): void
    {
        $this->build(BuildingType::HUB);
        $this->finishJobs();
        $iron = $this->iron();
        $assigned = $this->planet->getPopulation()->getAssigned();
        $start = $this->find(BuildingType::HUB);
        $this->bus->dispatch(new UpgradeBuildingCommand($this->planet->getId(), $start->getId()));
        $this->bus->dispatch(new CancelBuildCommand($this->planet->getId(), $start->getId()));
        $afterCancel = $this->iron();
        self::assertLessThan($iron, $afterCancel);

        $this->demolish($start);
        $this->finishJobs();

        self::assertSame($afterCancel, $this->iron());
        self::assertSame($assigned, $this->planet->getPopulation()->getAssigned());
    }

    public function test_stock_over_the_smaller_capacity_expires_and_is_reported(): void
    {
        $depot = $this->build(BuildingType::DEPOT, StorageKind::BULK);
        $this->finishJobs();
        BulkShares::set($this->planet, [ResourceType::IRON_ORE->value => 100]);
        $full = $this->planet->maxAddableQuantity(ResourceType::IRON_ORE, 1_000_000, $this->clock->now()) + $this->iron();
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount($full);
        $this->em->flush();
        $capacity = $this->planet->getStorageVolumeCapacity(StorageKind::BULK, $this->clock->now());

        $stock = self::getContainer()->get(StockLedger::class);
        $stock->pullOverflow();

        $this->demolish($depot);
        self::assertSame($full, $this->iron());
        $this->finishJobs();

        self::assertLessThan($capacity, $this->planet->getStorageVolumeCapacity(StorageKind::BULK, $this->clock->now()));
        self::assertLessThan($full, $this->iron());
        $left = $this->planet->getStorageVolumeCapacity(StorageKind::BULK, $this->clock->now())
            - $this->planet->getStorageVolumeUsed(StorageKind::BULK);
        // Nur so viel verfällt wie nötig: es bleibt weniger frei als eine Einheit Eisen (2 m³).
        self::assertGreaterThanOrEqual(0, $left);
        self::assertLessThan(2, $left);
        $lost = array_sum(array_map(static fn (StockOverflow $o): int => $o->resource === ResourceType::IRON_ORE ? $o->amount : 0, $stock->pullOverflow()));
        self::assertSame($full - $this->iron() + 50, $lost);
    }

    public function test_build_and_demolish_loop_never_gains_resources(): void
    {
        $iron = $this->iron();
        $coal = $this->coal();
        for ($i = 0; $i < 3; ++$i) {
            $hub = $this->build(BuildingType::HUB);
            $this->finishJobs();
            $this->demolish($hub);
            $this->finishJobs();
            self::assertSame($iron - 25 * ($i + 1), $this->iron());
            self::assertSame($coal - 13 * ($i + 1), $this->coal());
        }
    }

    /** T-364: Mit den alten Kosten (je Stufe × 2) bezahlte Stufen geben höchstens die Hälfte davon zurück. */
    public function test_levels_paid_before_the_cheaper_costs_refund_less_than_was_paid(): void
    {
        $refund = new DemolitionRefund();
        foreach (BuildingType::cases() as $type) {
            $base = (new BuildingCostConfig())->getCost($type, 0)->resources;
            // Basis der alten Ausbauten (× 2^Stufe); nur das Forschungslabor hat eine eigene.
            $upgradeBase = $type === BuildingType::RESEARCH_LAB
                ? [ResourceType::IRON_ORE->value => 200, ResourceType::SILICON->value => 100, ResourceType::COPPER_ORE->value => 50]
                : $base;
            $building = Building::createNewBuilding($type, $type === BuildingType::DEPOT ? StorageKind::BULK : null);
            $building->recordPaidLevel();
            for ($level = 1; $level <= 8; ++$level) {
                foreach ($refund->of($building)->resources as $resource => $amount) {
                    $paid = ($base[$resource] ?? 0) + ($upgradeBase[$resource] ?? 0) * (2 ** $level - 2);
                    self::assertLessThanOrEqual($paid / 2, $amount, "$type->value $level $resource");
                }
                $building->raiseLevel($type === BuildingType::DEPOT ? StorageKind::BULK : null);
                $building->recordPaidLevel();
            }
        }
    }

    /** @return iterable<string, array{BuildingType}> */
    public static function protectedTypes(): iterable
    {
        yield 'HQ' => [BuildingType::HQ];
        yield 'letzter HUB' => [BuildingType::HUB];
        yield 'letzte Eisenmine' => [BuildingType::IRON_MINE];
    }

    #[DataProvider('protectedTypes')]
    public function test_hq_last_hub_and_last_iron_mine_are_refused(BuildingType $type): void
    {
        $this->assertRefused($this->find($type), BuildingNotDemolishableException::class);
    }

    public function test_a_hub_under_construction_does_not_replace_the_last_hub(): void
    {
        $start = $this->find(BuildingType::HUB);
        $this->build(BuildingType::HUB);

        $this->assertRefused($start, BuildingNotDemolishableException::class);
    }

    public function test_the_second_of_two_hubs_is_the_last_one_while_the_first_is_torn_down(): void
    {
        $start = $this->find(BuildingType::HUB);
        $second = $this->build(BuildingType::HUB);
        $this->finishJobs();
        $this->demolish($start);

        $this->assertRefused($second, BuildingNotDemolishableException::class);
    }

    public function test_a_building_under_construction_or_upgrade_cannot_be_demolished(): void
    {
        $depot = $this->build(BuildingType::DEPOT, StorageKind::BULK);
        $this->assertRefused($depot, BuildingUnderConstructionException::class);

        $this->finishJobs();
        $this->bus->dispatch(new UpgradeBuildingCommand($this->planet->getId(), $depot->getId(), StorageKind::BULK));
        $this->assertRefused($depot, BuildingUnderConstructionException::class);
    }

    public function test_a_demolition_cannot_be_repeated_upgraded_or_cancelled(): void
    {
        $mine = $this->mineNextToASecondOne();
        $this->demolish($mine);

        $this->assertRefused($mine, BuildingBeingDemolishedException::class);
        $id = $this->planet->getId();
        $this->assertNothingChanges($mine, BuildingBeingDemolishedException::class, fn () => $this->bus->dispatch(new UpgradeBuildingCommand($id, $mine->getId())));
        $this->assertNothingChanges($mine, BuildingNotInProgressException::class, fn () => $this->bus->dispatch(new CancelBuildCommand($id, $mine->getId())));
    }

    public function test_demolition_needs_a_free_queue_slot(): void
    {
        $mine = $this->mineNextToASecondOne();
        for ($i = 0; $i < 3; ++$i) {
            $this->build(BuildingType::DEPOT, StorageKind::BULK);
        }

        $this->assertRefused($mine, BuildQueueFullException::class);
    }

    /** Die Start-Eisenmine, abreißbar, weil eine zweite fördert. */
    private function mineNextToASecondOne(): Building
    {
        $mine = $this->find(BuildingType::IRON_MINE);
        $this->build(BuildingType::IRON_MINE);
        $this->finishJobs();

        return $mine;
    }

    /** @param class-string<DomainException> $exception */
    private function assertRefused(Building $building, string $exception): void
    {
        $this->assertNothingChanges($building, $exception, fn () => $this->demolish($building));
    }

    /** @param class-string<DomainException> $exception */
    private function assertNothingChanges(Building $building, string $exception, callable $action): void
    {
        $state = fn (): array => [
            $building->getLevel(),
            $building->getDemolishAt(),
            $building->getFinishedAt(),
            $this->iron(),
            $this->coal(),
            $this->planet->getPopulation()->getAssigned(),
            $this->planet->getBuildings()->count(),
        ];
        $before = $state();
        try {
            $action();
            self::fail('expected ' . $exception);
        } catch (DomainException $e) {
            self::assertInstanceOf($exception, $e);
        }
        self::assertSame($before, $state());
    }

    private function build(BuildingType $type, ?StorageKind $kind = null): Building|BuildOrder
    {
        return $this->bus->dispatch(new BuildBuildingCommand($this->planet->getId(), $type, $kind));
    }

    private function demolish(Building $building): void
    {
        $this->bus->dispatch(new DemolishBuildingCommand($this->planet->getId(), $building->getId()));
    }

    private function complete(): void
    {
        self::getContainer()->get(ConstructionCompletionProcessor::class)->process($this->planet, $this->clock->now());
        $this->em->flush();
    }

    private function finishJobs(): void
    {
        $this->clock->advanceSeconds(99999);
        $this->complete();
    }

    private function find(BuildingType $type): Building
    {
        foreach ($this->planet->getBuildings() as $building) {
            if ($building->getType() === $type) {
                return $building;
            }
        }
        self::fail('no ' . $type->value);
    }

    private function iron(): int
    {
        return $this->planet->getResourceAmount(ResourceType::IRON_ORE);
    }

    private function coal(): int
    {
        return $this->planet->getResourceAmount(ResourceType::COAL);
    }
}
