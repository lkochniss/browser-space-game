<?php

declare(strict_types=1);

namespace App\Tests\Building\Command;

use App\Tests\Building\TwoCrews;
use App\Building\Model\BuildOrder;
use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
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
 * T-231: Ausbau und Bau verringern die Bevölkerung nicht. Seit T-236 senkt ein Ausbau auch die
 * Obergrenze nicht mehr. "Bevölkerung über der Obergrenze" kann nur noch aus alten Spielständen
 * stammen und wird dafür direkt geseedet.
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

        self::assertPopulation(total: 125, assigned: 20, cap: 125, planet: $this->reload($planetId));
    }

    public function test_new_builds_during_upgrade_keep_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $this->giveTwoCrews($planetId);
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $buildings['hub']->getId()));

        $hub = $this->bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::HUB));
        self::assertPopulation(total: 200, assigned: 0, cap: 200, planet: $this->reload($planetId));
        // T-365: zwei Bauten gleichzeitig, der dritte Auftrag würde warten
        $this->bus->dispatch(new CancelBuildCommand($planetId, $hub->getId()));

        $this->bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::IRON_MINE));
        self::assertPopulation(total: 200, assigned: 5, cap: 200, planet: $this->reload($planetId));
    }

    public function test_second_upgrade_and_cancels_during_upgrade_keep_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB, BuildingType::HQ);
        self::assertPopulation(total: 225, assigned: 0, cap: 225, planet: $this->reload($planetId));
        $this->giveTwoCrews($planetId);
        $hubId = $buildings['hub']->getId();
        $hqId = $buildings['hq']->getId();

        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId));
        self::assertPopulation(total: 225, assigned: 0, cap: 225, planet: $this->reload($planetId));

        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hqId));
        self::assertPopulation(total: 225, assigned: 20, cap: 225, planet: $this->reload($planetId));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hqId));
        self::assertPopulation(total: 225, assigned: 0, cap: 225, planet: $this->reload($planetId));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hubId));
        self::assertPopulation(total: 225, assigned: 0, cap: 225, planet: $this->reload($planetId));
    }

    public function test_waiting_second_upgrade_of_the_same_hub_and_cancel_keep_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $hubId = $buildings['hub']->getId();
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId));

        self::assertInstanceOf(BuildOrder::class, $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId)));
        self::assertPopulation(total: 200, assigned: 0, cap: 200, planet: $this->reload($planetId));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hubId));
        self::assertPopulation(total: 200, assigned: 0, cap: 200, planet: $this->reload($planetId));
    }

    public function test_cancelling_a_new_build_during_upgrade_keeps_total(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $this->giveTwoCrews($planetId);
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $buildings['hub']->getId()));
        $mine = $this->bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::IRON_MINE));

        $this->bus->dispatch(new CancelBuildCommand($planetId, $mine->getId()));

        self::assertPopulation(total: 200, assigned: 0, cap: 200, planet: $this->reload($planetId));
    }

    /** T-285: Kurz vor der Grenze wächst die Bevölkerung um mindestens 1 und erreicht sie genau. */
    public function test_supplied_population_reaches_the_cap_exactly(): void
    {
        [$playerId, $planetId] = $this->seedFullPlanet(BuildingType::HUB);
        $planet = $this->reload($planetId);
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, 500));
        $planet->addResource(Resource::generateWithAmount(ResourceType::FOOD, 500));
        $planet->getPopulation()->kill(4);
        $this->em->flush();

        $this->tick($playerId, 6 * 900);

        self::assertPopulation(total: 200, assigned: 0, cap: 200, planet: $this->reload($planetId));
    }

    /** T-285: Alter Spielstand, HUB-Ausbau bezahlt mit 10 Gebundenen: Abbruch geht nicht ins Minus. */
    public function test_old_save_with_people_bound_by_a_hub_stays_non_negative(): void
    {
        [, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $hubId = $buildings['hub']->getId();
        $this->bus->dispatch(new UpgradeBuildingCommand($planetId, $hubId));
        $planet = $this->reload($planetId);
        $planet->getPopulation()->assign(10);
        $this->em->flush();

        $this->bus->dispatch(new CancelBuildCommand($planetId, $hubId));

        // Die früher Gebundenen bleiben gebunden, niemand geht ins Minus
        self::assertPopulation(total: 200, assigned: 10, cap: 200, planet: $this->reload($planetId));
    }

    public function test_stocked_tick_above_cap_neither_grows_nor_kills(): void
    {
        [$playerId, $planetId] = $this->seedAboveCapPlanet(water: 100, food: 100);

        $this->tick($playerId, 900);

        $planet = $this->reload($planetId);
        self::assertPopulation(total: 200, assigned: 10, cap: 100, planet: $planet);
        // Verbrauch für 200 Personen: der Tick ist wirklich gelaufen.
        self::assertSame(80, $planet->getResource(ResourceType::WATER)->getAmount());
        self::assertSame(80, $planet->getResource(ResourceType::FOOD)->getAmount());
    }

    public function test_shortage_above_cap_kills_slowly(): void
    {
        // Bedarf 20 Wasser, vorhanden 15: 1 % × 1/4 von 200, mindestens 1 Toter. 199 liegt über der Obergrenze 100.
        [$playerId, $planetId] = $this->seedAboveCapPlanet(water: 15, food: 100);

        $this->tick($playerId, 900);

        self::assertPopulation(total: 199, assigned: 10, cap: 100, planet: $this->reload($planetId));
    }

    public function test_population_above_cap_grows_again_once_hubs_are_finished(): void
    {
        [$playerId, $planetId] = $this->seedAboveCapPlanet(water: 100, food: 100);
        $this->tick($playerId, 900);
        self::assertSame(200, $this->reload($planetId)->getPopulation()->getTotal());

        // Die HUBs sind genau zum vierten Tick fertig.
        $this->tick($playerId, 2700);

        // Zwei HUB L1: Obergrenze 300, Wachstum 0.1 * 1.2 (Terran) * 200 * (1 - 200/300) = 8
        self::assertPopulation(total: 208, assigned: 10, cap: 300, planet: $this->reload($planetId));
    }

    /**
     * 200 Personen bei Obergrenze 100: zwei noch nicht fertige HUBs, 10 Personen gebunden.
     *
     * @return array{PlayerId, PlanetId}
     */
    private function seedAboveCapPlanet(int $water, int $food): array
    {
        [$playerId, $planetId, $buildings] = $this->seedFullPlanet(BuildingType::HUB);
        $planet = $this->reload($planetId);
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, $water));
        $planet->addResource(Resource::generateWithAmount(ResourceType::FOOD, $food));

        $now = self::getContainer()->get(ClockInterface::class)->now();
        $finishedAt = $now->modify('+1 hour');
        $this->em->find(Building::class, $buildings['hub']->getId())?->setFinishedAt($finishedAt);
        $second = Building::createNewBuilding(BuildingType::HUB);
        $second->setFinishedAt($finishedAt);
        $planet->addBuilding($second, $now);
        $planet->recalculatePopulationCap($now);
        $planet->getPopulation()->assign(10);
        $this->em->flush();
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

    private function giveTwoCrews(PlanetId $planetId): void
    {
        TwoCrews::give($this->em, $this->reload($planetId)->getPlayer());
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
