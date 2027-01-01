<?php

declare(strict_types=1);

namespace App\Building\ValueObject;

/** T-365: Art eines wartenden Auftrags in der Bauschlange. */
enum BuildJob: string
{
    case BUILD = 'build';
    case UPGRADE = 'upgrade';
    case DEMOLISH = 'demolish';

    public function getLabel(): string
    {
        return match ($this) {
            self::BUILD => 'Neubau',
            self::UPGRADE => 'Ausbau',
            self::DEMOLISH => 'Abriss',
        };
    }
}
