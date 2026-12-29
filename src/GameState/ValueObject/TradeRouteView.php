<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-341: Eine Handelsroute für die Seite Handel. */
final readonly class TradeRouteView
{
    /**
     * @param 'running'|'waiting'|'paused' $state
     * @param string              $leg              Etappe als Text
     * @param string|null         $reason           Warte- oder Pausengrund
     * @param int|null            $remainingSeconds bis zur Ankunft der laufenden Etappe, NULL: die Flotte fliegt nicht
     * @param list<TradeGoodView> $outbound
     * @param list<TradeGoodView> $return
     * @param int                 $deliveries       jede Lieferung am Ziel und jede Rückkehr
     */
    public function __construct(
        public string $id,
        public string $source,
        public string $target,
        public string $ship,
        public ?string $fleetId,
        public string $state,
        public string $leg,
        public ?string $reason,
        public ?int $remainingSeconds,
        public array $outbound,
        public array $return,
        public int $deliveries,
        public bool $isSingleTrip,
        /** T-350: Schiff, dessen Fracht abzuwerfen die Route lösen kann. NULL: hilft hier nicht. */
        public ?string $jettisonShipId = null,
        /** T-349: Die Zielmenge gilt je Tag, nicht als Bestand. */
        public bool $isDaily = false,
        /** T-354: Lässt sich pausieren, auch wenn der Gouverneur sie schon angehalten hat: sonst setzte er sie fort. */
        public bool $canPause = true,
    ) {
    }

    /** Leer, wenn die Ankunft schon vorbei ist. */
    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }
}
