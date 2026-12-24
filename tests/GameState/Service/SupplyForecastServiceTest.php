<?php

declare(strict_types=1);

namespace App\Tests\GameState\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\SupplyForecastService;
use App\GameState\ValueObject\SupplyWarning;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-259: Versorgungswarnung. Erwartung je Gut: [Ticks oder null, HUB-Grenze nicht gedeckt].
 */
final class SupplyForecastServiceTest extends IntegrationTestCase
{
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new DateTimeImmutable('2030-01-01 12:00:00');
    }

    /**
     * Terran, 100 Einwohner (Bedarf 10), ohne Versorger.
     */
    public function test_stock_for_95_ticks_warns_and_96_ticks_does_not(): void
    {
        $short = $this->planet(100, water: 959, food: 960);
        self::assertSame(['water' => [95, true], 'food' => [null, true]], $this->warnings($short));

        $other = $this->planet(100, water: 960, food: 959);
        self::assertSame(['water' => [null, true], 'food' => [95, true]], $this->warnings($other));
    }

    /**
     * 200 Einwohner (Bedarf 20), ein Wasserversorger (10): ohne Produktion wären es nur 47 bzw. 48 Ticks.
     */
    public function test_production_counts_towards_the_remaining_ticks(): void
    {
        $buildings = [[BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 1]];

        $short = $this->planet(200, water: 950, food: 1500, buildings: $buildings);
        self::assertSame([95, true], $this->warnings($short)['water']);

        $enough = $this->planet(200, water: 960, food: 1500, buildings: $buildings);
        self::assertSame([null, true], $this->warnings($enough)['water']);
    }

    /**
     * 50 Einwohner sind heute versorgt, an der Grenze 200 (Bedarf 20) reicht Wasser L1 (10) nicht.
     */
    public function test_producers_too_small_for_the_hub_cap_warn_for_that_good_only(): void
    {
        $water = $this->planet(50, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 1], [BuildingType::AGRI_DOME, 2],
        ]);
        self::assertSame(200, $water->getPopulation()->getCap());
        self::assertSame(['water' => [null, true]], $this->warnings($water));

        $food = $this->planet(50, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 2], [BuildingType::AGRI_DOME, 1],
        ]);
        self::assertSame(['food' => [null, true]], $this->warnings($food));
    }

    public function test_enough_producers_and_power_give_no_warning_even_without_stock(): void
    {
        $planet = $this->planet(150, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 3], [BuildingType::AGRI_DOME, 2],
        ]);
        self::assertSame(1.0, $planet->getPowerThrottleRatio($this->now));

        self::assertSame([], $this->warnings($planet));
    }

    public function test_output_exactly_at_cap_demand_is_enough(): void
    {
        $planet = $this->planet(200, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 2], [BuildingType::AGRI_DOME, 2],
        ]);

        self::assertSame([], $this->warnings($planet));
    }

    /**
     * Ohne HUB gibt es keinen Strom: die Versorger liefern nichts, obwohl ihre Stufen reichen würden.
     */
    public function test_producers_without_power_do_not_count(): void
    {
        $planet = $this->planet(100, water: 300, food: 500, buildings: [
            [BuildingType::WATER_RECLAIMER, 3], [BuildingType::AGRI_DOME, 2],
        ]);

        self::assertSame(['water' => [30, true], 'food' => [50, true]], $this->warnings($planet));
    }

    public function test_unfinished_producers_do_not_count(): void
    {
        $planet = $this->planet(100, water: 300, food: 500, buildings: [[BuildingType::HUB, 1]]);
        $later = $this->now->modify('+1 hour');
        $this->addBuilding($planet, BuildingType::WATER_RECLAIMER, 1, $later);
        $this->addBuilding($planet, BuildingType::AGRI_DOME, 1, $later);
        $this->em->flush();

        self::assertSame(['water' => [30, true], 'food' => [50, true]], $this->warnings($planet));
        self::assertSame(['water' => [null, true], 'food' => [null, true]], $this->warnings($planet, $later));
    }

    /**
     * Wasser L3 (30) deckt Bedarf und HUB-Grenze. Bei Grenze 0 kommt nichts davon ins Lager.
     */
    public function test_storage_limit_zero_stops_production_from_counting(): void
    {
        $planet = $this->planet(100, water: 100, food: 1500, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 3], [BuildingType::AGRI_DOME, 2],
        ]);
        $planet->setStorageLimitPercent(ResourceType::WATER, 0);
        $this->em->flush();

        self::assertSame(['water' => [10, false]], $this->warnings($planet));
    }

    /**
     * Wüste, 170 Einwohner: Bedarf 26, Ertrag 40, aber die Grenze 1 % fasst nur 20.
     */
    public function test_storage_limit_below_demand_warns_with_zero_ticks(): void
    {
        $planet = $this->planet(170, type: PlanetType::DESERT, food: 1500, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 4], [BuildingType::AGRI_DOME, 3],
        ]);
        $planet->setStorageLimitPercent(ResourceType::WATER, 1);
        $this->em->flush();
        self::assertSame(20, $planet->getStorageLimitQuantity(ResourceType::WATER, $this->now));

        self::assertSame(['water' => [0, false]], $this->warnings($planet));
    }

    /**
     * 990 Vorrat reichen 99 Ticks ohne Schiff, mit einem Schiff (Verbrauch 11) nur 90.
     */
    public function test_only_finished_docked_ships_consume_supplies(): void
    {
        $planet = $this->planet(100, water: 990, food: 990);
        $this->addShip($planet, $this->now->modify('+1 hour'));
        self::assertSame(['water' => [null, true], 'food' => [null, true]], $this->warnings($planet));

        $this->addShip($planet, $this->now);
        self::assertSame(['water' => [90, true], 'food' => [90, true]], $this->warnings($planet));
    }

    public function test_a_docked_ship_counts_at_the_hub_cap(): void
    {
        $planet = $this->planet(50, water: 1500, food: 1500, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 2], [BuildingType::AGRI_DOME, 2],
        ]);
        self::assertSame([], $this->warnings($planet));

        $this->addShip($planet, $this->now);

        self::assertSame(['water' => [null, true]], $this->warnings($planet));
    }

    public function test_planet_without_population_does_not_warn(): void
    {
        $planet = $this->planet(0);
        $this->addShip($planet, $this->now);

        self::assertSame([], $this->warnings($planet));
    }

    /**
     * 90 Einwohner: Terran (Bedarf 9) hätte mit 1120 Vorrat 124 Ticks, die Wüste (13,5 -> 14) nur 80.
     * Eis: Wasser 4,5 -> 5, Nahrung 10,8 -> 11.
     */
    public function test_planet_type_multiplies_the_demand_today_and_at_the_cap(): void
    {
        $desert = $this->planet(90, type: PlanetType::DESERT, water: 1120, food: 1120);
        self::assertSame(['water' => [80, true], 'food' => [80, true]], $this->warnings($desert));

        $ice = $this->planet(90, type: PlanetType::ICE, water: 400, food: 1200);
        self::assertSame(['water' => [80, true], 'food' => [null, true]], $this->warnings($ice));

        // Wasser L2 (20) deckt Terran an der Grenze 200, nicht die Wüste.
        $desertCap = $this->planet(50, type: PlanetType::DESERT, water: 1500, food: 1500, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 2], [BuildingType::AGRI_DOME, 3],
        ]);
        self::assertSame(['water' => [null, true]], $this->warnings($desertCap));
    }

    public function test_forecast_changes_no_state(): void
    {
        // Ohne Bestandszeile für Nahrung: die Vorschau darf auch keine anlegen.
        $planet = $this->planet(100, water: 300, food: null, buildings: [
            [BuildingType::HUB, 1], [BuildingType::WATER_RECLAIMER, 1],
        ]);
        $ship = $this->addShip($planet, $this->now);

        $first = $this->warnings($planet);
        self::assertNotSame([], $first);
        self::assertSame($first, $this->warnings($planet));

        self::assertSame(300, $planet->getResourceAmount(ResourceType::WATER));
        self::assertCount(1, $planet->getResources());
        self::assertSame(100, $planet->getPopulation()->getTotal());
        self::assertSame(0, $ship->getSupplyWater());
        $unitOfWork = $this->em->getUnitOfWork();
        $unitOfWork->computeChangeSets();
        self::assertSame([], $unitOfWork->getScheduledEntityInsertions());
        self::assertSame([], $unitOfWork->getScheduledEntityUpdates());
        self::assertSame([], $unitOfWork->getScheduledEntityDeletions());
    }

    /** @return iterable<string, array{string, int, int, bool, int}> */
    public static function realTickCases(): iterable
    {
        // Bedarf 23, Wasser L1 liefert 10: netto -13 je Tick, mit Schiff -14.
        yield 'water with production' => ['water', 300, 1500, false, 23];
        yield 'food from stock only' => ['food', 1500, 300, false, 13];
        yield 'water with docked ship' => ['water', 300, 1500, true, 21];
        // Grenze 40: erst zehrt der Vorrat ohne Förderung, dann wird sie an der Grenze gekappt.
        yield 'water with storage limit' => ['water', 300, 1500, false, 13, 2];
    }

    /**
     * An der HUB-Grenze bleibt die Bevölkerung gleich: genau `ticksLeft` echte Ticks ohne Mangel.
     */
    #[DataProvider('realTickCases')]
    public function test_ticks_left_matches_real_ticks_at_the_cap(
        string $limiting,
        int $water,
        int $food,
        bool $withShip,
        int $expected,
        ?int $waterLimitPercent = null,
    ): void {
        self::getContainer()->get(AdjustableClock::class)->reset($this->now);
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $this->addBuilding($home, BuildingType::WATER_RECLAIMER, 1, $this->now);
        $cap = $home->getPopulation()->getCap();
        self::assertSame(225, $cap);
        $home->getPopulation()->grow($cap);
        $home->getResource(ResourceType::WATER)->setAmount($water);
        $home->getResource(ResourceType::FOOD)->setAmount($food);
        if ($waterLimitPercent !== null) {
            $home->setStorageLimitPercent(ResourceType::WATER, $waterLimitPercent);
        }
        if ($withShip) {
            $this->addShip($home, $this->now);
        }
        $this->em->flush();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $clock = self::getContainer()->get(AdjustableClock::class);

        self::assertSame($expected, $this->warnings($home)[$limiting][0]);
        for ($tick = 1; $tick <= $expected; $tick++) {
            $time->advance($player->getId(), 900);
            $home = $this->em->find(Planet::class, $home->getId());
            self::assertSame($cap, $home->getPopulation()->getTotal(), 'shortage in tick ' . $tick);
            self::assertSame($expected - $tick, $this->warnings($home, $clock->now())[$limiting][0]);
        }

        $time->advance($player->getId(), 900);
        self::assertLessThan($cap, $this->em->find(Planet::class, $home->getId())->getPopulation()->getTotal());
    }

    /**
     * @param list<array{BuildingType, int}> $buildings
     */
    private function planet(
        int $population,
        PlanetType $type = PlanetType::TERRAN,
        ?int $water = 0,
        ?int $food = 0,
        array $buildings = [],
    ): Planet {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        foreach ($buildings as [$buildingType, $level]) {
            $this->addBuilding($planet, $buildingType, $level, $this->now);
        }
        if ($population > $planet->getPopulation()->getCap()) {
            $planet->getPopulation()->setCap($population);
        }
        $planet->getPopulation()->grow($population);
        foreach ([[ResourceType::WATER, $water], [ResourceType::FOOD, $food]] as [$resource, $amount]) {
            if ($amount !== null) {
                $planet->ensureResource($resource)->setAmount($amount);
            }
        }
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function addBuilding(Planet $planet, BuildingType $type, int $level, DateTimeImmutable $finishedAt): void
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt($finishedAt);
        $planet->addBuilding($building, $this->now);
    }

    private function addShip(Planet $planet, DateTimeImmutable $finishedAt): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::cases()[0], 0);
        $ship->setPlanet($planet);
        $ship->setFinishedAt($finishedAt);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /** @return array<string, array{?int, bool}> */
    private function warnings(Planet $planet, ?DateTimeImmutable $now = null): array
    {
        $result = [];
        $warnings = self::getContainer()->get(SupplyForecastService::class)->getWarnings($planet, $now ?? $this->now);
        foreach ($warnings as $warning) {
            self::assertInstanceOf(SupplyWarning::class, $warning);
            self::assertArrayNotHasKey($warning->resource->value, $result, 'one entry per good');
            $result[$warning->resource->value] = [$warning->ticksLeft, $warning->capNotCovered];
        }

        return $result;
    }
}
