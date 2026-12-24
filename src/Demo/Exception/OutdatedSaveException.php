<?php

declare(strict_types=1);

namespace App\Demo\Exception;

use RuntimeException;

/**
 * T-250: Die Tabellen sind da, passen aber nicht zum Schema. Nichts wird
 * automatisch verworfen, neu beginnen entscheidet der Spieler.
 */
final class OutdatedSaveException extends RuntimeException
{
    /**
     * @param list<string> $missing fehlende Tabellen bzw. "tabelle.spalte"
     */
    public function __construct(array $missing)
    {
        parent::__construct(sprintf(
            'Der Spielstand passt nicht zum aktuellen Datenbank-Schema (fehlt: %s). Nichts wurde geändert. '
            . 'Neu beginnen verwirft den Spielstand: php bin/console app:demo:run --env=demo --reset',
            implode(', ', $missing),
        ));
    }
}
