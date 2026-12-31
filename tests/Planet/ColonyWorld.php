<?php

declare(strict_types=1);

namespace App\Tests\Planet;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use DateTimeImmutable;

/**
 * T-384: Demo-Spieler mit Heimat, dazu freie, verlassene, fremde und unerkundete Planeten.
 *
 * @property \Doctrine\ORM\EntityManagerInterface $em
 */
trait ColonyWorld
{
    /** Bedarf je Typ für 192 Ticks samt Baumaterial, wie in ColonyProvisionsTest. */
    private const TERRAN_DEMAND = ['water' => 1920, 'food' => 1920, 'iron_ore' => 300, 'coal' => 25];
    private const DESERT_DEMAND = ['water' => 2880, 'food' => 2880, 'oxygen' => 1920, 'iron_ore' => 800, 'coal' => 25];
    private const HOME_STOCK = ['water' => 1111, 'food' => 1222, 'oxygen' => 1333, 'iron_ore' => 144, 'coal' => 17];

    /** @param array<string, int> $stock */
    private function setStocks(Planet $planet, array $stock): void
    {
        foreach ($stock as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
    }

    private function freePlanet(Planet $home, PlanetType $type, ?SolarSystem $system = null): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        ($system ?? $home->getSolarSystem())->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    /** Verlassene Erdähnliche mit HUB Stufe 3: ihr Wohnraum ist größer, der Bedarf nicht. */
    private function ruin(Planet $home): Planet
    {
        $ruin = $this->freePlanet($home, PlanetType::TERRAN);
        $hub = new Building(BuildingId::generate(), BuildingType::HUB, 3);
        $hub->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $ruin->addBuilding($hub);
        $ruin->becomeRuin(new DateTimeImmutable('2030-01-01 11:00:00'));
        $this->em->persist($hub);
        $this->em->flush();

        return $ruin;
    }

    private function foreignPlanet(Planet $home): Planet
    {
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $planet = $this->freePlanet($home, PlanetType::DESERT);
        $stranger->claimPlanet($planet);
        $this->em->flush();

        return $planet;
    }

    /** Freier Planet in einem nur entdeckten System. */
    private function unexploredPlanet(Player $player, Planet $home): Planet
    {
        $system = new SolarSystem(SolarSystemId::generate(), 'Nebelsystem');
        $system->placeAt(1234, 1234);
        $this->em->persist($system);
        $this->em->persist(PlayerSystemDiscovery::generate($player, $system, new DateTimeImmutable('2030-01-01')));

        return $this->freePlanet($home, PlanetType::DESERT, $system);
    }

    private function colonyShip(Planet $at, bool $fuelled = true): Ship
    {
        $at->getPopulation()->grow(100);
        $at->getPopulation()->assign(50);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 50);
        $ship->setPlanet($at);
        $ship->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        if ($fuelled) {
            $ship->setSupplies(3, 3, 3);
        }
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }
}
