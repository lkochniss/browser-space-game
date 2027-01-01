<?php

declare(strict_types=1);

namespace App\Tests\Tick\Processor;

use App\Building\Model\Building;
use App\Building\Service\RecyclingTable;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\Randomizer;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Processor\RecyclingProcessor;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** T-396: Chancen und Mengen je Schrottart. */
final class RecyclingOddsTest extends TestCase
{
    /** Schrottart => [Prozent, Ertrag oder NULL, kleinste, größte Menge] */
    private const ODDS = [
        'debris_low' => [
            [40, 'iron_ore', 5, 15], [20, 'copper_ore', 3, 10], [18, 'coal', 3, 10], [8, 'iron_bar', 1, 3], [4, 'copper_bar', 1, 2],
            [10, null, 0, 0],
        ],
        'debris_medium' => [
            [30, 'iron_bar', 3, 8], [20, 'silicon', 5, 15], [18, 'steel', 2, 5], [12, 'titanium_ore', 2, 5], [8, 'copper_bar', 2, 5],
            [5, 'chip', 1, 2], [2, 'composite', 1, 1], [5, null, 0, 0],
        ],
        'debris_high' => [
            [25, 'steel', 5, 12], [20, 'titanium_bar', 2, 6], [15, 'composite', 1, 3], [15, 'uranium_ore', 3, 8], [12, 'chip', 1, 3],
            [8, 'aluminum_bar', 3, 8], [3, 'shield_module', 1, 1], [2, null, 0, 0],
        ],
    ];

    /** @return iterable<string, array{string, int, int, ?string, int, int}> */
    public static function rows(): iterable
    {
        foreach (self::ODDS as $debris => $rows) {
            $sum = 0;
            foreach ($rows as [$percent, $output, $min, $max]) {
                yield sprintf('%s: %s', $debris, $output ?? 'nichts') => [$debris, $sum + 1, $sum += $percent, $output, $min, $max];
            }
            self::assertSame(100, $sum);
        }
    }

    #[DataProvider('rows')]
    public function test_each_row_is_hit_by_exactly_its_percent_of_rolls(string $debris, int $first, int $last, ?string $output, int $min, int $max): void
    {
        foreach ([[$first, false, $min], [$last, true, $max]] as [$roll, $highest, $amount]) {
            $planet = $this->planet([$debris => 2]);

            $this->recycle($planet, $roll, $highest);

            $stock = [];
            foreach ($planet->getResources() as $resource) {
                if ($resource->getAmount() > 0) {
                    $stock[$resource->getType()->value] = $resource->getAmount();
                }
            }
            // Stufe 1 verarbeitet zwei Stück, beide mit demselben Wurf.
            self::assertSame($output === null ? [] : [$output => 2 * $amount], $stock, sprintf('Wurf %d', $roll));
        }
    }

    public function test_a_rare_product_is_lost_only_when_its_storage_is_full(): void
    {
        $planet = $this->planet(['debris_high' => 4]);
        $this->recycle($planet, 98, false);
        // Der Planet gehört niemandem, es gibt also keine Forschung.
        self::assertNull($planet->getPlayer());
        self::assertSame(2, $planet->getResourceAmount(ResourceType::SHIELD_MODULE));

        $now = new DateTimeImmutable('2030-01-01');
        $planet->ensureResource(ResourceType::IRON_BAR)->setAmount($planet->maxAddableQuantity(ResourceType::IRON_BAR, 1_000_000, $now));
        self::assertSame(0, $planet->maxAddableQuantity(ResourceType::SHIELD_MODULE, 1, $now));
        $used = $planet->getStorageVolumeUsed(StorageKind::WAREHOUSE);

        $this->recycle($planet, 98, false);

        self::assertSame(0, $planet->getResourceAmount(ResourceType::DEBRIS_HIGH));
        self::assertSame(2, $planet->getResourceAmount(ResourceType::SHIELD_MODULE));
        self::assertSame($used, $planet->getStorageVolumeUsed(StorageKind::WAREHOUSE));
    }

    public function test_bulk_from_scrap_ends_at_its_share(): void
    {
        $planet = $this->planet(['debris_high' => 2]);
        $planet->setBulkShares(['iron_ore' => 100]);

        $this->recycle($planet, 61, true);

        self::assertSame(0, $planet->getResourceAmount(ResourceType::URANIUM_ORE));
        self::assertSame(0, $planet->getResourceAmount(ResourceType::DEBRIS_HIGH));
    }

    private function recycle(Planet $planet, int $roll, bool $highest): void
    {
        $randomizer = new class ($roll, $highest) extends Randomizer {
            private bool $rollsRow = true;

            public function __construct(private readonly int $roll, private readonly bool $highest)
            {
            }

            public function intBetween(int $min, int $max): int
            {
                if ($this->rollsRow) {
                    TestCase::assertSame([1, 100], [$min, $max]);
                    // Ohne Ertrag folgt kein Wurf für die Menge, beide Stücke würfeln dann nur die Zeile.
                    $this->rollsRow = false;

                    return $this->roll;
                }
                if ([$min, $max] === [1, 100]) {
                    return $this->roll;
                }
                $this->rollsRow = true;

                return $this->highest ? $max : $min;
            }
        };
        (new RecyclingProcessor(new RecyclingTable(), $randomizer))->process($planet, new DateTimeImmutable('2030-01-01'));
    }

    /** @param array<string, int> $debris */
    private function planet(array $debris): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->getPopulation()->grow(100);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::RECYCLING_PLANT, 1));
        $planet->setBulkShares(['iron_ore' => 20, 'copper_ore' => 20, 'coal' => 20, 'silicon' => 20, 'titanium_ore' => 10, 'uranium_ore' => 10]);
        foreach ($debris as $value => $amount) {
            $planet->addResource(Resource::generateWithAmount(ResourceType::from($value), $amount));
        }

        return $planet;
    }
}
