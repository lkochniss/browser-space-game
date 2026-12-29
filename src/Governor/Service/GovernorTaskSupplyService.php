<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Building\Service\ResourceBuildingMap;
use App\Building\ValueObject\BuildingType;
use App\GameState\Service\SupplyForecastService;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorTaskSupply;
use App\Planet\Model\Planet;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RefinementConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\ValueObject\RefinementRecipe;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;

/**
 * T-349: Reicht die Erzeugung eines Planeten für eine Menge je Spieltag? Nur lesend. Rechnet wie die Produktion im Tick, aber mit
 * vollem Strom und vollen Belegschaften: fehlen die, kümmert sich der Gouverneur ohnehin zuerst darum.
 */
readonly class GovernorTaskSupplyService
{
    /** So viel mehr als die Tagesmenge soll entstehen, sonst fehlt sie nach jedem eigenen Bau aus demselben Rohstoff. */
    private const HEADROOM = 1.1;

    private const TICKS_PER_DAY = SupplyForecastService::WARNING_TICKS;

    public function __construct(
        private RefinementConfig $refinement,
        private RenewableProductionConfig $renewables,
        private ResourceProductionConfig $production,
        private PopulationConsumptionConfig $consumption,
        private MiningResearch $research,
        private ResourceBuildingMap $mines,
    ) {
    }

    /**
     * @param int               $perDay ab hier zu verschicken, samt dem, was bei der Landung verloren geht
     * @param DateTimeImmutable $then   wenn alles Angefangene steht
     */
    public function check(Planet $planet, ResourceType $resource, int $perDay, DateTimeImmutable $then): GovernorTaskSupply
    {
        $lacking = $blockers = [];
        $this->follow($planet, $resource, $perDay * self::HEADROOM / self::TICKS_PER_DAY, null, $this->research->multiplierOf($planet->getPlayer()), $then, $lacking, $blockers);

        return new GovernorTaskSupply(array_values($lacking), array_values($blockers));
    }

    /**
     * @param float                         $needed   je Tick
     * @param BuildingType|null             $consumer für diese Verarbeitung, ihr eigener Verbrauch steckt schon in `$needed`
     * @param array<string, BuildingType>   $lacking
     * @param array<string, GovernorBlocker> $blockers
     *
     * @return bool der Bedarf ist gedeckt, oder es liegt noch genug für einen Tag da
     */
    private function follow(Planet $planet, ResourceType $resource, float $needed, ?BuildingType $consumer, float $research, DateTimeImmutable $then, array &$lacking, array &$blockers): bool
    {
        $needed += $this->usedElsewhere($planet, $resource, $consumer, $research, $then);
        $hasStock = $planet->getResourceAmount($resource) >= $needed * self::TICKS_PER_DAY;

        foreach ($this->renewables->entries() as $entry) {
            if ($entry['resource'] === $resource) {
                $needed += $this->consumption->getDemandPerTick($resource, $planet->getType(), $planet->computePopulationCap($then));
                if ($this->renewables->getOutputPerTick($planet, $resource, $then) >= $needed) {
                    return true;
                }
                $lacking[$entry['building']->value] = $entry['building'];

                return $hasStock;
            }
        }

        $recipe = $this->recipeFor($resource);
        if ($recipe !== null) {
            $yield = $planet->getEffectiveRefinementMultiplier($resource, $then);
            $levels = self::levels($planet, $recipe->building, $then);
            $hasInputs = true;
            foreach ($recipe->iterateInputs() as [$input, $amount]) {
                $hasInputs = $this->follow($planet, $input, $needed * $amount / max($yield, 0.01), $recipe->building, $research, $then, $lacking, $blockers) && $hasInputs;
            }
            if ($levels * $recipe->outputAmount * $research * $planet->getIndustryMultiplier($then) * $yield >= $needed) {
                return true;
            }
            // Ohne genug Einsatz brächte ein Ausbau nichts. Die erste Stufe schon: erst sie zeigt anderen Gouverneuren, was hier fehlt.
            if ($levels === 0 || $hasInputs) {
                $lacking[$recipe->building->value] = $recipe->building;
            }

            return $hasStock;
        }

        $left = 0;
        foreach ($planet->getResourceDeposits() as $deposit) {
            $left += $deposit->getResourceType() === $resource ? $deposit->getAmount() : 0;
        }
        foreach ($this->mines->getBuildingsForResource($resource) as $value) {
            $mine = BuildingType::from($value);
            $perLevel = $this->production->getBaseProduction($resource) * $planet->getEffectiveMiningMultiplier($resource, $then) * $research;
            $levels = self::levels($planet, $mine, $then);
            if ($left > 0 && (int) round($levels * $perLevel, 6) >= $needed) {
                return true;
            }
            // Dieselbe Grenze wie beim Ausbau ohne Aufgabe.
            if ($perLevel > 0.0 && $left >= $perLevel * ($levels + 1) * self::TICKS_PER_DAY) {
                $lacking[$value] = $mine;

                return $hasStock;
            }
        }
        if ($consumer === null || !$hasStock) {
            $reason = $consumer === null ? GovernorBlockerReason::NO_DEPOSIT : GovernorBlockerReason::MISSING_INPUT;
            $blockers[$resource->value] = new GovernorBlocker(GovernorNeed::TASK, $reason, resource: $resource);
        }

        return $hasStock;
    }

    private function recipeFor(ResourceType $resource): ?RefinementRecipe
    {
        foreach ($this->refinement->getAllRecipes() as $recipe) {
            if ($recipe->output === $resource) {
                return $recipe;
            }
        }

        return null;
    }

    /** Was andere Raffinerien hier je Tick davon verbrauchen. */
    private function usedElsewhere(Planet $planet, ResourceType $resource, ?BuildingType $consumer, float $research, DateTimeImmutable $then): float
    {
        $used = 0.0;
        foreach ($planet->getBuildings() as $building) {
            $recipe = $building->getType() === $consumer ? null : $this->refinement->getRecipeForBuilding($building->getType());
            $used += $building->getEffectiveLevel($then) * ($recipe?->outputAmount ?? 0) * ($recipe?->inputs[$resource->value] ?? 0);
        }

        return $used * $research * $planet->getIndustryMultiplier($then);
    }

    private static function levels(Planet $planet, BuildingType $type, DateTimeImmutable $then): int
    {
        $levels = 0;
        foreach ($planet->getBuildings() as $building) {
            $levels += $building->getType() === $type ? $building->getEffectiveLevel($then) : 0;
        }

        return $levels;
    }
}
