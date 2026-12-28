<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Common\Interface\ClockInterface;
use App\Crew\Repository\CrewRepository;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Exception\NoColonyFlightException;
use App\Planet\Model\Planet;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Trade\Repository\TradeRouteRepository;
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
        private FleetRouteService $routes,
        private TradeRouteRepository $tradeRoutes,
        private CrewRepository $crew,
    ) {
    }

    public function abort(PlayerId $playerId, FleetId $fleetId): Fleet
    {
        $fleet = $this->fleets->find($fleetId);
        $now = $this->clock->now();
        if ($fleet !== null
            && $fleet->getPlayer()->getId()->equals($playerId)
            && $fleet->getColonyFlight() === ColonyFlight::OUTBOUND
            && $fleet->isWaitingAtStopover()
        ) {
            $this->endAtStopover($fleet, $now);
            $this->em->flush();

            return $fleet;
        }
        if ($fleet === null
            || !$fleet->getPlayer()->getId()->equals($playerId)
            || !$fleet->isInTransit()
            || $fleet->getColonyFlight() !== ColonyFlight::OUTBOUND
            // Schon angekommen, der nächste Tick gründet die Kolonie.
            || $fleet->getArrivedAt() <= $now
        ) {
            throw new NoColonyFlightException($fleetId);
        }

        // T-307: Mit Zwischenstopps endet der Flug am näheren Ende der Etappe, sonst zurück zum Start.
        if ($this->routes->endAtNearestOwnPlanet($fleet, $now)) {
            $fleet->setColonyFlight(ColonyFlight::RETURNING);
        } else {
            $this->turnBack($fleet, $now);
        }
        $this->em->flush();

        return $fleet;
    }

    /** Ankunft am Ziel oder zurück am Abflugplaneten. Speichert nicht selbst. */
    public function arrive(Fleet $fleet, DateTimeImmutable $now): void
    {
        if ($fleet->getShips()->isEmpty()) {
            // Unterwegs zerstört.
            $this->em->remove($fleet);

            return;
        }

        $ship = $fleet->getColonyShip();
        $target = $fleet->getTargetPlanet();
        if ($fleet->getColonyFlight() === ColonyFlight::RETURNING) {
            $this->dock($fleet, $target, $now);

            return;
        }

        $player = $fleet->getPlayer();
        // T-328: Ohne Kolonieschiff kehren die Begleiter um.
        if ($ship === null
            || $target === null
            || $target->getPlayer() !== null
            || $this->planetCap->currentUsage($player) >= $this->planetCap->compute($player)
        ) {
            $this->turnBack($fleet, $fleet->getArrivedAt() ?? $now);

            return;
        }

        $this->stock->burnSupplies($fleet->getShips(), $fleet->getUsedSupplies($now));
        // Besatzung und Passagiere ziehen von ihren Heimatplaneten um.
        $player->claimPlanet($target);
        // Vorräte zuerst: bei vollem Lager verfällt eher die Fracht.
        $this->stock->unloadColonySupplies($ship, $target);
        $this->stock->unloadAllToPlanet($ship, $target, $now);
        $this->stock->settleShipPopulation($ship, $target);

        // T-150: Bubble-Exit-Trigger — ab dem 2. Planeten endet die Tutorial-Phase.
        if ($player->getPlanets()->count() >= 2) {
            $player->exitBubble();
        }
        // T-096: Lifetime-Counter
        $player->recordPlanetColonized();

        $fleet->detachShip($ship);
        $this->tradeRoutes->removeOf($ship);
        // T-355: Das Schiff verschwindet, seine Besatzung ist wieder frei.
        foreach ($this->crew->findBy(['assignedShip' => $ship]) as $member) {
            $member->unassign();
        }
        $this->em->remove($ship);
        // T-328: Die Begleiter bleiben mit ihrer restlichen Fracht an der Kolonie.
        foreach ($fleet->getShips()->toArray() as $escort) {
            $escort->setPlanet($target);
            $fleet->detachShip($escort);
        }
        $this->em->remove($fleet);
    }

    /** Der Rückweg dauert so lange wie der Flug bis hierher. */
    private function turnBack(Fleet $fleet, DateTimeImmutable $at): void
    {
        $fleet->endRoute();
        $fleet->setColonyFlight(ColonyFlight::RETURNING);
        $this->routes->turnBack($fleet, $at);
    }

    /** T-307: Ein wartendes Kolonieschiff steht schon am Planeten, der Flug dorthin ist abgerechnet. */
    private function endAtStopover(Fleet $fleet, DateTimeImmutable $now): void
    {
        $port = $fleet->getOriginPlanet();
        $fleet->endRoute();
        $fleet->setColonyFlight(null);
        if ($port !== null) {
            $this->settleAt($fleet, $port, $now);
        }
    }

    /** Was nicht mehr ins Lager passt, bleibt an Bord und zählt beim nächsten Start. */
    private function dock(Fleet $fleet, ?Planet $port, DateTimeImmutable $now): void
    {
        $this->stock->burnSupplies($fleet->getShips(), $fleet->getUsedSupplies($now));
        foreach ($fleet->getShips() as $ship) {
            $ship->setPlanet($port);
        }
        $fleet->endRoute();
        $fleet->setColonyFlight(null);
        $fleet->setTargetPlanet(null);
        $fleet->setStatus(FleetStatus::DOCKED);

        if ($port !== null) {
            $this->settleAt($fleet, $port, $now);
        }
    }

    /** An einem fremden Planeten ließe sich keine neue Flotte bilden, die alte bleibt dann. */
    private function settleAt(Fleet $fleet, Planet $port, DateTimeImmutable $now): void
    {
        if ($port->isOwnedBy($fleet->getPlayer())) {
            foreach ($fleet->getShips()->toArray() as $ship) {
                $this->stock->returnColonySupplies($ship, $port, $now);
                $fleet->detachShip($ship);
            }
            $this->em->remove($fleet);
        }
    }
}
