<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InsufficientPopulationException;
use App\Building\Model\Building;
use App\Building\Service\Workforce;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

/** T-271: Arbeitermangel darf keine Sackgasse sein, die Arbeiter müssen zurückkommen können. */
final class WorkforceRecoveryTest extends IntegrationTestCase
{
    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->playerId = PlayerId::generate();
        $this->homeId = PlanetId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($this->playerId, $this->homeId));
    }

    /** Weit mehr Arbeitsplätze als die 50 Siedler: die Förderung ist klein, wächst aber von selbst zurück. */
    public function test_a_large_dead_home_recovers_from_the_settlers_over_time(): void
    {
        $home = $this->home();
        foreach ([BuildingType::HUB, BuildingType::HUB] as $type) {
            $home->addBuilding($this->paid($type, 20), $this->now());
        }
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $home->addBuilding($this->paid($type, 5), $this->now());
        }
        for ($i = 0; $i < 6; ++$i) {
            $home->addBuilding($this->paid(BuildingType::COAL_MINE, 10), $this->now());
        }
        $demand = (new Workforce())->demandOf($home, $this->now());
        $stock = new StockLedger();
        $stock->growPopulation($home, $demand - $home->getPopulation()->getTotal());
        self::assertSame($demand, $home->getPopulation()->getTotal(), 'Wohnraum reicht für den Bedarf');
        self::assertGreaterThan(250, $demand);
        self::assertSame(1.0, $home->getPowerThrottleRatio($this->now()), 'Strom bremst hier nicht');
        $stock->bindPopulation($home, $demand);
        $stock->killPopulation($home, $demand);
        $this->em->flush();

        $this->ticks(96);

        self::assertSame(50, $this->home()->getPopulation()->getTotal());
        self::assertSame(0, $this->home()->getPopulation()->getAssigned());
        self::assertEqualsWithDelta(50 / $demand, (new Workforce())->ratioOf($this->home(), $this->now()), 1e-9);
        $coal = $this->home()->getResourceAmount(ResourceType::COAL);
        $this->ticks(4);
        self::assertGreaterThan($coal, $this->home()->getResourceAmount(ResourceType::COAL), 'auch knapp besetzt wird gefördert');

        $previous = $this->home()->getPopulation()->getTotal();
        for ($i = 0; $i < 600 && $this->home()->getPopulation()->getTotal() < $demand; ++$i) {
            $this->ticks(1);
            $total = $this->home()->getPopulation()->getTotal();
            self::assertGreaterThanOrEqual($previous, $total);
            $previous = $total;
        }

        self::assertGreaterThanOrEqual($demand, $this->home()->getPopulation()->getTotal());
        self::assertSame(1.0, (new Workforce())->ratioOf($this->home(), $this->now()));
        // Ohne neu gebundene Arbeiter: die freien Einwohner stehen für neue Aufträge bereit.
        self::assertSame(0, $this->home()->getPopulation()->getAssigned());
    }

    /** T-345: Frei ist nach Hunger und Erholung so viel wie ohne Hunger, auch wenn inzwischen abgerissen wurde. */
    public function test_recovery_after_starvation_leaves_as_many_free_as_without(): void
    {
        $home = $this->home();
        $home->getPopulation()->setCap(200);
        $stock = new StockLedger();
        $stock->growPopulation($home, 100);
        $stock->bindPopulation($home, 100);
        $free = $home->getPopulation()->getFree();

        $stock->killPopulation($home, 140);
        self::assertSame(0, $home->getPopulation()->getFree());
        $stock->releasePopulation($home, 30);
        $stock->growPopulation($home, 140);

        self::assertSame($free + 30, $home->getPopulation()->getFree());
    }

    /** T-345: Sterben nur so viele, wie frei waren, bleiben Freie für einen Versorger. */
    public function test_a_starving_colony_with_free_people_left_can_still_build_a_supplier(): void
    {
        $home = $this->home();
        $stock = new StockLedger();
        $stock->bindPopulation($home, 20);
        $stock->killPopulation($home, 10);
        $this->em->flush();

        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::WATER_RECLAIMER));

        self::assertSame(25, $this->home()->getPopulation()->getAssigned());
    }

    /** T-345: Auch ohne freie Einwohner lassen sich Versorger bauen und ausbauen, sonst nichts. */
    public function test_a_deeply_starved_colony_can_only_build_and_upgrade_what_keeps_it_alive(): void
    {
        $home = $this->home();
        $stock = new StockLedger();
        $stock->bindPopulation($home, 50);
        $stock->killPopulation($home, 40);
        foreach ([ResourceType::IRON_ORE, ResourceType::COAL] as $resource) {
            $home->ensureResource($resource)->setAmount(1000);
        }
        $this->em->flush();
        $bus = self::getContainer()->get(CommandBusInterface::class);

        try {
            $bus->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::IRON_MINE));
            self::fail('Eine Mine braucht freie Einwohner');
        } catch (InsufficientPopulationException) {
        }
        $farm = $bus->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::AGRI_DOME))->getId();
        self::assertSame(55, $this->home()->getPopulation()->getPositions());

        $this->ticks(96);
        $bus->dispatch(new UpgradeBuildingCommand($this->homeId, $farm));
        self::assertSame(60, $this->home()->getPopulation()->getPositions());

        // Abbrechen und Abreißen geben nur zurück, was gebunden wurde: niemand wird dadurch frei.
        $bus->dispatch(new CancelBuildCommand($this->homeId, $farm));
        self::assertSame(55, $this->home()->getPopulation()->getPositions());
        $bus->dispatch(new DemolishBuildingCommand($this->homeId, $farm));
        $this->ticks(96);
        self::assertSame(50, $this->home()->getPopulation()->getPositions());
        self::assertSame(max(0, $this->home()->getPopulation()->getTotal() - 50), $this->home()->getPopulation()->getFree());
    }

    /**
     * T-345: Ein Altstand hat nach dem Hunger dieselben Arbeiter noch einmal gebunden. Abriss bringt ihn zurück auf 100 %.
     */
    public function test_an_old_save_with_doubly_bound_workers_loads_and_recovers_by_demolishing(): void
    {
        $home = $this->home();
        $mines = [$this->paid(BuildingType::COAL_MINE, 10), $this->paid(BuildingType::COAL_MINE, 10)];
        foreach ($mines as $mine) {
            $home->addBuilding($mine, $this->now());
        }
        // 50 Einwohner, alle gebunden, für 100 Stellen.
        (new StockLedger())->bindPopulation($home, $home->getPopulation()->getTotal());
        $this->em->flush();
        $this->em->clear();
        self::assertLessThan(1.0, (new Workforce())->ratioOf($this->home(), $this->now()));

        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new DemolishBuildingCommand($this->homeId, $mines[0]->getId()));
        $this->ticks(96);

        self::assertSame(1.0, (new Workforce())->ratioOf($this->home(), $this->now()));
    }

    /** Die 50 Siedler sind frei: auch eine tote Heimat ohne Versorger kann welche bauen. */
    public function test_settlers_on_an_understaffed_home_can_still_build(): void
    {
        $home = $this->home();
        for ($i = 0; $i < 6; ++$i) {
            $home->addBuilding($this->paid(BuildingType::COAL_MINE, 10), $this->now());
        }
        (new StockLedger())->killPopulation($home, $home->getPopulation()->getTotal());
        $this->em->flush();
        $this->ticks(96);

        self::assertLessThan(1.0, (new Workforce())->ratioOf($this->home(), $this->now()));
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::WATER_RECLAIMER));

        self::assertGreaterThan(0, $this->home()->getPopulation()->getAssigned());
    }

    /** Eine Kolonie bekommt keine Siedler: Arbeiter kommen mit dem Transporter. */
    public function test_a_dead_colony_stands_still_until_people_are_shipped_in(): void
    {
        $colony = Planet::generatePlanet(PlanetId::generate());
        $this->em->find(Player::class, $this->playerId)->claimPlanet($colony);
        $colony->addBuilding($this->paid(BuildingType::HUB, 5), $this->now());
        $colony->addBuilding($this->paid(BuildingType::COAL_MINE, 2), $this->now());
        $colony->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::COAL, 100_000));
        $this->em->persist($colony);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 3000);
        $ship->setPlanet($this->home());
        $this->em->persist($ship);
        $this->em->flush();
        $colonyId = $colony->getId();
        $shipId = $ship->getId();

        $this->ticks(8);
        $colony = $this->em->find(Planet::class, $colonyId);
        self::assertSame(0, $colony->getResourceAmount(ResourceType::COAL));
        self::assertSame(100_000, $colony->getResourceDeposit(ResourceType::COAL)->getAmount());

        $bus = self::getContainer()->get(CommandBusInterface::class);
        $bus->dispatch(new LoadCargoCommand($shipId, popCount: 10));
        $this->em->find(Ship::class, $shipId)->setPlanet($this->em->find(Planet::class, $colonyId));
        $this->em->flush();
        $bus->dispatch(new UnloadCargoCommand($shipId, popCount: 10));

        $colony = $this->em->find(Planet::class, $colonyId);
        self::assertSame(10, $colony->getPopulation()->getTotal());
        self::assertSame(1.0, (new Workforce())->ratioOf($colony, $this->now()));
        $colony->ensureResource(ResourceType::WATER)->setAmount(500);
        $colony->ensureResource(ResourceType::FOOD)->setAmount(500);
        $this->em->flush();
        $this->ticks(1);

        self::assertGreaterThan(0, $this->em->find(Planet::class, $colonyId)->getResourceAmount(ResourceType::COAL));
    }

    private function paid(BuildingType $type, int $level): Building
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        for ($i = 0; $i < $level; ++$i) {
            $building->recordPaidLevel();
        }

        return $building;
    }

    private function ticks(int $count): void
    {
        $time = self::getContainer()->get(TimeAdvanceService::class);
        for ($i = 0; $i < $count; $i++) {
            $time->advance($this->playerId, 900);
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
        }
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function now(): \DateTimeImmutable
    {
        return self::getContainer()->get(ClockInterface::class)->now();
    }
}
