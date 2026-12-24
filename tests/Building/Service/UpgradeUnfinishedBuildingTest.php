<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Tests\Integration\IntegrationTestCase;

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

    private function assertRejectedWithoutChange(CommandBusInterface $bus, PlanetId $planetId, BuildingId $id): void
    {
        $before = $this->state($planetId);
        try {
            $bus->dispatch(new UpgradeBuildingCommand($planetId, $id));
            self::fail('Upgrade of an unfinished building must be rejected.');
        } catch (BuildingUnderConstructionException) {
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
