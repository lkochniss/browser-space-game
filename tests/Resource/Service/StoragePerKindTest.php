<?php

declare(strict_types=1);

namespace App\Tests\Resource\Service;

use App\Building\Model\Building;
use App\Building\Service\ResourceBuildingMap;
use App\Building\Service\ResourceProductionHelper;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\Randomizer;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\RefinementConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\ResourceProductionConfig;
use App\Building\Service\RecyclingTable;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Policy\BasicResourceExtractionPolicy;
use App\Tick\Processor\RecyclingProcessor;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * T-257: Lagerarten sind voneinander unabhängig, und die Grenze je Rohstoff bremst nur die
 * Produktion.
 */
final class StoragePerKindTest extends TestCase
{
    public function test_every_resource_belongs_to_the_decided_storage_kind(): void
    {
        $expected = [
            'water_tank' => ['water'],
            'gas_tank' => ['oxygen'],
            'cold_storage' => ['food'],
            'bulk' => [
                'aluminum_ore', 'coal', 'copper_ore', 'debris_high', 'debris_low', 'debris_medium',
                'iron_ore', 'plastic_resin', 'silicon', 'titanium_ore', 'tritium_ore', 'uranium_ore',
            ],
            'warehouse' => [
                'aluminum_bar', 'chip', 'composite', 'copper_bar', 'hull_plate', 'iron_bar',
                'shield_module', 'steel', 'titanium_bar',
            ],
        ];

        $actual = [];
        foreach (ResourceType::cases() as $type) {
            $actual[$type->getStorageKind()->value][] = $type->value;
        }
        array_walk($actual, static fn (array &$values) => sort($values));
        ksort($actual);
        ksort($expected);

        self::assertSame($expected, $actual);
    }

    public function test_full_bulk_storage_does_not_stop_water_food_and_oxygen(): void
    {
        $planet = $this->planetWith(
            BuildingType::WATER_RECLAIMER,
            BuildingType::AGRI_DOME,
            BuildingType::ATMOSPHERIC_PROCESSOR,
        );
        // 2.500 Eisenerz = 5.000 m³: früher das ganze gemeinsame Lager
        $this->stock($planet, ResourceType::IRON_ORE, 2500);
        self::assertSame(0, $planet->getStorageVolumeFree(StorageKind::BULK));

        (new RenewableProductionProcessor(new RenewableProductionConfig()))->process($planet, $this->now());

        self::assertSame(10, $this->amount($planet, ResourceType::WATER));
        self::assertSame(12, $this->amount($planet, ResourceType::FOOD));
        self::assertSame(6, $this->amount($planet, ResourceType::OXYGEN));
        self::assertSame(2500, $this->amount($planet, ResourceType::IRON_ORE));
    }

