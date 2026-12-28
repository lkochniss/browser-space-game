<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InvalidStorageKindException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/**
 * T-257: Bau und Ausbau des Depots vergrößern genau die gewählte Lagerart.
 * Reihenfolge der Kapazitäten: Wasser, Gas, Kühl, Schüttgut, Lagerhaus. Die Tests wählen nie
 * das Schüttgut, weil Stufen ohne Wahl ohnehin dorthin zählen.
 */
final class DepotStorageKindTest extends IntegrationTestCase
{
    /** Startplanet: HQ (14.000) und Eisenmine (250) zählen zum Schüttgut, das HQ (500) auch zum Lagerhaus. */
    private const START = [2100, 1000, 2520, 19250, 2500];

    private PlanetId $planetId;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->planetId = PlanetId::generate();
        $this->bus()->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $this->planetId));
        $planet = $this->planet();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(2000);
        $planet->getResource(ResourceType::COAL)->setAmount(1000);
        $this->em->flush();
    }

    public function test_build_and_each_upgrade_enlarge_exactly_the_chosen_kind(): void
    {
        self::assertSame(self::START, $this->capacities());

        $depot = $this->bus()->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::DEPOT, StorageKind::WATER_TANK));
        self::assertSame(self::START, $this->capacities(), 'im Bau wirkt das Depot nicht');
        $this->finishBuilds();
        self::assertSame([3100, 1000, 2520, 19250, 2500], $this->capacities());

        $this->bus()->dispatch(new UpgradeBuildingCommand($this->planetId, $depot->getId(), StorageKind::GAS_TANK));
        self::assertSame([3100, 1000, 2520, 19250, 2500], $this->capacities(), 'der Ausbau wirkt auf alter Stufe');
        $this->finishBuilds();

        self::assertSame([3100, 2000, 2520, 19250, 2500], $this->capacities());
        self::assertSame([StorageKind::WATER_TANK, StorageKind::GAS_TANK], $this->depot()->getStorageKinds());
    }

    public function test_cancelling_an_upgrade_takes_back_its_choice(): void
    {
        $depot = $this->bus()->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::DEPOT, StorageKind::WATER_TANK));
        $this->finishBuilds();

        $this->bus()->dispatch(new UpgradeBuildingCommand($this->planetId, $depot->getId(), StorageKind::COLD_STORAGE));
        $this->bus()->dispatch(new CancelBuildCommand($this->planetId, $depot->getId()));

        self::assertSame([3100, 1000, 2520, 19250, 2500], $this->capacities());
        self::assertSame(1, $this->depot()->getLevel());
        self::assertSame([StorageKind::WATER_TANK], $this->depot()->getStorageKinds());

        // Die abgebrochene Wahl taucht beim nächsten Ausbau nicht wieder auf
        $this->bus()->dispatch(new UpgradeBuildingCommand($this->planetId, $depot->getId(), StorageKind::WAREHOUSE));
        $this->finishBuilds();
        self::assertSame([3100, 1000, 2520, 19250, 3500], $this->capacities());
        self::assertSame([StorageKind::WATER_TANK, StorageKind::WAREHOUSE], $this->depot()->getStorageKinds());
    }

    public function test_cancelling_the_first_build_removes_the_depot_and_its_choice(): void
    {
        $depot = $this->bus()->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::DEPOT, StorageKind::GAS_TANK));

        $this->bus()->dispatch(new CancelBuildCommand($this->planetId, $depot->getId()));
        $this->finishBuilds();

        self::assertSame(self::START, $this->capacities());
        self::assertFalse($this->planet()->hasBuildingOfType(BuildingType::DEPOT));
    }

    public function test_depot_without_a_kind_is_rejected_without_changes(): void
    {
        $before = $this->snapshot();

        try {
            $this->bus()->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::DEPOT));
            self::fail('Depot ohne Lagerart darf nicht gebaut werden');
        } catch (InvalidStorageKindException) {
        }

        self::assertSame($before, $this->snapshot());
    }

    public function test_a_kind_for_another_building_is_rejected_without_changes(): void
    {
        $before = $this->snapshot();

        try {
            $this->bus()->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::HUB, StorageKind::WATER_TANK));
            self::fail('Ein HUB hat keine Lagerart');
        } catch (InvalidStorageKindException) {
        }

        self::assertSame($before, $this->snapshot());
    }

    public function test_depot_upgrade_without_a_kind_is_rejected_without_changes(): void
    {
        $depot = $this->bus()->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::DEPOT, StorageKind::WATER_TANK));
        $this->finishBuilds();
        $before = $this->snapshot();

        try {
            $this->bus()->dispatch(new UpgradeBuildingCommand($this->planetId, $depot->getId()));
            self::fail('Ausbau ohne Lagerart darf nicht starten');
        } catch (InvalidStorageKindException) {
        }

        self::assertSame($before, $this->snapshot());
    }

    /**
     * @return list<mixed>
     */
    private function snapshot(): array
    {
        $planet = $this->planet();
        $buildings = [];
        foreach ($planet->getBuildings() as $building) {
            $buildings[] = $building->getType()->value . ':' . $building->getLevel();
        }
        sort($buildings);

        return [
            $buildings,
            $planet->getResource(ResourceType::IRON_ORE)->getAmount(),
            $planet->getResource(ResourceType::COAL)->getAmount(),
            $planet->getPopulation()->getAssigned(),
        ];
    }

    private function bus(): CommandBusInterface
    {
        return self::getContainer()->get(CommandBusInterface::class);
    }

    /** Frisch aus der DB: die Wahl muss gespeichert sein. */
    private function planet(): Planet
    {
        $this->em->clear();

        return $this->em->find(Planet::class, $this->planetId);
    }

    private function depot(): Building
    {
        foreach ($this->planet()->getBuildings() as $building) {
            if ($building->getType() === BuildingType::DEPOT) {
                return $building;
            }
        }

        self::fail('Kein Depot');
    }

    /**
     * @return list<int>
     */
    private function capacities(): array
    {
        $planet = $this->planet();
        $now = self::getContainer()->get(AdjustableClock::class)->now();

        return array_map(
            static fn (StorageKind $kind): int => $planet->getStorageVolumeCapacity($kind, $now),
            StorageKind::cases(),
        );
    }

    private function finishBuilds(): void
    {
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(99999);
    }
}
