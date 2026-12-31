<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Player\Model\Player;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\ClusterKind;

/**
 * T-316: Entfernung eines Systems vom Heimatsystem eines Spielers, als Zahl zum Sortieren und als Text.
 * T-370: Der Text kennzeichnet auch Systeme im Außencluster.
 */
final readonly class HomeDistance
{
    private function __construct(private ?SolarSystem $home)
    {
    }

    public static function of(Player $player): self
    {
        foreach ($player->getPlanets() as $planet) {
            if ($planet->isHomePlanet() && $planet->getSolarSystem() !== null) {
                return new self($planet->getSolarSystem());
            }
        }

        return new self(null);
    }

    /** NULL, wenn es kein Heimatsystem gibt. */
    public function steps(?SolarSystem $system): ?int
    {
        return $system === null ? null : $this->home?->stepsTo($system);
    }

    public function label(?SolarSystem $system): ?string
    {
        $steps = $this->steps($system);
        $cluster = $system?->getCluster() === ClusterKind::OUTER ? ClusterKind::OUTER->getLabel() . ', ' : '';

        return match ($steps) {
            null => null,
            0 => 'Heimat',
            1 => $cluster . '1 Schritt von der Heimat',
            default => sprintf('%s%d Schritte von der Heimat', $cluster, $steps),
        };
    }
}
