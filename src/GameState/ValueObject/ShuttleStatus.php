<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-397: Ein Schiff mit Pendelauftrag in der Anzeige. */
final readonly class ShuttleStatus
{
    /**
     * @param string      $activity was es gerade tut
     * @param string|null $reason   worauf es wartet, NULL: es ist beschäftigt
     */
    public function __construct(
        public string $shipId,
        public string $ship,
        public string $field,
        public string $target,
        public string $activity,
        public ?string $reason,
    ) {
    }

    public function describe(): string
    {
        return sprintf('pendelt zwischen %s und %s: %s', $this->field, $this->target, $this->reason === null ? $this->activity . '.' : 'wartet. ' . $this->reason);
    }
}
