<?php

declare(strict_types=1);

namespace App\Tick\ValueObject;

use DateTimeImmutable;

/**
 * T-198: Zähler eines Vorspul-Schritts.
 */
readonly class TimeAdvanceResult
{
    public function __construct(
        /** Spielzeit nach dem Vorspulen. */
        public DateTimeImmutable $now,
        public int $fleetsArrived,
        public int $salvagesProcessed,
        public int $systemsDiscovered,
        public int $researchCompleted,
        public int $crewTrained,
        public int $ticksProcessed,
        /** Fällige Ticks über der Obergrenze je Aufruf, das nächste Vorspulen holt sie nach. */
        public int $ticksPending,
        /** T-363: Von Sonden erkundete Systeme. */
        public int $systemsExplored = 0,
    ) {
    }
}
