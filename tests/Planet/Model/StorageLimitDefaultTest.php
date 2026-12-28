<?php

declare(strict_types=1);

namespace App\Tests\Planet\Model;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Research\Service\ResearchTree;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ResourceType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * T-262: Die Vorgabe-Grenze im Schüttgutlager richtet sich nach der Zahl der Schüttgut-Vorkommen.
 */
final class StorageLimitDefaultTest extends TestCase
{
    private const BULK = [
        ResourceType::IRON_ORE,
        ResourceType::COAL,
        ResourceType::COPPER_ORE,
        ResourceType::SILICON,
        ResourceType::ALUMINUM_ORE,
        ResourceType::TITANIUM_ORE,
        ResourceType::URANIUM_ORE,
        ResourceType::TRITIUM_ORE,
        ResourceType::PLASTIC_RESIN,
    ];

    /** @param list<int> $others Anteile der übrigen Vorkommen */
    #[DataProvider('startShares')]
    public function test_the_start_split_gives_iron_55_and_the_rest_to_the_other_deposits(int $deposits, int $iron, array $others): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, $deposits));

        $shares = $planet->getBulkShares();

        self::assertSame(100, array_sum($shares));
        self::assertSame($iron, $shares['iron_ore']);
        self::assertSame($others, array_values(array_filter(array_diff_key($shares, ['iron_ore' => 0]))));
        self::assertSame(0, $planet->getStorageLimitPercent(ResourceType::DEBRIS_LOW));
        self::assertFalse($planet->hasCustomStorageLimit(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{int, int, list<int>}> */
    public static function startShares(): iterable
    {
        yield 'none' => [0, 100, []];
        yield 'iron only' => [1, 100, []];
        yield 'two' => [2, 55, [45]];
        yield 'three' => [3, 55, [23, 22]];
        yield 'seven, like home' => [7, 55, [8, 8, 8, 7, 7, 7]];
        yield 'nine' => [9, 55, [6, 6, 6, 6, 6, 5, 5, 5]];
    }

    public function test_every_planet_type_has_a_start_split_of_100(): void
    {
        foreach (PlanetType::cases() as $type) {
            self::assertSame(100, array_sum($this->planetWithTypeDeposits($type)->getBulkShares()), $type->value);
        }
    }

    /**
     * @param array<string, int> $stored
     * @param array<string, int> $expected ohne die Stoffe mit 0 %
     */
    #[DataProvider('oldLimits')]
    public function test_old_single_limits_are_scaled_to_100(array $stored, array $expected): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 7));
        $planet->markAsHome();
        (new ReflectionProperty(Planet::class, 'storageLimits'))->setValue($planet, $stored);

        self::assertSame($expected, array_filter($planet->getBulkShares()));
    }

    /** @return iterable<string, array{array<string, int>, array<string, int>}> */
    public static function oldLimits(): iterable
    {
        $start = ['iron_ore' => 55, 'coal' => 8, 'copper_ore' => 8, 'silicon' => 8, 'aluminum_ore' => 7, 'titanium_ore' => 7, 'uranium_ore' => 7];
        yield 'nur Lagerhaus' => [['iron_bar' => 60], $start];
        yield '35 % aus dem alten Claim' => [['iron_ore' => 35], $start];
        yield 'alles auf 0' => [array_fill_keys(array_keys($start), 0), $start];
        // 60 + 5 * 16 + 4 = 144
        yield 'ein Wert, Summe über 100' => [['iron_ore' => 60], ['iron_ore' => 42, 'coal' => 11, 'copper_ore' => 11, 'silicon' => 11, 'aluminum_ore' => 11, 'titanium_ore' => 11, 'uranium_ore' => 3]];
        // 35 + 0 + 4 * 16 + 4 = 103, dazu 20 für einen Stoff ohne Vorkommen
        yield 'Stoff ohne Vorkommen' => [['iron_ore' => 35, 'coal' => 0, 'debris_low' => 20], ['iron_ore' => 29, 'copper_ore' => 13, 'silicon' => 13, 'aluminum_ore' => 13, 'titanium_ore' => 13, 'uranium_ore' => 3, 'debris_low' => 16]];
    }

    public function test_other_storage_kinds_keep_their_default(): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 6));

        self::assertSame(100, $planet->getStorageLimitPercent(ResourceType::WATER));
        self::assertSame(100, $planet->getStorageLimitPercent(ResourceType::FOOD));
        self::assertSame(100, $planet->getStorageLimitPercent(ResourceType::OXYGEN));
        self::assertSame(25, $planet->getStorageLimitPercent(ResourceType::IRON_BAR));
    }

    public function test_chosen_shares_stay_when_another_deposit_appears(): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 6));
        $planet->setBulkShares(['iron_ore' => 75, 'coal' => 25]);

        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::URANIUM_ORE, 1));

        self::assertSame(['iron_ore' => 75, 'coal' => 25], array_filter($planet->getBulkShares()));
    }

    /** T-339: Auch ohne Depot und auf der Heimat reicht die Vorgabe für die neuen Barren-Preise. */
    public function test_titanium_bars_for_warp_and_jump_drive_fit_the_default_limit(): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 7));
        $planet->markAsHome();
        $tree = new ResearchTree();

        foreach (['ftl_warp' => 50, 'ftl_jumpdrive' => 200] as $slug => $bars) {
            self::assertSame($bars, $tree->get($slug)->resourceCostBase[ResourceType::TITANIUM_BAR->value]);
            self::assertArrayNotHasKey(ResourceType::TITANIUM_ORE->value, $tree->get($slug)->resourceCostBase);
            self::assertGreaterThanOrEqual($bars, $planet->getStorageLimitQuantity(ResourceType::TITANIUM_BAR));
        }
    }

    private function planetWithTypeDeposits(PlanetType $type): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        foreach ($type->generateDeposits(PlanetSize::MEDIUM) as $value => $amount) {
            $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::from($value), $amount));
        }

        return $planet;
    }

    private function planetWith(ResourceType ...$types): Planet
    {
        // Kein Typ mit kleinen Vorkommen (T-339): hier zählen alle Erze gleich.
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::BARREN);
        foreach ($types as $type) {
            $planet->addDeposit(ResourceDeposit::generateDepositWithAmount($type, 1000));
        }

        return $planet;
    }
}
