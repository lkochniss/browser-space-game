<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

/**
 * T-304: Bauen, Ausbauen, Abbrechen und Abreißen binden und lösen dieselben Einwohner.
 */
final class FlatWorkerCostTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $planetId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->bus->dispatch(new ClaimStartPlanetCommand($this->playerId = PlayerId::generate(), $this->planetId = PlanetId::generate()));
        $this->em->persist(PlayerResearch::generate($this->em->find(Player::class, $this->playerId), 'basic_mining', 1));
        $this->em->flush();
    }

    public function test_building_cancelling_and_demolishing_in_a_loop_wins_nobody(): void
    {
        for ($round = 1; $round <= 3; ++$round) {
            $mineId = $this->bus->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::COAL_MINE))->getId();
            self::assertSame(5, $this->assigned());
            $this->bus->dispatch(new CancelBuildCommand($this->planetId, $mineId));
            self::assertSame(0, $this->assigned());

            $mineId = $this->bus->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::COAL_MINE))->getId();
            foreach ([10, 15, 20] as $bound) {
                $this->finish($mineId);
                $this->bus->dispatch(new UpgradeBuildingCommand($this->planetId, $mineId));
                self::assertSame($bound, $this->assigned());
            }
            // Der abgebrochene Ausbau gibt nur seine Stufe frei.
            $this->bus->dispatch(new CancelBuildCommand($this->planetId, $mineId));
            self::assertSame(15, $this->assigned());

            $this->finish($mineId);
            $this->bus->dispatch(new DemolishBuildingCommand($this->planetId, $mineId));
            self::assertSame(15, $this->assigned(), 'erst nach dem Abriss');
            $this->finishDemolition($mineId);
            self::assertSame(0, $this->assigned(), "Runde $round");
        }
    }

    private function assigned(): int
    {
        return $this->planet()->getPopulation()->getAssigned();
    }

    /** Mit frischem Bestand, damit nur die Einwohner zählen. */
    private function planet(): Planet
    {
        $planet = $this->em->find(Planet::class, $this->planetId);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(2000);
        $planet->ensureResource(ResourceType::COAL)->setAmount(1000);

        return $planet;
    }

    private function finish(BuildingId $id): void
    {
        $this->em->find(Building::class, $id)->setFinishedAt(new \DateTimeImmutable('2000-01-01'));
        $this->em->flush();
        $this->planet();
    }

    private function finishDemolition(BuildingId $id): void
    {
        $this->em->flush();
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, 3600 * 6);
        $this->em->clear();
        self::assertNull($this->em->find(Building::class, $id));
        $this->planet();
    }
}
