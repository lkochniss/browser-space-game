<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingBeingDemolishedException;
use App\Building\Exception\BuildingNotDamagedException;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Exception\RepairCooldownActiveException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingId;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Service\ConstructionCompletionService;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-068 Repair-Mechanik: Player zahlt 30% Initial-Build-Cost auf current-Level,
 * Cooldown 24h, Building geht zurück auf 100% HP.
 * T-361: Verfallene Gebäude einer neu besiedelten Ruine kosten den fehlenden Anteil, ohne Cooldown.
 */
readonly class RepairBuildingCommandService
{
    public const REPAIR_COST_PERCENT = 30;
    public const REPAIR_COOLDOWN_SECONDS = 24 * 3600;

    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private BuildingCostConfig $costConfig,
        private ClockInterface $clock,
        private StockLedger $stock,
        private ConstructionCompletionService $completion,
    ) {
    }

    public function __invoke(PlanetId $planetId, BuildingId $buildingId): Building
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet === null) {
            throw new PlanetNotFoundException($planetId);
        }
        $this->completion->complete([$planet]);

        $building = $this->findBuilding($planet, $buildingId);
        if ($building === null) {
            throw new BuildingNotFoundException($planetId, $buildingId);
        }

        $blocker = $this->findBlocker($planet, $building);
        if ($blocker !== null) {
            throw $blocker;
        }

        $this->debitResources($planet, $this->getCost($building));
        // Die Wartezeit gilt nur zwischen zwei Reparaturen nach Kämpfen.
        if ($building->getCondition() === 100) {
            $building->setLastRepairAt($this->clock->now());
        }
        $building->restore();

        $this->em->flush();

        return $building;
    }

    /** T-361: Warum die Reparatur gerade nicht geht, `null` wenn sie geht. Ändert nichts. */
    public function findBlocker(Planet $planet, Building $building): ?DomainException
    {
        $now = $this->clock->now();
        if ($building->getOverallCondition() >= 100) {
            return new BuildingNotDamagedException($building->getId());
        }
        if ($building->isBeingDemolished()) {
            return new BuildingBeingDemolishedException($building->getType(), $building->getId());
        }
        // Im Ausbau ist die oberste Stufe noch nicht da, ihre Kosten wären die falschen.
        if (!$building->isReady($now)) {
            return new BuildingUnderConstructionException($building->getType(), $building->getId());
        }

        $last = $building->getLastRepairAt();
        if ($last !== null && $building->getCondition() === 100) {
            $remaining = self::REPAIR_COOLDOWN_SECONDS - ($now->getTimestamp() - $last->getTimestamp());
            if ($remaining > 0) {
                return new RepairCooldownActiveException($building->getId(), $remaining);
            }
        }

        try {
            $this->checkResources($planet, $this->getCost($building));
        } catch (InsufficientResourcesException $e) {
            return $e;
        }

        return null;
    }

    /**
     * T-361: Nach dem Verfall einer Ruine der fehlende Anteil der Kosten der obersten Stufe, aufgerundet. Nach einem Kampf 30 % der
     * Grundkosten (T-068). Einwohner bindet beides nicht.
     */
    public function getCost(Building $building): BuildingCost
    {
        $isWorn = $building->getCondition() < 100;
        $base = $this->costConfig->getCost($building->getType(), $isWorn ? $building->getLevel() - 1 : 0);
        $percent = $isWorn ? 100 - $building->getOverallCondition() : self::REPAIR_COST_PERCENT;
        $resources = [];
        foreach ($base->iterateResources() as [$type, $amount]) {
            $share = intdiv($amount * $percent + 99, 100);
            if ($share > 0) {
                $resources[$type->value] = $share;
            }
        }

        return new BuildingCost(resources: $resources, populationCost: 0);
    }

    private function checkResources(Planet $planet, BuildingCost $cost): void
    {
        foreach ($cost->iterateResources() as [$resourceType, $required]) {
            $available = $this->getResourceAmount($planet, $resourceType);
            if ($available < $required) {
                throw new InsufficientResourcesException($resourceType, $required, $available);
            }
        }
    }

    private function debitResources(Planet $planet, BuildingCost $cost): void
    {
        foreach ($cost->iterateResources() as [$resourceType, $amount]) {
            $this->stock->debit($planet, $resourceType, $amount);
        }
    }

    private function getResourceAmount(Planet $planet, ResourceType $type): int
    {
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType() === $type) {
                return $resource->getAmount();
            }
        }

        return 0;
    }

    private function findBuilding(Planet $planet, BuildingId $id): ?Building
    {
        foreach ($planet->getBuildings() as $b) {
            if ($b->getId()->equals($id)) {
                return $b;
            }
        }

        return null;
    }
}
