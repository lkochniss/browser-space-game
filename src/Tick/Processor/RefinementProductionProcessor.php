<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Building\Service\Workforce;
use App\Planet\Model\Planet;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\RefinementConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\RefinementRecipe;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Interface\TickProcessorInterface;
use App\Tick\ValueObject\TickLength;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * T-003: Refinement-Tick — verarbeitet alle Refineries auf dem Planet.
 *
 * T-067 Q3 Snapshot-Single-Step-pro-Tick:
 * Refined-Outputs werden pre-Tick gesnapshottet, damit Cascade (Tier-1-Output
 * → Tier-2-Input im selben Tick) verhindert wird. Iron-Ore → Iron-Bar →
 * Steel → Hull-Plate läuft also progressiv über mehrere Ticks.
 *
 * FINITE-Inputs (Erze, Coal, etc.) werden live abgefragt — kein Snapshot —
 * weil Mining-Output dieses Ticks bereits VOR Refinement im
 * `ResourceProductionProcessor` produziert wurde und damit verfügbar sein soll.
 *
 * T-302: Fördertechnik erhöht den Durchsatz, der Einsatz wächst im Rezeptverhältnis mit. Der Rest hinter dem
 * Komma verteilt sich auf die Ticks (`TickLength::unitsInTick()`), sonst hätten Anlagen mit 1 Einheit je Tick
 * nichts davon. T-271, T-344: Arbeiterquote und
 * Stromanteil gehen in dieselbe Rechnung, sonst ständen sie bei jedem Mangel still.
 *
 * T-340: Der Industriekomplex erhöht den Durchsatz ebenso, der Einsatz wächst mit. T-241: Kulturzentrum und Planetentyp
 * erhöhen dagegen nur den Ertrag, der Einsatz bleibt.
 */
#[AsTaggedItem(priority: 40)]
readonly class RefinementProductionProcessor implements TickProcessorInterface
{
    public function __construct(
        private RefinementConfig $config,
        private StockLedger $stock = new StockLedger(),
        private ?MiningResearch $research = null,
        private Workforce $workforce = new Workforce(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        // T-067: Snapshot der REFINED-Amounts vor dem Tick. Verhindert Cascade
        // (Tier-1-Output kann nicht im selben Tick zu Tier-2-Input werden).
        $refinedSnapshot = $this->snapshotRefined($planet);

        // T-065 Power-Throttle: bei Unter-Versorgung drosselt Refinement proportional.
        $powerThrottle = $planet->getPowerThrottleRatio($now);
        if ($powerThrottle <= 0.0) {
            return;
        }

        $workforceRatio = $this->workforce->ratioOf($planet, $now);
        if ($workforceRatio <= 0.0) {
            return;
        }

        $throughput = null;
        foreach ($planet->getBuildings() as $building) {
            $recipe = $this->config->getRecipeForBuilding($building->getType());
            if ($recipe === null) {
                continue;
            }

            // T-062: Ein Neubau hat Stufe 0 und erzeugt nichts.

            $desiredOutput = $recipe->outputAmount * $building->getEffectiveLevel($now);
            if ($desiredOutput <= 0) {
                continue;
            }

            $throughput ??= ($this->research?->multiplierOf($planet->getPlayer()) ?? 1.0) * $planet->getIndustryMultiplier($now);
            // T-065, T-344: Power-Throttle wirkt vor der Input-Begrenzung, abgerundet wird erst je Tick.
            // T-361: Ebenso der Zustand des Gebäudes.
            $perTick = $desiredOutput * $powerThrottle * $throughput * $workforceRatio * $building->getCondition() / 100;
            $desiredOutput = TickLength::unitsInTick($perTick, $now);

            $maxByInputs = $this->maxOutputByAvailableInputs($planet, $recipe, $refinedSnapshot);

            $actualOutput = min($desiredOutput, $maxByInputs);

            if ($actualOutput <= 0) {
                continue;
            }

            // T-213: ohne Platz für das Ergebnis pausiert die Hütte, der Einsatz bleibt.
            $bonus = $planet->getEffectiveRefinementMultiplier($recipe->output, $now);
            $refined = $this->stock->refine(
                $planet,
                $recipe,
                $actualOutput,
                $now,
                static fn (int $units): int => TickLength::yieldInTick($units, $perTick, $bonus, $now),
            );
            $this->lowerSnapshot($recipe, $refined, $refinedSnapshot);
        }
    }

    /**
     * @return array<string, int> Map<ResourceType.value, snapshot-amount> für REFINED-Resources
     */
    private function snapshotRefined(Planet $planet): array
    {
        $snapshot = [];
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType()->getCategory() === ResourceCategory::REFINED) {
                $snapshot[$resource->getType()->value] = $resource->getAmount();
            }
        }

        return $snapshot;
    }

    /**
     * @param array<string, int> $refinedSnapshot
     */
    private function maxOutputByAvailableInputs(
        Planet $planet,
        RefinementRecipe $recipe,
        array $refinedSnapshot,
    ): int {
        $max = PHP_INT_MAX;
        foreach ($recipe->iterateInputs() as [$inputType, $perUnit]) {
            $available = $this->effectiveAvailableInput($planet, $inputType, $refinedSnapshot);
            $possible = intdiv($available, $perUnit);
            $max = min($max, $possible);
        }

        return $max === PHP_INT_MAX ? 0 : $max;
    }

    /**
     * Für REFINED-Inputs nutzen wir das Snapshot (verhindert Cascade); zusätzlich
     * cappen wir mit dem Live-Wert (verhindert Over-Debit, falls mehrere
     * Refineries denselben REFINED-Input konsumieren würden — heute nicht der
     * Fall, aber Future-Safe). FINITE/RENEWABLE-Inputs gehen direkt auf Live.
     *
     * @param array<string, int> $refinedSnapshot
     */
    private function effectiveAvailableInput(
        Planet $planet,
        ResourceType $inputType,
        array $refinedSnapshot,
    ): int {
        $live = $this->getAmount($planet, $inputType);
        if ($inputType->getCategory() === ResourceCategory::REFINED) {
            $snapshot = $refinedSnapshot[$inputType->value] ?? 0;

            return min($snapshot, $live);
        }

        return $live;
    }

    /**
     * @param array<string, int> $refinedSnapshot
     */
    private function lowerSnapshot(RefinementRecipe $recipe, int $outputUnits, array &$refinedSnapshot): void
    {
        foreach ($recipe->iterateInputs() as [$inputType, $perUnit]) {
            // Snapshot mitsenken für REFINED-Inputs, damit Future-Refineries (im
            // selben Tick, falls Recipes sich mal shared-input teilen) die schon
            // verbrauchte Menge sehen.
            if ($inputType->getCategory() === ResourceCategory::REFINED) {
                $refinedSnapshot[$inputType->value] = max(
                    0,
                    ($refinedSnapshot[$inputType->value] ?? 0) - $perUnit * $outputUnits,
                );
            }
        }
    }

    private function getAmount(Planet $planet, ResourceType $type): int
    {
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType() === $type) {
                return $resource->getAmount();
            }
        }

        return 0;
    }
}
