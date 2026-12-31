<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tick\Service\WorldTickService;
use DateTimeImmutable;

/** T-361: Spielstände von vorher, mit ausgestorbener Kolonie im Besitz des Spielers. */
final class RuinColumnsUpgradeTest extends IntegrationTestCase
{
    public function test_an_extinct_colony_of_an_old_save_becomes_a_ruin_that_decays_from_the_upgrade_on(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $colony = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($colony, [ResourceType::IRON_ORE->value => 100]);
        $home->getSolarSystem()->addPlanet($colony);
        $player->claimPlanet($colony);
        $mine = Building::createNewBuilding(BuildingType::IRON_MINE);
        $mine->setLevel(3);
        $colony->addBuilding($mine);
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);
        $this->em->persist($colony);
        // Die Heimat hat 50 Einwohner, 40 Stellen sind belegt: für die Besatzung der Kolonie sind nur 10 frei.
        $home->getPopulation()->assign(40 - $home->getPopulation()->getPositions());
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 30, cargoVolumeCapacity: 500);
        $ship->setPlanet($colony);
        $native = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 5, cargoVolumeCapacity: 200);
        $native->setPlanet($home);
        $this->em->persist($ship);
        $this->em->persist($native);
        $this->em->flush();
        [$shipId, $nativeId] = [$ship->getId(), $native->getId()];
        $id = $colony->getId();
        $this->em->clear();
        foreach (['planets' => ['ruined_at', 'ruin_days'], 'buildings' => ['condition_percent'], 'ships' => ['population_bound']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->em->getConnection()->executeStatement(sprintf('ALTER TABLE %s DROP COLUMN %s', $table, $column));
            }
        }
        // Lange nach dem Aussterben geladen.
        $clock->reset(new DateTimeImmutable('2030-03-01 12:00:00'));

        self::assertNotNull($session->findPlayer());
        $this->em->clear();

        $ruin = $this->em->find(Planet::class, $id);
        self::assertNull($ruin->getPlayer());
        self::assertTrue($ruin->isRuin());
        self::assertSame(0, $ruin->getRuinAge($clock->now()));
        self::assertSame(1000, $ruin->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(100, $ruin->getBuildings()->first()->getCondition());
        self::assertCount(1, $session->findPlayer()->getPlanets());
        self::assertSame(10, $this->em->find(Ship::class, $shipId)->getPopulationBound());
        self::assertSame(5, $this->em->find(Ship::class, $nativeId)->getPopulationBound());
        self::assertSame(50, $session->findPlayer()->getPlanets()->first()->getPopulation()->getPositions());

        $ticks = self::getContainer()->get(WorldTickService::class);
        $ticks->advanceTo($clock->now());
        foreach (['+7 days' => [1000, 100], '+14 days' => [696, 30]] as $after => [$ore, $condition]) {
            $clock->reset(new DateTimeImmutable('2030-03-01 12:00:00 ' . $after));
            while ($ticks->advanceTo($clock->now())->ticksPending > 0);
            $this->em->clear();
            $ruin = $this->em->find(Planet::class, $id);
            self::assertSame($ore, $ruin->getResourceAmount(ResourceType::IRON_ORE), $after);
            self::assertSame($condition, $ruin->getBuildings()->first()->getCondition(), $after);
        }
    }
}
