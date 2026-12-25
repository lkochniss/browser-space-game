<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Fleet\ValueObject\ColonyFlight;

/**
 * T-315: Eine Flotte in der Anzeige.
 */
final readonly class FleetStatusView
{
    /**
     * @param list<ShipStatus>  $ships
     * @param string|null       $originId       Planet, an dem die Flotte liegt oder von dem sie gestartet ist
     * @param bool              $atOwnPlanet    ob dieser Planet dem Spieler gehört
     * @param string|null       $destination    Ziel des Flugs, auch beim Warten an einem Zwischenstopp
     * @param string|null       $legTarget      Ziel der laufenden Etappe
     * @param int|null          $remainingSeconds Restzeit der laufenden Etappe, 0 wenn sie schon vorbei ist, NULL angedockt
     * @param int|null          $leg            Nummer der Etappe, NULL bei direkten Flügen
     * @param string|null       $waitingReason  NULL: sie fliegt mit dem nächsten Tick weiter
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $ships,
        public bool $inTransit,
        public ?string $originId,
        public ?string $origin,
        public bool $atOwnPlanet,
        public ?string $destination,
        public ?string $legTarget,
        public ?int $remainingSeconds,
        public ?int $leg,
        public ?int $legs,
        public bool $waiting,
        public ?string $waitingReason,
        public ?ColonyFlight $colonyFlight,
    ) {
    }

    /** Leer, wenn die Etappe schon vorbei ist. */
    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }

    /** Wie `Abort Flight` der Konsole: nur Flüge mit Zwischenstopps, Kolonieflüge haben eine eigene Aktion. */
    public function isAbortable(): bool
    {
        return $this->leg !== null && $this->colonyFlight === null;
    }

    /** T-316: Wie `Abort Colony Flight` der Konsole. Nach der Ankunft gründet der nächste Tick die Kolonie. */
    public function isColonyFlightAbortable(): bool
    {
        return $this->colonyFlight === ColonyFlight::OUTBOUND && ($this->waiting || ($this->inTransit && $this->remainingSeconds > 0));
    }
}
