<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;

/**
 * T-283: Jedes Heimatsystem hat neben dem Startplaneten drei Planeten zum Besiedeln.
 */
readonly class HomeSystemPlanetService
{
    private const FREE_PLANETS = 3;
    private const PLANETS_WITH_IRON = 2;
    private const IRON_TYPES = [PlanetType::TERRAN, PlanetType::BARREN, PlanetType::VOLCANIC];

    public function __construct(private StockLedger $stock = new StockLedger())
    {
    }

    /**
     * Füllt das System auf vier Planeten auf. Besiedelte zählen mit, es wächst also nichts nach.
     *
     * @return list<Planet> die neu angelegten Planeten
     */
    public function fill(SolarSystem $homeSystem): array
    {
        $added = [];
        for ($i = $homeSystem->getPlanets()->count() - 1; $i < self::FREE_PLANETS; $i++) {
            $types = $i < self::PLANETS_WITH_IRON ? self::IRON_TYPES : PlanetType::cases();
            $sizes = PlanetSize::cases();
            $planet = Planet::generatePlanet(PlanetId::generate(), $types[array_rand($types)], $sizes[array_rand($sizes)]);
            foreach ($planet->getType()->generateDeposits($planet->getSize()) as $resource => $amount) {
                $this->stock->createDeposit($planet, ResourceType::from($resource), $amount);
            }
            $homeSystem->addPlanet($planet);
            $added[] = $planet;
        }

        return $added;
    }
}
