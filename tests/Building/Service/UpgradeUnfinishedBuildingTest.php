<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Exception\BuildingNotInProgressException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\InsufficientPopulationException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

final class UpgradeUnfinishedBuildingTest extends IntegrationTestCase
{
    /** Regression T-232: build, upgrade at once, cancel used to yield a finished building for free. */
    public function test_build_upgrade_cancel_does_not_finish_the_building(): void
    {
        [$bus, $planetId] = $this->startPlanet();

        $building = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER));
        try {
            $bus->dispatch(new UpgradeBuildingCommand($planetId, $building->getId()));
            $bus->dispatch(new CancelBuildCommand($planetId, $building->getId()));
        } catch (\DomainException) {
            // rejection is the fix
        }

        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);
        $now = self::getContainer()->get(AdjustableClock::class)->now();
        foreach ($planet->getBuildings() as $b) {
            if ($b->getId()->equals($building->getId())) {
                self::assertSame(1, $b->getLevel());
                self::assertFalse($b->isReady($now), 'Building must not be finished without waiting');

                return;
            }
        }
        self::fail('Building vanished');
    }

    public function test_rejected_upgrade_of_a_new_build_changes_nothing(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $id = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER))->getId();

        $this->assertRejectedWithoutChange($bus, $planetId, $id);
    }

    public function test_rejected_upgrade_of_a_running_upgrade_changes_nothing_and_cancel_restores_the_level(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $id = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER))->getId();
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(86_400);
        $bus->dispatch(new UpgradeBuildingCommand($planetId, $id));

        $this->assertRejectedWithoutChange($bus, $planetId, $id);

        $building = $bus->dispatch(new CancelBuildCommand($planetId, $id));
        self::assertSame(1, $building->getLevel());
    }

    public function test_upgrade_with_full_queue_is_rejected_without_change(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $mine = $this->levelOneMine($planetId);
        $this->giveIron($planetId, 1000);
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $bus->dispatch(new BuildBuildingCommand($planetId, $type));
        }

        // Mine is finished and affordable: only the queue can reject it.
        $this->assertRejectedWithoutChange($bus, $planetId, $mine, BuildQueueFullException::class);
    }

    public function test_upgrade_missing_the_second_resource_is_rejected_without_debiting_the_first(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        // HUB L1->L2 costs iron (in stock) and coal (start stock 0).
        $hub = $this->startBuilding($planetId, BuildingType::HUB);

        $this->assertRejectedWithoutChange($bus, $planetId, $hub, InsufficientResourcesException::class);
    }

    public function test_upgrade_without_free_population_is_rejected_without_debiting_resources(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $mine = $this->levelOneMine($planetId);
        $population = self::getContainer()->get(PlanetRepository::class)->find($planetId)->getPopulation();
        $population->assign($population->getFree() - 4); // T-304: jede Stufe braucht 5
        $this->em->flush();

        $this->assertRejectedWithoutChange($bus, $planetId, $mine, InsufficientPopulationException::class);
    }

    public function test_upgrade_of_an_unknown_building_is_rejected_without_change(): void
    {
        [$bus, $planetId] = $this->startPlanet();

        $this->assertRejectedWithoutChange($bus, $planetId, BuildingId::generate(), BuildingNotFoundException::class);
    }

    public function test_cancel_of_a_new_build_finishes_nothing_early(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $clock = self::getContainer()->get(AdjustableClock::class);
        $other = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::AGRI_DOME))->getId();
        $cancelled = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER))->getId();
        $otherBefore = $this->state($planetId)[(string) $other];

        $bus->dispatch(new CancelBuildCommand($planetId, $cancelled));

        $state = $this->state($planetId);
        self::assertArrayNotHasKey((string) $cancelled, $state);
        self::assertSame($otherBefore, $state[(string) $other]);
        self::assertGreaterThan($clock->now()->getTimestamp(), $state[(string) $other][1]);
        $clock->advanceSeconds(86_400);
        self::assertArrayNotHasKey((string) $cancelled, $this->state($planetId));
    }

    public function test_cancel_of_an_upgrade_never_completes_it_and_cannot_be_repeated(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $clock = self::getContainer()->get(AdjustableClock::class);
        $mine = $this->levelOneMine($planetId);
        $other = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::AGRI_DOME))->getId();
        $bus->dispatch(new UpgradeBuildingCommand($planetId, $mine));
        $otherBefore = $this->state($planetId)[(string) $other];

        $bus->dispatch(new CancelBuildCommand($planetId, $mine));

        $after = $this->state($planetId);
        self::assertSame([1, null], array_slice($after[(string) $mine], 0, 2));
        self::assertSame($otherBefore, $after[(string) $other]);
        try {
            $bus->dispatch(new CancelBuildCommand($planetId, $mine));
            self::fail('Second cancel must be rejected.');
        } catch (BuildingNotInProgressException) {
        }
        self::assertSame($after, $this->state($planetId));

        $clock->advanceSeconds(86_400);
        self::assertSame(1, $this->state($planetId)[(string) $mine][0], 'Cancelled upgrade must never arrive');
    }

    public function test_upgrade_is_possible_exactly_when_the_running_job_finishes(): void
    {
        [$bus, $planetId] = $this->startPlanet();
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->giveIron($planetId, 1000); // start stock does not cover two upgrades
        $id = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER))->getId();

        // First round waits for the new build, second for the upgrade.
        foreach ([2, 3] as $level) {
            $finishedAt = $this->state($planetId)[(string) $id][1];
            $clock->reset($clock->now()->setTimestamp($finishedAt - 1));
            $this->assertRejectedWithoutChange($bus, $planetId, $id);

            $clock->advanceSeconds(1);
            self::assertSame($level, $bus->dispatch(new UpgradeBuildingCommand($planetId, $id))->getLevel());
        }
    }

    /** Die Start-Mine auf Stufe 1 gesenkt: ihr Ausbau ist bezahlbar. */
    private function levelOneMine(PlanetId $planetId): BuildingId
    {
        $id = $this->startBuilding($planetId, BuildingType::IRON_MINE);
        foreach (self::getContainer()->get(PlanetRepository::class)->find($planetId)->getBuildings() as $b) {
            if ($b->getId()->equals($id)) {
                $b->setLevel(1);
            }
        }
        $this->em->flush();

        return $id;
    }

    private function giveIron(PlanetId $planetId, int $amount): void
    {
        self::getContainer()->get(PlanetRepository::class)->find($planetId)
            ->getResource(ResourceType::IRON_ORE)->setAmount($amount);
        $this->em->flush();
    }

    private function startBuilding(PlanetId $planetId, BuildingType $type): BuildingId
    {
        foreach (self::getContainer()->get(PlanetRepository::class)->find($planetId)->getBuildings() as $b) {
            if ($b->getType() === $type) {
                return $b->getId();
            }
        }
        self::fail('No start building ' . $type->value);
    }

    /** @param class-string<\Throwable> $exception */
    private function assertRejectedWithoutChange(
        CommandBusInterface $bus,
        PlanetId $planetId,
        BuildingId $id,
        string $exception = BuildingUnderConstructionException::class,
    ): void {
        $before = $this->state($planetId);
        try {
            $bus->dispatch(new UpgradeBuildingCommand($planetId, $id));
            self::fail('Upgrade must be rejected with ' . $exception);
        } catch (\DomainException|\RuntimeException $e) {
            self::assertInstanceOf($exception, $e);
        }
        self::assertSame($before, $this->state($planetId));
    }

    /** @return array<string, mixed> */
    private function state(PlanetId $planetId): array
    {
        $this->em->clear();
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);
        $population = $planet->getPopulation();
        $state = ['population' => [$population->getTotal(), $population->getAssigned(), $population->getCap()]];
        foreach ($planet->getResources() as $resource) {
            $state[$resource->getType()->value] = $resource->getAmount();
        }
        foreach ($planet->getBuildings() as $b) {
            $state[(string) $b->getId()] = [$b->getLevel(), $b->getFinishedAt()?->getTimestamp(), $b->getCurrentHp()];
        }
        ksort($state);

        return $state;
    }

    /** @return array{CommandBusInterface, PlanetId} */
    private function startPlanet(): array
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        self::getContainer()->get(FactionSeedService::class)->seed();
        $planetId = PlanetId::generate();
        $bus->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $planetId));

        return [$bus, $planetId];
    }
}
