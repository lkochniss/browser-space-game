<?php

declare(strict_types=1);

namespace App\Tests\Tick\Processor;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Service\StorageRoomService;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Processor\PopulationConsumptionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-338: Ertrag der Versorger und Sauerstoffverbrauch je Planetentyp.
 */
final class SupplyByPlanetTypeTest extends TestCase
{
    private const SUPPLIES = [ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN];

    /**
     * Grundertrag je Stufe: 12 Wasser, 12 Nahrung, 6 Sauerstoff.
     *
     * @return iterable<string, array{PlanetType, array{int, int, int}, array{int, int, int}, array{int, int, int}}>
     */
    public static function yields(): iterable
    {
        yield 'terran' => [PlanetType::TERRAN, [100, 100, 100], [12, 12, 6], [48, 48, 24]];
        yield 'ocean' => [PlanetType::OCEAN, [100, 100, 100], [12, 12, 6], [48, 48, 24]];
        yield 'desert' => [PlanetType::DESERT, [25, 50, 75], [3, 6, 4], [12, 24, 18]];
        yield 'ice' => [PlanetType::ICE, [100, 25, 50], [12, 3, 3], [48, 12, 12]];
        yield 'volcanic' => [PlanetType::VOLCANIC, [50, 25, 50], [6, 3, 3], [24, 12, 12]];
        yield 'barren' => [PlanetType::BARREN, [50, 50, 50], [6, 6, 3], [24, 24, 12]];
        yield 'gas giant' => [PlanetType::GAS_GIANT, [50, 25, 100], [6, 3, 6], [24, 12, 24]];
    }

    public function test_every_type_has_a_case(): void
    {
        self::assertCount(count(PlanetType::cases()), iterator_to_array(self::yields()));
    }

