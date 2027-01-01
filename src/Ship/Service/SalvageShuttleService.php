<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Ship\Exception\InvalidSalvageTargetException;
use App\Ship\Exception\NotASalvageShipException;
use App\Ship\Exception\PoiNotFoundException;
use App\Ship\Exception\ShipNotDockedException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Exception\ShipNotReadyException;
use App\Ship\Exception\ShipUnderRepairException;
use App\Ship\Exception\ShuttleRefusedException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShuttleRefusal;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-397: Gibt und beendet Pendelaufträge. Die Arbeit macht `SalvageShuttleProcessor` im Welt-Tick.
 *
 * Das Schiff fliegt in einer eigenen Flotte, wie bei einer Handelsroute. Fehlen Vorrat, Antrieb oder Reichweite, wird der Auftrag
 * trotzdem angenommen: das Schiff wartet und nennt den Grund.
 */
readonly class SalvageShuttleService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $players,
        private ShipRepository $ships,
        private PoiRepository $pois,
        private PlanetRepository $planets,
        private SystemExplorationService $exploration,
        private SalvageSettlement $settlement,
        private ClockInterface $clock,
    ) {
    }

    /** Ein neuer Auftrag ersetzt den alten. */
    public function start(PlayerId $playerId, ShipId $shipId, PoiId $fieldId, PlanetId $targetId): Ship
    {
        $player = $this->players->find($playerId) ?? throw new PlayerNotFoundException($playerId);
        $ship = $this->ownShip($playerId, $shipId);
        $now = $this->clock->now();
        if (!$ship->getType()->isSalvage()) {
            throw new NotASalvageShipException($shipId, $ship->getType());
        }
        if (!$ship->isReady($now)) {
            throw new ShipNotReadyException($shipId);
        }
        if ($ship->isUnderRepair($now)) {
            throw new ShipUnderRepairException($shipId);
        }
        if ($ship->getPlanet() === null) {
            throw new ShipNotDockedException($shipId);
        }
        $fleet = $ship->getFleet();
        if ($fleet !== null && $fleet->shipCount() > 1) {
            throw new ShuttleRefusedException(ShuttleRefusal::FLEET_NOT_ALONE);
        }
        $target = $this->planets->find($targetId) ?? throw new PlanetNotFoundException($targetId);
        if (!$target->isOwnedBy($player)) {
            throw new ShuttleRefusedException(ShuttleRefusal::TARGET_NOT_OWNED);
        }
        $field = $this->pois->find($fieldId) ?? throw new PoiNotFoundException($fieldId);
        if (!$field instanceof SalvageableField || $field->isEmpty()) {
            throw new InvalidSalvageTargetException($fieldId, 'not a field with anything to salvage');
        }
        $this->exploration->assertExplored($player, $field->getSolarSystem());

        // Eine laufende Bergung am selben Feld geht weiter, jede andere wird vorher gutgeschrieben.
        if ($ship->isSalvaging() && $ship->getSalvageTargetPoiId() !== (string) $fieldId) {
            $this->settlement->settle([$ship], $now, stop: true);
        }
        if ($fleet === null) {
            $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED, $ship->getPlanet());
            $fleet->attachShip($ship);
            $this->em->persist($fleet);
        }
        $ship->startShuttle((string) $fieldId, (string) $targetId);
        $this->em->flush();

        return $ship;
    }

    /** Eine laufende Bergung endet mit ihrem Ertrag, ein Flug geht zu Ende. */
    public function stop(PlayerId $playerId, ShipId $shipId): Ship
    {
        $ship = $this->ownShip($playerId, $shipId);
        if ($ship->isShuttling()) {
            $this->settlement->settle([$ship], $this->clock->now(), stop: true);
            $this->end($ship);
            $this->em->flush();
        }

        return $ship;
    }

    /**
     * Wer ein pendelndes Schiff von Hand steuert, beendet damit das Pendeln. Die Flotte bleibt.
     *
     * @param iterable<Ship> $ships
     */
    public function takeOver(iterable $ships): void
    {
        $changed = false;
        foreach ($ships as $ship) {
            $changed = $changed || $ship->isShuttling();
            $ship->endShuttle();
        }
        if ($changed) {
            $this->em->flush();
        }
    }

    /** Speichert nicht selbst. Nur an eigenen Planeten verlässt das Schiff seine Flotte, sonst säße es fest. */
    public function end(Ship $ship): void
    {
        $ship->endShuttle();
        $fleet = $ship->getFleet();
        if ($fleet?->isAtOwnPlanet() === true && !$fleet->isWaitingAtStopover()) {
            $fleet->detachShip($ship);
            if ($fleet->getShips()->isEmpty()) {
                $this->em->remove($fleet);
            }
        }
    }

    private function ownShip(PlayerId $playerId, ShipId $shipId): Ship
    {
        $ship = $this->ships->find($shipId);

        return $ship?->getOwner()?->getId()->equals($playerId) === true ? $ship : throw new ShipNotFoundException($shipId);
    }
}
