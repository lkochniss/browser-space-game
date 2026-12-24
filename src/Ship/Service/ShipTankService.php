<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Fleet\Service\DriveService;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;

/**
 * T-287: Jedes Schiff verbraucht im Flug und beim Bergen je Tick 1 Wasser, 1 Nahrung und
 * 1 Sauerstoff aus dem eigenen Tank, im Flug mit Effizienzforschung etwas weniger (T-295). Gefüllt wird er nur beim Aufbruch, nur am eigenen Planeten.
 * Damit kein Schiff strandet, bleibt an anderen Planeten immer der Heimweg im Tank ($reserve).
 */
readonly class ShipTankService
{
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
        $drives = $this->drives->drivesOf($owner);
        foreach ($ships as $ship) {
            $capacity = $drives->tankTicks($ship->getType());
            // T-295: Ein überfüllter Tank (alte Spielstände) reicht weiter als seine Größe.
            if ($total > max($capacity, $ship->getTankTicks())) {
                throw new FlightOutOfRangeException($ship->getType(), $total, $capacity, $reserve);
            }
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
     * Prüft und füllt dann die Tanks bis zur Reichweite, soweit der Bestand reicht. Zuerst bekommt
     * jedes Schiff, was es für den Verbrauch braucht.
     *
     * @param iterable<Ship> $ships
     */
    public function fillForDeparture(iterable $ships, ?Planet $port, Player $owner, int $supplies, int $reserve = 0): void
    {
        $this->assertCovered($ships, $port, $owner, $supplies, $reserve);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $supplies + $reserve);
        }
        $drives = $this->drives->drivesOf($owner);
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $drives->tankTicks($ship->getType()));
        }
    }

    /**
     * T-294: Prüft und füllt nur, was der Flug braucht (Kolonieschiff, der Rest ginge verloren).
     *
     * @param iterable<Ship> $ships
     */
    public function fillForFlight(iterable $ships, ?Planet $port, Player $owner, int $supplies): void
    {
        $this->assertCovered($ships, $port, $owner, $supplies);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $supplies);
        }
    }

    /** Fremde und freie Planeten geben nichts ab. */
    private function ownPort(?Planet $port, Player $owner): ?Planet
    {
        return $port?->isOwnedBy($owner) === true ? $port : null;
    }
}
