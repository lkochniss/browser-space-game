<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Query\Parameter;

/**
 * T-369: Jede neue Galaxie hat eine Ozeanwelt und eine Eis- oder Vulkanwelt.
 */
final class GalaxyPlanetGuaranteeTest extends IntegrationTestCase
{
    private const GALAXIES = 200;

    public function test_every_galaxy_has_both_worlds_in_varying_places(): void
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        // Nur Galaxien mit genau einer solchen Welt zeigen sicher, wo die garantierte liegt.
        $oceanSteps = [];
        $tritiumTypes = [];

        for ($i = 0; $i < self::GALAXIES; $i++) {
            $playerId = PlayerId::generate();
            $bus->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));
            $home = $this->em->find(Player::class, $playerId)->getPlanets()->first()->getSolarSystem();

            // Neue Galaxien liegen rechts von allen früheren.
            $foreign = $this->em->createQuery(
                'SELECT s FROM ' . SolarSystem::class . ' s WHERE s.positionX >= :x AND s != :home',
            )->setParameters(new ArrayCollection([
                new Parameter('x', $home->getPositionX()),
                new Parameter('home', $home->getId()),
            ]))->getResult();
            self::assertCount(4, $foreign, 'die Galaxie hat 5 Systeme');

            $oceans = [];
            $tritium = [];
            foreach ($foreign as $system) {
                self::assertCount(1, $system->getPlanets());
                $planet = $system->getPlanets()->first();
                if ($planet->getType() === PlanetType::OCEAN && $this->hasDeposit($planet, ResourceType::PLASTIC_RESIN)) {
                    $oceans[] = $home->stepsTo($system);
                }
                if (in_array($planet->getType(), [PlanetType::ICE, PlanetType::VOLCANIC], true)
                    && $this->hasDeposit($planet, ResourceType::TRITIUM_ORE)) {
                    $tritium[] = $planet->getType();
                }
            }
            self::assertNotEmpty($oceans, 'Ozeanwelt mit Kunstharz');
            self::assertNotEmpty($tritium, 'Eis- oder Vulkanwelt mit Tritium');

            if (count($oceans) === 1) {
                $oceanSteps[$oceans[0]] = true;
            }
            if (count($tritium) === 1) {
                $tritiumTypes[$tritium[0]->value] = true;
            }
            $this->em->clear();
        }

        self::assertGreaterThan(1, count($oceanSteps), 'die Ozeanwelt liegt nicht immer im selben Systemplatz');
        self::assertArrayHasKey(PlanetType::ICE->value, $tritiumTypes);
        self::assertArrayHasKey(PlanetType::VOLCANIC->value, $tritiumTypes);
    }

    private function hasDeposit(Planet $planet, ResourceType $type): bool
    {
        foreach ($planet->getResourceDeposits() as $deposit) {
            if ($deposit->getResourceType() === $type) {
                return true;
            }
        }

        return false;
    }
}
