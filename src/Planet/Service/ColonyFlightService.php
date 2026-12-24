<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Exception\NoColonyFlightException;
use App\Planet\Model\Planet;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Ship\Model\Ship;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-294: Ankunft, Umkehr und Abbruch eines Kolonieflugs. Den Start macht `ColonizePlanetCommandService`.
 *
 * Gründen geht nur bei Ankunft an einem freien Planeten unter dem Planeten-Limit. Sonst dreht das Schiff
 * um: am Ziel könnte es nicht tanken. Der Rückweg klappt auch mit leerem Tank.
 */
readonly class ColonyFlightService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FleetRepository $fleets,
        private PlayerPlanetCapCalculator $planetCap,
        private StockLedger $stock,
        private ClockInterface $clock,
    ) {
    }

    public function abort(PlayerId $playerId, FleetId $fleetId): Fleet
    {
        $fleet = $this->fleets->find($fleetId);
        $now = $this->clock->now();
        if ($fleet === null
            || !$fleet->getPlayer()->getId()->equals($playerId)
            || !$fleet->isInTransit()
            || $fleet->getColonyFlight() !== ColonyFlight::OUTBOUND
            // Schon angekommen, der nächste Tick gründet die Kolonie.
            || $fleet->getArrivedAt() <= $now
        ) {
            throw new NoColonyFlightException($fleetId);
        }

        $this->turnBack($fleet, $now);
        $this->em->flush();

        return $fleet;
    }

    /** Ankunft am Ziel oder zurück am Abflugplaneten. Speichert nicht selbst. */
    public function arrive(Fleet $fleet, DateTimeImmutable $now): void
    {
        $ship = $fleet->getShips()->first() ?: null;
        if ($ship === null) {
            // Unterwegs zerstört.
            $this->em->remove($fleet);

            return;
        }

        $target = $fleet->getTargetPlanet();
        if ($fleet->getColonyFlight() === ColonyFlight::RETURNING) {
            $this->dock($fleet, $ship, $target, $now);

            return;
        }

        $player = $fleet->getPlayer();
        if ($target === null
            || $target->getPlayer() !== null
            || $this->planetCap->currentUsage($player) >= $this->planetCap->compute($player)
        ) {
            $this->turnBack($fleet, $fleet->getArrivedAt() ?? $now);

            return;
        }

        // Besatzung und Passagiere ziehen von ihren Heimatplaneten um.
        $player->claimPlanet($target);
        // Vorräte zuerst: bei vollem Lager verfällt eher die Fracht.
        $this->stock->unloadColonySupplies($ship, $target, $now);
        $this->stock->unloadAllToPlanet($ship, $target, $now);
        $this->stock->settleShipPopulation($ship, $target);

        // T-150: Bubble-Exit-Trigger — ab dem 2. Planeten endet die Tutorial-Phase.
        if ($player->getPlanets()->count() >= 2) {
            $player->exitBubble();
        }
        // T-096: Lifetime-Counter
        $player->recordPlanetColonized();

        $fleet->detachShip($ship);
        $this->em->remove($ship);
        $this->em->remove($fleet);
    }

    /** Der Rückweg dauert so lange wie der Flug bis hierher. */
    private function turnBack(Fleet $fleet, DateTimeImmutable $at): void
    {
        foreach ($fleet->getShips() as $ship) {
            $this->stock->drainTank($ship, $fleet->getUsedSupplies($at));
        }
        $flown = max(1, $at->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        $fleet->setColonyFlight(ColonyFlight::RETURNING);
        $fleet->setTargetPlanet($fleet->getOriginPlanet());
        $fleet->setDepartedAt($at);
        $fleet->setArrivedAt($at->modify(sprintf('+%d seconds', $flown)));
    }

    /** Was nicht mehr ins Lager passt, bleibt an Bord und zählt beim nächsten Start. */
    private function dock(Fleet $fleet, Ship $ship, ?Planet $port, DateTimeImmutable $now): void
    {
        $this->stock->drainTank($ship, $fleet->getUsedSupplies($now));
        $ship->setPlanet($port);
        $fleet->setColonyFlight(null);
        $fleet->setTargetPlanet(null);
        $fleet->setStatus(FleetStatus::DOCKED);

        // An einem fremden Planeten ließe sich keine neue Flotte bilden, die alte bleibt dann.
        if ($port?->isOwnedBy($fleet->getPlayer()) === true) {
            $this->stock->returnColonySupplies($ship, $port, $now);
            $fleet->detachShip($ship);
            $this->em->remove($fleet);
        }
    }
}
