<?php

declare(strict_types=1);

namespace App\Tests\Tick\Processor;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Processor\RecyclingProcessor;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** T-361: Beschädigte Gebäude fördern und verarbeiten anteilig, Versorger und Strom laufen voll. Alle mit voller Besetzung. */
final class BuildingConditionTest extends KernelTestCase
{
    private const START = 1_893_456_000;
    private const TICKS = 40;

    public function test_a_damaged_mine_extracts_in_proportion(): void
    {
        $full = $this->mined([100]);

        self::assertSame(600, $full);
        self::assertSame(240, $this->mined([40]));
        // Eine heile und eine beschädigte: 1,4 Minen, nicht zweimal der schlechteste oder beste Zustand.
        self::assertSame(840, $this->mined([100, 40]));
    }

    public function test_a_damaged_smelter_processes_in_proportion_and_uses_inputs_in_proportion(): void
    {
        $planet = $this->planet();
        $this->add($planet, BuildingType::IRON_SMELTER, 40);
        $planet->ensureResource(ResourceType::COAL)->setAmount(500);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);

        $this->work(RefinementProductionProcessor::class, $planet);

        // Heil: 120 Barren aus 240 Erz und 120 Kohle.
        self::assertSame(48, $planet->getResourceAmount(ResourceType::IRON_BAR));
        self::assertSame(1000 - 96, $planet->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(500 - 48, $planet->getResourceAmount(ResourceType::COAL));
    }

    public function test_a_damaged_recycling_plant_consumes_in_proportion(): void
    {
        $planet = $this->planet();
        $this->add($planet, BuildingType::RECYCLING_PLANT, 40, 5);
        $planet->ensureResource(ResourceType::DEBRIS_LOW)->setAmount(1000);

        $this->work(RecyclingProcessor::class, $planet);

        // Heil 10 je Tick, bei 40 % sind es 4.
        self::assertSame(1000 - 4 * self::TICKS, $planet->getResourceAmount(ResourceType::DEBRIS_LOW));
    }

    public function test_damaged_suppliers_and_power_run_at_full_output(): void
    {
        $planet = $this->planet(hubCondition: 10);
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $this->add($planet, $type, 10);
        }
        $now = new DateTimeImmutable('@' . self::START);

        $this->work(RenewableProductionProcessor::class, $planet);

        self::assertSame(400, $planet->getResourceAmount(ResourceType::WATER));
        self::assertSame(480, $planet->getResourceAmount(ResourceType::FOOD));
        self::assertSame(240, $planet->getResourceAmount(ResourceType::OXYGEN));
        self::assertSame(300, $planet->getPowerProduced($now));
    }

    /** @param list<int> $conditions je eine Eisenmine */
    private function mined(array $conditions): int
    {
        $planet = $this->planet();
        foreach ($conditions as $condition) {
            $this->add($planet, BuildingType::IRON_MINE, $condition);
        }
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 100_000));
        $planet->ensureResource(ResourceType::IRON_ORE);

        $this->work(ResourceProductionProcessor::class, $planet);

        return 100_000 - $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount();
    }

    private function planet(int $hubCondition = 100): Planet
    {
        self::bootKernel();
        $planet = Planet::generatePlanet(PlanetId::generate());
        $this->add($planet, BuildingType::HUB, $hubCondition, 10);
        $planet->getPopulation()->setCap(1000);
        $planet->getPopulation()->grow(1000);

        return $planet;
    }

    private function add(Planet $planet, BuildingType $type, int $condition, int $level = 1): void
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        if ($condition < 100) {
            self::assertTrue($building->decay(100 - $condition));
        }
        self::assertSame($condition, $building->getCondition());
        $planet->addBuilding($building);
    }

    private function work(string $processor, Planet $planet): void
    {
        for ($tick = 0; $tick < self::TICKS; ++$tick) {
            self::getContainer()->get($processor)->process($planet, new DateTimeImmutable('@' . (self::START + $tick * 900)));
        }
    }
}
