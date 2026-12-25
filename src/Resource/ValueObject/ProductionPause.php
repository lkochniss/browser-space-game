<?php

declare(strict_types=1);

namespace App\Resource\ValueObject;

/** T-310: Warum ein Rohstoff nicht oder nur zum Teil erzeugt wird. */
enum ProductionPause: string
{
    case LIMIT_REACHED = 'limit_reached';
    case STORAGE_FULL = 'storage_full';

    public function getLabel(): string
    {
        return match ($this) {
            self::LIMIT_REACHED => 'Grenze erreicht',
            self::STORAGE_FULL => 'Lager voll',
        };
    }
}
