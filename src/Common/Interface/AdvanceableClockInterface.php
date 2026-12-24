<?php

declare(strict_types=1);

namespace App\Common\Interface;

/**
 * T-199: Uhr, die sich vorspulen lässt. Muss im Container dasselbe Objekt sein
 * wie ClockInterface, sonst sehen die Services die vorgespulte Zeit nicht.
 */
interface AdvanceableClockInterface extends ClockInterface
{
    public function advanceSeconds(int $seconds): void;
}
