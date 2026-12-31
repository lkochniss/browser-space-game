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
     * @param string|null       $originId       Planet oder System (T-333: dann sein Rand), an dem die Flotte liegt oder von dem sie gestartet ist
     * @param bool              $atOwnPlanet    ob dieser Planet dem Spieler gehört
     * @param bool              $atRim          T-333: liegt am Rand eines Systems
     * @param bool              $canLeaveRim    T-333: Abbruch geht auch ohne Route, siehe `FleetRouteService::canLeaveRim()`
     * @param string|null       $destination    Ziel des Flugs, auch beim Warten an einem Zwischenstopp
     * @param string|null       $legTarget      Ziel der laufenden Etappe
     * @param int|null          $remainingSeconds Restzeit der laufenden Etappe, 0 wenn sie schon vorbei ist, NULL angedockt
     * @param int|null          $leg            Nummer der Etappe, NULL bei direkten Flügen
     * @param bool              $routeChanged   T-332: die gewählte Route ging auf dem letzten Flug nicht mehr
     * @param string|null       $waitingReason  NULL: sie fliegt mit dem nächsten Tick weiter
     * @param int|null          $emergencySeconds T-366: Restzeit bis zum Notheimflug, NULL: sie sitzt nicht fest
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
        public bool $atRim = false,
        public bool $canLeaveRim = false,
        public bool $routeChanged = false,
        public ?int $emergencySeconds = null,
    ) {
    }

    /** Leer, wenn der Notheimflug mit dem nächsten Tick startet. */
    public function getEmergencyLabel(): ?string
    {
        return $this->emergencySeconds === null ? null : DurationLabel::fromSeconds($this->emergencySeconds);
    }

    /** Leer, wenn die Etappe schon vorbei ist. */
    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }

    /** Wie `Abort Flight` der Konsole: nur Flüge mit Zwischenstopps und zu oder von einem Rand, Kolonieflüge haben eine eigene Aktion. */
    public function isAbortable(): bool
    {
        return ($this->leg !== null && $this->colonyFlight === null) || $this->canLeaveRim;
    }

    /** T-316: Wie `Abort Colony Flight` der Konsole. Nach der Ankunft gründet der nächste Tick die Kolonie. */
    public function isColonyFlightAbortable(): bool
    {
        return $this->colonyFlight === ColonyFlight::OUTBOUND && ($this->waiting || ($this->inTransit && $this->remainingSeconds > 0));
    }
}
