<?php

declare(strict_types=1);

namespace App\Tests\Planet\ValueObject;

use App\Building\Model\Building;
use App\Building\Service\ResourceBuildingMap;
use App\Building\Service\ResourceProductionHelper;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Policy\BasicResourceExtractionPolicy;
use App\Tick\Processor\ResourceProductionProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-255: Vorkommen je Planetentyp und Größe.
 */
final class DepositLifetimeTest extends TestCase
{
    /** 2 Jahre zu je 35.040 Ticks */
    private const TWO_YEARS_IN_TICKS = 70_080;

    /** Mittlerer Planet: Basisförderung je Tick × 350.400, bewusst ausgeschrieben */
    private const MEDIUM = [
        'terran' => [
            'iron_ore' => 5_256_000, 'coal' => 5_256_000,
            // T-339: Basisförderung × 35.040
            'aluminum_ore' => 280_320, 'titanium_ore' => 140_160, 'uranium_ore' => 70_080,
        ],
        'barren' => ['iron_ore' => 5_256_000, 'copper_ore' => 2_803_200],
        'ice' => ['silicon' => 2_102_400, 'tritium_ore' => 1_051_200],
        'gas_giant' => [],
        'ocean' => ['aluminum_ore' => 2_803_200, 'plastic_resin' => 1_752_000],
        'volcanic' => ['uranium_ore' => 700_800, 'iron_ore' => 5_256_000, 'tritium_ore' => 1_051_200],
        'desert' => ['silicon' => 2_102_400, 'titanium_ore' => 1_401_600],
    ];

    private const SIZE_FACTORS = ['tiny' => 0.5, 'small' => 0.75, 'medium' => 1.0, 'large' => 1.5, 'huge' => 2.0];

    /**
     * @return iterable<string, array{PlanetType, PlanetSize}>
     */
    public static function typeAndSize(): iterable
    {
        foreach (PlanetType::cases() as $type) {
            foreach (PlanetSize::cases() as $size) {
                yield $type->value . ' ' . $size->value => [$type, $size];
            }
        }
    }

    #[DataProvider('typeAndSize')]
    public function test_generated_deposits_scale_with_size(PlanetType $type, PlanetSize $size): void
    {
        $expected = array_map(
            static fn (int $amount): int => (int) ($amount * self::SIZE_FACTORS[$size->value]),
            self::MEDIUM[$type->value],
        );
        $actual = $type->generateDeposits($size);
        ksort($expected);
        ksort($actual);

        self::assertSame($expected, $actual);
    }

    /**
     * Gemessen an der echten Förderung einer Mine Stufe 5 auf einem Planeten ohne Boni (TERRAN).
     */
    #[DataProvider('typesWithDeposits')]
    public function test_level_5_mine_needs_at_least_two_years_for_a_medium_deposit(PlanetType $type): void
    {
        foreach ($type->generateDeposits(PlanetSize::MEDIUM) as $resourceValue => $amount) {
            $resource = ResourceType::from($resourceValue);
            if (in_array($resource, $type->getSmallDepositResources(), true)) {
                continue;
            }
            $perTick = $this->minedInOneTick($resource, $amount, level: 5);

            self::assertGreaterThan(0, $perTick, $resourceValue);
            self::assertGreaterThanOrEqual(self::TWO_YEARS_IN_TICKS, intdiv($amount, $perTick), $resourceValue);
        }
    }

    /**
     * @return iterable<string, array{PlanetType}>
     */
    public static function typesWithDeposits(): iterable
    {
        foreach (PlanetType::cases() as $type) {
            if ($type !== PlanetType::GAS_GIANT) {
                yield $type->value => [$type];
            }
        }
    }

    private function minedInOneTick(ResourceType $resource, int $amount, int $level): int
    {
        $mine = [
            'iron_ore' => BuildingType::IRON_MINE,
            'coal' => BuildingType::COAL_MINE,
            'copper_ore' => BuildingType::COPPER_MINE,
            'silicon' => BuildingType::SILICON_MINE,
            'aluminum_ore' => BuildingType::ALUMINUM_MINE,
            'titanium_ore' => BuildingType::TITANIUM_MINE,
            'uranium_ore' => BuildingType::URANIUM_MINE,
            'plastic_resin' => BuildingType::PLASTIC_RESIN_MINE,
            'tritium_ore' => BuildingType::TRITIUM_MINE,
        ][$resource->value];
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        (new Player(PlayerId::generate()))->claimPlanet($planet);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        $planet->getPopulation()->grow(1_000); // T-271: genug Arbeiter
        $planet->addBuilding(new Building(BuildingId::generate(), $mine, $level));
        $planet->addResource(Resource::generateEmptyResource($resource));
        $deposit = ResourceDeposit::generateDepositWithAmount($resource, $amount);
        $planet->addDeposit($deposit);

        $map = new ResourceBuildingMap();
        (new ResourceProductionProcessor(
            new BasicResourceExtractionPolicy($map),
            $map,
            new ResourceProductionConfig(),
            new ResourceProductionHelper($map),
            new MiningResearch($this->createStub(PlayerResearchRepository::class)),
        ))->process($planet);

        return $amount - $deposit->getAmount();
    }
}
