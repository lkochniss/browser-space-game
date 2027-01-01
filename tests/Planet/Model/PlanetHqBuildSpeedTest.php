<?php

declare(strict_types=1);

namespace App\Tests\Planet\Model;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-365: Das HQ gibt Bautempo statt Plätze in der Bauschlange.
 */
final class PlanetHqBuildSpeedTest extends TestCase
{
    #[DataProvider('speeds')]
    public function test_hq_speeds_up_construction_by_five_percent_per_five_levels(int $level, float $speed): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding($this->makeReadyBuilding(BuildingType::HQ, $level));

        self::assertEqualsWithDelta($speed, $planet->getHqSpeedMultiplier(new DateTimeImmutable()), 0.0001);
    }

    /** @return list<array{int, float}> */
    public static function speeds(): array
    {
        return [[1, 1.0], [4, 1.0], [5, 1.05], [9, 1.05], [10, 1.10], [14, 1.10]];
    }

    public function test_no_hq_gives_no_bonus(): void
    {
        self::assertSame(1.0, Planet::generatePlanet(PlanetId::generate())->getHqSpeedMultiplier(new DateTimeImmutable()));
    }

    public function test_hq_being_upgraded_keeps_old_bonus(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $hq = new Building(BuildingId::generate(), BuildingType::HQ, 10);
        $hq->setFinishedAt(new DateTimeImmutable('+1 hour'));
        $planet->addBuilding($hq);

        // Ausbau L9 → L10: es gilt noch L9
        self::assertEqualsWithDelta(1.05, $planet->getHqSpeedMultiplier(new DateTimeImmutable()), 0.0001);
    }

    private function makeReadyBuilding(BuildingType $type, int $level): Building
    {
        $b = new Building(BuildingId::generate(), $type, $level);
        $b->setFinishedAt(new DateTimeImmutable('-1 minute'));

        return $b;
    }
}
