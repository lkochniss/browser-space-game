<?php

declare(strict_types=1);

namespace App\Tests\Common\Service;

use App\Common\Service\Randomizer;
use PHPUnit\Framework\TestCase;

final class RandomizerSeedTest extends TestCase
{
    public function test_same_seed_gives_the_same_sequence_and_other_seeds_differ(): void
    {
        $first = $this->sequence('welt:1');

        self::assertSame($first, $this->sequence('welt:1'));
        self::assertNotSame($first, $this->sequence('welt:2'));
        self::assertNotSame($first, $this->sequence('andere:1'));
        self::assertGreaterThanOrEqual(1, min($first));
        self::assertLessThanOrEqual(1000, max($first));
    }

    public function test_a_scope_rolls_the_same_no_matter_who_rolled_before(): void
    {
        $randomizer = new Randomizer();
        $roll = static function (string $scope) use ($randomizer): array {
            $randomizer->useScope($scope);

            return array_map(static fn (): int => $randomizer->intBetween(1, 1000), range(1, 20));
        };

        $randomizer->useSeed('welt:1');
        [$a, $b] = [$roll('a'), $roll('b')];
        $randomizer->useSeed('welt:1');
        [$b2, $a2] = [$roll('b'), $roll('a')];

        self::assertSame([$a, $b], [$a2, $b2]);
        self::assertNotSame($a, $b);
    }

    public function test_without_seed_chance_is_real_again(): void
    {
        $randomizer = new Randomizer();
        $after = [];
        for ($i = 0; $i < 2; ++$i) {
            $randomizer->useSeed('welt:1');
            $randomizer->useSeed(null);
            $after[] = array_map(static fn (): int => $randomizer->intBetween(1, 1_000_000), range(1, 20));
        }

        self::assertNotSame($after[0], $after[1]);
    }

    /** @return list<int> */
    private function sequence(string $seed): array
    {
        $randomizer = new Randomizer();
        $randomizer->useSeed($seed);

        return array_map(static fn (): int => $randomizer->intBetween(1, 1000), range(1, 20));
    }
}
