<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Exception\BuildingNotFoundException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Processor\ConstructionCompletionProcessor;
use App\Tick\Service\ConstructionCompletionService;
use App\Tick\Service\WorldTickStore;

/** T-313: Genau eine Buchung, auch wenn der geladene Stand veraltet ist. */
final class ConstructionCompletionServiceTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private ConstructionCompletionService $completion;
    private Planet $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->completion = self::getContainer()->get(ConstructionCompletionService::class);
        $id = PlanetId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $id));
        $this->planet = self::getContainer()->get(PlanetRepository::class)->find($id);
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount(600);
        $this->planet->ensureResource(ResourceType::COAL)->setAmount(300);
        $this->em->flush();
    }

    public function test_a_due_demolition_is_booked_once_and_the_loaded_planet_stays_usable(): void
    {
        $hub = $this->demolishedHub();
        $iron = $this->planet->getResourceAmount(ResourceType::IRON_ORE);

        $this->completion->complete([$this->planet]);
        $this->completion->complete([$this->planet]);

        self::assertSame($iron + 25, $this->planet->getResourceAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->planet->getBuildings()->contains($hub));
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $this->em->clear();
        $fresh = self::getContainer()->get(PlanetRepository::class)->find($this->planet->getId());
        self::assertSame(7, $fresh->getResourceAmount(ResourceType::IRON_ORE));
        self::assertNull($this->em->find(Building::class, $hub->getId()));
    }

    public function test_a_demolition_booked_by_another_process_is_not_refunded_again(): void
    {
        $hub = $this->demolishedHub();
        $connection = $this->em->getConnection();
        // Der andere Prozess hat gebucht und danach Eisen ausgegeben, dieser hier weiß davon nichts.
        $connection->executeStatement('DELETE FROM buildings WHERE id = ?', [(string) $hub->getId()]);
        $connection->executeStatement(
            "UPDATE resources SET amount = 11 WHERE planet_id = ? AND type = 'iron_ore'",
            [(string) $this->planet->getId()],
        );

        $this->completion->complete([$this->planet]);

        self::assertSame(11, $this->planet->getResourceAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->planet->getBuildings()->contains($hub));
    }

    public function test_a_booking_that_finishes_while_waiting_for_the_lock_is_respected(): void
    {
        $hub = $this->demolishedHub();
        $connection = $this->em->getConnection();
        // Wer die Sperre bekommt, sieht den Stand, den der andere Prozess vorher gespeichert hat.
        $otherProcess = function () use ($connection, $hub): void {
            $connection->executeStatement('DELETE FROM buildings WHERE id = ?', [(string) $hub->getId()]);
            $connection->executeStatement(
                "UPDATE resources SET amount = 11 WHERE planet_id = ? AND type = 'iron_ore'",
                [(string) $this->planet->getId()],
            );
        };
        $store = $this->createMock(WorldTickStore::class);
        $store->expects(self::once())->method('lock')->willReturnCallback($otherProcess);
        $container = self::getContainer();
        $completion = new ConstructionCompletionService(
            $this->em,
            $store,
            $container->get(ConstructionCompletionProcessor::class),
            $this->clock,
            $container->get(StockLedger::class),
        );

        $completion->complete([$this->planet]);

        self::assertSame(11, $this->planet->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_the_completion_stays_booked_when_the_action_is_refused(): void
    {
        $hub = $this->demolishedHub();
        $iron = $this->planet->getResourceAmount(ResourceType::IRON_ORE);

        try {
            $this->bus->dispatch(new DemolishBuildingCommand($this->planet->getId(), $hub->getId()));
            self::fail('Das Gebäude ist schon weg.');
        } catch (BuildingNotFoundException) {
        }

        $this->em->clear();
        $fresh = self::getContainer()->get(PlanetRepository::class)->find($this->planet->getId());
        self::assertSame($iron + 25, $fresh->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** Zweiter HUB (50 Eisen, 25 Kohle), dessen Abriss gerade fällig wurde. */
    private function demolishedHub(): Building
    {
        $hub = $this->bus->dispatch(new BuildBuildingCommand($this->planet->getId(), BuildingType::HUB));
        $this->clock->advanceSeconds($hub->getFinishedAt()->getTimestamp() - $this->clock->now()->getTimestamp() + 1);
        $this->bus->dispatch(new DemolishBuildingCommand($this->planet->getId(), $hub->getId()));
        $this->clock->advanceSeconds($hub->getDemolishAt()->getTimestamp() - $this->clock->now()->getTimestamp() + 1);

        return $hub;
    }
}
