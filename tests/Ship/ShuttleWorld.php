<?php

declare(strict_types=1);

namespace App\Tests\Ship;

use App\Discovery\Service\SystemExplorationService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\POI\Model\DebrisField;
use App\POI\ValueObject\PoiId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use DateTimeImmutable;

/**
 * T-397: Ein Trümmerfeld in einem fremden System, einen Schritt von der Heimat entfernt, und ein Bergungsschiff zu Hause.
 *
 * @property \Doctrine\ORM\EntityManagerInterface $em
 */
trait ShuttleWorld
{
    /** @param array<string, int> $contents */
    private function farField(Player $player, array $contents, bool $ftl = true): DebrisField
    {
        $home = $player->getPlanets()->first();
        if ($ftl) {
            $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        }
        $far = new SolarSystem(SolarSystemId::generate(), 'Fern');
        $far->placeAt($home->getSolarSystem()->getPositionX() + 1, $home->getSolarSystem()->getPositionY());
        $far->addPlanet(Planet::generatePlanet(PlanetId::generate()));
        $this->em->persist($far);
        $field = new DebrisField(PoiId::generate(), $far);
        foreach ($contents as $value => $amount) {
            $field->setAmount(ResourceType::from($value), $amount);
        }
        $this->em->persist($field);
        $this->em->flush();
        self::getContainer()->get(SystemExplorationService::class)->markExplored($player, $far, new DateTimeImmutable('2030-01-01'));
        $this->em->flush();

        return $field;
    }

    /** Leeres Lager, Vorräte zum Tanken. */
    private function prepareHome(Planet $home, int $supplies = 1000): void
    {
        foreach ($home->getResources() as $resource) {
            $resource->setAmount(0);
        }
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount($supplies);
        }
        $this->em->flush();
    }

    private function salvager(Planet $port, ShipType $type = ShipType::SALVAGE, int $hold = 500): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $hold);
        $ship->setPlanet($port);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }
}
