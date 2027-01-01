<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-315: Ein Schiff in der Anzeige.
 */
final readonly class ShipStatus
{
    /**
     * @param int|null    $remainingSeconds  Restzeit, solange das Schiff gebaut wird
     * @param int         $tankTicks         Vorrat im Tank je Wasser, Nahrung und Sauerstoff, im Flug schon ohne den bisherigen Verbrauch
     * @param string|null $salvagingResource Rohstoff, der gerade geborgen wird
     * @param string|null $location          Liegeplatz, NULL im Flug
     * @param string|null $fleetId           Flotte des Schiffs
     * @param list<CargoItem> $cargo          Rohstoffe an Bord
     * @param int             $passengers     Bevölkerung an Bord
     * @param int             $cargoFree      freier Laderaum in m³
     * @param SalvageStatus|null $salvage     T-204: nur auf der Flottenseite, für fertige Bergungsschiffe an eigenen Planeten
     */
    public function __construct(
        public string $id,
        public string $label,
        public ?int $remainingSeconds,
        public int $tankTicks,
        public int $tankCapacity,
        public ?string $salvagingResource,
        public ?string $location,
        public ?string $fleetId,
        public ?string $fleetLabel,
        public array $cargo,
        public int $passengers,
        public int $cargoFree,
        public int $cargoCapacity,
        public ?SalvageStatus $salvage = null,
        public int $hull = 0,
        public int $maxHull = 0,
        public ?int $repairSeconds = null,
        public ?ShipRepairOption $repair = null,
        /** T-376: Transporter und Kolonieschiffe bekommen in Web und Konsole Passagier-Aktionen. */
        public bool $carriesPassengers = false,
        /** T-376: Liegt mit Passagieren an einer Ruine. */
        public bool $canResettle = false,
        /** T-397: nur mit Pendelauftrag. */
        public ?ShuttleStatus $shuttle = null,
    ) {
    }

    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }

    public function getRepairLabel(): ?string
    {
        return $this->repairSeconds === null ? null : DurationLabel::fromSeconds($this->repairSeconds);
    }

    /** Fertig, nicht in der Werft und in keiner Flotte. */
    public function isFree(): bool
    {
        return $this->remainingSeconds === null && $this->repairSeconds === null && $this->fleetId === null;
    }

    /** @return 'building'|'repairing'|'salvaging'|'in_flight'|'ready' */
    public function getState(): string
    {
        return match (true) {
            $this->remainingSeconds !== null => 'building',
            $this->repairSeconds !== null => 'repairing',
            $this->salvagingResource !== null => 'salvaging',
            $this->location === null => 'in_flight',
            default => 'ready',
        };
    }
}
