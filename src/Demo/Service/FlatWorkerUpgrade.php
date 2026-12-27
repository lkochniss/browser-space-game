<?php

declare(strict_types=1);

namespace App\Demo\Service;

use App\Building\Service\Workforce;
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
    public function __construct(
        private EntityManagerInterface $em,
        private Workforce $workforce,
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
            $bound = ($aboard[(string) $planet->getId()] ?? 0) + $this->workforce->boundIn($planet);
            $this->stock->releasePopulation($planet, max(0, $planet->getPopulation()->getAssigned() - $bound));
        }
    }
}
