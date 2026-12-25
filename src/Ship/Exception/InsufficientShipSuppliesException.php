<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use DomainException;

/**
 * T-287: Tank und Bestand des eigenen Liegeplatzes decken die Ticks nicht.
 */
final class InsufficientShipSuppliesException extends DomainException
{
    /**
     * @param array<string, int> $missing ResourceType-Wert => fehlende Menge
     */
    public function __construct(
        public readonly array $missing,
        public readonly int $ticks,
        public readonly bool $canRefuel,
        public readonly int $reserve = 0,
    ) {
        $parts = [];
        foreach ($missing as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, $resource);
        }
        parent::__construct(sprintf(
            'Ship supplies do not last %d tick(s)%s: missing %s%s',
            $ticks,
            $reserve > 0 ? sprintf(' including %d for the way back to your nearest planet', $reserve) : '',
            implode(', ', $parts),
            $canRefuel && $reserve === 0 ? '' : ' (ships refuel only at your own planets)',
        ));
    }
}