    /**
     * @param array{int, int, int} $percent
     * @param array{int, int, int} $levelOne
     * @param array{int, int, int} $twoBuildingsLevelTwo
     */
    #[DataProvider('yields')]
    public function test_the_type_scales_every_supplier(PlanetType $type, array $percent, array $levelOne, array $twoBuildingsLevelTwo): void
    {
        self::assertSame(array_combine(['water_reclaimer', 'agri_dome', 'atmospheric_processor'], $percent), (new RenewableProductionConfig())->getPercentByBuilding($type));

        $now = new DateTimeImmutable('2030-01-01 12:00:00');
        foreach ([[1, 1, $levelOne], [2, 2, $twoBuildingsLevelTwo]] as [$count, $level, $expected]) {
            $planet = $this->planet($type);
            for ($i = 0; $i < $count; ++$i) {
                foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $building) {
                    $planet->addBuilding(new Building(BuildingId::generate(), $building, $level));
                }
            }
            (new RenewableProductionProcessor(new RenewableProductionConfig()))->process($planet, $now);

            // Abgerundet wird die Summe, nicht jedes Gebäude: vier Stufen Wüste liefern 12 Wasser.
            self::assertSame($expected, $this->supplies($planet));
        }
    }

    /** T-278: Auf erdähnlich bleibt bei gleich vielen Versorgern und voller Bevölkerung gleich viel Wasser wie Nahrung übrig. */
    public function test_water_and_food_keep_the_same_surplus_on_terran(): void
    {
        $consumption = new PopulationConsumptionConfig();
        foreach ([1, 3, 7] as $count) {
            $people = $count * 100;
            $planet = $this->planet(PlanetType::TERRAN, people: $people, stock: 1000);
            for ($i = 0; $i < $count; ++$i) {
                $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::WATER_RECLAIMER, 1));
                $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::AGRI_DOME, 1));
            }

            (new RenewableProductionProcessor(new RenewableProductionConfig()))->process($planet, new DateTimeImmutable('2030-01-01 12:00:00'));
            $this->consume($planet);

            $surplus = [];
            foreach ([ResourceType::WATER, ResourceType::FOOD] as $resource) {
                $demand = $consumption->getDemandPerTick($resource, PlanetType::TERRAN, $people);
                $surplus[] = ($planet->getResourceAmount($resource) - 1000) / $demand;
            }
            self::assertSame($surplus[1], $surplus[0]);
            self::assertGreaterThan(0, $surplus[0]);
        }
    }

    public function test_a_level_never_yields_nothing(): void
    {
        foreach (PlanetType::cases() as $type) {
            foreach (self::SUPPLIES as $resource) {
                self::assertGreaterThan(0, $type->getSupplyPercent($resource));
            }
        }
        self::assertSame(100, PlanetType::DESERT->getSupplyPercent(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{PlanetType, int}> Sauerstoff je Tick für 100 Einwohner */
    public static function breathing(): iterable
    {
        yield 'terran' => [PlanetType::TERRAN, 0];
        yield 'ocean' => [PlanetType::OCEAN, 0];
        yield 'desert' => [PlanetType::DESERT, 10];
        yield 'ice' => [PlanetType::ICE, 10];
        yield 'volcanic' => [PlanetType::VOLCANIC, 10];
        yield 'barren' => [PlanetType::BARREN, 10];
        yield 'gas giant' => [PlanetType::GAS_GIANT, 10];
    }

    #[DataProvider('breathing')]
    public function test_a_hundred_people_breathe_ten_oxygen_where_there_is_no_air(PlanetType $type, int $oxygen): void
    {
        $planet = $this->planet($type, people: 100, stock: 1000);

        $this->consume($planet);

        self::assertSame(1000 - $oxygen, $planet->getResourceAmount(ResourceType::OXYGEN));
        self::assertSame(100, $planet->getPopulation()->getTotal());
    }

    /** Wie bei Wasser: 1 % der Einwohner bei vollem Mangel, anteilig bei halbem, und kein Wachstum. */
    public function test_missing_oxygen_kills_like_missing_water(): void
    {
        foreach ([[0, 990], [50, 995], [100, 1000]] as [$oxygen, $left]) {
            $planet = $this->planet(PlanetType::GAS_GIANT, people: 1000, stock: 1000);
            $planet->getResource(ResourceType::OXYGEN)->setAmount($oxygen);

            $this->consume($planet);

            self::assertSame($left, $planet->getPopulation()->getTotal(), $oxygen . ' oxygen');
            self::assertSame(0, $planet->getResourceAmount(ResourceType::OXYGEN));
        }
    }

    public function test_several_shortages_do_not_add_up(): void
    {
        $planet = $this->planet(PlanetType::GAS_GIANT, people: 1000);

        $this->consume($planet);

        self::assertSame(990, $planet->getPopulation()->getTotal());
    }

    public function test_an_empty_oxygen_store_harms_nobody_where_there_is_air(): void
    {
        $planet = $this->planet(PlanetType::OCEAN, people: 100, stock: 1000);
        $planet->getResource(ResourceType::OXYGEN)->setAmount(0);

        $this->consume($planet);

        self::assertSame(100, $planet->getPopulation()->getTotal());
    }

    /** T-337: Wer an einem Stopp ohne Atemluft auf Sauerstoff wartet, erfährt, wenn er nie zusammenkommt. */
    public function test_the_storage_check_counts_the_oxygen_people_breathe(): void
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2030-01-01 12:00:00'));
        $room = new StorageRoomService(new PopulationConsumptionConfig(), $clock);

        // Der Gasbehälter fasst 3333, 100 Einwohner atmen 10.
        self::assertSame([], $room->tooSmall($this->planet(PlanetType::BARREN, people: 100), ['oxygen' => 3323]));
        self::assertCount(1, $room->tooSmall($this->planet(PlanetType::BARREN, people: 100), ['oxygen' => 3324]));
        self::assertSame([], $room->tooSmall($this->planet(PlanetType::TERRAN, people: 100), ['oxygen' => 3333]));
    }

    private function consume(Planet $planet): void
    {
        (new PopulationConsumptionProcessor(new PopulationConsumptionConfig()))->process($planet);
    }

    private function planet(PlanetType $type, int $people = 0, int $stock = 0): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 10));
        $planet->getPopulation()->setCap(max(1, $people));
        $planet->getPopulation()->grow($people);
        foreach (self::SUPPLIES as $resource) {
            $planet->ensureResource($resource)->setAmount($stock);
        }

        return $planet;
    }

    /** @return array{int, int, int} */
    private function supplies(Planet $planet): array
    {
        return array_map($planet->getResourceAmount(...), self::SUPPLIES);
    }
}
