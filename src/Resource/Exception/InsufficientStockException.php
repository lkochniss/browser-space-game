<?php

declare(strict_types=1);

namespace App\Resource\Exception;

use DomainException;

/**
 * T-213: Eine Buchung würde einen Bestand unter 0 bringen. Die Spielaktionen prüfen
 * vorher und melden eigene Fehler; diese hier ist die letzte Sicherung.
 */
final class InsufficientStockException extends DomainException
{
    public function __construct(
        public readonly string $stock,
        public readonly int $required,
        public readonly int $available,
    ) {
        parent::__construct(sprintf('Cannot book %d %s: only %d available', $required, $stock, $available));
    }
}
