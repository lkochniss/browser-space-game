<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Exception\ShipNotReadyException;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Service\StockLedger;
use App\Planet\ValueObject\PlanetType;
use App\Planet\ValueObject\PlanetSize;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Research\Command\StartResearchCommand;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

/**
 * T-222: Ein neuer Spieler ohne Demo-Guthaben muss spielen können.
 */
final class StartPlanetPlayableTest extends IntegrationTestCase
{
    private const TICK_SECONDS = 900;

    /**
     * T-266: Der echte Start (ohne Demo-Guthaben) bringt eine fertige Eisenmine auf Stufe 5.
     */
    public function test_claimed_start_planet_has_one_finished_iron_mine_on_level_five(): void
    {
        $id = $this->claimFreshPlayer()->getId();
        $this->em->clear();

        $planet = $this->planet(self::getContainer()->get(PlayerRepository::class)->find($id));
        $mines = $this->buildingsOfType($planet, BuildingType::IRON_MINE);

        self::assertCount(1, $mines);
        self::assertSame(5, $mines[0]->getLevel());
        self::assertTrue($mines[0]->isReady(self::getContainer()->get(ClockInterface::class)->now()));
    }

    /**
     * T-266: Mit der Mine auf Stufe 1 (10 Eisen je Tick) reicht das Eisen nicht.
     */
    public function test_three_supply_buildings_and_lab_stand_within_8_ticks_of_a_real_start(): void
    {
        $player = $this->claimFreshPlayer();
        $clock = self::getContainer()->get(ClockInterface::class);
        $start = $clock->now();
        $types = [
            BuildingType::WATER_RECLAIMER,
            BuildingType::AGRI_DOME,
            BuildingType::ATMOSPHERIC_PROCESSOR,
            BuildingType::RESEARCH_LAB,
        ];

        foreach ($types as $type) {
            $this->build($player, $type);
        }
        $lab = fn (): Building => $this->buildingsOfType($this->planet($this->reload($player)), BuildingType::RESEARCH_LAB)[0];
        for ($i = 0; $i < 100 && !$lab()->isReady($clock->now()); $i++) {
            $this->tick($player, 1);
        }

        $ticks = intdiv($clock->now()->getTimestamp() - $start->getTimestamp(), self::TICK_SECONDS);
        self::assertLessThanOrEqual(8, $ticks);
        $planet = $this->planet($this->reload($player));
        foreach ($types as $type) {
            $buildings = $this->buildingsOfType($planet, $type);
            self::assertCount(1, $buildings, $type->value);
            self::assertTrue($buildings[0]->isReady($clock->now()), $type->value);
        }
    }

    /**
     * T-266: Spielstände mit der alten Start-Mine werden beim Laden nicht angehoben.
     */
    public function test_save_with_level_one_iron_mine_stays_on_level_one_after_reload(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $planet = $this->planet($session->getOrCreatePlayer());
        $this->buildingsOfType($planet, BuildingType::IRON_MINE)[0]->setLevel(1);
        $this->em->flush();
        $this->em->clear();

        $loaded = $session->findPlayer();
        $mines = $this->buildingsOfType($this->planet($loaded), BuildingType::IRON_MINE);
        self::assertCount(1, $mines);
        self::assertSame(1, $mines[0]->getLevel());

        $this->tick($loaded, 1);
        $this->em->clear();

        $mines = $this->buildingsOfType($this->planet($session->findPlayer()), BuildingType::IRON_MINE);
        self::assertCount(1, $mines);
        self::assertSame(1, $mines[0]->getLevel());
    }

