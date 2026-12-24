<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * T-260: Steht der Heimatplanet bei 0 Einwohnern, treffen nach der Wartezeit neue Siedler ein.
 * Für Wasser und Nahrung ohne Vorrat und ohne Ertrag bringen sie einen Notvorrat mit.
 *
 * Läuft nach Verbrauch und Schiffsversorgung: die Angekommenen essen erst ab dem nächsten Tick.
 */
#[AsTaggedItem(priority: 15)]
readonly class ResettlementProcessor implements TickProcessorInterface
{
    public const WAIT_TICKS = 96;
    public const SETTLERS = 50;
    /** So viele Ticks ernährt der Notvorrat die Angekommenen, ohne Wachstum gerechnet. */
    public const EMERGENCY_SUPPLY_TICKS = 96;

    private const SUPPLIES = [ResourceType::WATER, ResourceType::FOOD];

    public function __construct(
        private PopulationConsumptionConfig $consumption,
        private RenewableProductionConfig $production,
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        if (!$planet->isHomePlanet()) {
            return;
        }
        if ($planet->getPopulation()->getTotal() > 0) {
            $planet->resetResettlementWait();
            return;
        }
        foreach (self::SUPPLIES as $resource) {
            if ($this->isSupplyUnderConstruction($planet, $resource, $now)) {
                return;
            }
        }

        $planet->countResettlementWaitTick();
        if ($planet->getResettlementWaitTicks() < self::WAIT_TICKS) {
            return;
        }

        foreach (self::SUPPLIES as $resource) {
            if (!$this->isSupplied($planet, $resource, $now)) {
                $demand = $this->consumption->getDemandPerTick($resource, $planet->getType(), self::SETTLERS);
                $this->stock->credit($planet, $resource, $demand * self::EMERGENCY_SUPPLY_TICKS, $now);
            }
        }
        $this->stock->growPopulation($planet, self::SETTLERS);
        $planet->resetResettlementWait();
    }

    private function isSupplied(Planet $planet, ResourceType $resource, ?DateTimeImmutable $now): bool
    {
        return $planet->getResourceAmount($resource) > 0
            || $this->production->getOutputPerTick($planet, $resource, $now) > 0;
    }

    /**
     * Ein Versorger im Bau und sonst nichts: dann läuft die Wartezeit erst, wenn er fertig ist.
     * Ohne jeden Versorger läuft sie, sonst bliebe die Heimat für immer leer.
     */
    private function isSupplyUnderConstruction(Planet $planet, ResourceType $resource, ?DateTimeImmutable $now): bool
    {
        if ($this->isSupplied($planet, $resource, $now)) {
            return false;
        }
        foreach ($this->production->entries() as $entry) {
            if ($entry['resource'] !== $resource) {
                continue;
            }
            foreach ($planet->getBuildings() as $building) {
                if ($building->getType() === $entry['building'] && $building->getEffectiveLevel($now) === 0 && !$building->isBeingDemolished()) {
                    return true;
                }
            }
        }

        return false;
    }
}
