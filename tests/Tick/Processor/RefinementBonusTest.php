<?php

declare(strict_types=1);

namespace App\Tests\Tick\Processor;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Service\RefinementConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\ValueObject\TickLength;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-241: Das Kulturzentrum erhöht den Ertrag aus demselben Einsatz.
 * T-340: Der Industriekomplex erhöht den Durchsatz, der Einsatz wächst mit.
 */
final class RefinementBonusTest extends TestCase
{
    private const START = 1_893_456_000;
    private const INPUT = 100_000;

    /** @return iterable<string, array{BuildingType}> */
    public static function refineries(): iterable
    {
        foreach ((new RefinementConfig())->getAllRecipes() as $recipe) {
            yield $recipe->building->value => [$recipe->building];
        }
    }

    #[DataProvider('refineries')]
    public function test_the_cultural_center_raises_the_yield_from_the_same_input(BuildingType $refinery): void
    {
        [$plainOutput, $plainInput] = $this->run100Ticks($this->planet($refinery));
        [$output, $input] = $this->run100Ticks($this->planet($refinery, BuildingType::CULTURAL_CENTER, 1));

        self::assertSame($plainInput, $input);
        self::assertSame((int) ($plainOutput * 1.02), $output);

        [$output, $input] = $this->run100Ticks($this->planet($refinery, BuildingType::CULTURAL_CENTER, 10));
        self::assertSame($plainInput, $input);
        self::assertSame((int) round($plainOutput * 1.2), $output);
    }

    public function test_an_unfinished_cultural_center_changes_nothing(): void
    {
        $planet = $this->planet(BuildingType::IRON_SMELTER, BuildingType::CULTURAL_CENTER, 1);
        $planet->getBuildings()->last()->setFinishedAt(new DateTimeImmutable('@' . (self::START + 1000 * 900)));

        self::assertSame(300, $this->run100Ticks($planet)[0]);
    }

    /** @return iterable<string, array{BuildingType, int}> */
    public static function levels(): iterable
    {
        foreach ([BuildingType::IRON_SMELTER, BuildingType::STEEL_SMELTER, BuildingType::HULL_FOUNDRY] as $refinery) {
            for ($level = 1; $level <= 4; ++$level) {
                yield sprintf('%s, Stufe %d', $refinery->value, $level) => [$refinery, $level];
            }
        }
    }

    #[DataProvider('levels')]
    public function test_the_complex_raises_throughput_and_input_by_a_quarter_per_level(BuildingType $refinery, int $level): void
    {
        [$plainOutput, $plainInput] = $this->run100Ticks($this->planet($refinery));
        [$output, $input] = $this->run100Ticks($this->planet($refinery, BuildingType::INDUSTRIAL_COMPLEX, $level));

        self::assertSame(intdiv($plainOutput * (4 + $level), 4), $output);
        self::assertSame(array_map(static fn (int $used): int => intdiv($used * (4 + $level), 4), $plainInput), $input);
    }

    public function test_complex_and_cultural_center_multiply(): void
    {
        $planet = $this->planet(BuildingType::STEEL_SMELTER, BuildingType::CULTURAL_CENTER, 10);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::INDUSTRIAL_COMPLEX, 4));

        // 100 Ticks × 2 bezahlte Einheiten × 1,2
        self::assertSame([240, [400, 200]], $this->run100Ticks($planet));
    }

    /** Halber Strom: die kleinste Anlage läuft jeden zweiten Tick. Der Bonus darf davon nicht abhängen. */
    public function test_the_bonus_is_exact_when_the_refinery_runs_every_other_tick(): void
    {
        $units = $yield = 0;
        for ($tick = 0; $tick < 1000; ++$tick) {
            $now = new DateTimeImmutable('@' . (self::START + $tick * 900));
            $work = TickLength::unitsInTick(0.5, $now);
            $made = TickLength::yieldInTick($work, 0.5, 1.02, $now);
            self::assertGreaterThanOrEqual($work, $made);
            self::assertTrue($work > 0 || $made === 0, 'ohne Einsatz kein Ertrag');
            $units += $work;
            $yield += $made;
        }

        self::assertSame([500, 510], [$units, $yield]);
    }

    public function test_scarce_input_still_gets_the_bonus_on_average(): void
    {
        $planet = $this->planet(BuildingType::STEEL_SMELTER, BuildingType::CULTURAL_CENTER, 10);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::STEEL_SMELTER, 9));
        $made = 0;
        for ($tick = 0; $tick < 100; ++$tick) {
            $planet->getResource(ResourceType::COAL)->setAmount(4); // Bedarf 10
            $made += $this->tick($planet, $tick, ResourceType::STEEL);
        }

        self::assertEqualsWithDelta(480, $made, 1);
    }

    public function test_a_full_store_pauses_and_keeps_the_input(): void
    {
        $planet = $this->planet(BuildingType::IRON_SMELTER, BuildingType::CULTURAL_CENTER, 10);
        $limit = $planet->getStorageLimitQuantity(ResourceType::IRON_BAR, new DateTimeImmutable('@' . self::START));
        $planet->ensureResource(ResourceType::IRON_BAR)->setAmount($limit);

        self::assertSame([0, [0, 0]], $this->run100Ticks($planet));
    }

    private function planet(BuildingType $refinery, ?BuildingType $extra = null, int $extraLevel = 0): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        for ($i = 0; $i < 100; ++$i) {
            $planet->addBuilding(Building::createNewBuilding(BuildingType::DEPOT, StorageKind::WAREHOUSE));
        }
        $planet->getPopulation()->grow(100_000);
        $planet->addBuilding(new Building(BuildingId::generate(), $refinery, 1));
        $recipe = (new RefinementConfig())->getRecipeForBuilding($refinery);
        $planet->setStorageLimitPercent($recipe->output, 100);
        foreach ($recipe->iterateInputs() as [$input]) {
            // Vorprodukte liegen im selben Lager wie das Ergebnis: nur so viel, wie für alle Stufen reicht.
            $planet->ensureResource($input)->setAmount($input->getStorageKind() === StorageKind::BULK ? self::INPUT : 5_000);
        }
        if ($extra !== null) {
            $planet->addBuilding(new Building(BuildingId::generate(), $extra, $extraLevel));
        }

        return $planet;
    }

    /** @return array{int, list<int>} Ertrag und verbrauchter Einsatz je Zutat */
    private function run100Ticks(Planet $planet): array
    {
        $refinery = null;
        foreach ($planet->getBuildings() as $building) {
            $refinery ??= (new RefinementConfig())->getRecipeForBuilding($building->getType());
        }
        $amounts = static fn (): array => array_map(
            static fn (string $input): int => $planet->getResourceAmount(ResourceType::from($input)),
            array_keys($refinery->inputs),
        );
        $before = $amounts();
        $output = 0;
        for ($tick = 0; $tick < 100; ++$tick) {
            $output += $this->tick($planet, $tick, $refinery->output);
        }

        return [$output, array_map(static fn (int $a, int $b): int => $a - $b, $before, $amounts())];
    }

    private function tick(Planet $planet, int $tick, ResourceType $output): int
    {
        $before = $planet->getResourceAmount($output);
        (new RefinementProductionProcessor(new RefinementConfig()))->process($planet, new DateTimeImmutable('@' . (self::START + $tick * 900)));

        return $planet->getResourceAmount($output) - $before;
    }
}
