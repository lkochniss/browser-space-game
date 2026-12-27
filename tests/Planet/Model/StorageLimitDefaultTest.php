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

    #[DataProvider('bulkDepositCounts')]
    public function test_bulk_default_depends_on_the_number_of_bulk_deposits(int $deposits, int $percent): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, $deposits));

        // Auch ein Schüttgut ohne eigenes Vorkommen (Trümmer) bekommt die gesenkte Vorgabe
        foreach ([...self::BULK, ResourceType::DEBRIS_LOW] as $type) {
            self::assertSame($percent, $planet->getStorageLimitPercent($type), $type->value);
        }
    }

    /**
     * @return iterable<string, array{int, int}> Vorkommen, Vorgabe in Prozent
     */
    public static function bulkDepositCounts(): iterable
    {
        yield 'none' => [0, 25];
        yield 'one' => [1, 25];
        yield 'two' => [2, 25];
        yield 'three' => [3, 25];
        yield 'four' => [4, 25];
        yield 'five' => [5, 20];
        yield 'six' => [6, 16];
        yield 'seven' => [7, 14];
        yield 'nine' => [9, 11];
    }

    public function test_deposits_outside_the_bulk_storage_are_not_counted(): void
    {
        $planet = $this->planetWith(
            ResourceType::IRON_ORE,
            ResourceType::COAL,
            ResourceType::COPPER_ORE,
            ResourceType::SILICON,
            ResourceType::WATER,
            ResourceType::OXYGEN,
        );

        self::assertSame(25, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
    }

    public function test_other_storage_kinds_keep_their_default_on_a_six_deposit_planet(): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 6));

        self::assertSame(100, $planet->getStorageLimitPercent(ResourceType::WATER));
        self::assertSame(100, $planet->getStorageLimitPercent(ResourceType::FOOD));
        self::assertSame(100, $planet->getStorageLimitPercent(ResourceType::OXYGEN));
        self::assertSame(25, $planet->getStorageLimitPercent(ResourceType::IRON_BAR));
    }

    /** T-292: Das Uran der Heimat lässt den übrigen Vorkommen ihren Platz. */
    public function test_home_uranium_takes_only_four_percent(): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 7));
        $planet->markAsHome();

        self::assertSame(16, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertSame(4, $planet->getStorageLimitPercent(ResourceType::URANIUM_ORE));
        // Genug für den Hyperraum-Antrieb, auch ohne jedes Gebäude
        self::assertSame(80, $planet->getStorageLimitQuantity(ResourceType::URANIUM_ORE));
    }

    public function test_a_player_limit_stays_when_another_deposit_appears(): void
    {
        $planet = $this->planetWith(...array_slice(self::BULK, 0, 6));
        $planet->setStorageLimitPercent(ResourceType::IRON_ORE, 25);

        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::URANIUM_ORE, 1));

        self::assertSame(25, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertSame(14, $planet->getStorageLimitPercent(ResourceType::COAL));
    }

    /** T-339: Die kleinen Vorkommen nehmen Eisen und Kohle nichts weg. */
    public function test_a_terran_colony_keeps_its_iron_and_coal_limit(): void
    {
        $planet = $this->planetWithTypeDeposits(PlanetType::TERRAN);

        self::assertSame(
            [25, 25, 16, 16, 16],
            array_map($planet->getStorageLimitPercent(...), [
                ResourceType::IRON_ORE, ResourceType::COAL,
                ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE, ResourceType::URANIUM_ORE,
            ]),
        );
    }

    /** T-339: Vor den neuen Vorkommen galten auf jedem Planetentyp 25 %. */
    public function test_no_planet_type_lowers_the_default_of_its_normal_deposits(): void
    {
        foreach (PlanetType::cases() as $type) {
            $planet = $this->planetWithTypeDeposits($type);
            $sum = 0;
            foreach (array_keys($type->getBaseDeposits()) as $value) {
                $resource = ResourceType::from($value);
                $sum += $planet->getStorageLimitPercent($resource);
                if (!in_array($resource, $type->getSmallDepositResources(), true)) {
                    self::assertSame(25, $planet->getStorageLimitPercent($resource), $type->value . ' ' . $value);
                }
            }
            self::assertLessThanOrEqual(100, $sum, $type->value);
        }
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
