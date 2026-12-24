<?php

declare(strict_types=1);

namespace App\Tests\Building\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingUnderConstructionException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

/**
 * T-231: Sinkt die Obergrenze durch einen Ausbau, bleibt die Bevölkerung erhalten.
 * Der Zustand "Bevölkerung über der Obergrenze" entsteht hier immer durch echte Ausbauten.
 */
final class PopulationAboveCapTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_hq_upgrade_with_full_population_keeps_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HQ);
        self::assertPopulation(total: 125, assigned: 0, cap: 125, planet: $this->reload($planetId));

        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $buildings['hq']->getId()));

        self::assertPopulation(total: 125, assigned: 40, cap: 100, planet: $this->reload($planetId));
    }

    public function test_new_builds_while_above_cap_keep_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $buildings['hub']->getId()));

        $this->bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::HUB));
        self::assertPopulation(total: 200, assigned: 15, cap: 100, planet: $this->reload($planetId));

        $this->bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::IRON_MINE));
        self::assertPopulation(total: 200, assigned: 20, cap: 100, planet: $this->reload($planetId));
    }

    public function test_second_upgrade_and_cancels_during_upgrade_keep_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB, BuildingType::HQ);
        self::assertPopulation(total: 225, assigned: 0, cap: 225, planet: $this->reload($planetId));
        $hubId = $buildings['hub']->getId();
        $hqId = $buildings['hq']->getId();

        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId));
        self::assertPopulation(total: 225, assigned: 10, cap: 125, planet: $this->reload($planetId));

        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hqId));
        self::assertPopulation(total: 225, assigned: 50, cap: 100, planet: $this->reload($planetId));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hqId));
        self::assertPopulation(total: 225, assigned: 10, cap: 125, planet: $this->reload($planetId));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hubId));
        self::assertPopulation(total: 225, assigned: 0, cap: 225, planet: $this->reload($planetId));
    }

    public function test_rejected_second_upgrade_of_the_same_hub_and_cancel_keep_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $hubId = $buildings['hub']->getId();
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId));

        try {
            $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId));
            self::fail('Upgrade of an unfinished building must be rejected.');
        } catch (BuildingUnderConstructionException) {
        }
        self::assertPopulation(total: 200, assigned: 10, cap: 100, planet: $this->reload($planetId));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hubId));
        self::assertPopulation(total: 200, assigned: 0, cap: 200, planet: $this->reload($planetId));
    }

    public function test_cancelling_a_new_build_while_above_cap_keeps_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $buildings['hub']->getId()));
        $mine = $this->bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::IRON_MINE));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $mine->getId()));

        self::assertPopulation(total: 200, assigned: 10, cap: 100, planet: $this->reload($planetId));
    }

    public function test_stocked_tick_above_cap_neither_grows_nor_kills(): void
    {
        [$playerId, $planetId] = $this->seedHubUpgradeInProgress(water: 100, food: 100);

        $this->tick($playerId, 1);

        $planet = $this->reload($planetId);
        self::assertPopulation(total: 200, assigned: 10, cap: 100, planet: $planet);
        // Verbrauch für 200 Personen: der Tick ist wirklich gelaufen.
        self::assertSame(80, $planet->getResource(ResourceType::WATER)->getAmount());
        self::assertSame(80, $planet->getResource(ResourceType::FOOD)->getAmount());
    }

    public function test_shortage_above_cap_kills_only_the_unsupplied(): void
    {
        // Bedarf 20 Wasser, vorhanden 15: 50 Tote. 150 liegt bewusst noch über der Obergrenze 100.
        [$playerId, $planetId] = $this->seedHubUpgradeInProgress(water: 15, food: 100);

        $this->tick($playerId, 1);

        self::assertPopulation(total: 150, assigned: 10, cap: 100, planet: $this->reload($planetId));
    }

    public function test_population_above_cap_grows_again_once_hub_is_finished(): void
    {
        [$playerId, $planetId] = $this->seedHubUpgradeInProgress(water: 100, food: 100);
        $this->tick($playerId, 1);
        self::assertSame(200, $this->reload($planetId)->getPopulation()->getTotal());

        $this->tick($playerId, 86_400);

        // HUB L2: Obergrenze 300, Wachstum 0.1 * 1.2 (Terran) * 200 * (1 - 200/300) = 8
        self::assertPopulation(total: 208, assigned: 10, cap: 300, planet: $this->reload($planetId));
    }

    /**
     * @return array{PlayerId, PlanetId}
     */
    private function seedHubUpgradeInProgress(int $water, int $food): array
    {
        [$playerId, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $planet = $this->reload($planetId);
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, $water));
        $planet->addResource(Resource::generateWithAmount(ResourceType::FOOD, $food));
        $this->em->flush();

        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $buildings['hub']->getId()));
        self::assertPopulation(total: 200, assigned: 10, cap: 100, planet: $this->reload($planetId));

        return [$playerId, $planetId];
    }

    /**
     * Planet mit fertigen Gebäuden (Level 1) und Bevölkerung bis zur Obergrenze.
     *
     * @return array{PlayerId, PlanetId, array<string, Building>}
     */
    private function seedFullPlanet(BuildingType ...$types): array
    {
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($planet);
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 2000));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 1000));

        $buildings = [];
        foreach ($types as $type) {
            $buildings[$type->value] = Building::createNewBuilding($type);
            $planet->addBuilding($buildings[$type->value]);
        }
        $planet->getPopulation()->grow($planet->getPopulation()->getCap());

        $this->em->persist($player);
        $this->em->flush();

        return [$player->getId(), $planet->getId(), $buildings];
    }

    private function tick(PlayerId $playerId, int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, $seconds);
    }

    private function reload(PlanetId $planetId): Planet
    {
        $this->em->clear();
        $planet = $this->em->find(Planet::class, $planetId);
        self::assertNotNull($planet);

        return $planet;
    }

    private static function assertPopulation(int $total, int $assigned, int $cap, Planet $planet): void
    {
        $population = $planet->getPopulation();
        self::assertSame(
            ['total' => $total, 'assigned' => $assigned, 'cap' => $cap],
            [
                'total' => $population->getTotal(),
                'assigned' => $population->getAssigned(),
                'cap' => $population->getCap(),
            ],
        );
    }
}
