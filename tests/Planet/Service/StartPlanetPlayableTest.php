<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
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
