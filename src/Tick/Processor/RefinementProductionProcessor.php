<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Common\ValueObject\Rounding;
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
 * Komma verteilt sich auf die Ticks (`unitsInTick()`), sonst hätten Anlagen mit 1 Einheit je Tick nichts davon.
 */
#[AsTaggedItem(priority: 40)]
readonly class RefinementProductionProcessor implements TickProcessorInterface
{
    public function __construct(
        private RefinementConfig $config,
        private StockLedger $stock = new StockLedger(),
        private ?MiningResearch $research = null,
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

        $throughput = null;
        foreach ($planet->getBuildings() as $building) {
            $recipe = $this->config->getRecipeForBuilding($building->getType());
            if ($recipe === null) {
                continue;
            }

            // T-062: Ein Neubau hat Stufe 0 und erzeugt nichts.

            // T-065: Power-Throttle wirkt vor der Input-Begrenzung.
            $desiredOutput = (int) Rounding::floor($recipe->outputAmount * $building->getEffectiveLevel($now) * $powerThrottle);
            if ($desiredOutput <= 0) {
                continue;
            }

            $throughput ??= $this->research?->multiplierOf($planet->getPlayer()) ?? 1.0;
            $desiredOutput = $this->unitsInTick($desiredOutput * $throughput, $now);

            $maxByInputs = $this->maxOutputByAvailableInputs($planet, $recipe, $refinedSnapshot);

            $actualOutput = min($desiredOutput, $maxByInputs);

            if ($actualOutput <= 0) {
                continue;
            }

            // T-213: ohne Platz für das Ergebnis pausiert die Hütte, der Einsatz bleibt.
            $refined = $this->stock->refine($planet, $recipe, $actualOutput, $now);
            $this->lowerSnapshot($recipe, $refined, $refinedSnapshot);
        }
    }

    /**
     * T-302: Ganze Einheiten dieses Ticks. Über viele Ticks ergibt sich genau der Durchsatz, ohne gespeicherten
     * Rest: gezählt wird nach der Tick-Nummer seit 1970. Ohne Spielzeit abgerundet.
     */
    private function unitsInTick(float $perTick, ?DateTimeImmutable $now): int
    {
        if ($now === null) {
            return (int) floor(round($perTick, 6));
        }
        $millionths = (int) round($perTick * 1_000_000);
        $tick = intdiv($now->getTimestamp(), TickLength::SECONDS);

        return intdiv($millionths * ($tick + 1), 1_000_000) - intdiv($millionths * $tick, 1_000_000);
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
