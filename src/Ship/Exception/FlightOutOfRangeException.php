<?php

declare(strict_types=1);

namespace App\Ship\Exception;

use App\Ship\ValueObject\ShipType;
use DomainException;

/**
 * T-287: Der Flug braucht mehr, als ein voller Tank fasst.
 */
final class FlightOutOfRangeException extends DomainException
{
    /**
     * @param array<string, int> $missing T-328: was trotz der Fracht der Transporter fehlt, ResourceType-Wert => Menge. Leer ohne solche Fracht
     * @param bool $ownTarget T-366: der Flug geht zu einem eigenen Planeten, siehe `forOwnTarget()`
     * @param int|null $holdSupplies T-366: Nur der Laderaum ist zu klein: so viel je Vorrat müsste mitfliegen
     * @param int|null $holdRoom T-366: so viel je Vorrat passt neben der Ware hinein, NULL: der Tank ist der Grund
     */
    public function __construct(
        public readonly ShipType $type,
        public readonly int $supplies,
        public readonly int $capacity,
        public readonly int $reserve = 0,
        public readonly array $missing = [],
        public readonly bool $ownTarget = false,
        public readonly ?int $holdSupplies = null,
        public readonly ?int $holdRoom = null,
    ) {
        $parts = [];
        foreach ($missing as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, $resource);
        }
        parent::__construct(sprintf(
            'Flight needs %d of each supply%s, but the tank of %s holds only %d and there is no stopover on your own planets%s',
            $supplies,
            $reserve > 0 ? sprintf(' including %d for the way back, because ships refuel only at your own planets', $reserve) : '',
            $type->value,
            $capacity,
            $parts === [] ? '' : sprintf('. Even with the cargo of the transports the fleet lacks %s', implode(', ', $parts)),
        ) . ($holdRoom === null ? '' : sprintf('. The hold is too small: %d of each supply must fly as cargo, room for %d', $holdSupplies, $holdRoom)));
    }

    /** T-366: Die Prüfung der Reichweite kennt das Ziel nicht, wer es kennt, ergänzt es. */
    public function forOwnTarget(): self
    {
        return new self($this->type, $this->supplies, $this->capacity, $this->reserve, $this->missing, true, $this->holdSupplies, $this->holdRoom);
    }
}
