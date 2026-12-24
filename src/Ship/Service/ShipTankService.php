<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Fleet\Service\DriveService;
use App\Fleet\ValueObject\Drives;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;

/**
 * T-287: Jedes Schiff verbraucht im Flug und beim Bergen je Tick 1 Wasser, 1 Nahrung und
 * 1 Sauerstoff aus dem eigenen Tank, im Flug mit Effizienzforschung etwas weniger (T-295). Gefüllt wird er nur beim Aufbruch, nur am eigenen Planeten.
 * T-306: Getankt wird nur, was Flug, Rückweg und Bergung brauchen, was schon im Tank ist, zählt.
 * Damit kein Schiff strandet, bleibt an anderen Planeten immer der Heimweg im Tank ($reserve).
 */
readonly class ShipTankService
{
    /** T-306: So lange kann ein Bergungsschiff nach dem Tanken arbeiten, den Rückweg nicht mitgezählt. */
    public const SALVAGE_TICKS = 48;

    public function __construct(private StockLedger $stock, private DriveService $drives)
    {
    }

    /**
     * Prüft, ohne etwas zu ändern, ob jedes Schiff diesen Verbrauch schafft und danach noch die Reserve im Tank hat.
     *
     * @param iterable<Ship> $ships
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function assertCovered(iterable $ships, ?Planet $port, Player $owner, int $supplies, int $reserve = 0): void
    {
        $needed = [];
        $total = $supplies + $reserve;
        $this->assertInRange($ships, $this->drives->drivesOf($owner), $supplies, $reserve);
        foreach ($ships as $ship) {
            foreach (Ship::TANK_RESOURCES as $type) {
                $needed[$type->value] = ($needed[$type->value] ?? 0) + max(0, $total - $ship->getSupply($type));
            }
        }

        $source = $this->ownPort($port, $owner);
        $missing = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $short = ($needed[$type->value] ?? 0) - ($source?->getResourceAmount($type) ?? 0);
            if ($short > 0) {
                $missing[$type->value] = $short;
            }
        }
        if ($missing !== []) {
            throw new InsufficientShipSuppliesException($missing, $total, $source !== null, $reserve);
        }
    }

    /**
     * Ob Verbrauch und Reserve in jeden Tank passen, unabhängig vom Bestand.
     *
     * @param iterable<Ship> $ships
     * @param bool           $countContents T-295: Ein überfüllter Tank (alte Spielstände) reicht weiter als seine Größe
     *
     * @throws FlightOutOfRangeException
     */
    public function assertInRange(iterable $ships, Drives $drives, int $supplies, int $reserve = 0, bool $countContents = true): void
    {
        $total = $supplies + $reserve;
        foreach ($ships as $ship) {
            $capacity = $drives->tankTicks($ship->getType());
            if ($total > ($countContents ? max($capacity, $ship->getTankTicks()) : $capacity)) {
                throw new FlightOutOfRangeException($ship->getType(), $total, $capacity, $reserve);
            }
        }
    }

    /**
     * Prüft und füllt dann die Tanks. Zuerst bekommt jedes Schiff, was es für Verbrauch und Reserve braucht. Danach
     * wird, soweit der Bestand reicht, bis `levelFor()` aufgefüllt oder ganz voll.
     *
     * @param iterable<Ship> $ships
     * @param int            $wayBack Verbrauch zurück zum Abflugort oder für weitere Etappen (T-307). Ohne ihn startet der Flug trotzdem
     */
    public function fillForDeparture(
        iterable $ships,
        ?Planet $port,
        Player $owner,
        int $supplies,
        int $reserve = 0,
        int $wayBack = 0,
        bool $full = false,
    ): void {
        $this->fillForFlight($ships, $port, $owner, $supplies, $reserve);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        $drives = $this->drives->drivesOf($owner);
        foreach ($ships as $ship) {
            $capacity = $drives->tankTicks($ship->getType());
            $this->stock->fillTank($source, $ship, $full ? $capacity : min($capacity, $this->levelFor($ship, $supplies, $reserve, $wayBack)));
        }
    }

    /** T-306: Bergen am Liegeplatz braucht einen Tick und den Heimweg, getankt wird für 48 Ticks. */
    public function fillForSalvage(Ship $ship, ?Planet $port, Player $owner, int $reserve): void
    {
        $this->fillForFlight([$ship], $port, $owner, 1, $reserve);

        $source = $this->ownPort($port, $owner);
        if ($source !== null) {
            $capacity = $this->drives->drivesOf($owner)->tankTicks($ship->getType());
            $this->stock->fillTank($source, $ship, min($capacity, self::SALVAGE_TICKS + $reserve));
        }
    }

    /**
     * T-306: Was zum Auffüllen noch aus dem Bestand kommt, für alle Schiffe zusammen.
     *
     * @param iterable<Ship> $ships
     */
    public function demandOf(iterable $ships, Player $owner, ResourceType $type, int $supplies, int $reserve, int $wayBack): int
    {
        $drives = $this->drives->drivesOf($owner);
        $demand = 0;
        foreach ($ships as $ship) {
            $level = min($drives->tankTicks($ship->getType()), $this->levelFor($ship, $supplies, $reserve, $wayBack));
            $demand += max(0, $level - $ship->getSupply($type));
        }

        return $demand;
    }

    /** Verbrauch, der längere der beiden Rückwege und bei Bergungsschiffen die Arbeit am Ziel. */
    private function levelFor(Ship $ship, int $supplies, int $reserve, int $wayBack): int
    {
        return $supplies + max($reserve, $wayBack) + ($ship->getType()->isSalvage() ? self::SALVAGE_TICKS : 0);
    }

    /**
     * T-294: Prüft und füllt nur, was Flug und Reserve brauchen (beim Kolonieschiff ginge der Rest verloren).
     *
     * @param iterable<Ship> $ships
     */
    public function fillForFlight(iterable $ships, ?Planet $port, Player $owner, int $supplies, int $reserve = 0): void
    {
        $this->assertCovered($ships, $port, $owner, $supplies, $reserve);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $supplies + $reserve);
        }
    }

    /** Fremde und freie Planeten geben nichts ab. */
    private function ownPort(?Planet $port, Player $owner): ?Planet
    {
        return $port?->isOwnedBy($owner) === true ? $port : null;
    }
}
