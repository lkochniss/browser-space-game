<?php

declare(strict_types=1);

namespace App\Common\Service;

/**
 * Wrapper um `random_int` damit Tests deterministisches Verhalten injecten können.
 *
 * Default: nutzt PHP's CSPRNG, im Welt-Tick eine Folge aus Welt-Seed und Tick-Nummer. Tests können `FixedSequenceRandomizer` (oder eigene
 * Stub-Implementierung) injecten.
 */
class Randomizer
{
    private ?\Random\Randomizer $seeded = null;

    /**
     * T-209: Ab jetzt eine feste Zahlenfolge aus diesem Seed, mit `null` wieder echter Zufall.
     */
    public function useSeed(?string $seed): void
    {
        $this->seeded = $seed === null
            ? null
            : new \Random\Randomizer(new \Random\Engine\Xoshiro256StarStar(hash('sha256', $seed, true)));
    }

    public function intBetween(int $min, int $max): int
    {
        if ($min > $max) {
            throw new \InvalidArgumentException(sprintf('min (%d) > max (%d)', $min, $max));
        }

        return $this->seeded?->getInt($min, $max) ?? random_int($min, $max);
    }

    /**
     * Würfelt 1..100 und gibt true wenn ≤ $percent.
     */
    public function chancePercent(int $percent): bool
    {
        if ($percent <= 0) {
            return false;
        }
        if ($percent >= 100) {
            return true;
        }

        return $this->intBetween(1, 100) <= $percent;
    }
}
