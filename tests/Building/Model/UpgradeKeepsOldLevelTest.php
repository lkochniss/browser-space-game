<?php

declare(strict_types=1);

namespace App\Tests\Building\Model;

use App\Building\Model\Building;
use App\Building\Service\RecyclingTable;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\Randomizer;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\Prerequisite\BuildingLevelPrerequisite;
use App\Research\Model\Prerequisite\PlayerResearchLookup;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tick\Processor\RecyclingProcessor;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-214: Ein Ausbau (Stufe 3 auf 4) wirkt bis `finishedAt` mit Stufe 3, ab dann mit Stufe 4,
 * ein Neubau bis dahin gar nicht.
 */
final class UpgradeKeepsOldLevelTest extends IntegrationTestCase
{
    private const FINISHED_AT = '2030-01-01 12:00:00';

    /** @return array<string, array{int, string, int}> Ziel-Level, Zeitpunkt, wirksame Stufe */
    public static function phases(): array
    {
        return [
            'upgrade running' => [4, '2030-01-01 11:59:59', 3],
            'upgrade due' => [4, self::FINISHED_AT, 4],
            'new build running' => [1, '2030-01-01 11:59:59', 0],
        ];
    }

    #[DataProvider('phases')]
    public function test_mine_extracts_with_effective_level(int $target, string $at, int $effective): void
    {
        $planet = $this->planetWith(BuildingType::IRON_MINE, $target);
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_ORE));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1000));

        self::getContainer()->get(ResourceProductionProcessor::class)->process($planet, new DateTimeImmutable($at));

        self::assertSame(15 * $effective, $planet->getResourceAmount(ResourceType::IRON_ORE));
    }

    #[DataProvider('phases')]
    public function test_supply_building_produces_with_effective_level(int $target, string $at, int $effective): void
    {
        $planet = $this->planetWith(BuildingType::WATER_RECLAIMER, $target);
        $planet->addResource(Resource::generateEmptyResource(ResourceType::WATER));

        (new RenewableProductionProcessor(new RenewableProductionConfig()))->process($planet, new DateTimeImmutable($at));

        self::assertSame(12 * $effective, $planet->getResourceAmount(ResourceType::WATER));
    }

    #[DataProvider('phases')]
    public function test_smelter_refines_with_effective_level(int $target, string $at, int $effective): void
    {
        $planet = $this->planetWith(BuildingType::IRON_SMELTER, $target);
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 100));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 100));
        $planet->addResource(Resource::generateEmptyResource(ResourceType::IRON_BAR));

        self::getContainer()->get(RefinementProductionProcessor::class)->process($planet, new DateTimeImmutable($at));

        self::assertSame(3 * $effective, $planet->getResourceAmount(ResourceType::IRON_BAR));
    }

    #[DataProvider('phases')]
    public function test_recycling_plant_consumes_with_effective_level(int $target, string $at, int $effective): void
    {
        $planet = $this->planetWith(BuildingType::RECYCLING_PLANT, $target);
        $planet->addResource(Resource::generateWithAmount(ResourceType::DEBRIS_LOW, 20));
        $minimumRolls = new class () extends Randomizer {
            public function intBetween(int $min, int $max): int
            {
                return $min;
            }
        };

        (new RecyclingProcessor(new RecyclingTable(), $minimumRolls))->process($planet, new DateTimeImmutable($at));

        self::assertSame(20 - 2 * $effective, $planet->getResourceAmount(ResourceType::DEBRIS_LOW));
    }

    #[DataProvider('phases')]
    public function test_power_uses_effective_level(int $target, string $at, int $effective): void
    {
        $now = new DateTimeImmutable($at);
        $hub = $this->planetWith(BuildingType::HUB, $target, withPower: false);
        $mine = $this->planetWith(BuildingType::IRON_MINE, $target, withPower: false);

        self::assertSame($effective === 0 ? 0 : 50 + 25 * $effective, $hub->getPowerProduced($now));
        self::assertSame(3 * $effective, $mine->getPowerConsumed($now));
    }

    #[DataProvider('phases')]
    public function test_defense_uses_effective_level(int $target, string $at, int $effective): void
    {
        $now = new DateTimeImmutable($at);
        $planet = $this->planetWith(BuildingType::PLANETARY_SHIELD, $target, withPower: false);
        foreach ([BuildingType::DEFENSE_TURRET, BuildingType::AA_BATTERY] as $type) {
            $planet->addBuilding($this->building($type, $target));
        }

        $stats = $planet->getDefenseStats($now);

        self::assertSame(5000 * $effective, $stats->shieldHp);
        self::assertSame(500 * $effective, $stats->turretDamage);
        self::assertSame(300 * $effective, $stats->aaDamage);
    }

    #[DataProvider('phases')]
    public function test_unlock_levels_use_effective_level(int $target, string $at, int $effective): void
    {
        $now = new DateTimeImmutable($at);
        $planet = $this->planetWith(BuildingType::SHIPYARD, $target);
        foreach ([BuildingType::PROBE_LAB, BuildingType::RESEARCH_LAB, BuildingType::TELESCOPE] as $type) {
            $planet->addBuilding($this->building($type, $target));
        }
        $planet->addBuilding($this->building(BuildingType::ACADEMY, $target));
        $planet->addBuilding($this->building(BuildingType::OFFICER_QUARTERS, $target));
        $player = $this->owner($planet);

        self::assertSame($effective, $planet->getShipyardLevel($now));
        self::assertSame($effective, $planet->getProbeLabLevel($now));
        self::assertSame($effective, $planet->getResearchLabLevel($now));
        self::assertSame($effective, $planet->getTelescopeLevel($now));
        self::assertSame($effective > 0, $player->hasAnyAcademy($now));
        self::assertSame(5 * $effective, $player->getCrewCap($now));
    }

    #[DataProvider('phases')]
    public function test_research_prerequisite_uses_effective_level(int $target, string $at, int $effective): void
    {
        $player = $this->owner($this->planetWith(BuildingType::SHIPYARD, $target));
        $lookup = new class () implements PlayerResearchLookup {
            public function getPlayerResearchLevel(Player $p, string $s): int
            {
                return 0;
            }
        };
        $met = fn (int $level): bool => (new BuildingLevelPrerequisite(BuildingType::SHIPYARD, $level))
            ->isMetBy($player, new DateTimeImmutable($at), $lookup);

        self::assertSame($effective >= 3, $met(3));
        self::assertSame($effective >= 4, $met(4));
    }

    #[DataProvider('phases')]
    public function test_sensor_range_uses_effective_level(int $target, string $at, int $effective): void
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $planet = $this->planetWith(BuildingType::SENSOR_ARRAY, $target);
        $planet->setSolarSystem($system);
        $player = $this->owner($planet);
        $now = new DateTimeImmutable($at);

        self::assertSame($effective >= 3, $player->hasSensorInSystem($system, 3, $now));
        self::assertSame($effective >= 4, $player->hasSensorInSystem($system, 4, $now));
    }

    /** HUB ohne Bauzeit, Stufe 1000: Strom drosselt die Produktion nie. */
    private function planetWith(BuildingType $type, int $target, bool $withPower = true): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        if ($withPower) {
            $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
            $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter
        }
        $planet->addBuilding($this->building($type, $target));

        return $planet;
    }

    private function building(BuildingType $type, int $target): Building
    {
        $building = new Building(BuildingId::generate(), $type, $target);
        $building->setFinishedAt(new DateTimeImmutable(self::FINISHED_AT));
        $building->restoreFullHp();

        return $building;
    }

    private function owner(Planet $planet): Player
    {
        $player = new Player(PlayerId::generate());
        $player->claimPlanet($planet);

        return $player;
    }
}