    public function test_mine_stops_at_its_share_and_leaves_the_rest_in_the_deposit(): void
    {
        $planet = $this->planetWith(BuildingType::IRON_MINE);
        // 25 % von 5.050 m³ Schüttgut / 2 m³ = 631 Eisenerz
        $this->stock($planet, ResourceType::IRON_ORE, 625);
        $deposit = ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1000);
        $planet->addDeposit($deposit);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 25]);
        $processor = $this->mining();

        $processor->process($planet, $this->now());

        self::assertSame(631, $this->amount($planet, ResourceType::IRON_ORE));
        self::assertSame(994, $deposit->getAmount());

        $processor->process($planet, $this->now());

        self::assertSame(631, $this->amount($planet, ResourceType::IRON_ORE));
        self::assertSame(994, $deposit->getAmount());
    }

    public function test_mine_pauses_at_a_limit_of_zero(): void
    {
        $planet = $this->planetWith(BuildingType::IRON_MINE);
        $this->stock($planet, ResourceType::IRON_ORE, 0);
        $deposit = ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1000);
        $planet->addDeposit($deposit);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 0]);

        $this->mining()->process($planet, $this->now());

        self::assertSame(0, $this->amount($planet, ResourceType::IRON_ORE));
        self::assertSame(1000, $deposit->getAmount());
    }

    public function test_smelter_stops_at_the_limit_of_its_bar_and_keeps_the_unused_input(): void
    {
        $planet = $this->planetWith(BuildingType::IRON_SMELTER);
        $planet->getBuildings()->last()->setLevel(5);
        // 25 % von 2.000 + 5 × 50 = 2.250 m³ Lagerhaus / 1,5 m³ = 375 Barren
        $this->stock($planet, ResourceType::IRON_ORE, 100);
        $this->stock($planet, ResourceType::COAL, 100);
        $this->stock($planet, ResourceType::IRON_BAR, 373);
        $processor = new RefinementProductionProcessor(new RefinementConfig());

        $processor->process($planet, $this->now());

        self::assertSame(375, $this->amount($planet, ResourceType::IRON_BAR));
        self::assertSame(96, $this->amount($planet, ResourceType::IRON_ORE));
        self::assertSame(98, $this->amount($planet, ResourceType::COAL));

        $processor->process($planet, $this->now());

        self::assertSame(375, $this->amount($planet, ResourceType::IRON_BAR));
        self::assertSame(96, $this->amount($planet, ResourceType::IRON_ORE));
        self::assertSame(98, $this->amount($planet, ResourceType::COAL));
    }

    public function test_supply_building_stops_at_the_limit_set_for_its_resource(): void
    {
        $planet = $this->planetWith(BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME);
        $planet->setStorageLimitPercent(ResourceType::WATER, 50);
        $this->stock($planet, ResourceType::WATER, 1045);
        $this->stock($planet, ResourceType::FOOD, 0);

        (new RenewableProductionProcessor(new RenewableProductionConfig()))->process($planet, $this->now());

        self::assertSame(1050, $this->amount($planet, ResourceType::WATER));
        // Die Grenze gilt nur für den einen Rohstoff
        self::assertSame(12, $this->amount($planet, ResourceType::FOOD));
    }

    public function test_recycling_credits_only_up_to_the_share(): void
    {
        $planet = $this->planetWith(BuildingType::RECYCLING_PLANT);
        // 1 % von 5.100 m³ sind 25 Eisenerz, also ist Platz für zwei.
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 1]);
        $this->stock($planet, ResourceType::IRON_ORE, 23);
        $this->stock($planet, ResourceType::DEBRIS_LOW, 1);
        // Immer der kleinste Wurf: erster Eintrag (Eisenerz), Mindestmenge 5
        $randomizer = new class () extends Randomizer {
            public function intBetween(int $min, int $max): int
            {
                return $min;
            }
        };

        (new RecyclingProcessor(new RecyclingTable(), $randomizer))->process($planet, $this->now());

        self::assertSame(25, $this->amount($planet, ResourceType::IRON_ORE));
        self::assertSame(0, $this->amount($planet, ResourceType::DEBRIS_LOW));
    }

    private function mining(): ResourceProductionProcessor
    {
        $map = new ResourceBuildingMap();

        return new ResourceProductionProcessor(
            new BasicResourceExtractionPolicy($map),
            $map,
            new ResourceProductionConfig(),
            new ResourceProductionHelper($map),
            new MiningResearch($this->createStub(PlayerResearchRepository::class)),
        );
    }

    /** Planet mit fertigen Gebäuden der Stufe 1; der HUB liefert nur den Strom. */
    private function planetWith(BuildingType ...$types): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter
        foreach ($types as $type) {
            $planet->addBuilding(new Building(BuildingId::generate(), $type, 1));
        }

        return $planet;
    }

    private function stock(Planet $planet, ResourceType $type, int $amount): void
    {
        $planet->addResource(Resource::generateWithAmount($type, $amount));
    }

    private function amount(Planet $planet, ResourceType $type): int
    {
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType() === $type) {
                return $resource->getAmount();
            }
        }

        return 0;
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2030-01-01 12:00:00');
    }
}
