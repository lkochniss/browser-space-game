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
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Tick\Policy\BasicResourceExtractionPolicy;
use App\Tick\Processor\ResourceProductionProcessor;
use PHPUnit\Framework\TestCase;

final class ResourceProductionProcessorTest extends TestCase
{
    private ResourceProductionProcessor $processor;

    protected function setUp(): void
    {
        $map = new ResourceBuildingMap();
        $this->processor = new ResourceProductionProcessor(
            new BasicResourceExtractionPolicy($map),
            $map,
            new ResourceProductionConfig(),
            new ResourceProductionHelper($map),
            new MiningResearch($this->createStub(PlayerResearchRepository::class)),
        );
    }

    public function test_level_1_building_produces_one_times_base(): void
    {
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 1000);

        $this->processor->process($planet);

        self::assertSame(985, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(15, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_level_3_building_produces_three_times_base(): void
    {
        $planet = $this->makePlanet(buildingLevel: 3, depositAmount: 1000);

        $this->processor->process($planet);

        self::assertSame(955, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(45, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_extraction_clamped_to_deposit_amount(): void
    {
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 4);

        $this->processor->process($planet);

        self::assertSame(0, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(4, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_empty_deposit_yields_no_extraction(): void
    {
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 0);

        $this->processor->process($planet);

        self::assertSame(0, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(0, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_mine_pauses_when_storage_is_full_and_keeps_the_deposit(): void
    {
        // T-177 Volume: base 5000 + IRON_MINE L1 (50) = 5050 m³.
        // IRON_ORE multi = 2 m³ → max 2525 Einheiten. Pre-fill 2525 → kein Platz,
        // die Mine pausiert (T-213).
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 10_000);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(2525);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);

        $this->processor->process($planet);

        self::assertSame(10_000, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(2525, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_partially_full_storage_limits_extraction_to_what_fits(): void
    {
        // T-177 Volume: 5050 m³ cap, IRON_ORE multi=2. Pre-fill 2520 → 10 m³ frei
        // → 5 IRON_ORE addable. Mine L1 will 15, fördert nur 5 (T-213).
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 10_000);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(2520);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);

        $this->processor->process($planet);

        self::assertSame(9_995, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(2525, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_in_progress_mine_does_not_produce(): void
    {
        // T-062: Mine mit finishedAt in Zukunft → not ready → keine Production
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 1000);
        $mine = $planet->getBuildings()->last();
        $mine->setFinishedAt((new \DateTimeImmutable())->modify('+1 hour'));

        $this->processor->process($planet, new \DateTimeImmutable());

        self::assertSame(1000, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(0, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_completed_mine_produces_after_finishedAt(): void
    {
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 1000);
        $mine = $planet->getBuildings()->last();
        $mine->setFinishedAt((new \DateTimeImmutable())->modify('-1 second'));

        $this->processor->process($planet, new \DateTimeImmutable());

        self::assertSame(985, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(15, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_barren_planet_mining_bonus_applies(): void
    {
        // BARREN MEDIUM Iron-Mining-Multiplier = 1.5 → L1 mine produces floor(22.5) = 22 instead of 15
        // Cap = base 100 (FINITE) + mine L1 contribution 100 = 200 → 15 fits
        $planet = $this->makePlanetWithType(
            buildingLevel: 1,
            depositAmount: 1000,
            type: \App\Planet\ValueObject\PlanetType::BARREN,
            size: \App\Planet\ValueObject\PlanetSize::MEDIUM,
        );

        $this->processor->process($planet);

        self::assertSame(978, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(22, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_gas_giant_mining_blocked(): void
    {
        // GAS_GIANT mining-multiplier = 0 → no production regardless of deposit/mine
        $planet = $this->makePlanetWithType(
            buildingLevel: 3,
            depositAmount: 1000,
            type: \App\Planet\ValueObject\PlanetType::GAS_GIANT,
            size: \App\Planet\ValueObject\PlanetSize::MEDIUM,
        );

        $this->processor->process($planet);

        self::assertSame(1000, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(0, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_finished_cultural_center_boosts_extraction(): void
    {
        // T-236: L5 = ×1.10 → 16. Ohne `now` im Processor gälte L4 (×1.08 → 16,2 → 16).
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 1000);
        $this->addFinished($planet, BuildingType::CULTURAL_CENTER, 5);

        $this->processor->process($planet, new \DateTimeImmutable());

        self::assertSame(984, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(16, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_finished_warehouse_makes_room_for_extraction(): void
    {
        // T-236: 2525 Erz füllen 5050 m³. Nur das fertige Depot (+1000) schafft Platz.
        $planet = $this->makePlanet(buildingLevel: 1, depositAmount: 1000);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(2525);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);
        $this->addFinished($planet, BuildingType::DEPOT, 1);

        $this->processor->process($planet, new \DateTimeImmutable());

        self::assertSame(2540, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    private function addFinished(Planet $planet, BuildingType $type, int $level): void
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt(new \DateTimeImmutable('-1 minute'));
        $planet->addBuilding($building);
    }

    private function makePlanet(int $buildingLevel, int $depositAmount): Planet
    {
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($planet);

        // T-065 Power: HUB L1000 → 25050 produced, deckt jeden Test-Setup.
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, $buildingLevel));
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_ORE));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, $depositAmount));

        return $planet;
    }

    private function makePlanetWithType(
        int $buildingLevel,
        int $depositAmount,
        \App\Planet\ValueObject\PlanetType $type,
        \App\Planet\ValueObject\PlanetSize $size,
    ): Planet {
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate(), $type, $size);
        $player->claimPlanet($planet);

        // T-065 Power: HUB L1000 → 25050 produced.
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, $buildingLevel));
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_ORE));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, $depositAmount));

        return $planet;
    }
}
