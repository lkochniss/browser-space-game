<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Research\Model\ActiveResearch;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\PlayerResearchRepository;
use App\Research\Service\ResearchQueueService;
use App\Research\ValueObject\ResearchId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;

/**
 * T-303, T-304: Spielstände aus der Zeit, in der sich die gebundenen Einwohner je Stufe verdoppelten.
 */
final class FlatWorkerUpgradeTest extends IntegrationTestCase
{
    private DemoSession $session;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->session = self::getContainer()->get(DemoSession::class);
        $this->home = $this->session->getOrCreatePlayer()->getPlanets()->first();
        $this->home->getPopulation()->grow(1000);
    }

    public function test_an_old_save_releases_the_surplus_exactly_once(): void
    {
        // HQ 1 → 3 (alt: 40 + 80), Mine bis 3 (alt: 5 + 10 + 20)
        $this->raise(BuildingType::HQ, 3, 2);
        $this->add(BuildingType::COAL_MINE, 3);
        // Besatzung, auch unterwegs, und Passagiere bleiben gebunden.
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $ship->setPlanet($this->home);
        $ship->loadPopCargo(4, $this->home->getId());
        $this->em->persist($ship);
        $this->home->getPopulation()->assign(120 + 35 + 15 + 4);
        $total = $this->home->getPopulation()->getTotal();
        $this->makeOld();

        self::assertNotNull($this->session->findPlayer());
        self::assertSame([$total, 2 * 20 + 3 * 5 + 15 + 4], $this->population());

        // Ein zweites Laden gibt nichts mehr frei, auch wenn seither mehr gebunden ist.
        $this->em->find(Planet::class, $this->home->getId())->getPopulation()->assign(100);
        $this->em->flush();
        self::assertNotNull($this->session->findPlayer());
        self::assertSame([$total, 174], $this->population());
    }

    /** Hunger trifft auch Arbeiter: dann sind weniger gebunden, als die Gebäude bräuchten. */
    public function test_a_starved_planet_releases_nobody(): void
    {
        $this->add(BuildingType::COAL_MINE, 3);
        $this->home->getPopulation()->assign(7);
        $total = $this->home->getPopulation()->getTotal();
        $this->makeOld();

        $this->session->findPlayer();

        self::assertSame([$total, 7], $this->population());
    }

    public function test_a_new_save_is_not_recounted(): void
    {
        $this->home->getPopulation()->assign(100);
        $this->em->flush();

        $this->session->findPlayer();

        self::assertSame(100, $this->population()[1]);
    }

    public function test_the_running_research_of_an_old_save_finishes_and_the_queue_works(): void
    {
        $this->add(BuildingType::RESEARCH_LAB, 1);
        $player = $this->home->getPlayer();
        $now = new DateTimeImmutable('2030-01-01 12:00:00');
        $this->em->persist(new ActiveResearch(ResearchId::generate(), $player, 'basic_mining', 1, $now, $now->modify('+10 minutes'), (string) $this->home->getId()));
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(500);
        $this->makeOld();

        $player = $this->session->findPlayer();
        self::assertNotNull($player);
        $queue = self::getContainer()->get(ResearchQueueService::class);
        self::assertNull($queue->enqueue($player->getId(), 'mining_efficiency'));
        self::getContainer()->get(TimeAdvanceService::class)->advance($player->getId(), 900);

        $player = $this->session->findPlayer();
        self::assertSame(1, self::getContainer()->get(PlayerResearchRepository::class)->findOneByPlayerAndSlug($player, 'basic_mining')?->getLevel());
        $active = self::getContainer()->get(ActiveResearchRepository::class)->findActiveForPlayer($player);
        self::assertSame('mining_efficiency', $active?->getNodeSlug());
        self::assertEquals($now->modify('+10 minutes'), $active->getStartedAt());
    }

    private function raise(BuildingType $type, int $level, int $paid): void
    {
        foreach ($this->home->getBuildings() as $building) {
            if ($building->getType() === $type) {
                $building->setLevel($level);
                for ($i = 0; $i < $paid; ++$i) {
                    $building->recordPaidLevel();
                }
            }
        }
    }

    private function add(BuildingType $type, int $level): void
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->home->addBuilding($building);
    }

    private function makeOld(): void
    {
        $this->em->flush();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('DROP TABLE research_queue');
    }

    /** @return array{int, int} gesamt und gebunden */
    private function population(): array
    {
        $this->em->clear();
        $population = $this->em->find(Planet::class, new PlanetId((string) $this->home->getId()))->getPopulation();

        return [$population->getTotal(), $population->getAssigned()];
    }
}
