<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Fleet\Service\FleetMovementConfig;
use PHPUnit\Framework\TestCase;

final class FleetMovementConfigTest extends TestCase
{
    public function test_intra_system_baseline(): void
    {
        $config = new FleetMovementConfig();

        self::assertSame(2, $config->getBaseSupplies(0));
        self::assertSame(240.0, $config->exactSeconds($config->getBaseSupplies(0), 1.0));
    }

    public function test_inter_system_baseline(): void
    {
        $config = new FleetMovementConfig();

        // T-333: 24 Vorrat und 48 min je Schritt
        self::assertSame(24, $config->getBaseSupplies(1));
        self::assertSame(5760.0, $config->exactSeconds($config->getBaseSupplies(2), 1.0));
        self::assertSame(4800.0, $config->exactSeconds($config->getBaseSupplies(1), 0.6));
    }

    public function test_slow_fleet_takes_longer(): void
    {
        $config = new FleetMovementConfig();

        // TRANSPORT_LARGE (0.6) → 240 / 0.6 = 400
        self::assertSame(400.0, $config->exactSeconds($config->getBaseSupplies(0), 0.6));
    }

    public function test_fast_fleet_takes_less(): void
    {
        $config = new FleetMovementConfig();

        // TRANSPORT_SMALL (1.2) → 240 / 1.2 = 200
        self::assertSame(200.0, $config->exactSeconds($config->getBaseSupplies(0), 1.2));
    }

    public function test_minimum_duration_60s(): void
    {
        $config = new FleetMovementConfig();

        // Mit unrealistisch hoher Speed darf Duration nicht unter 60s fallen.
        self::assertSame(60.0, $config->exactSeconds($config->getBaseSupplies(0), 100.0));
    }

    public function test_zero_or_negative_speed_defaults_to_one(): void
    {
        $config = new FleetMovementConfig();

        self::assertSame(240.0, $config->exactSeconds($config->getBaseSupplies(0), 0.0));
        self::assertSame(240.0, $config->exactSeconds($config->getBaseSupplies(0), -2.0));
    }
}
