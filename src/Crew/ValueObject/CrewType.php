<?php

declare(strict_types=1);

namespace App\Crew\ValueObject;

/**
 * T-104a Crew-Foundation: CAPTAIN, T-348: GOVERNOR. T-104c erweitert um ENGINEER + DIPLOMAT.
 */
enum CrewType: string
{
    case CAPTAIN = 'captain';
    case GOVERNOR = 'governor';

    /**
     * T-104a Training-Duration-Formel pro Crew-Type.
     * Captain: 60min × 2^count → erste schnell, später teuer.
     * Governor: 60min × (count + 1). Ihre Zahl begrenzen schon die Kolonien, verdoppelt bräuchte der neunte über 10 Tage.
     *
     * @param int $existingCount Anzahl bereits trainierter Crew dieses Typs beim Player
     */
    public function getTrainingDurationSeconds(int $existingCount): int
    {
        return match ($this) {
            self::CAPTAIN => 3600 * (2 ** max(0, $existingCount)),
            self::GOVERNOR => 3600 * (max(0, $existingCount) + 1),
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::CAPTAIN => 'Captain',
            self::GOVERNOR => 'Gouverneur',
        };
    }
}
