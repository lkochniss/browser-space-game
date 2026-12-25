<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Service\BuildingDurationConfig;
use App\Building\ValueObject\BuildingType;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BuildingDurationConfigTest extends TestCase
{
    /**
     * @return array<string, array{BuildingType, int}>
     */
    public static function baseDurationProvider(): array
    {
        return [
            'iron_mine'      => [BuildingType::IRON_MINE,       10],
            'coal_mine'      => [BuildingType::COAL_MINE,       10],
            'uranium_mine'   => [BuildingType::URANIUM_MINE,    10],
            'hq'             => [BuildingType::HQ,              120],
            'hub'            => [BuildingType::HUB,             30],
            'iron_smelter'   => [BuildingType::IRON_SMELTER,    60],
            'shipyard'       => [BuildingType::SHIPYARD,        120],
            'probe_lab'      => [BuildingType::PROBE_LAB,       60],
            // T-177: 6 T-061 Storage-Buildings konsolidiert zu WAREHOUSE
            'warehouse'      => [BuildingType::DEPOT,       30],
        ];
    }

    #[DataProvider('baseDurationProvider')]
    public function test_initial_build_duration(BuildingType $type, int $expectedSeconds): void
    {
        $config = new BuildingDurationConfig();
        self::assertSame($expectedSeconds, $config->getDurationSeconds($type));
    }

    public function test_upgrade_l1_triples_duration(): void
    {
        $config = new BuildingDurationConfig();
        // IRON_MINE: 10s × 3 = 30s
        self::assertSame(30, $config->getDurationSeconds(BuildingType::IRON_MINE, currentLevel: 1));
    }

    public function test_upgrade_l5_uses_243x_multiplier(): void
    {
        $config = new BuildingDurationConfig();
        // HQ: 120s × 243 = 29160s, noch unter 3600 × 32
        self::assertSame(29160, $config->getDurationSeconds(BuildingType::HQ, currentLevel: 5));
    }

    public function test_negative_level_throws(): void
    {
        $config = new BuildingDurationConfig();
        $this->expectException(LogicException::class);
        $config->getDurationSeconds(BuildingType::IRON_MINE, currentLevel: -1);
    }
}
