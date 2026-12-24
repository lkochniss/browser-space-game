<?php

declare(strict_types=1);

namespace App\Demo\Service;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Ship\Model\Ship;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-304: Bis dahin verdoppelten sich die gebundenen Einwohner je Gebäudestufe. Zählt für alte Spielstände nach,
 * wie viele jetzt gebunden sein dürfen (Gebäude, Besatzungen, Passagiere), und gibt den Rest frei.
 * Sind durch Hunger weniger gebunden, bleibt es dabei. Ein zweiter Lauf fände nichts mehr.
 */
readonly class FlatWorkerUpgrade
{
    /** Stufe der geschenkten Start-Mine (T-266). */
    private const GIFTED_MINE_LEVEL = 5;

    public function __construct(
        private EntityManagerInterface $em,
        private BuildingCostConfig $costs,
        private StockLedger $stock,
    ) {
    }

    public function releaseSurplus(): void
    {
        $aboard = [];
        foreach ($this->em->getRepository(Ship::class)->findAll() as $ship) {
            $home = (string) $ship->getHomePlanet()?->getId();
            $aboard[$home] = ($aboard[$home] ?? 0) + $ship->getPopulationAssigned();
            foreach ($ship->getCargo()->getPopOrigins() as $origin => $people) {
                $aboard[$origin] = ($aboard[$origin] ?? 0) + $people;
            }
        }

        foreach ($this->em->getRepository(Planet::class)->findAll() as $planet) {
            $bound = ($aboard[(string) $planet->getId()] ?? 0) + $this->workersIn($planet);
            $this->stock->releasePopulation($planet, max(0, $planet->getPopulation()->getAssigned() - $bound));
        }
    }

    private function workersIn(Planet $planet): int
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
            $workers += ($building->getLevel() - $gifted) * $this->costs->getCost($type)->populationCost;
        }

        return $workers;
    }
}
