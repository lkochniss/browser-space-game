<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Planet\ValueObject\StorageTooSmall;
use DomainException;

/**
 * T-287: Tank und Bestand des eigenen Liegeplatzes decken Flug oder Bergung nicht.
 */
final class InsufficientShipSuppliesException extends DomainException
{
    /**
     * @param array<string, int> $missing  ResourceType-Wert => fehlende Menge
     * @param int                $supplies nötig je Wasser, Nahrung und Sauerstoff
     * @param list<StorageTooSmall> $tooSmall T-337: Rohstoffe, deren Menge am Liegeplatz nie zugleich liegt
     * @param bool $ownTarget T-366: der Flug geht zu einem eigenen Planeten, siehe `forOwnTarget()`
     */
    public function __construct(
        public readonly array $missing,
        public readonly int $supplies,
        public readonly bool $canRefuel,
        public readonly int $reserve = 0,
        public readonly array $tooSmall = [],
        public readonly bool $ownTarget = false,
    ) {
        $parts = [];
        foreach ($missing as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, $resource);
        }
        parent::__construct(sprintf(
            'Ship supplies do not suffice, needed are %d of each%s: missing %s%s',
            $supplies,
            $reserve > 0 ? sprintf(' including %d for the way back to your nearest planet', $reserve) : '',
            implode(', ', $parts),
            $canRefuel && $reserve === 0 ? '' : ' (ships refuel only at your own planets)',
        ) . StorageTooSmall::describe($tooSmall));
    }

    /** T-366: Die Prüfung der Vorräte kennt das Ziel nicht, wer es kennt, ergänzt es. */
    public function forOwnTarget(): self
    {
        return new self($this->missing, $this->supplies, $this->canRefuel, $this->reserve, $this->tooSmall, true);
    }
}
