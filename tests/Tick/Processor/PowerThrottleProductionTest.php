<?php

declare(strict_types=1);

namespace App\Tests\Tick\Processor;

use App\Building\Model\Building;
use App\Building\Service\ResourceBuildingMap;
use App\Building\Service\ResourceProductionHelper;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\RefinementConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Policy\BasicResourceExtractionPolicy;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * T-065 Power-Throttle integration tests pro Production-Mechanik (Mining,
 * Refinement, Renewable). Bei `produced < consumed` drosselt der Output
 * linear via `produced / consumed`. Bei `produced == 0` → kein Output.
 */
final class PowerThrottleProductionTest extends TestCase
{
    public function test_mining_throttled_proportionally_at_half_power(): void
    {
        // IRON_MINE L1 = 3 consumed. HUB L1 = 75 produced. Add SHIPYARD L9 = 135 consumed.
        // Total consumed = 75+1+135 = need to redo numbers cleanly.
        // Sauberer: HUB L1 = 75 produced (1 self). IRON_MINE L24 → 72 consumed.
        // Total consumed = 1 (HUB) + 72 (Mines) = 73. Ratio = 75/73 = 1.0 (cap). Nicht gut.
        //
        // Setup für Half-Power: produced ~ consumed/2.
        // HUB L1 = 75 produced. SHIPYARD L9 = 135 consumed. HUB self 1.
        // → consumed = 136, produced = 75, ratio = 75/136 ≈ 0.551.
        // IRON_MINE L1 → desired = 15. throttled = 15 × 0.551 = 8.27 → 8 extracted.
        $planet = $this->mineablePlanet(
            mineLevel: 1,
            depositAmount: 1000,
            hubLevel: 1,
            extraConsumer: BuildingType::SHIPYARD,
            extraConsumerLevel: 9,
        );

        $this->miningProcessor()->process($planet);

        // 8 extracted bei ratio ≈ 0.551
        self::assertSame(8, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(992, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_mining_zero_power_no_output(): void
    {
        $planet = $this->mineablePlanet(mineLevel: 1, depositAmount: 1000, hubLevel: 0);

        $this->miningProcessor()->process($planet);

        self::assertSame(0, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(1000, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_mining_full_power_unaffected(): void
    {
        $planet = $this->mineablePlanet(mineLevel: 1, depositAmount: 1000, hubLevel: 1000);

        $this->miningProcessor()->process($planet);

        // L1 mine produziert volle 15
        self::assertSame(15, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_refinement_throttled_proportionally(): void
    {
        // L3 IRON_SMELTER → desired = 9 BARs. Power-Throttle 0.5 → floor(9×0.5)=4.
        // HUB L1 = 75 produced. IRON_SMELTER L3 = 24 consumed + HUB self 1 = 25.
        // Wir brauchen ratio ≈ 0.5 → produced ≈ consumed/2.
        // Setup: HUB L1 produced=75. Add SHIPYARD L9 (135 consumed) + HUB self 1 + Smelter 24 = 160.
        // Ratio = 75/160 ≈ 0.469. floor(9 × 0.469) = 4.
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::SHIPYARD, 9));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_SMELTER, 3));
        $planet->getPopulation()->setCap(1_000);
        $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 100));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 100));
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_BAR));

        $this->refinementProcessor()->process($planet);

        // 4 BARs produziert: 8 iron + 4 coal verbraucht
        self::assertSame(4, $planet->getResource(ResourceType::IRON_BAR)->getAmount());
        self::assertSame(92, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(96, $planet->getResource(ResourceType::COAL)->getAmount());
    }

    public function test_refinement_zero_power_no_output(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_SMELTER, 1));
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 100));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 100));
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_BAR));

        $this->refinementProcessor()->process($planet);

        self::assertSame(0, $planet->getResource(ResourceType::IRON_BAR)->getAmount());
        self::assertSame(100, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    /** T-344: 1 Einheit je Tick bei halbem Strom ergibt jeden zweiten Tick einen Barren. */
    public function test_refinement_at_half_power_spreads_single_units_over_ticks(): void
    {
        $planet = $this->halfPoweredPlanet(BuildingType::TITANIUM_REFINERY);
        $planet->getPopulation()->setCap(1_000);
        $planet->getPopulation()->grow(1_000);
        $planet->addResource(Resource::generateWithAmount(ResourceType::TITANIUM_ORE, 100));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 100));

        $start = new DateTimeImmutable('2030-01-01 12:00:00');
        for ($tick = 0; $tick < 4; ++$tick) {
            $this->refinementProcessor()->process($planet, $start->modify('+' . $tick * 15 . ' minutes'));
        }

        self::assertSame(2, $planet->getResourceAmount(ResourceType::TITANIUM_BAR));
        self::assertSame(96, $planet->getResourceAmount(ResourceType::TITANIUM_ORE));
        self::assertSame(98, $planet->getResourceAmount(ResourceType::COAL));
    }

    /** T-344: auch eine Mine mit 1 Einheit je Tick liefert bei halbem Strom jeden zweiten Tick. */
    public function test_mining_at_half_power_spreads_single_units_over_ticks(): void
    {
        $planet = $this->halfPoweredPlanet(BuildingType::URANIUM_MINE);
        $planet->getPopulation()->setCap(1_000);
        $planet->getPopulation()->grow(1_000);
        $planet->addResource(Resource::generateEmptyResource(ResourceType::URANIUM_ORE));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::URANIUM_ORE, 100));
        $config = $this->createStub(ResourceProductionConfig::class);
        $config->method('getBaseProduction')->willReturn(1.0); // 1 Einheit je Tick bei voller Versorgung

        $start = new DateTimeImmutable('2030-01-01 12:00:00');
        for ($tick = 0; $tick < 4; ++$tick) {
            $this->miningProcessor($config)->process($planet, $start->modify('+' . $tick * 15 . ' minutes'));
        }

        self::assertSame(2, $planet->getResourceAmount(ResourceType::URANIUM_ORE));
        self::assertSame(98, $planet->getResourceDeposit(ResourceType::URANIUM_ORE)->getAmount());
    }

    public function test_renewable_throttled_proportionally(): void
    {
        // WATER_RECLAIMER L4 base = 4 × 10 = 40. Throttle 0.5 → floor(20) = 20.
        // HUB L1 produced=75. WATER_RECLAIMER L4 consumed=4 + HUB self 1 = 5.
        // Ratio = 75/5 = 15 → cap 1.0. Nicht gut für Half-Test.
        // Setup für ~Half: HUB L1=75 produced. SHIPYARD L9 = 135 consumed + HUB 1 + W_R L4 = 4 → 140.
        // Ratio = 75/140 ≈ 0.536. floor(40 × 0.536) = 21.
        $now = new DateTimeImmutable('-1 minute');
        $planet = Planet::generatePlanet(PlanetId::generate());

        $hub = new Building(BuildingId::generate(), BuildingType::HUB, 1);
        $hub->setFinishedAt($now);
        $planet->addBuilding($hub);

        $shipyard = new Building(BuildingId::generate(), BuildingType::SHIPYARD, 9);
        $shipyard->setFinishedAt($now);
        $planet->addBuilding($shipyard);

        $wr = new Building(BuildingId::generate(), BuildingType::WATER_RECLAIMER, 4);
        $wr->setFinishedAt($now);
        $planet->addBuilding($wr);

        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, 0));

        $this->renewableProcessor()->process($planet, new DateTimeImmutable('now'));

        self::assertSame(21, $planet->getResource(ResourceType::WATER)->getAmount());
    }

    public function test_renewable_zero_power_no_output(): void
    {
        $now = new DateTimeImmutable('-1 minute');
        $planet = Planet::generatePlanet(PlanetId::generate());
        $wr = new Building(BuildingId::generate(), BuildingType::WATER_RECLAIMER, 3);
        $wr->setFinishedAt($now);
        $planet->addBuilding($wr);
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, 0));

        $this->renewableProcessor()->process($planet, new DateTimeImmutable('now'));

        self::assertSame(0, $planet->getResource(ResourceType::WATER)->getAmount());
    }

    /** HUB L1 liefert 75, 50 % heisst Verbrauch 150: Werft und Eisenmine fuellen auf. */
    private function halfPoweredPlanet(BuildingType $producer): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1));
        $planet->addBuilding(new Building(BuildingId::generate(), $producer, 1));
        $rest = 2 * $planet->getPowerProduced() - $planet->getPowerConsumed();
        $shipyard = BuildingType::SHIPYARD->getPowerConsumption(1);
        $mine = BuildingType::IRON_MINE->getPowerConsumption(1);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::SHIPYARD, intdiv($rest, $shipyard)));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, intdiv($rest % $shipyard, $mine)));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, $rest % $shipyard % $mine));
        self::assertSame(0.5, $planet->getPowerThrottleRatio());

        return $planet;
    }

    private function mineablePlanet(
        int $mineLevel,
        int $depositAmount,
        int $hubLevel,
        ?BuildingType $extraConsumer = null,
        int $extraConsumerLevel = 0,
    ): Planet {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_ORE));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, $depositAmount));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, $mineLevel));
        if ($hubLevel > 0) {
            $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, $hubLevel));
        }
        if ($extraConsumer !== null && $extraConsumerLevel > 0) {
            $planet->addBuilding(new Building(BuildingId::generate(), $extraConsumer, $extraConsumerLevel));
        }
        $planet->getPopulation()->setCap(1_000);
        $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter, hier bremst nur der Strom

        return $planet;
    }

    private function miningProcessor(?ResourceProductionConfig $config = null): ResourceProductionProcessor
    {
        $map = new ResourceBuildingMap();

        return new ResourceProductionProcessor(
            new BasicResourceExtractionPolicy($map),
            $map,
            $config ?? new ResourceProductionConfig(),
            new ResourceProductionHelper($map),
            new MiningResearch($this->createStub(PlayerResearchRepository::class)),
        );
    }

    private function refinementProcessor(): RefinementProductionProcessor
    {
        return new RefinementProductionProcessor(new RefinementConfig());
    }

    private function renewableProcessor(): RenewableProductionProcessor
    {
        return new RenewableProductionProcessor(new RenewableProductionConfig());
    }
}
