<?php

declare(strict_types=1);

namespace App\Tests\Resource\Service;

use App\Planet\ValueObject\PlanetType;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\ValueObject\ResourceType;
use PHPUnit\Framework\TestCase;

/** T-325: Gleitkommareste dürfen den Bedarf nicht aufrunden. */
class PopulationDemandRoundingTest extends TestCase
{
    public function testWholeDemandStaysWhole(): void
    {
        $config = new PopulationConsumptionConfig();

        foreach ([ResourceType::WATER, ResourceType::FOOD] as $resource) {
            self::assertSame(15, $config->getDemandPerTick($resource, PlanetType::DESERT, 100));
        }
    }

    public function testRealFractionIsStillRoundedUp(): void
    {
        $config = new PopulationConsumptionConfig();

        self::assertSame(16, $config->getDemandPerTick(ResourceType::WATER, PlanetType::DESERT, 101));
    }
}
