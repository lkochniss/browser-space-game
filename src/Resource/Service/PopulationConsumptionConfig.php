<?php

declare(strict_types=1);

namespace App\Resource\Service;

use App\Common\ValueObject\Rounding;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;

class PopulationConsumptionConfig
{
    /** Was die Bevölkerung verbrauchen kann. Ob sie es auf einem Planetentyp tut, sagt `getSupplies()`. */
    private const SUPPLIES = [ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN];

    /**
     * @var array<string, float> per-capita-consumption per Tick
     */
    private array $perCapita = [
        ResourceType::WATER->value => 0.1,
        ResourceType::FOOD->value => 0.1,
        ResourceType::OXYGEN->value => 0.1,
    ];

    private float $logisticGrowthRate = 0.1;

    /** T-265: Anteil der Bevölkerung, der je Tick bei vollständigem Mangel stirbt. */
    private float $starvationRate = 0.01;

    public function getPerCapita(ResourceType $resource): float
    {
        return $this->perCapita[$resource->value] ?? 0.0;
    }

    /** @return list<ResourceType> T-338: was die Bevölkerung auf diesem Planetentyp verbraucht, Sauerstoff nur ohne Atemluft */
    public function getSupplies(PlanetType $type): array
    {
        return array_values(array_filter(
            self::SUPPLIES,
            static fn (ResourceType $resource): bool => $type->getConsumptionMultiplier($resource) > 0.0,
        ));
    }

    /** Bedarf von $people Menschen je Tick auf einem Planeten dieses Typs, aufgerundet. */
    public function getDemandPerTick(ResourceType $resource, PlanetType $type, int $people): int
    {
        return (int) Rounding::ceil($people * ($this->getPerCapita($resource) * $type->getConsumptionMultiplier($resource)));
    }

    public function getLogisticGrowthRate(): float
    {
        return $this->logisticGrowthRate;
    }

    public function getStarvationRate(): float
    {
        return $this->starvationRate;
    }
}
