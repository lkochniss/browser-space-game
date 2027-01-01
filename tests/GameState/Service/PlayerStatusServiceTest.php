<?php

declare(strict_types=1);

namespace App\Tests\GameState\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use App\GameState\ValueObject\PlanetStatus;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

final class PlayerStatusServiceTest extends IntegrationTestCase
{
    public function test_status_contains_all_values_per_planet(): void
    {
        $now = new DateTimeImmutable('2030-01-01 12:00:00');
        self::getContainer()->get(AdjustableClock::class)->reset($now);
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();

        // Fertige Werft L5 drückt die Stromquote unter 1, Lager L2 ist noch im Bau.
        $shipyard = new Building($this->newBuildingId(), BuildingType::SHIPYARD, 5);
        $shipyard->setFinishedAt($now);
        $home->addBuilding($shipyard, $now);
        $finishedAt = $now->modify('+1 hour');
        $warehouse = new Building($this->newBuildingId(), BuildingType::DEPOT, 2);
        $warehouse->setFinishedAt($finishedAt);
        $home->addBuilding($warehouse, $now);
        $home->getPopulation()->assign(12);

        // Zweiter Planet ohne Gebäude: Werte dürfen nicht vom ersten stammen.
        $homeId = (string) $home->getId();
        $other = null;
        foreach (self::getContainer()->get(PlanetRepository::class)->findAll() as $candidate) {
            if ($candidate->getPlayer() === null) {
                $other = $candidate;
                break;
            }
        }
        self::assertInstanceOf(Planet::class, $other);
        $player->claimPlanet($other);
        $other->ensureResource(ResourceType::COAL)->setAmount(11);

        // logistics_1 L2: Queue-Cap 3 -> 5, Planeten-Cap 5 -> 7.
        $this->em->persist(PlayerResearch::generate($player, 'logistics_1', 2));
        $this->em->flush();
        $expectedSystem = $home->getSolarSystem()?->getName();

        $status = self::getContainer()->get(PlayerStatusService::class)->getStatus($player->getId());

        self::assertSame((string) $player->getId(), $status->playerId);
        self::assertEquals($now, $status->now);
        self::assertSame(2, $status->planetsUsed);
        self::assertSame(7, $status->planetCap);
        self::assertCount(2, $status->planets);
        $planets = [];
        foreach ($status->planets as $planet) {
            $planets[$planet->id] = $planet;
        }

        $first = $planets[$homeId];
        self::assertInstanceOf(PlanetStatus::class, $first);
        self::assertSame(PlanetType::TERRAN, $first->type);
        self::assertSame(PlanetSize::MEDIUM, $first->size);
        self::assertNotNull($expectedSystem);
        self::assertSame($expectedSystem, $first->systemName);
        self::assertSame(50, $first->populationTotal);
        self::assertSame(225, $first->populationCap);
        self::assertSame(12, $first->populationAssigned);
        self::assertSame(900, $first->resources['iron_ore']);
        self::assertSame(300, $first->resources['coal']);
        self::assertSame(1950, $first->resources['water']);

        $buildings = [];
        foreach ($first->buildings as $b) {
            $buildings[$b->type->value] = $b;
        }
        self::assertCount(5, $first->buildings);
        self::assertSame((string) $warehouse->getId(), $buildings['depot']->id);
        self::assertSame(2, $buildings['depot']->level);
        self::assertFalse($buildings['depot']->ready);
        self::assertEquals($finishedAt, $buildings['depot']->finishedAt);
        self::assertSame(5, $buildings['shipyard']->level);
        self::assertTrue($buildings['shipyard']->ready);
        self::assertEquals($now, $buildings['shipyard']->finishedAt);

        self::assertSame([1, 1], [$first->buildsRunning, $first->buildsRunningCap]);
        self::assertSame([], $first->buildQueue);
        self::assertSame(2, $first->buildQueueCap);
        // HQ 3 + Mine 1 + Hub 1 + Werft 3 + Depot 2
        self::assertSame(10, $first->buildingSlotsUsed);
        self::assertSame(22, $first->buildingSlotCap);
        // Hub 75; Verbrauch HQ 1 + Mine 15 + Hub 1 + Werft 75 + Depot im Ausbau mit alter Stufe 1
        self::assertSame(75, $first->powerProduced);
        self::assertSame(93, $first->powerConsumed);
        self::assertEqualsWithDelta(75 / 93, $first->powerRatio, 0.0001);
        self::assertTrue($first->isPowerLow());
        $storages = [];
        foreach ($first->storages as $storage) {
            $storages[$storage->kind->value] = [$storage->used, $storage->capacity];
        }
        self::assertSame([
            StorageKind::WATER_TANK->value => [1950, 2100],
            StorageKind::GAS_TANK->value => [90, 1000],
            StorageKind::COLD_STORAGE->value => [2340, 2520],
            // Basis 5000 + HQ 2500 + Mine 250 + Depot im Ausbau mit alter Stufe 1 x 1000
            StorageKind::BULK->value => [3100, 8750],
            StorageKind::WAREHOUSE->value => [150, 2000],
        ], $storages);

        $second = $planets[(string) $other->getId()];
        // Je nach Planetentyp kommen leere Bestandszeilen der Vorkommen dazu (T-262)
        self::assertSame(['coal' => 11], array_filter($second->resources));
        self::assertSame([], $second->buildings);
        self::assertSame(0, $second->buildsRunning);
        self::assertSame(0, $second->buildingSlotsUsed);
        self::assertSame(0, $second->powerProduced);
        self::assertFalse($second->isPowerLow());
    }

    public function test_status_for_unknown_player_throws(): void
    {
        $this->expectException(PlayerNotFoundException::class);
        self::getContainer()->get(PlayerStatusService::class)->getStatus(PlayerId::generate());
    }

    private function newBuildingId(): \App\Building\ValueObject\BuildingId
    {
        return \App\Building\ValueObject\BuildingId::generate();
    }
}
