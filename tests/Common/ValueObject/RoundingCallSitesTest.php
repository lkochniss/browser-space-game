<?php

declare(strict_types=1);

namespace App\Tests\Common\ValueObject;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Research\Model\ResearchNode;
use App\Research\Service\ResearchDurationConfig;
use App\Resource\Model\Resource;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\ValueObject\ShipCargo;
use PHPUnit\Framework\TestCase;

/** T-325: Gleitkommareste dürfen Volumen, Ertrag und Kosten nicht um eins verschieben. */
final class RoundingCallSitesTest extends TestCase
{
    public function testCargoVolumeIsNotRoundedUpByResidue(): void
    {
        $cargo = ShipCargo::empty();
        // 1 × 1.2 + 21 × 1.8 = 39.00000000000001
        $cargo->loadResource(ResourceType::FOOD, 1);
        $cargo->loadResource(ResourceType::COAL, 21);

        self::assertSame(39, $cargo->usedVolume());
    }

    public function testStorageVolumeIsNotRoundedUpByResidue(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        // 1 × 1.4 + 12 × 0.8 = 11.000000000000002
        $planet->addResource(Resource::generateWithAmount(ResourceType::COPPER_BAR, 1));
        $planet->addResource(Resource::generateWithAmount(ResourceType::ALUMINUM_BAR, 12));

        self::assertSame(11, $planet->getStorageVolumeUsed(StorageKind::WAREHOUSE));
    }

    public function testThrottledOutputIsNotRoundedDownByResidue(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        // Erzeugt 50 + 25 × 27 = 725, Bedarf 27 + 5 + 80 × 15 + 18 = 1250: Verhältnis 29/50.
        foreach ([
            [BuildingType::HUB, 27],
            [BuildingType::WATER_RECLAIMER, 5],
            [BuildingType::SHIPYARD, 80],
            [BuildingType::DEPOT, 18],
        ] as [$type, $level]) {
            $planet->addBuilding(new Building(BuildingId::generate(), $type, $level));
        }
        self::assertSame(725, $planet->getPowerProduced());
        self::assertSame(1250, $planet->getPowerConsumed());

        // 5 × 10 × 0.58 = 28.999999999999996
        self::assertSame(29, (new RenewableProductionConfig())->getOutputPerTick($planet, ResourceType::WATER));
    }

    public function testBuildingCostIsNotRoundedUpByResidue(): void
    {
        // 250 × 1.5^3 × 2^20 × 1.05^3 = 1024192512.0000001
        $cost = (new BuildingCostConfig())->getCost(BuildingType::SENSOR_ARRAY, 23);

        self::assertSame(1_024_192_512, $cost->resources[ResourceType::IRON_BAR->value]);
    }

    public function testResearchCostIsNotRoundedUpByResidue(): void
    {
        $node = new ResearchNode('test', 'Test', '', 600, 5, resourceCostBase: [ResourceType::IRON_ORE->value => 100]);

        // Ein Booster-Labor auf gleicher Stufe: 100 × 1.1 = 110.00000000000001
        $cost = (new ResearchDurationConfig())->resourceCost($node, 1, 1, [1]);

        self::assertSame([ResourceType::IRON_ORE->value => 110], $cost);
    }
}
