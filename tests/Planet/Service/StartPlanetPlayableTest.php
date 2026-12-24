<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Demo\Service\DemoSession;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\StartResearchCommand;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

/**
 * T-222: Ein neuer Spieler ohne Demo-Guthaben muss spielen können.
 */
final class StartPlanetPlayableTest extends IntegrationTestCase
{
    private const TICK_SECONDS = 900;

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

    public function test_coal_mine_on_start_deposit_does_not_break_the_tick(): void
    {
        // Mine direkt angelegt: der Forschungs-Weg zur Kohlemine ist nicht Teil von T-222
        $player = $this->claimFreshPlayer();
        $this->planet($player)->addBuilding(new Building(BuildingId::generate(), BuildingType::COAL_MINE, 1));
        $this->em->flush();

        $this->tick($player, 1);

        self::assertGreaterThan(0, $this->planet($player)->getResource(ResourceType::COAL)->getAmount());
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
        self::assertCount(8, $unowned);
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
        $planet->getResourceDeposits()->removeElement($planet->getResourceDeposit(ResourceType::COAL));
        $planet->getResources()->removeElement($planet->getResource(ResourceType::COAL));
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
        self::assertSame(1, $planet->getResourceDeposits()->count());
    }

    private function assertStartSetup(Planet $planet): void
    {
        $hubs = $this->buildingsOfType($planet, BuildingType::HUB);
        self::assertCount(1, $hubs);
        self::assertTrue($hubs[0]->isReady(self::getContainer()->get(ClockInterface::class)->now()));
        self::assertNotNull($hubs[0]->getFinishedAt());
        self::assertSame(300, $planet->getResourceDeposit(ResourceType::COAL)->getAmount());
        self::assertSame(0, $planet->getResource(ResourceType::COAL)->getAmount());
        self::assertSame(300, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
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

    public function test_three_supply_buildings_first_still_leads_to_lab_and_basic_mining_by_waiting(): void
    {
        $player = $this->claimFreshPlayer();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $planetId = $this->planet($player)->getId();
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $bus->dispatch(new BuildBuildingCommand($planetId, $type));
        }

        self::assertSame(0, $this->planet($player)->getResource(ResourceType::IRON_ORE)->getAmount());

        // Versorger fertig (Bau-Queue frei), aber der Startvorrat ist aufgebraucht: ohne Warten kein Labor
        $this->tick($player, 1);
        $ironBefore = $this->planet($player)->getResource(ResourceType::IRON_ORE)->getAmount();
        self::assertLessThan(200, $ironBefore);
        try {
            $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::RESEARCH_LAB));
            self::fail('Labor ohne Eisen darf nicht gebaut werden');
        } catch (InsufficientResourcesException) {
        }
        self::assertSame($ironBefore, $this->planet($player)->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertCount(0, $this->buildingsOfType($this->planet($player), BuildingType::RESEARCH_LAB));

        $this->waitForIron($player, 200);

        $bus->dispatch(new BuildBuildingCommand($this->planet($player)->getId(), BuildingType::RESEARCH_LAB));
        $this->tick($player, 4);
        // Die Forschung kostet ebenfalls Eisen: auch hier reicht Warten
        $this->waitForIron($player, 100);
        $bus->dispatch(new StartResearchCommand($player->getId(), 'basic_mining'));
        $this->tick($player, 2);

        $research = self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($this->reload($player), 'basic_mining');
        self::assertSame(1, $research?->getLevel());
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

    private function claimFreshPlayer(): Player
    {
        $playerId = PlayerId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));

        return self::getContainer()->get(PlayerRepository::class)->find($playerId);
    }

    private function planet(Player $player): Planet
    {
        return $player->getPlanets()->first();
    }

    private function tick(Player $player, int $ticks): void
    {
        $service = self::getContainer()->get(TimeAdvanceService::class);
        for ($i = 0; $i < $ticks; $i++) {
            $service->advance($player->getId(), self::TICK_SECONDS);
        }
    }
}
