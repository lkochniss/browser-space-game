<?php

declare(strict_types=1);

namespace App\Tests\Planet\Model;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use PHPUnit\Framework\TestCase;

/**
 * T-257: Lagervolumen in m³ je Lagerart.
 */
final class StorageCapacityTest extends TestCase
{
    public function test_empty_planet_has_base_volume(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());

        self::assertSame([2100, 1000, 2520, 5000, 2000], array_map($planet->getStorageVolumeCapacity(...), StorageKind::cases()));
        self::assertSame([2100, 1000, 2520, 5000, 2000], array_map($planet->getStorageVolumeFree(...), StorageKind::cases()));
        self::assertSame([0, 0, 0, 0, 0], array_map($planet->getStorageVolumeUsed(...), StorageKind::cases()));
    }

    public function test_depot_l1_adds_1000(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, 1));

        self::assertSame(6000, $planet->getStorageVolumeCapacity(StorageKind::BULK));
    }

    public function test_depot_l3_stacks(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, 3));

        self::assertSame(8000, $planet->getStorageVolumeCapacity(StorageKind::BULK));
    }

    public function test_each_hq_level_adds_bulk_and_warehouse_volume(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HQ, 2));

        self::assertSame([2100, 1000, 2520, 33_000, 3000], array_map($planet->getStorageVolumeCapacity(...), StorageKind::cases()));
    }

    public function test_iron_mine_adds_50(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, 1));

        self::assertSame(5050, $planet->getStorageVolumeCapacity(StorageKind::BULK));
    }

    public function test_hub_contributes_zero_volume(): void
    {
        // T-172: HUB ist reines Wohngebäude, kein Storage
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 5));

        self::assertSame(5000, $planet->getStorageVolumeCapacity(StorageKind::BULK));
    }

    public function test_volume_used_sums_resources_via_multi(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 100));    // 100 × 2.0 = 200
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 50));         // 50  × 1.8 = 90
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, 200));       // 200 × 1.0 = 200

        self::assertSame(290, $planet->getStorageVolumeUsed(StorageKind::BULK));
        self::assertSame(200, $planet->getStorageVolumeUsed(StorageKind::WATER_TANK));
    }

    public function test_population_takes_no_storage(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->getPopulation()->grow(50);

        self::assertSame([0, 0, 0, 0, 0], array_map($planet->getStorageVolumeUsed(...), StorageKind::cases()));
    }

    public function test_can_add_item_when_room_available(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());

        // Base 5000 m³, IRON_ORE = 2 m³ → 2500 Einheiten max
        self::assertSame(100, $planet->maxAddableQuantity(ResourceType::IRON_ORE, 100));
    }

    public function test_max_addable_clamps_to_available_volume(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, 1));

        // 6000 m³ frei → IRON_ORE (2 m³): max 3000
        self::assertSame(3000, $planet->maxAddableQuantity(ResourceType::IRON_ORE, 999999));
    }

    public function test_can_add_item_false_when_full(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        // Belege das gesamte Volumen mit IRON_ORE (5000 / 2.0 = 2500)
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 2500));

        self::assertSame(0, $planet->getStorageVolumeFree(StorageKind::BULK));
        self::assertSame(0, $planet->maxAddableQuantity(ResourceType::IRON_ORE, 1));
    }
}
