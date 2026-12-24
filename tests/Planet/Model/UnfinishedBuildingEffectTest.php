<?php

declare(strict_types=1);

namespace App\Tests\Planet\Model;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * T-236: Nur fertige Gebäude wirken. Ein Ausbau wirkt mit der alten Stufe weiter.
 */
final class UnfinishedBuildingEffectTest extends TestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-01-01 12:00:00');
    }

    public function test_warehouse_under_construction_adds_no_capacity(): void
    {
        $planet = $this->planetWith(BuildingType::WAREHOUSE, 1, '+1 hour');

        self::assertSame(5000, $planet->getStorageVolumeCapacity($this->now));
    }

    public function test_finished_warehouse_adds_capacity(): void
    {
        $planet = $this->planetWith(BuildingType::WAREHOUSE, 1, '-1 second');

        self::assertSame(5500, $planet->getStorageVolumeCapacity($this->now));
    }

    public function test_warehouse_being_upgraded_keeps_old_capacity(): void
    {
        $planet = $this->planetWith(BuildingType::WAREHOUSE, 3, '+1 hour');

        self::assertSame(6000, $planet->getStorageVolumeCapacity($this->now));
    }

    private function planetWith(BuildingType $type, int $level, string $finishedIn): Planet
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt($this->now->modify($finishedIn));
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding($building, $this->now);

        return $planet;
    }
}