    public function test_iron_is_not_zero_100_ticks_after_claim(): void
    {
        $player = $this->claimFreshPlayer();

        $this->tick($player, 100);

        self::assertGreaterThan(0, $this->planet($player)->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_player_can_build_supply_and_survives_100_ticks(): void
    {
        $player = $this->claimFreshPlayer();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $planetId = $this->planet($player)->getId();

        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $bus->dispatch(new BuildBuildingCommand($planetId, $type));
        }
        $this->tick($player, 100);

        $planet = $this->planet($player);
        self::assertGreaterThanOrEqual(50, $planet->getPopulation()->getTotal());
        self::assertGreaterThan(0, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    /**
     * T-264: Je ein Versorger trägt etwa 100 Einwohner.
     */
    public function test_one_water_reclaimer_and_one_farm_carry_90_inhabitants_after_1000_ticks(): void
    {
        $player = $this->claimFreshPlayer();
        $this->build($player, BuildingType::WATER_RECLAIMER);
        $this->build($player, BuildingType::AGRI_DOME);

        $this->tick($this->reload($player), 1000);

        self::assertGreaterThanOrEqual(90, $this->planet($this->reload($player))->getPopulation()->getTotal());
    }

    /**
     * T-214: Der Start-HUB ist die einzige Stromquelle. Sein Ausbau darf weder Strom noch
     * Versorgung abstellen, sonst verhungert die Kolonie.
     */
    public function test_upgrading_the_only_hub_keeps_power_and_supply_from_a_real_start(): void
    {
        $player = $this->claimFreshPlayer();
        $this->build($player, BuildingType::WATER_RECLAIMER);
        $this->build($player, BuildingType::AGRI_DOME);
        $this->build($player, BuildingType::RESEARCH_LAB);
        $this->research($player, 'basic_mining');
        // Der HUB-Ausbau kostet Kohle
        $this->build($player, BuildingType::COAL_MINE);
        $this->tick($player, 5);
        $this->upgrade($player, BuildingType::HUB);
        $before = $this->planet($this->reload($player));
        $iron = $before->getResource(ResourceType::IRON_ORE)->getAmount();

        // Viele Produktions-Ticks innerhalb einer künstlich langen Bauzeit
        $finishedAt = self::getContainer()->get(ClockInterface::class)->now()->modify(sprintf('+%d seconds', 202 * self::TICK_SECONDS));
        $this->buildingsOfType($before, BuildingType::HUB)[0]->setFinishedAt($finishedAt);
        $this->em->flush();
        $this->tick($this->reload($player), 200);

        $planet = $this->planet($this->reload($player));
        $now = self::getContainer()->get(ClockInterface::class)->now();
        self::assertFalse($this->buildingsOfType($planet, BuildingType::HUB)[0]->isReady($now));
        self::assertSame(75, $planet->getPowerProduced($now));
        self::assertSame(1.0, $planet->getPowerThrottleRatio($now));
        self::assertGreaterThanOrEqual(50, $planet->getPopulation()->getTotal());
        self::assertGreaterThan($iron, $planet->getResource(ResourceType::IRON_ORE)->getAmount());

        $this->tick($this->reload($player), 4);
        $planet = $this->planet($this->reload($player));
        self::assertSame(100, $planet->getPowerProduced(self::getContainer()->get(ClockInterface::class)->now()));
    }

    public function test_mines_on_start_deposits_do_not_break_the_tick(): void
    {
        // Minen direkt angelegt: der Forschungs-Weg dorthin wird weiter unten geprüft
        $player = $this->claimFreshPlayer();
        foreach ([BuildingType::COAL_MINE, BuildingType::COPPER_MINE, BuildingType::SILICON_MINE] as $type) {
            $this->planet($player)->addBuilding(new Building(BuildingId::generate(), $type, 1));
        }
        $this->em->flush();

        $this->tick($player, 1);

        foreach ([ResourceType::COAL, ResourceType::COPPER_ORE, ResourceType::SILICON] as $resource) {
            self::assertGreaterThan(0, $this->planet($player)->getResource($resource)->getAmount());
        }
    }

    public function test_demo_reset_starts_with_exactly_one_hub(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $id = $session->reset()->getId();
        $this->em->clear();

        $planet = $this->planet(self::getContainer()->get(PlayerRepository::class)->find($id));

        self::assertCount(1, $this->buildingsOfType($planet, BuildingType::HUB));
    }

    public function test_persisted_start_planet_has_finished_hub_coal_deposit_and_stocks(): void
    {
        $id = $this->claimFreshPlayer()->getId();
        $this->em->clear();

        $planet = $this->planet(self::getContainer()->get(PlayerRepository::class)->find($id));

        $this->assertStartSetup($planet);
    }

    public function test_second_claim_gets_own_start_setup_and_leaves_first_colony_unchanged(): void
    {
        $first = $this->claimFreshPlayer();
        // Abweichung von den Startwerten, damit ein erneutes Seeden auffällt
        $this->planet($first)->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->planet($first)->getResource(ResourceType::COAL)->setAmount(11);
        $this->planet($first)->getResourceDeposit(ResourceType::COAL)->setAmount(13);
        $this->em->flush();
        $firstId = $first->getId();

        $secondId = $this->claimFreshPlayer()->getId();
        $this->em->clear();

        $players = self::getContainer()->get(PlayerRepository::class);
        $firstPlanet = $this->planet($players->find($firstId));
        $secondPlanet = $this->planet($players->find($secondId));

        $this->assertStartSetup($secondPlanet);
        self::assertSame(7, $firstPlanet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(11, $firstPlanet->getResource(ResourceType::COAL)->getAmount());
        self::assertSame(13, $firstPlanet->getResourceDeposit(ResourceType::COAL)->getAmount());
        self::assertCount(1, $this->buildingsOfType($firstPlanet, BuildingType::HUB));

        // Unbewohnte Planeten beider Galaxien bekommen keine Startausstattung
        $unowned = $this->em->getRepository(Planet::class)->findBy(['player' => null]);
        self::assertCount(14, $unowned);
        foreach ($unowned as $planet) {
            self::assertCount(0, $planet->getBuildings());
        }
    }

    public function test_save_from_before_the_fix_loads_and_is_not_retrofitted(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        // Alter Startzustand: ohne HUB, ohne Kohle-Vorkommen und Kohle-Bestand
        $planet = $this->planet($player);
        foreach ($this->buildingsOfType($planet, BuildingType::HUB) as $hub) {
            $planet->getBuildings()->removeElement($hub);
        }
        foreach ([ResourceType::COAL, ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE] as $type) {
            $planet->getResourceDeposits()->removeElement($planet->getResourceDeposit($type));
            $planet->getResources()->removeElement($planet->getResource($type));
        }
        $this->em->flush();
        $id = $player->getId();
        $this->em->clear();

        $loaded = $session->findPlayer();
        self::assertNotNull($loaded);
        self::assertEquals($id, $loaded->getId());
        $this->tick($loaded, 1);
        $this->em->clear();

        $planet = $this->planet($session->findPlayer());
        self::assertCount(0, $this->buildingsOfType($planet, BuildingType::HUB));
        // T-292: nur das Uran kommt dazu
        self::assertSame(4, $planet->getResourceDeposits()->count());
    }

    public function test_save_with_old_deposits_loads_unchanged_and_gets_no_copper_or_silicon(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $planet = $this->planet($session->getOrCreatePlayer());
        // Startzustand vor T-252: Eisen 1000, Kohle 300, weder Vorkommen noch Bestand für Kupfer und Silizium
        $planet->getResourceDeposit(ResourceType::IRON_ORE)->setAmount(1000);
        $planet->getResourceDeposit(ResourceType::COAL)->setAmount(300);
        foreach ([ResourceType::COPPER_ORE, ResourceType::SILICON, ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE] as $type) {
            $planet->getResourceDeposits()->removeElement($planet->getResourceDeposit($type));
            $planet->getResources()->removeElement($planet->getResource($type));
        }
        // Demo-Guthaben auf die alten Startbestände senken
        foreach ($planet->getResources() as $resource) {
            $resource->setAmount(match ($resource->getType()) {
                ResourceType::IRON_ORE => 300,
                ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN => 100,
                default => 0,
            });
        }
        // Start-Mine vor T-266
        foreach ($planet->getBuildings() as $building) {
            if ($building->getType() === BuildingType::IRON_MINE) {
                $building->setLevel(1);
            }
        }
        $this->em->flush();
        $this->em->clear();

        $loaded = $session->getOrCreatePlayer();
        $this->assertOldDeposits($this->planet($loaded), ironDeposit: 1000);

        $this->tick($loaded, 1);
        $this->em->clear();

        // Die Start-Mine fördert einen Tick (15 Eisen), sonst ändert sich nichts
        $this->assertOldDeposits($this->planet($session->findPlayer()), ironDeposit: 985);
    }

    public function test_save_with_four_deposits_gets_no_aluminium_or_titanium(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $planet = $this->planet($session->getOrCreatePlayer());
        // Startzustand vor T-262
        foreach ([ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE] as $type) {
            $planet->getResourceDeposits()->removeElement($planet->getResourceDeposit($type));
            $planet->getResources()->removeElement($planet->getResource($type));
        }
        $this->em->flush();
        $this->em->clear();

        $this->tick($session->findPlayer(), 1);
        $this->em->clear();

        $planet = $this->planet($session->findPlayer());
        $deposits = array_map(
            static fn ($deposit): string => $deposit->getResourceType()->value,
            $planet->getResourceDeposits()->toArray(),
        );
        sort($deposits);
        self::assertSame(['coal', 'copper_ore', 'iron_ore', 'silicon', 'uranium_ore'], $deposits);
        $rows = array_map(
            static fn ($resource): string => $resource->getType()->value,
            $planet->getResources()->toArray(),
        );
        self::assertNotContains(ResourceType::ALUMINUM_ORE->value, $rows);
        self::assertNotContains(ResourceType::TITANIUM_ORE->value, $rows);
        // 45 % für Kohle, Kupfer, Silizium und das nachgerüstete Uran (T-292)
        self::assertSame(12, $planet->getStorageLimitPercent(ResourceType::COAL));
        self::assertFalse($planet->hasCustomStorageLimit(ResourceType::COAL));
    }

    public function test_old_colony_and_asteroid_amounts_load_unchanged(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        // Mengen wie vor T-255, weit unter den neuen Werten
        $planets = $this->em->getRepository(Planet::class)->findBy(['player' => null]);
        $colony = null;
        foreach ($planets as $candidate) {
            foreach ($candidate->getResourceDeposits()->toArray() as $deposit) {
                $candidate->getResourceDeposits()->removeElement($deposit);
                $this->em->remove($deposit);
            }
            $colony ??= $candidate;
        }
        $old = ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1500);
        $colony->addDeposit($old);
        $this->em->persist($old);
        $field = new AsteroidField(PoiId::generate(), $colony->getSolarSystem(), 'Altes Feld', [
            ResourceType::IRON_ORE->value => 2000,
            ResourceType::COAL->value => 500,
        ]);
        $this->em->persist($field);
        $this->em->flush();
        $colonyId = $colony->getId();
        $fieldId = $field->getId();
        $this->em->clear();

        $this->tick($session->findPlayer(), 1);
        $this->em->clear();

        $deposits = $this->em->find(Planet::class, $colonyId)->getResourceDeposits();
        $iron = $deposits->filter(static fn (ResourceDeposit $d): bool => $d->getResourceType() === ResourceType::IRON_ORE);
        self::assertCount(1, $iron);
        self::assertSame(1500, $iron->first()->getAmount());
        self::assertSame(
            ['iron_ore' => 2000, 'coal' => 500],
            $this->em->find(AsteroidField::class, $fieldId)->getContents(),
        );
    }

    private function assertOldDeposits(Planet $planet, int $ironDeposit): void
    {
        $deposits = [];
        foreach ($planet->getResourceDeposits() as $deposit) {
            $deposits[$deposit->getResourceType()->value] = $deposit->getAmount();
        }
        ksort($deposits);
        // T-292: Uran wird nachgerüstet
        self::assertSame(['coal' => 300, 'iron_ore' => $ironDeposit, 'uranium_ore' => 70_080], $deposits);

        $stockTypes = array_map(
            static fn ($resource): string => $resource->getType()->value,
            $planet->getResources()->toArray(),
        );
        self::assertNotContains(ResourceType::COPPER_ORE->value, $stockTypes);
        self::assertNotContains(ResourceType::SILICON->value, $stockTypes);
    }

    private function assertStartSetup(Planet $planet): void
    {
        $hubs = $this->buildingsOfType($planet, BuildingType::HUB);
        self::assertCount(1, $hubs);
        self::assertTrue($hubs[0]->isReady(self::getContainer()->get(ClockInterface::class)->now()));
        self::assertNotNull($hubs[0]->getFinishedAt());
        self::assertSame(5_256_000, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(5_256_000, $planet->getResourceDeposit(ResourceType::COAL)->getAmount());
        self::assertSame(2_803_200, $planet->getResourceDeposit(ResourceType::COPPER_ORE)->getAmount());
        self::assertSame(2_102_400, $planet->getResourceDeposit(ResourceType::SILICON)->getAmount());
        self::assertSame(280_320, $planet->getResourceDeposit(ResourceType::ALUMINUM_ORE)->getAmount());
        self::assertSame(140_160, $planet->getResourceDeposit(ResourceType::TITANIUM_ORE)->getAmount());
        self::assertSame(70_080, $planet->getResourceDeposit(ResourceType::URANIUM_ORE)->getAmount());
        foreach ([ResourceType::COAL, ResourceType::COPPER_ORE, ResourceType::SILICON, ResourceType::ALUMINUM_ORE, ResourceType::TITANIUM_ORE, ResourceType::URANIUM_ORE] as $resource) {
            self::assertSame(0, $planet->getResource($resource)->getAmount());
        }
        self::assertSame(600, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    /**
     * @return list<Building>
     */
    private function buildingsOfType(Planet $planet, BuildingType $type): array
    {
        return array_values($planet->getBuildings()
            ->filter(static fn (Building $b): bool => $b->getType() === $type)
            ->toArray());
    }

    public function test_player_can_build_the_lab_and_research_basic_mining(): void
    {
        $player = $this->claimFreshPlayer();
        $bus = self::getContainer()->get(CommandBusInterface::class);

        $bus->dispatch(new BuildBuildingCommand($this->planet($player)->getId(), BuildingType::RESEARCH_LAB));
        $this->tick($player, 4);
        $bus->dispatch(new StartResearchCommand($player->getId(), 'basic_mining'));
        $this->tick($player, 2);

        $research = self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($player), 'basic_mining');
        self::assertSame(1, $research?->getLevel());
    }

    public function test_three_supply_buildings_first_leave_iron_for_lab_and_basic_mining(): void
    {
        $player = $this->claimFreshPlayer();
        $playerId = $player->getId();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $planetId = $this->planet($player)->getId();
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $bus->dispatch(new BuildBuildingCommand($planetId, $type));
        }

        // T-318: Versorger bauen 30 s, dann ist die Bau-Queue frei, noch ohne Tick
        $time->advance($playerId, 30);
        $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::RESEARCH_LAB));
        self::assertSame(100, $this->planet($this->reload($player))->getResource(ResourceType::IRON_ORE)->getAmount());

        $time->advance($playerId, 90);
        $bus->dispatch(new StartResearchCommand($playerId, 'basic_mining'));
        $this->tick($player, 2);

        $research = self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($player), 'basic_mining');
        self::assertSame(1, $research?->getLevel());
    }

    /**
     * T-318: supply buildings, lab and basic mining in the first 5 minutes of a real start.
     */
    public function test_basic_mining_starts_within_five_minutes_of_a_real_start(): void
    {
        $player = $this->claimFreshPlayer();
        $playerId = $player->getId();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $clock = self::getContainer()->get(ClockInterface::class);
        $start = $clock->now()->getTimestamp();
        $planetId = $this->planet($player)->getId();
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $bus->dispatch(new BuildBuildingCommand($planetId, $type));
        }

        // The build queue has to run empty before the lab fits, wait in small steps.
        $labOrdered = false;
        while (!$labOrdered && $clock->now()->getTimestamp() - $start < 300) {
            $time->advance($playerId, 10);
            try {
                $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::RESEARCH_LAB));
                $labOrdered = true;
            } catch (BuildQueueFullException) {
            }
        }
        self::assertTrue($labOrdered, 'lab not ordered within 5 minutes');
        $lab = fn (): Building => $this->buildingsOfType($this->planet($this->reload($player)), BuildingType::RESEARCH_LAB)[0];
        while (!$lab()->isReady($clock->now()) && $clock->now()->getTimestamp() - $start < 300) {
            $time->advance($playerId, 10);
        }
        self::assertTrue($lab()->isReady($clock->now()), 'lab not ready within 5 minutes');
        $bus->dispatch(new StartResearchCommand($playerId, 'basic_mining'));

        self::assertLessThanOrEqual(300, $clock->now()->getTimestamp() - $start);
    }

    /**
     * T-318: 600 + 75 stays below the limit of 923, so the whole tick yield arrives.
     */
    public function test_start_mine_yields_75_iron_ore_per_tick(): void
    {
        $player = $this->claimFreshPlayer();

        $this->tick($player, 1);
        $this->em->clear();

        $planet = $this->planet($this->reload($player));
        self::assertSame(675, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(5_256_000 - 75, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
    }

    /**
     * T-318: a save from before the ticket has no own iron limit, 300 iron and the smaller deposit.
     */
    public function test_save_from_before_318_keeps_stocks_limits_and_deposit_amounts(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $planet = $this->planet($session->getOrCreatePlayer());
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(300);
        $planet->getResourceDeposit(ResourceType::IRON_ORE)->setAmount(3_504_000);
        $planetId = $planet->getId();
        $this->em->flush();
        $connection = $this->em->getConnection();
        $connection->executeStatement('UPDATE planets SET storage_limits = NULL');
        $this->em->clear();
        $dump = static fn (): array => [
            $connection->fetchAllAssociative('SELECT * FROM resources ORDER BY rowid'),
            $connection->fetchAllAssociative('SELECT * FROM resource_deposits ORDER BY rowid'),
            $connection->fetchFirstColumn('SELECT storage_limits FROM planets ORDER BY rowid'),
        ];
        $before = $dump();

        $session->getOrCreatePlayer();
        $this->em->clear();
        $loaded = $session->findPlayer();
        self::assertSame($before, $dump());

        // A tick mines at the new rate from the old amounts, nothing is topped up.
        $this->tick($loaded, 1);
        $this->em->clear();

        $planet = $this->em->find(Planet::class, $planetId);
        self::assertSame(375, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(3_504_000 - 75, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(55, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertFalse($planet->hasCustomStorageLimit(ResourceType::IRON_ORE));
    }

    private function waitForIron(Player $player, int $amount): void
    {
        for ($waited = 0; $waited < 100; $waited++) {
            if ($this->planet($player)->getResource(ResourceType::IRON_ORE)->getAmount() >= $amount) {
                return;
            }
            $this->tick($player, 1);
        }

        self::fail(sprintf('%d Eisen sind durch Warten nicht erreichbar', $amount));
    }

    private function reload(Player $player): Player
    {
        return self::getContainer()->get(PlayerRepository::class)->find($player->getId());
    }

    /**
     * T-257: Mit den Vorkommen aus 255 (Basisförderung × 350.400) und den Vorgabe-Grenzen
     * darf kein Erz die anderen aus dem Schüttgutlager verdrängen.
     */
    public function test_fresh_player_reaches_advanced_mining_and_lab_level_two(): void
    {
        $this->playToLabLevelTwo(idleTicksAfterSmelter: 0);
    }

    public function test_waiting_with_a_running_smelter_still_allows_lab_level_two(): void
    {
        // Die Hütte lässt sich nicht abschalten und verbraucht Eisenerz und Kohle
        $this->playToLabLevelTwo(idleTicksAfterSmelter: 150);
    }

    /**
     * T-262: Expansion vom Start aus, nur mit Spielaktionen.
     */
    public function test_fresh_player_builds_shipyard_and_colony_ship_and_settles_a_second_planet(): void
    {
        $player = $this->claimFreshPlayer();
        // Je ein Versorger mit Ausbau sofort: so passt alles auf die 18 Bauplätze
        $this->splitForTheShipyard($player);
        $this->build($player, BuildingType::WATER_RECLAIMER);
        $this->build($player, BuildingType::AGRI_DOME);
        $this->upgrade($player, BuildingType::AGRI_DOME);
        $this->upgrade($player, BuildingType::WATER_RECLAIMER);
        $this->build($player, BuildingType::RESEARCH_LAB);
        $this->research($player, 'basic_mining');
        $this->build($player, BuildingType::COAL_MINE);
        // Die Kolonie braucht mehr Nahrung: das Hauptquartier schafft den Platz für eine zweite Farm
        $this->upgrade($player, BuildingType::HQ);
        $this->build($player, BuildingType::AGRI_DOME);
        $this->research($player, 'metallurgy');
        $this->build($player, BuildingType::IRON_SMELTER);
        $this->build($player, BuildingType::COPPER_MINE);
        $this->research($player, 'shipbuilding');
        $this->research($player, 'advanced_mining');
        $this->build($player, BuildingType::ALUMINUM_MINE);
        $this->build($player, BuildingType::TITANIUM_MINE);
        $this->build($player, BuildingType::SHIPYARD);
        // T-338: Siedler ohne Atemluft nehmen Sauerstoff für zwei Tage mit
        $this->build($player, BuildingType::ATMOSPHERIC_PROCESSOR);
        // Versorgung über den Verbrauch am Bevölkerungslimit heben: sonst sind keine 50 Leute frei
        // für die Besatzung
        $this->upgrade($player, BuildingType::AGRI_DOME);
        $this->upgrade($player, BuildingType::WATER_RECLAIMER);
        $this->upgrade($player, BuildingType::AGRI_DOME);
        // T-214: Ausbauten lassen niemanden mehr verhungern, gebundene Arbeiter bleiben gebunden.
        // Die Schiffsbesatzung braucht deshalb mehr Wohnraum. Erst Nahrung anhäufen: beim höheren
        // Limit wird mehr verbraucht als erzeugt
        $this->tick($player, 400);
        $this->upgrade($player, BuildingType::HUB);
        $this->retry($player, 'build colony ship', fn () => self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildShipCommand($this->planet($this->reload($player))->getId(), ShipType::COLONY_SHIP)));

        // T-320: Vorräte für zwei Tage, dafür braucht die Heimat Überschuss
        $this->upgrade($player, BuildingType::WATER_RECLAIMER);
        $this->upgrade($player, BuildingType::AGRI_DOME);

        // T-283: ein Planet mit Eisen im Heimatsystem
        $free = $this->planet($this->reload($player))->getSolarSystem()->getPlanets()->filter(
            static fn (Planet $p): bool => $p->getPlayer() === null
                && array_key_exists(ResourceType::IRON_ORE->value, $p->getType()->getBaseDeposits()),
        );
        self::assertGreaterThanOrEqual(2, $free->count());
        $target = $free->first();
        $targetId = $target->getId();
        $ship = $this->em->getRepository(Ship::class)->findOneBy(['type' => ShipType::COLONY_SHIP]);
        $shipId = $ship->getId();
        $this->expandStorageFor($player, $shipId, $targetId);
        $this->retry($player, 'colonize', fn () => self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ColonizePlanetCommand($shipId, $targetId)));

        // T-294: unterwegs gehört der Planet noch niemandem
        self::assertCount(1, $this->reload($player)->getPlanets());
        $this->tick($player, 1);

        self::assertCount(2, $this->reload($player)->getPlanets());
        $colony = $this->em->find(Planet::class, $targetId);
        self::assertGreaterThan(0, $colony->getPopulation()->getTotal());
        // T-227, T-320: Vorräte für 192 Ticks, auch wenn die Kolonie bis zum Bevölkerungslimit wächst. Der Tick
        // der Ankunft hat schon verbraucht
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $resource) {
            $perTick = (int) ceil($colony->getPopulation()->getCap() * 0.1
                * $colony->getType()->getConsumptionMultiplier($resource));
            self::assertGreaterThanOrEqual(191 * $perTick, $colony->getResourceAmount($resource));
        }

        $this->tick($this->reload($player), 100);
        $this->assertTransportReachesTheColonyAndReturns($player, $targetId);
        $this->assertTheColonyCanBuildASpaceportFromOneDelivery($targetId);
    }

    /** T-331: 625 Eisenerz und 125 Kohle ergeben nach 20 % Verlust genau die Baukosten. */
    private function assertTheColonyCanBuildASpaceportFromOneDelivery(PlanetId $colonyId): void
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $colony = $this->em->find(Planet::class, $colonyId);
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $colony->ensureResource(ResourceType::COAL)->setAmount(0);
        $freighter = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 5000);
        $freighter->setPlanet($colony);
        $freighter->loadResourceCargo(ResourceType::IRON_ORE, 625);
        $freighter->loadResourceCargo(ResourceType::COAL, 125);
        $this->em->persist($freighter);
        $this->em->flush();

        $bus->dispatch(new UnloadCargoCommand($freighter->getId(), ['iron_ore' => 625, 'coal' => 125]));
        $bus->dispatch(new BuildBuildingCommand($colonyId, BuildingType::SPACEPORT));

        $colony = $this->em->find(Planet::class, $colonyId);
        self::assertTrue($colony->hasBuildingOfType(BuildingType::SPACEPORT));
        self::assertSame(
            [0, 0],
            [$colony->getResourceAmount(ResourceType::IRON_ORE), $colony->getResourceAmount(ResourceType::COAL)],
        );
    }


    /** T-292: Ohne Guthaben, nur mit Vorkommen und Bauplätzen des Startplaneten. */
    public function test_fresh_player_researches_the_hyperdrive_from_home_deposits_alone(): void
    {
        $player = $this->playToHyperdrive();

        $level = fn (string $slug): int => self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($player), $slug)?->getLevel() ?? 0;
        self::assertSame(1, $level('ftl_hyperdrive'));
        $planet = $this->planet($player);
        self::assertCount(1, $this->reload($player)->getPlanets());
        self::assertLessThan(70_080, $planet->getResourceDeposit(ResourceType::URANIUM_ORE)->getAmount());
        self::assertLessThanOrEqual(
            $planet->getEffectiveBuildingSlotCap(self::getContainer()->get(ClockInterface::class)->now()),
            $planet->getBuildingSlotsUsed(),
        );
        // Der Einwohnerstand hält die Versorgung aus
        self::assertGreaterThanOrEqual(100, $planet->getPopulation()->getTotal());
    }

    /** T-339: Titanbarren kosten keinen Umweg über andere Planeten: Warp und großer Transporter gehen allein mit der Heimat. */
    public function test_fresh_player_makes_titanium_bars_for_warp_and_the_large_transporter_at_home(): void
    {
        $player = $this->playToHyperdrive();
        $this->setStorageLimit($player, ResourceType::IRON_BAR, 80);
        // T-357: 150 Uranerz für Warp, dafür braucht Kupfer kaum noch Platz
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new SetBulkSharesCommand(
            $player->getId(),
            $this->planet($player)->getId(),
            ['iron_ore' => 38, 'coal' => 16, 'copper_ore' => 5, 'silicon' => 14, 'aluminum_ore' => 9, 'titanium_ore' => 8, 'uranium_ore' => 10],
        ));
        // Kupfer liegt genug im Lager: die Mine macht der Raffinerie Platz
        $planet = $this->planet($player);
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new DemolishBuildingCommand(
            $planet->getId(),
            $this->lowestBuilding($planet, BuildingType::COPPER_MINE)->getId(),
        ));
        $this->build($player, BuildingType::TITANIUM_REFINERY);
        // Eine Raffinerie auf Stufe 1 steht schon bei 98 % Strom still
        $this->upgrade($player, BuildingType::HUB);
        $this->upgrade($player, BuildingType::RESEARCH_LAB);
        $this->research($player, 'ftl_warp');
        $this->tick($player, 100); // 1.000 Eisenbarren
        $this->retry($player, 'large transporter', fn () => self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildShipCommand($this->planet($player)->getId(), ShipType::TRANSPORT_LARGE)));

        self::assertCount(1, $this->reload($player)->getPlanets());
        self::assertSame(1, self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($player), 'ftl_warp')?->getLevel());
    }

    private function playToHyperdrive(): Player
    {
        $player = $this->claimFreshPlayer();
        $this->splitForTheShipyard($player);
        $this->build($player, BuildingType::WATER_RECLAIMER);
        $this->build($player, BuildingType::AGRI_DOME);
        $this->upgrade($player, BuildingType::AGRI_DOME);
        $this->upgrade($player, BuildingType::WATER_RECLAIMER);
        $this->build($player, BuildingType::RESEARCH_LAB);
        $this->research($player, 'basic_mining');
        $this->build($player, BuildingType::COAL_MINE);
        $this->upgrade($player, BuildingType::HQ);
        $this->research($player, 'metallurgy');
        $this->build($player, BuildingType::IRON_SMELTER);
        $this->build($player, BuildingType::COPPER_MINE);
        $this->research($player, 'shipbuilding');
        $this->research($player, 'advanced_mining');
        $this->build($player, BuildingType::ALUMINUM_MINE);
        $this->build($player, BuildingType::TITANIUM_MINE);
        $this->build($player, BuildingType::SILICON_MINE);
        $this->upgrade($player, BuildingType::RESEARCH_LAB);
        // Versorgung, Wohnraum und Bauplätze für Werft und Uranmine
        $this->upgrade($player, BuildingType::AGRI_DOME);
        $this->upgrade($player, BuildingType::WATER_RECLAIMER);
        $this->upgrade($player, BuildingType::HUB);
        $this->upgrade($player, BuildingType::HQ);
        $this->build($player, BuildingType::URANIUM_MINE);
        $this->build($player, BuildingType::SHIPYARD);
        foreach (['propulsion_hydrogen', 'propulsion_ion', 'propulsion_fusion', 'ftl_hyperdrive'] as $slug) {
            $this->research($player, $slug);
        }
        $this->tick($player, 4);

        return $player;
    }

    /** T-339: Je Typ einmal, auch wenn das Vorkommen leer ist. Eigene und freie Planeten, die Heimat bleibt, wie sie ist. */
    public function test_an_old_save_gets_the_new_type_deposits_once(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $system = $this->planet($player)->getSolarSystem();
        $new = [
            'terran' => ['aluminum_ore' => 420_480, 'titanium_ore' => 210_240, 'uranium_ore' => 105_120],
            'ocean' => ['plastic_resin' => 2_628_000],
            'ice' => ['tritium_ore' => 1_576_800],
            'volcanic' => ['tritium_ore' => 1_576_800],
            'barren' => [], 'desert' => [], 'gas_giant' => [],
        ];
        $ids = [];
        foreach (PlanetType::cases() as $i => $type) {
            $planet = Planet::generatePlanet(PlanetId::generate(), $type, PlanetSize::LARGE);
            $planet->setOrbit(4);
            foreach (array_diff_key($type->generateDeposits(PlanetSize::LARGE), $new[$type->value]) as $value => $amount) {
                self::getContainer()->get(StockLedger::class)->createDeposit($planet, ResourceType::from($value), $amount - 7);
            }
            $system->addPlanet($planet);
            if ($i % 2 === 0) {
                $player->claimPlanet($planet);
            }
            $this->em->persist($planet);
            $ids[$type->value] = $planet->getId();
        }
        $this->em->flush();
        $homeId = $this->planet($player)->getId();
        $home = $this->depositsOf($homeId);

        $session->findPlayer();

        foreach (PlanetType::cases() as $type) {
            $expected = $type->generateDeposits(PlanetSize::LARGE);
            foreach (array_diff_key($expected, $new[$type->value]) as $value => $amount) {
                $expected[$value] = $amount - 7;
            }
            $expected = [...$expected, ...$new[$type->value]];
            ksort($expected);
            self::assertSame($expected, $this->depositsOf($ids[$type->value]), $type->value);
            $planet = $this->em->find(Planet::class, $ids[$type->value]);
            foreach (array_keys($new[$type->value]) as $value) {
                self::assertSame(0, $planet->getResource(ResourceType::from($value))->getAmount());
                $planet->getResourceDeposit(ResourceType::from($value))->setAmount(0);
            }
            $this->em->flush();
        }
        self::assertSame($home, $this->depositsOf($homeId));

        $session->findPlayer();

        foreach ($new as $type => $added) {
            self::assertSame(array_map(static fn (): int => 0, $added), array_intersect_key($this->depositsOf($ids[$type]), $added), $type);
        }
        self::assertSame($home, $this->depositsOf($homeId));
    }

    /** @return array<string, int> aus der Datenbank, scheitert bei doppelten Vorkommen */
    private function depositsOf(PlanetId $id): array
    {
        $this->em->clear();
        $amounts = [];
        foreach ($this->em->find(Planet::class, $id)->getResourceDeposits() as $deposit) {
            self::assertArrayNotHasKey($deposit->getResourceType()->value, $amounts);
            $amounts[$deposit->getResourceType()->value] = $deposit->getAmount();
        }
        ksort($amounts);

        return $amounts;
    }

    /** T-292: Nur einmal, auch wenn das Vorkommen leer ist oder abgebaut wird. */
    public function test_an_old_save_gets_the_uranium_once(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $planet = $this->planet($session->getOrCreatePlayer());
        $planet->getResourceDeposits()->removeElement($planet->getResourceDeposit(ResourceType::URANIUM_ORE));
        $planet->getResources()->removeElement($planet->getResource(ResourceType::URANIUM_ORE));
        $this->em->flush();
        $this->em->clear();

        $planet = $this->planet($session->findPlayer());
        self::assertSame(70_080, $planet->getResourceDeposit(ResourceType::URANIUM_ORE)->getAmount());
        $planet->getResourceDeposit(ResourceType::URANIUM_ORE)->setAmount(0);
        $this->em->flush();
        $this->em->clear();

        $uranium = $this->planet($session->findPlayer())->getResourceDeposits()->filter(
            static fn (ResourceDeposit $d): bool => $d->getResourceType() === ResourceType::URANIUM_ORE,
        );
        self::assertCount(1, $uranium);
        self::assertSame(0, $uranium->first()->getAmount());
    }

    /** T-287: Vom echten Start aus, die Kolonie hat keinen Sauerstoff zum Nachfüllen. */
    private function assertTransportReachesTheColonyAndReturns(Player $player, PlanetId $colonyId): void
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $homeId = $this->planet($player)->getId();
        $shipId = null;
        $this->retry($player, 'build transport', function () use ($bus, $homeId, &$shipId): void {
            $shipId = $bus->dispatch(new BuildShipCommand($homeId, ShipType::TRANSPORT_SMALL))->getId();
        });
        $fleetId = null;
        $this->retry($player, 'create fleet', function () use ($bus, $player, &$shipId, &$fleetId): void {
            $fleetId = $bus->dispatch(new CreateFleetCommand($player->getId(), [$shipId]))->getId();
        });
        $oxygen = $this->em->find(Planet::class, $colonyId)->ensureResource(ResourceType::OXYGEN);
        $breath = $oxygen->getAmount();
        $oxygen->setAmount(0);
        $this->em->flush();
        // T-357: Kohle braucht auf der Kolonie einen Anteil.
        $bus->dispatch(new SetBulkSharesCommand($player->getId(), $colonyId, ['iron_ore' => 60, 'coal' => 40]));
        $bus->dispatch(new LoadCargoCommand($shipId, [ResourceType::COAL->value => 10]));
        $bus->dispatch(new MoveFleetCommand($fleetId, $colonyId));
        $this->tick($player, 2);

        $ship = $this->em->find(Ship::class, $shipId);
        self::assertSame((string) $colonyId, (string) $ship->getPlanet()?->getId());
        // T-306: Hinflug verbraucht, der Rückweg ist noch im Tank
        self::assertSame(2, $ship->getTankTicks());
        $this->em->find(Planet::class, $colonyId)->getResource(ResourceType::OXYGEN)->setAmount($breath);
        $this->em->flush();
        $coal = $this->em->find(Planet::class, $colonyId)->getResourceAmount(ResourceType::COAL);
        $bus->dispatch(new UnloadCargoCommand($shipId, [ResourceType::COAL->value => 10]));
        // T-331: Die Kolonie hat keinen Raumhafen, 2 von 10 gehen verloren.
        self::assertSame($coal + 8, $this->em->find(Planet::class, $colonyId)->getResourceAmount(ResourceType::COAL));

        // Einen Tag in der Kolonie warten, dann zurück.
        $this->tick($player, 96);
        $bus->dispatch(new MoveFleetCommand($fleetId, $homeId));
        $this->tick($player, 2);
        $ship = $this->em->find(Ship::class, $shipId);
        self::assertSame((string) $homeId, (string) $ship->getPlanet()?->getId());
        self::assertSame(0, $ship->getTankTicks());
    }

    /**
     * T-227: Spielstände, in denen die Kolonie keine einzige Bestandszeile hat.
     */
    public function test_planet_without_stock_rows_ticks_and_its_mine_produces(): void
    {
        $player = $this->claimFreshPlayer();
        $planet = $this->planet($player);
        foreach ($planet->getResources()->toArray() as $resource) {
            $planet->getResources()->removeElement($resource);
        }
        $this->em->flush();
        $id = $player->getId();
        $this->em->clear();

        $this->tick(self::getContainer()->get(PlayerRepository::class)->find($id), 1);
        $this->em->clear();

        $planet = $this->planet(self::getContainer()->get(PlayerRepository::class)->find($id));
        self::assertGreaterThan(0, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_all_seven_mines_running_long_give_every_resource_room_with_default_limits(): void
    {
        $player = $this->claimFreshPlayer();
        $mines = [
            BuildingType::COAL_MINE, BuildingType::COPPER_MINE, BuildingType::SILICON_MINE,
            BuildingType::ALUMINUM_MINE, BuildingType::TITANIUM_MINE, BuildingType::URANIUM_MINE,
        ];
        foreach ($mines as $type) {
            $this->planet($player)->addBuilding(new Building(BuildingId::generate(), $type, 1));
        }
        $this->planet($player)->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $this->tick($player, 200);

        $planet = $this->planet($this->reload($player));
        $now = self::getContainer()->get(ClockInterface::class)->now();
        foreach ($planet->getResourceDeposits() as $deposit) {
            $type = $deposit->getResourceType();
            self::assertSame(
                $planet->getStorageLimitQuantity($type, $now),
                $planet->getResource($type)->getAmount(),
                $type->value,
            );
        }
    }

    /** T-283 */
    public function test_every_home_system_has_three_free_planets_two_of_them_with_iron(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertFreeHomePlanets($this->claimFreshPlayer());
        }
    }

    /** T-283: Spielstände mit dem Startplaneten allein bekommen die Planeten beim Laden, nur einmal. */
    public function test_save_with_a_lonely_start_planet_gets_the_home_planets_once(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $start = $this->planet($session->getOrCreatePlayer());
        foreach ($start->getSolarSystem()->getPlanets()->toArray() as $other) {
            if ($other !== $start) {
                $this->em->remove($other);
            }
        }
        $this->em->flush();
        $this->em->clear();

        $this->assertFreeHomePlanets($session->findPlayer());
        $this->em->clear();
        $this->assertFreeHomePlanets($session->findPlayer());
    }

    private function assertFreeHomePlanets(Player $player): void
    {
        $id = $this->planet($player)->getId();
        $this->em->clear();
        $planets = $this->em->find(Planet::class, $id)->getSolarSystem()->getPlanets();
        $free = $planets->filter(static fn (Planet $p): bool => $p->getPlayer() === null);
        self::assertCount(3, $free);
        $withIron = $free->filter(static fn (Planet $p): bool => $p->getResourceDeposits()->exists(
            static fn (int $i, ResourceDeposit $d): bool => $d->getResourceType() === ResourceType::IRON_ORE,
        ));
        self::assertGreaterThanOrEqual(2, $withIron->count());
    }

    /** Genug für Hauptquartier Stufe 3 (400 Kohle) und Raumwerft (200 Aluminiumerz): beides passt nicht in die Startaufteilung. */
    private function splitForTheShipyard(Player $player): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new SetBulkSharesCommand(
            $player->getId(),
            $this->planet($this->reload($player))->getId(),
            ['iron_ore' => 38, 'coal' => 16, 'copper_ore' => 10, 'silicon' => 14, 'aluminum_ore' => 9, 'titanium_ore' => 7, 'uranium_ore' => 6],
        ));
    }

    private function setStorageLimit(Player $player, ResourceType $resource, int $percent): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new SetStorageLimitCommand(
            $player->getId(),
            $this->planet($this->reload($player))->getId(),
            $resource,
            $percent,
        ));
    }

    public function test_demo_reset_does_not_double_deposits(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $id = $session->reset()->getId();
        $this->em->clear();

        $planet = $this->planet(self::getContainer()->get(PlayerRepository::class)->find($id));

        $types = array_map(
            static fn ($deposit): string => $deposit->getResourceType()->value,
            $planet->getResourceDeposits()->toArray(),
        );
        sort($types);
        self::assertSame(['aluminum_ore', 'coal', 'copper_ore', 'iron_ore', 'silicon', 'titanium_ore', 'uranium_ore'], $types);
    }

    private function playToLabLevelTwo(int $idleTicksAfterSmelter): void
    {
        $player = $this->claimFreshPlayer();
        foreach ([
            BuildingType::WATER_RECLAIMER,
            BuildingType::AGRI_DOME,
            BuildingType::RESEARCH_LAB,
            // Je ein zweites Versorgungsgebäude für über 100 Einwohner. Kein Atmosphärenprozessor:
            // Sauerstoff wird nicht verbraucht und der Bauplatz wird gebraucht
            BuildingType::AGRI_DOME,
            BuildingType::WATER_RECLAIMER,
        ] as $type) {
            $this->build($player, $type);
        }
        $this->research($player, 'basic_mining');
        $this->build($player, BuildingType::COAL_MINE);
        $this->research($player, 'metallurgy');
        $this->build($player, BuildingType::IRON_SMELTER);
        $this->tick($player, $idleTicksAfterSmelter);
        $this->build($player, BuildingType::COPPER_MINE);
        $this->research($player, 'advanced_mining');
        $this->build($player, BuildingType::SILICON_MINE);
        $this->upgrade($player, BuildingType::RESEARCH_LAB);
        $this->tick($player, 12);

        $lab = $this->buildingsOfType($this->planet($this->reload($player)), BuildingType::RESEARCH_LAB)[0];
        self::assertSame(2, $lab->getLevel());
        self::assertTrue($lab->isReady(self::getContainer()->get(ClockInterface::class)->now()));
        $research = self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($player), 'advanced_mining');
        self::assertSame(1, $research?->getLevel());
    }

    /** T-320: Depots, bis der Abflugplanet den 2-Tage-Vorrat des Ziels lagern kann. */
    private function expandStorageFor(Player $player, ShipId $shipId, PlanetId $targetId): void
    {
        for ($i = 0; $i < 300; $i++) {
            $cause = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($shipId, $targetId)->cause;
            if ($cause instanceof ShipNotReadyException) {
                $this->tick($player, 1);
                continue;
            }
            $kind = $cause instanceof InsufficientColonyProvisionsException ? ($cause->tooSmall[0] ?? null)?->resource->getStorageKind() : null;
            if ($kind === null) {
                return;
            }
            $this->retry($player, 'depot ' . $kind->value, function () use ($player, $kind): void {
                $planet = $this->planet($this->reload($player));
                $depot = $this->buildingsOfType($planet, BuildingType::DEPOT)[0] ?? null;
                self::getContainer()->get(CommandBusInterface::class)->dispatch($depot === null
                    ? new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, $kind)
                    : new UpgradeBuildingCommand($planet->getId(), $depot->getId(), $kind));
            });
            $this->tick($player, 12);
        }
        self::fail('storage never large enough');
    }

    private function build(Player $player, BuildingType $type): void
    {
        $this->retry($player, 'build ' . $type->value, fn () => self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($this->planet($this->reload($player))->getId(), $type)));
    }

    private function upgrade(Player $player, BuildingType $type): void
    {
        $this->retry($player, 'upgrade ' . $type->value, function () use ($player, $type): void {
            $planet = $this->planet($this->reload($player));
            self::getContainer()->get(CommandBusInterface::class)->dispatch(new UpgradeBuildingCommand(
                $planet->getId(),
                $this->lowestBuilding($planet, $type)->getId(),
            ));
        });
    }

    private function lowestBuilding(Planet $planet, BuildingType $type): Building
    {
        $buildings = $this->buildingsOfType($planet, $type);
        usort($buildings, static fn (Building $a, Building $b): int => $a->getLevel() <=> $b->getLevel());

        return $buildings[0];
    }

    private function research(Player $player, string $slug): void
    {
        $this->retry($player, 'research ' . $slug, fn () => self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new StartResearchCommand($player->getId(), $slug)));
    }

    /**
     * Wiederholt eine Spielaktion Tick für Tick, bis das Spiel sie annimmt.
     */
    private function retry(Player $player, string $label, \Closure $action): void
    {
        $lastError = '';
        for ($i = 0; $i < 300; $i++) {
            try {
                $action();

                return;
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
            $this->tick($player, 1);
        }

        self::fail(sprintf('"%s" not possible: %s', $label, $lastError));
    }

    private function claimFreshPlayer(): Player
    {
        $playerId = PlayerId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));

        return self::getContainer()->get(PlayerRepository::class)->find($playerId);
    }

    private function planet(Player $player): Planet
    {
        // Ein Tick lädt alles neu (T-209), vorher geholte Objekte sind danach veraltet.
        return $this->reload($player)->getPlanets()->first();
    }

    private function tick(Player $player, int $ticks): void
    {
        $service = self::getContainer()->get(TimeAdvanceService::class);
        for ($i = 0; $i < $ticks; $i++) {
            $service->advance($player->getId(), self::TICK_SECONDS);
            // Query-Log leeren, sonst läuft der Speicher bei vielen Ticks voll
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
        }
    }
}
