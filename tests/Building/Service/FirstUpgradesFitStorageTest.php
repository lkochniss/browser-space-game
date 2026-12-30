<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-364: Bis Stufe 4 passt jedes Grundgebäude (HQ, Versorger, Minen, Eisenhütte) mit der Startaufteilung ins Lager, ohne Depot.
 * Spätere Bauten wie Raumwerft oder Teleskop dürfen mehr verlangen. Rohstoffe mit 0 % Anteil (kein Vorkommen) zählen nicht.
 */
final class FirstUpgradesFitStorageTest extends TestCase
{
    private const SUPPLIERS_AND_SMELTER = [
        BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR, BuildingType::IRON_SMELTER,
    ];

    /** Vorkommen der Heimat aus dem Claim, sonst alle, die der Planetentyp haben kann. */
    private const HOME_DEPOSITS = [
        ResourceType::IRON_ORE, ResourceType::COAL, ResourceType::COPPER_ORE, ResourceType::SILICON,
        ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE, ResourceType::URANIUM_ORE,
    ];

    /** @return iterable<string, array{PlanetType, list<ResourceType>}> */
    public static function planets(): iterable
    {
        yield 'home' => [PlanetType::TERRAN, self::HOME_DEPOSITS];
        foreach (PlanetType::cases() as $type) {
            yield $type->value => [$type, array_map(ResourceType::from(...), array_keys($type->getBaseDeposits()))];
        }
    }

    /** @param list<ResourceType> $deposits */
    #[DataProvider('planets')]
    public function test_every_cost_fits_the_start_share(PlanetType $type, array $deposits): void
    {
        $checked = 0;
        foreach (self::costs() as [$building, $level, $hqLevel, $cost]) {
            $planet = self::planet($type, $deposits, $hqLevel);
            foreach ($cost as $value => $amount) {
                $resource = ResourceType::from($value);
                if ($planet->getStorageLimitPercent($resource) === 0) {
                    continue;
                }
                self::assertLessThanOrEqual(
                    $planet->getStorageLimitQuantity($resource),
                    $amount,
                    sprintf('%s von Stufe %d: %s', $building->value, $level, $value),
                );
                ++$checked;
            }
        }
        self::assertGreaterThan(50, $checked);
    }

    /** Die Werte je HQ-Stufe sind die kleinsten Vielfachen von 250 m³, mit denen die Regel gilt. */
    public function test_hq_volume_is_the_smallest_that_keeps_the_rule(): void
    {
        $needed = [StorageKind::BULK->value => 0, StorageKind::WAREHOUSE->value => 0];
        foreach (self::planets() as [$type, $deposits]) {
            foreach (self::costs() as [, , $hqLevel, $cost]) {
                $withoutHq = self::planet($type, $deposits, 0);
                foreach ($cost as $value => $amount) {
                    $resource = ResourceType::from($value);
                    $percent = $withoutHq->getStorageLimitPercent($resource);
                    if ($percent === 0 || $hqLevel === 0) {
                        continue;
                    }
                    $kind = $resource->getStorageKind();
                    $volume = $amount * ResourceVolumeConfig::getMultiForResource($resource) * 100 / $percent;
                    $missing = ($volume - $withoutHq->getStorageVolumeCapacity($kind)) / $hqLevel;
                    $needed[$kind->value] = max($needed[$kind->value], (int) ceil($missing / 250) * 250);
                }
            }
        }

        self::assertSame($needed, [
            StorageKind::BULK->value => BuildingType::HQ->getStorageContribution(StorageKind::BULK),
            StorageKind::WAREHOUSE->value => BuildingType::HQ->getStorageContribution(StorageKind::WAREHOUSE),
        ]);
    }

    /** @return iterable<array{BuildingType, int, int, array<string, int>}> Gebäude, Ausgangsstufe, HQ-Stufe, Kosten */
    private static function costs(): iterable
    {
        $config = new BuildingCostConfig();
        foreach (self::basicBuildings() as $building) {
            for ($level = 0; $level <= 3; ++$level) {
                yield [$building, $level, $building === BuildingType::HQ ? $level : 1, $config->getCost($building, $level)->resources];
            }
        }
    }

    /** @return list<BuildingType> */
    private static function basicBuildings(): array
    {
        $mines = array_filter(BuildingType::cases(), static fn (BuildingType $type): bool => $type->isMine());

        return [BuildingType::HQ, ...self::SUPPLIERS_AND_SMELTER, ...array_values($mines)];
    }

    /** @param list<ResourceType> $deposits je Vorkommen steht eine Mine Stufe 1 */
    private static function planet(PlanetType $type, array $deposits, int $hqLevel): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type, PlanetSize::MEDIUM);
        foreach ($deposits as $resource) {
            $planet->addDeposit(ResourceDeposit::generateDepositWithAmount($resource, 1000));
            $planet->addBuilding(Building::createNewBuilding(self::mineFor($resource)));
        }
        if ($hqLevel > 0) {
            $hq = Building::createNewBuilding(BuildingType::HQ);
            $hq->setLevel($hqLevel);
            $planet->addBuilding($hq);
        }

        return $planet;
    }

    private static function mineFor(ResourceType $resource): BuildingType
    {
        return match ($resource) {
            ResourceType::IRON_ORE => BuildingType::IRON_MINE,
            ResourceType::COAL => BuildingType::COAL_MINE,
            ResourceType::COPPER_ORE => BuildingType::COPPER_MINE,
            ResourceType::SILICON => BuildingType::SILICON_MINE,
            ResourceType::ALUMINUM_ORE => BuildingType::ALUMINUM_MINE,
            ResourceType::TITANIUM_ORE => BuildingType::TITANIUM_MINE,
            ResourceType::URANIUM_ORE => BuildingType::URANIUM_MINE,
            ResourceType::PLASTIC_RESIN => BuildingType::PLASTIC_RESIN_MINE,
            ResourceType::TRITIUM_ORE => BuildingType::TRITIUM_MINE,
        };
    }
}
