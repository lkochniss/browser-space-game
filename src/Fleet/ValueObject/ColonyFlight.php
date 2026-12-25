<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

/**
 * T-294: Auftrag einer Flotte aus einem Kolonieschiff und seinen Begleitern (T-328).
 */
enum ColonyFlight: string
{
    /** Gründet bei Ankunft die Kolonie. */
    case OUTBOUND = 'outbound';

    /** Kehrt mit Schiff und Ladung zum Abflugplaneten zurück. */
    case RETURNING = 'returning';
}
