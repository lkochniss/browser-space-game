<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientResourcesException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Exception\ShipNotReadyException;
use App\Ship\Exception\ShipRepairRefusedException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipRepairCost;
use App\Ship\ValueObject\ShipRepairRefusal;
use App\Trade\Repository\TradeRouteRepository;
use DateInterval;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-392: Reparatur an der Werft. Kosten und Dauer sind der Schadensanteil mal die Hälfte des Neubaus, aufgerundet.
 * Die Rohstoffe gehen beim Befehl ab, das Schiff hat nach Ablauf der Zeit volle Hülle (`Ship::getHullDamagedTo()`).
 */
readonly class RepairShipCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ShipRepository $ships,
        private ShipCostConfig $costConfig,
        private ShipBlueprintRegistry $blueprints,
        private TradeRouteRepository $tradeRoutes,
        private StockLedger $stock,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ShipId $shipId): Ship
    {
        $ship = $this->ships->find($shipId) ?? throw new ShipNotFoundException($shipId);
        $blocker = $this->findBlocker($ship);
        $planet = $ship->getPlanet();
        if ($blocker !== null || $planet === null) {
            throw $blocker ?? new ShipRepairRefusedException(ShipRepairRefusal::NOT_AT_PLANET);
        }

        $cost = $this->getCost($ship);
        foreach ($cost->resources as $resource => $amount) {
            $this->stock->debit($planet, ResourceType::from($resource), $amount);
        }
        $ship->startRepair($this->clock->now()->add(new DateInterval(sprintf('PT%dS', $cost->seconds))));
        $this->em->flush();

        return $ship;
    }

    /** Für ein unbeschädigtes Schiff ist alles 0. */
    public function getCost(Ship $ship): ShipRepairCost
    {
        $max = $this->blueprints->hullOf($ship);
        $missing = $max - ($ship->getHullDamagedTo($this->clock->now()) ?? $max);
        $class = $ship->getShipClass();
        [$resources, $seconds] = $class === null
            ? [$this->costConfig->getResourceCost($ship->getType()), $this->costConfig->getDurationSeconds($ship->getType())]
            : [$this->blueprints->get($class)->buildCost, $this->blueprints->get($class)->buildDurationSeconds];
        // Ganzzahlig aufgerundet: amount * missing / (2 * max).
        $share = static fn (int $amount): int => intdiv($amount * $missing + 2 * $max - 1, 2 * $max);

        return new ShipRepairCost(array_map($share, $resources), $share($seconds));
    }

    /** Warum die Reparatur gerade nicht beginnt. Ändert nichts. */
    public function findBlocker(Ship $ship): ?DomainException
    {
        $now = $this->clock->now();
        $planet = $ship->getPlanet();
        $reason = match (true) {
            !$ship->isReady($now) => null,
            $ship->isUnderRepair($now) => ShipRepairRefusal::ALREADY_REPAIRING,
            $ship->getFleet()?->isInTransit() === true => ShipRepairRefusal::IN_FLIGHT,
            $planet === null => ShipRepairRefusal::NOT_AT_PLANET,
            $planet->getPlayer() === null || $planet->getPlayer() !== $ship->getOwner() => ShipRepairRefusal::NOT_OWN_PLANET,
            ($ship->getHullDamagedTo($now) ?? PHP_INT_MAX) >= $this->blueprints->hullOf($ship) => ShipRepairRefusal::NOT_DAMAGED,
            !$planet->hasShipyard($now) => ShipRepairRefusal::NO_SHIPYARD,
            $this->isBoundToRoute($ship) => ShipRepairRefusal::ON_ROUTE,
            $ship->isSalvaging() => ShipRepairRefusal::SALVAGING,
            default => null,
        };
        if (!$ship->isReady($now)) {
            return new ShipNotReadyException($ship->getId());
        }
        if ($reason !== null) {
            return new ShipRepairRefusedException($reason);
        }

        return $planet === null ? null : $this->findShortage($planet, $this->getCost($ship));
    }

    /** Handels- und Kolonieflüge starten von selbst, auch die der Flotte. */
    private function isBoundToRoute(Ship $ship): bool
    {
        $fleet = $ship->getFleet();
        if ($fleet === null) {
            return $this->tradeRoutes->findByShip($ship) !== null;
        }

        return $fleet->getColonyFlight() !== null
            || $fleet->getRouteDestination() !== null
            || $fleet->getShips()->exists(fn (int|string $key, Ship $member): bool => $this->tradeRoutes->findByShip($member) !== null);
    }

    private function findShortage(Planet $planet, ShipRepairCost $cost): ?InsufficientResourcesException
    {
        foreach ($cost->resources as $value => $required) {
            $resource = ResourceType::from($value);
            $available = $planet->getResourceAmount($resource);
            if ($available < $required) {
                return new InsufficientResourcesException($resource, $required, $available);
            }
        }

        return null;
    }
}
