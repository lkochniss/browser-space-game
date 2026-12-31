<?php

declare(strict_types=1);

namespace App\Stargate\ValueObject;

/** T-279: Zustand einer Stufe aus Sicht des Spielers. */
enum StargateStageState: string
{
    case DONE = 'done';
    case RUNNING = 'running';
    case PAUSED = 'paused';
    case AVAILABLE = 'available';
    case LOCKED = 'locked';

    public function getLabel(): string
    {
        return match ($this) {
            self::DONE => 'Fertig',
            self::RUNNING => 'Im Bau',
            self::PAUSED => 'Pausiert',
            self::AVAILABLE => 'Bereit zum Beginnen',
            self::LOCKED => 'Gesperrt',
        };
    }
}
