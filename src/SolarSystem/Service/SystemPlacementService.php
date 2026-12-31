<?php

declare(strict_types=1);

namespace App\SolarSystem\Service;

use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;

/**
 * T-293: Verteilt Systeme auf der Karte. Entfernung in Schritten: `SolarSystem::stepsTo()`.
 *
 * Von der Heimat geht eine Kette nach außen: das n-te System liegt n Schritte von der Heimat und
 * 1 Schritt vom vorigen. So ist jedes System über Kolonien als Zwischenstopps erreichbar.
 *
 * T-370: Außencluster liegen als Block links von allem Bisherigen, neue Startcluster rechts. So treffen sie sich nie.
 */
readonly class SystemPlacementService
{
    /** T-370: So viele Felder bleiben zwischen einem Außencluster und dem nächsten System links und rechts frei. */
    private const CLUSTER_GAP = 5;

    public function __construct(private SolarSystemRepository $systems)
    {
    }

    /**
     * Legt eine Heimat mit ihren Systemen rechts neben alle bisherigen, 2 Schritte vom nächsten entfernt.
     *
     * @param list<SolarSystem> $others die nächsten zuerst
     */
    public function place(SolarSystem $home, array $others): void
    {
        $neighbour = $this->systems->findRightmost();
        $homeX = $neighbour === null ? 0 : $neighbour->getPositionX() + 2;
        $homeY = $neighbour?->getPositionY() ?? 0;
        $home->placeAt($homeX, $homeY);

        $previous = $home;
        foreach ($others as $index => $system) {
            $candidates = [];
            foreach ([-1, 0, 1] as $dx) {
                foreach ([-1, 0, 1] as $dy) {
                    $x = $previous->getPositionX() + $dx;
                    $y = $previous->getPositionY() + $dy;
                    // Nie links der Heimat: dort liegen die Systeme anderer Spieler.
                    if ($x >= $homeX && max(abs($x - $homeX), abs($y - $homeY)) === $index + 1) {
                        $candidates[] = [$x, $y];
                    }
                }
            }
            $system->placeAt(...$candidates[array_rand($candidates)]);
            $previous = $system;
        }
    }

    /**
     * T-370: Legt die Systeme als möglichst quadratischen Block um eine eigene Mitte, auf der Höhe des Tors.
     *
     * @param list<SolarSystem> $systems
     */
    public function placeBehindGate(SolarSystem $gate, array $systems): void
    {
        $side = (int) ceil(sqrt(count($systems)));
        $left = ($this->systems->findLeftmost()?->getPositionX() ?? 0) - self::CLUSTER_GAP - $side;
        $top = ($gate->getPositionY() ?? 0) - intdiv($side, 2);
        foreach ($systems as $index => $system) {
            $system->placeAt($left + $index % $side, $top + intdiv($index, $side));
        }
    }

    /**
     * Spielstände von vorher: Systeme ohne Position bekommen eine. Besiedelte liegen der Heimat am
     * nächsten, danach die, in denen Schiffe sind oder hinfliegen.
     *
     * @param list<string> $visitedIds IDs der Systeme mit Schiffen
     *
     * @return bool ob etwas geändert wurde
     */
    public function placeMissing(array $visitedIds): bool
    {
        $homes = [];
        $others = [];
        foreach ($this->systems->findBy(['positionX' => null], ['id' => 'ASC']) as $system) {
            $rank = in_array((string) $system->getId(), $visitedIds, true) ? 1 : 2;
            foreach ($system->getPlanets() as $planet) {
                $rank = match (true) {
                    $planet->isHomePlanet() => -1,
                    $planet->getPlayer() !== null => min($rank, 0),
                    default => $rank,
                };
            }
            if ($rank === -1) {
                $homes[] = $system;
            } else {
                $others[] = [$rank, $system];
            }
        }
        usort($others, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $others = array_column($others, 1);
        if ($homes === [] && $others === []) {
            return false;
        }

        // Bei mehreren Spielern gleich viele Systeme je Heimat.
        $homes = $homes === [] ? [array_shift($others)] : $homes;
        $size = max(1, (int) ceil(count($others) / count($homes)));
        foreach ($homes as $index => $home) {
            $this->place($home, array_slice($others, $index * $size, $size));
            $this->systems->flush();
        }

        return true;
    }
}
