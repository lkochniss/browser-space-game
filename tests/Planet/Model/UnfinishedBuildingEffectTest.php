<?php

declare(strict_types=1);

namespace App\Tests\Planet\Model;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $planet = $this->planetWith(BuildingType::DEPOT, 1, '+1 hour');

        self::assertSame(5000, $planet->getStorageVolumeCapacity(StorageKind::BULK, $this->now));
    }

    public function test_finished_warehouse_adds_capacity(): void
    {
        $planet = $this->planetWith(BuildingType::DEPOT, 1, '-1 second');

        self::assertSame(6000, $planet->getStorageVolumeCapacity(StorageKind::BULK, $this->now));
    }

    public function test_warehouse_being_upgraded_keeps_old_capacity(): void
    {
        $planet = $this->planetWith(BuildingType::DEPOT, 3, '+1 hour');

        self::assertSame(7000, $planet->getStorageVolumeCapacity(StorageKind::BULK, $this->now));
    }

    public function test_warehouse_finishing_exactly_now_adds_capacity(): void
    {
        $planet = $this->planetWith(BuildingType::DEPOT, 1, '+0 seconds');

        self::assertSame(6000, $planet->getStorageVolumeCapacity(StorageKind::BULK, $this->now));
    }

    /**
     * Basis 100. Ausbau L3: es wirkt L2 (weder 0 noch L3).
     *
     * @return iterable<string, array{BuildingType, int, string, int}>
     */
    public static function populationCapCases(): iterable
    {
        yield 'new hub' => [BuildingType::HUB, 1, '+1 second', 100];
        yield 'hub done now' => [BuildingType::HUB, 1, '+0 seconds', 200];
        yield 'hub upgrade' => [BuildingType::HUB, 3, '+1 second', 300];
        yield 'new hospital' => [BuildingType::HOSPITAL, 1, '+1 second', 100];
        yield 'hospital done now' => [BuildingType::HOSPITAL, 1, '+0 seconds', 120];
        yield 'hospital upgrade' => [BuildingType::HOSPITAL, 3, '+1 second', 140];
    }

    #[DataProvider('populationCapCases')]
    public function test_population_cap(BuildingType $type, int $level, string $finishedIn, int $expected): void
    {
        $planet = $this->planetWith($type, $level, $finishedIn);

        self::assertSame($expected, $planet->getPopulation()->getCap());
    }

    /**
     * @return iterable<string, array{int, string, float, float}>
     */
    public static function bonusBuildingCases(): iterable
    {
        yield 'new' => [1, '+1 second', 1.0, 1.0];
        yield 'done now' => [1, '+0 seconds', 1.02, 1.10];
        yield 'upgrade' => [3, '+1 second', 1.04, 1.21];
    }

    #[DataProvider('bonusBuildingCases')]
    public function test_cultural_center_and_construction_yard(
        int $level,
        string $finishedIn,
        float $culture,
        float $construction,
    ): void {
        $center = $this->planetWith(BuildingType::CULTURAL_CENTER, $level, $finishedIn);
        $yard = $this->planetWith(BuildingType::CONSTRUCTION_YARD, $level, $finishedIn);

        self::assertEqualsWithDelta($culture, $center->getCulturalCenterMultiplier($this->now), 0.0001);
        // Terran ohne Rohstoff-Bonus: nur das Kulturzentrum wirkt, `now` muss durchgereicht werden.
        self::assertEqualsWithDelta(
            $culture,
            $center->getEffectiveMiningMultiplier(ResourceType::IRON_ORE, $this->now),
            0.0001,
        );
        self::assertEqualsWithDelta($construction, $yard->getConstructionYardSpeedMultiplier($this->now), 0.0001);
    }

    /**
     * MEDIUM: 18 Bauplätze. Platzbonus HQ-Stufe - 1, Bautempo +5 % je 5 Stufen (T-365).
     *
     * @return iterable<string, array{int, string, int, float}>
     */
    public static function hqCases(): iterable
    {
        yield 'new' => [1, '+1 second', 18, 1.0];
        yield 'L2 to L3' => [3, '+1 second', 19, 1.0];
        yield 'L3 done now' => [3, '+0 seconds', 20, 1.0];
        yield 'L4 to L5' => [5, '+1 second', 21, 1.0];
        yield 'L5 done now' => [5, '+0 seconds', 22, 1.05];
    }

    #[DataProvider('hqCases')]
    public function test_hq_slot_and_speed_bonus(int $level, string $finishedIn, int $slots, float $speed): void
    {
        $planet = $this->planetWith(BuildingType::HQ, $level, $finishedIn);

        self::assertSame($slots, $planet->getEffectiveBuildingSlotCap($this->now));
        self::assertEqualsWithDelta($speed, $planet->getHqSpeedMultiplier($this->now), 0.0001);
    }

    /**
     * @return iterable<string, array{int, string, int}>
     */
    public static function crewCapCases(): iterable
    {
        yield 'new' => [1, '+1 second', 0];
        yield 'done now' => [1, '+0 seconds', 5];
        yield 'upgrade' => [3, '+1 second', 10];
    }

    #[DataProvider('crewCapCases')]
    public function test_crew_cap(int $level, string $finishedIn, int $expected): void
    {
        $player = new Player(PlayerId::generate());
        $player->claimPlanet($this->planetWith(BuildingType::OFFICER_QUARTERS, $level, $finishedIn));

        self::assertSame($expected, $player->getCrewCap($this->now));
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
