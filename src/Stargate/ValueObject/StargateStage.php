<?php

declare(strict_types=1);

namespace App\Stargate\ValueObject;

/** T-279: Eine Stufe des Sternentors, Werte in `StargateStageConfig`. */
final readonly class StargateStage
{
    /**
     * @param array<string, int> $cost            ResourceType-Wert => Menge
     * @param int                $rewardAmount    Planetenplätze, Prozent oder Systeme, je nach Belohnung
     * @param int                $requiredPlanets so viele Planeten braucht der Spieler zum Beginnen
     */
    public function __construct(
        public int $number,
        public string $name,
        public array $cost,
        public StargateReward $reward,
        public int $rewardAmount,
        public int $requiredPlanets = 1,
    ) {
    }
}
