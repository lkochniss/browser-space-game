<?php

declare(strict_types=1);

namespace App\POI\Service;

use App\POI\Model\PirateNest;
use App\POI\ValueObject\NestStrength;
use App\POI\ValueObject\PoiId;
use App\SolarSystem\Model\SolarSystem;

/** T-074: Setzt die Piratennester einer Galaxie. Speichert nicht. Je System höchstens ein Nest, ein zweiter Aufruf ändert nichts. */
final readonly class PirateNestPlacement
{
    /**
     * Ein schwaches Nest im Heimatsystem und eins im nächsten anderen System.
     *
     * @param iterable<SolarSystem> $startCluster
     */
    public function placeWeak(SolarSystem $home, iterable $startCluster): void
    {
        $others = [];
        foreach ($startCluster as $system) {
            if ($system === $home) {
                continue;
            }
            if (self::hasNest($system)) {
                $others = [];
                break;
            }
            $others[] = $system;
        }
        usort($others, static fn (SolarSystem $a, SolarSystem $b): int => [$home->stepsTo($a), $a->getName()] <=> [$home->stepsTo($b), $b->getName()]);

        foreach ([$home, ...array_slice($others, 0, 1)] as $system) {
            $this->place($system, NestStrength::WEAK);
        }
    }

    public function placeStrong(SolarSystem $outer): void
    {
        $this->place($outer, NestStrength::STRONG);
    }

    private function place(SolarSystem $system, NestStrength $strength): void
    {
        if (!self::hasNest($system)) {
            $system->addPoi(new PirateNest(PoiId::generate(), $system, $strength, sprintf('Piratennest %s', $system->getName())));
        }
    }

    private static function hasNest(SolarSystem $system): bool
    {
        foreach ($system->getPois() as $poi) {
            if ($poi instanceof PirateNest) {
                return true;
            }
        }

        return false;
    }
}
