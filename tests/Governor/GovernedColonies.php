<?php

declare(strict_types=1);

namespace App\Tests\Governor;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewType;
use App\Governor\Command\AssignGovernorCommand;
use App\Governor\Model\GovernorPost;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ResourceDepositId;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-348: Kolonien mit Gouverneur für Tests.
 *
 * @property EntityManagerInterface $em
 */
trait GovernedColonies
{
    /**
     * Ohne Gebäude und Vorräte.
     *
     * @param array<string, int> $stock ResourceType-Wert => Menge
     */
    private function colony(Player $player, PlanetType $type = PlanetType::TERRAN, PlanetSize $size = PlanetSize::MEDIUM, int $people = 100, array $stock = []): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type, $size);
        foreach ($type->generateDeposits($size) as $resource => $amount) {
            $planet->addDeposit(new ResourceDeposit(ResourceDepositId::generate(), ResourceType::from($resource), $amount));
        }
        $player->claimPlanet($planet);
        $player->getPlanets()->first()->getSolarSystem()->addPlanet($planet);
        $planet->getPopulation()->grow($people);
        foreach ($stock as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    /** Fertig und mit Arbeitern besetzt. */
    private function built(Planet $planet, BuildingType $type, int $level = 1): Building
    {
        $building = Building::createNewBuilding($type);
        $building->setLevel($level);
        $planet->getPopulation()->assign((new BuildingCostConfig())->getWorkers($type, $level));
        $planet->addBuilding($building);
        $this->em->flush();

        return $building;
    }

    private function governor(Player $player): Crew
    {
        $crew = Crew::startTraining($player, CrewType::GOVERNOR, new DateTimeImmutable('2030-01-01'));
        $crew->completeTraining();
        $this->em->persist($crew);
        $this->em->flush();

        return $crew;
    }

    private function govern(Planet $planet): GovernorPost
    {
        $player = $planet->getPlayer();

        return self::getContainer()->get(CommandBusInterface::class)->dispatch(
            new AssignGovernorCommand($player->getId(), $this->governor($player)->getId(), $planet->getId()),
        );
    }
}
