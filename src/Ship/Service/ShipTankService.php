<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;

/**
 * T-287: Jedes Schiff verbraucht im Flug und beim Bergen je Tick 1 Wasser, 1 Nahrung und
 * 1 Sauerstoff aus dem eigenen Tank. Gefüllt wird er nur beim Aufbruch, nur am eigenen Planeten.
 * Damit kein Schiff strandet, bleibt an anderen Planeten immer der Heimweg im Tank ($reserve).
 */
readonly class ShipTankService
{
    public function __construct(private StockLedger $stock)
    {
    }

    /**
     * Prüft, ohne etwas zu ändern, ob jedes Schiff so viele Ticks schafft und danach noch die Reserve im Tank hat.
     *
     * @param iterable<Ship> $ships
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     */
    public function assertCovered(iterable $ships, ?Planet $port, Player $owner, int $ticks, int $reserve = 0): void
    {
        $needed = [];
        $total = $ticks + $reserve;
        foreach ($ships as $ship) {
            if ($total > $ship->getRangeTicks()) {
                throw new FlightOutOfRangeException($ship->getType(), $total, $ship->getRangeTicks(), $reserve);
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
     * jedes Schiff, was es für die Ticks braucht.
     *
     * @param iterable<Ship> $ships
     */
    public function fillForDeparture(iterable $ships, ?Planet $port, Player $owner, int $ticks, int $reserve = 0): void
    {
        $this->assertCovered($ships, $port, $owner, $ticks, $reserve);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $ticks + $reserve);
        }
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $ship->getRangeTicks());
        }
    }

    /**
     * T-294: Prüft und füllt nur, was der Flug braucht (Kolonieschiff, der Rest ginge verloren).
     *
     * @param iterable<Ship> $ships
     */
    public function fillForFlight(iterable $ships, ?Planet $port, Player $owner, int $ticks): void
    {
        $this->assertCovered($ships, $port, $owner, $ticks);

        $source = $this->ownPort($port, $owner);
        if ($source === null) {
            return;
        }
        foreach ($ships as $ship) {
            $this->stock->fillTank($source, $ship, $ticks);
        }
    }

    /** Fremde und freie Planeten geben nichts ab. */
    private function ownPort(?Planet $port, Player $owner): ?Planet
    {
        return $port?->isOwnedBy($owner) === true ? $port : null;
    }
}
