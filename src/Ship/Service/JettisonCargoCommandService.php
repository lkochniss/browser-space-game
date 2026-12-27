<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Service\FlightPlanner;
use App\Planet\Model\Planet;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\CargoNeededForFlightException;
use App\Ship\Exception\InsufficientCargoException;
use App\Ship\Exception\InvalidJettisonAmountException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\FleetSupplies;
use App\Ship\ValueObject\ShipId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-350: Fracht ins All abwerfen, jederzeit, auch im Flug. Nur Rohstoffe der Fracht: Tank, Bevölkerung und Siedlervorräte bleiben.
 *
 * Fracht an Wasser, Nahrung und Sauerstoff, die eine Flotte für den laufenden Flug oder den Heimweg von einem nicht eigenen Ort braucht,
 * bleibt an Bord: sonst flöge sie ohne Vorrat oder säße fest (T-335).
 */
readonly class JettisonCargoCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ShipRepository $shipRepository,
        private ClockInterface $clock,
        private StockLedger $stock,
        private SalvageSettlement $settlement,
        private FlightPlanner $planner,
    ) {
    }

    public function __invoke(PlayerId $playerId, ShipId $shipId, ResourceType $resource, int $amount): Ship
    {
        $ship = $this->ownShip($playerId, $shipId, $amount);
        // Die Bergung bis jetzt zählt noch mit der alten Fracht, sonst füllte sie den frei geworfenen Raum rückwirkend.
        $this->settlement->settle([$ship], $this->clock->now());
        $this->assertJettisonable($ship, $resource, $amount);
        $this->stock->jettison($ship, $resource, $amount);
        $this->em->flush();

        return $ship;
    }

    /** Prüft wie das Abwerfen, ohne etwas zu ändern: für die Rückfrage. */
    public function check(PlayerId $playerId, ShipId $shipId, ResourceType $resource, int $amount): Ship
    {
        $ship = $this->ownShip($playerId, $shipId, $amount);
        $this->assertJettisonable($ship, $resource, $amount);

        return $ship;
    }

    /**
     * @return array<string, int> ResourceType-Wert => so viel lässt sich höchstens abwerfen, auch 0
     */
    public function jettisonable(Ship $ship): array
    {
        $amounts = $ship->getCargo()->getResources();
        $fleet = $ship->getFleet();
        if ($fleet === null || !$ship->isTransport()) {
            return $amounts;
        }
        $isFlying = $fleet->isInTransit();
        $destination = $isFlying ? $fleet->getTarget() : $fleet->getOrigin();
        $need = $isFlying ? $fleet->getUsedSupplies($fleet->getArrivedAt() ?? $this->clock->now()) : 0;
        $player = $fleet->getPlayer();
        if ($destination !== null && !($destination instanceof Planet && $destination->isOwnedBy($player))) {
            $need += $this->planner->suppliesHome($destination, $player, $fleet->getMinSpeed());
        }

        foreach (Ship::TANK_RESOURCES as $type) {
            if (!isset($amounts[$type->value])) {
                continue;
            }
            $required = 0;
            $aboard = 0;
            foreach ($fleet->getShips() as $member) {
                $required += max(0, $need - $member->getSupply($type));
                $aboard += $member->isTransport() ? $member->getCargo()->getResource($type) : 0;
            }
            $amounts[$type->value] = min($amounts[$type->value], max(0, $aboard - $required));
        }

        // Im Flug ist der bisherige Verbrauch schon weg, auch wenn er erst bei der Ankunft gebucht wird.
        $shown = FleetSupplies::cargoAt($ship, $this->clock->now());
        foreach ($amounts as $value => $amount) {
            $amounts[$value] = min($amount, $shown->getResource(ResourceType::from($value)));
        }

        return $amounts;
    }

    private function ownShip(PlayerId $playerId, ShipId $shipId, int $amount): Ship
    {
        $ship = $this->shipRepository->find($shipId);
        $owner = $ship?->getOwner() ?? $ship?->getPlanet()?->getPlayer();
        if ($ship === null || $owner?->getId()->equals($playerId) !== true) {
            throw new ShipNotFoundException($shipId);
        }
        if ($amount <= 0) {
            throw new InvalidJettisonAmountException($amount);
        }

        return $ship;
    }

    private function assertJettisonable(Ship $ship, ResourceType $resource, int $amount): void
    {
        $onBoard = FleetSupplies::cargoAt($ship, $this->clock->now())->getResource($resource);
        if ($amount > $onBoard) {
            throw new InsufficientCargoException($ship->getId(), $resource->value, $amount, $onBoard);
        }
        $allowed = $this->jettisonable($ship)[$resource->value] ?? 0;
        if ($amount > $allowed) {
            throw new CargoNeededForFlightException($resource, $allowed);
        }
    }
}
