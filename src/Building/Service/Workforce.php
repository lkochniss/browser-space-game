<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use DateTimeImmutable;

/**
 * T-271: Fehlen Arbeiter, sinken Förderung und Verarbeitung anteilig. Gezählt werden alle Einwohner, nicht die
 * gebundenen: Spielstände von vor T-345 haben nach einem Hunger weniger gebunden, als die Gebäude brauchen. Versorger und Strom fragen hier nicht,
 * sonst käme eine verhungernde Kolonie nicht mehr hoch.
 *
 * Geschenkte Startgebäude haben nie jemanden gebunden und zählen nicht. Damit liegt der Bedarf nie über den
 * Gebundenen, und nur wer Menschen verloren hat, fällt unter 100 %.
 */
readonly class Workforce
{
    /** Stufe der geschenkten Start-Mine (T-266). */
    private const GIFTED_MINE_LEVEL = 5;

    public function __construct(private BuildingCostConfig $costs = new BuildingCostConfig())
    {
    }

    /** Arbeiterbedarf aller Gebäude mit ihrer wirksamen Stufe, ohne geschenkte Stufen. */
    public function demandOf(Planet $planet, ?DateTimeImmutable $now = null): int
    {
        return $this->workersIn(
            $planet,
            static fn (Building $building): int => $building->getEffectiveLevel($now),
        );
    }

    /** Einwohner, die für alle gebauten Stufen gebunden wurden, auch wenn sie gerade nicht wirken. */
    public function boundIn(Planet $planet): int
    {
        return $this->workersIn($planet, static fn (Building $building): int => $building->getLevel());
    }

    /** Arbeiterquote von 0 bis 1. Ohne Bedarf 1, aber ganz ohne Einwohner stehen auch geschenkte Gebäude still. */
    public function ratioOf(Planet $planet, ?DateTimeImmutable $now = null): float
    {
        if ($planet->getPopulation()->getTotal() === 0) {
            foreach ($planet->getBuildings() as $building) {
                if ($this->costs->getWorkers($building->getType(), $building->getEffectiveLevel($now)) > 0) {
                    return 0.0;
                }
            }
        }
        $demand = $this->demandOf($planet, $now);

        return $demand <= 0 ? 1.0 : min(1.0, $planet->getPopulation()->getTotal() / $demand);
    }

    /** @param callable(Building): int $levelOf */
    private function workersIn(Planet $planet, callable $levelOf): int
    {
        $gifts = $planet->isHomePlanet()
            ? [BuildingType::HQ->value => 1, BuildingType::IRON_MINE->value => self::GIFTED_MINE_LEVEL]
            : [];
        $buildings = $planet->getBuildings()->toArray();
        // Die Start-Mine ist die mit den meisten unbezahlten Stufen.
        $unpaid = static fn (Building $building): int => $building->getLevel() - $building->getPaidLevels();
        usort($buildings, static fn (Building $a, Building $b): int => $unpaid($b) <=> $unpaid($a));

        $workers = 0;
        foreach ($buildings as $building) {
            $type = $building->getType();
            // Vor T-261 wurde nicht gezählt, was bezahlt war: außer Geschenken gilt alles als bezahlt.
            $gifted = min($gifts[$type->value] ?? 0, $unpaid($building));
            unset($gifts[$type->value]);
            $workers += max(0, $this->costs->getWorkers($type, $levelOf($building)) - $this->costs->getWorkers($type, $gifted));
        }

        return $workers;
    }
}
