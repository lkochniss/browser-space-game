<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;

/**
 * T-341: Eine Kolonie ohne eigene Erzeugung und ohne Raumhafen lebt sieben Tage allein von einer Handelsroute der Heimat.
 */
final class ColonySupplyRouteTest extends IntegrationTestCase
{
    private const TICK = 900;
    private const DAYS = 7;
    private const SETTLERS = 20;

    private PlayerId $playerId;
    private PlanetId $homeId;
    private PlanetId $colonyId;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $home = $player->getPlanets()->first();
        // Eine versorgte Heimat: am Start der Demo erzeugt sie weder Wasser noch Nahrung.
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $building = Building::createNewBuilding($type);
            $building->setLevel(5);
            $home->addBuilding($building);
        }
        $colony = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($colony);
        $home->getSolarSystem()->addPlanet($colony);
        $colony->getPopulation()->grow(self::SETTLERS);
        $this->em->persist($colony);
        $this->em->flush();
        [$this->playerId, $this->homeId, $this->colonyId] = [$player->getId(), $home->getId(), $colony->getId()];
    }

    public function test_a_route_alone_keeps_a_colony_alive(): void
    {
        $home = $this->planet($this->homeId);
        $homePeople = $home->getPopulation()->getTotal();
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($home);
        $this->em->persist($ship);
        $this->em->flush();
        $route = self::getContainer()->get(CommandBusInterface::class)->dispatch(new CreateFixedRouteCommand(
            $this->playerId, $ship->getId(), $this->homeId, $this->colonyId,
            [new RouteGood(ResourceType::WATER, 400), new RouteGood(ResourceType::FOOD, 400)],
        ));

        for ($day = 1; $day <= self::DAYS; ++$day) {
            $this->day();
            $colony = $this->planet($this->colonyId);
            self::assertGreaterThanOrEqual(self::SETTLERS, $colony->getPopulation()->getTotal(), "Tag $day");
            self::assertGreaterThan(0, $colony->getResourceAmount(ResourceType::WATER), "Tag $day");
            self::assertGreaterThan(0, $colony->getResourceAmount(ResourceType::FOOD), "Tag $day");
        }

        $route = self::getContainer()->get(TradeRouteRepository::class)->find($route->getId());
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
        self::assertGreaterThan(4, $route->getTripCounter());
        self::assertGreaterThanOrEqual($homePeople, $this->planet($this->homeId)->getPopulation()->getTotal(), 'die Heimat hungert nicht dafür');
    }

    /** Gegenprobe: ohne Route bleibt niemand übrig, die Versorgung kommt also nicht von woanders. */
    public function test_without_the_route_the_colony_starves(): void
    {
        for ($day = 1; $day <= self::DAYS; ++$day) {
            $this->day();
        }

        self::assertLessThan(self::SETTLERS, $this->planet($this->colonyId)->getPopulation()->getTotal());
    }

    private function planet(PlanetId $id): Planet
    {
        return $this->em->find(Planet::class, $id);
    }

    private function day(): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, 96 * self::TICK);
    }
}
