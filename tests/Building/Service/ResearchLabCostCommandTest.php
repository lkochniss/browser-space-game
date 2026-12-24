<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\RepairBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingNotDamagedException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Model\Building;
use App\Building\Service\RepairBuildingCommandService;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use ReflectionMethod;

/**
 * T-251: Ausbau und Reparatur des Forschungslabors über die Spielaktionen.
 */
final class ResearchLabCostCommandTest extends IntegrationTestCase
{
    public function test_upgrade_to_level_2_is_rejected_with_iron_only_and_changes_nothing(): void
    {
        [$planet, $lab] = $this->planetWithLab();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(5000);
        $this->em->flush();
        $freePopulation = $planet->getPopulation()->getFree();

        try {
            $this->bus()->dispatch(new UpgradeBuildingCommand($planet->getId(), $lab->getId()));
            self::fail('Ausbau ohne Silizium und Kupfer darf nicht gehen');
        } catch (InsufficientResourcesException) {
        }

        self::assertSame(1, $lab->getLevel());
        self::assertSame(5000, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame($freePopulation, $planet->getPopulation()->getFree());
    }

    public function test_upgrade_to_level_2_debits_iron_silicon_and_copper(): void
    {
        [$planet, $lab] = $this->planetWithLab();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(1000);
        $planet->addResource(Resource::generateWithAmount(ResourceType::SILICON, 1000));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COPPER_ORE, 1000));
        $this->em->flush();

        $this->bus()->dispatch(new UpgradeBuildingCommand($planet->getId(), $lab->getId()));

        self::assertSame(2, $lab->getLevel());
        self::assertSame(600, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(800, $planet->getResource(ResourceType::SILICON)->getAmount());
        self::assertSame(900, $planet->getResource(ResourceType::COPPER_ORE)->getAmount());
    }

    public function test_lab_cannot_be_damaged_so_repair_is_rejected_and_costs_nothing(): void
    {
        [$planet, $lab] = $this->planetWithLab();
        $lab->takeDamage(1000);
        $this->em->flush();
        $iron = $planet->getResource(ResourceType::IRON_ORE)->getAmount();

        try {
            $this->bus()->dispatch(new RepairBuildingCommand($planet->getId(), $lab->getId()));
            self::fail('Das Labor hat keine HP und darf nicht reparierbar sein');
        } catch (BuildingNotDamagedException) {
        }

        self::assertSame($iron, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_repair_cost_of_a_level_3_lab_follows_the_iron_only_build_cost(): void
    {
        // Über die Spielaktion nicht erreichbar (keine HP), daher direkt die Kostenrechnung
        $service = self::getContainer()->get(RepairBuildingCommandService::class);
        $method = new ReflectionMethod($service, 'computeRepairCost');

        $cost = $method->invoke($service, new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 3));

        self::assertInstanceOf(BuildingCost::class, $cost);
        self::assertSame([ResourceType::IRON_ORE->value => 60], $cost->resources);
    }

    private function bus(): CommandBusInterface
    {
        return self::getContainer()->get(CommandBusInterface::class);
    }

    /**
     * @return array{Planet, Building}
     */
    private function planetWithLab(): array
    {
        $planetId = PlanetId::generate();
        $this->bus()->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $planetId));
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);
        $lab = new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 1);
        $planet->addBuilding($lab);
        $this->em->flush();

        return [$planet, $lab];
    }
}
