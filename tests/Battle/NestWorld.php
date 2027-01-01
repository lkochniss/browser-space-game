<?php

declare(strict_types=1);

namespace App\Tests\Battle;

use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\POI\Model\PirateNest;
use App\POI\ValueObject\NestStrength;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;

/**
 * T-074: Piratennester und Flotten dagegen.
 *
 * @property \Doctrine\ORM\EntityManagerInterface $em
 */
trait NestWorld
{
    /** @return list<PirateNest> */
    private function nests(NestStrength $strength): array
    {
        return array_values(array_filter(
            $this->em->getRepository(PirateNest::class)->findAll(),
            static fn (PirateNest $nest): bool => $nest->getStrength() === $strength,
        ));
    }

    private function nestIn(SolarSystem $system): PirateNest
    {
        $nest = $this->em->getRepository(PirateNest::class)->findOneBy(['solarSystem' => $system]);
        self::assertNotNull($nest);

        return $nest;
    }

    /** Ohne Captain, also ohne Bonus. NULL als Klasse: ein kleiner Transporter. */
    private function fleetAt(Player $player, Planet|SolarSystem $place, ?ShipClass $class = ShipClass::FRIGATE_MK1, int $ships = 1): Fleet
    {
        $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED);
        $fleet->setOrigin($place);
        for ($i = 0; $i < $ships; ++$i) {
            $ship = new Ship(ShipId::generate(), $class === null ? ShipType::TRANSPORT_SMALL : ShipType::GENERIC, 0, 0, 0, 0, 50);
            $ship->setShipClass($class);
            $ship->setPlanet($place instanceof Planet ? $place : null);
            $ship->setFinishedAt(new DateTimeImmutable('2000-01-01'));
            $this->em->persist($ship);
            $fleet->attachShip($ship);
        }
        $this->em->persist($fleet);
        $this->em->flush();

        return $fleet;
    }
}
