<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Discovery\Service\SystemExplorationService;
use App\Player\Model\Player;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/** T-363: Flüge und Kolonien brauchen erkundete Ziele. Tests zu anderen Regeln erkunden sie hiermit ohne Sonde. */
trait ExploresSystems
{
    /** Speichert. Ohne Angabe alle gespeicherten Systeme. */
    protected function explore(Player $player, SolarSystem ...$systems): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        foreach ($systems === [] ? $em->getRepository(SolarSystem::class)->findAll() : $systems as $system) {
            self::getContainer()->get(SystemExplorationService::class)->markExplored($player, $system, new DateTimeImmutable());
        }
        $em->flush();
    }
}
