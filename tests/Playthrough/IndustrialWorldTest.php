<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\CreateSingleTripCommand;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;

/**
 * T-340: Eine Kolonie wird mit Spielaktionen zur Industriewelt: Raumhafen bauen, letzte Eisenmine abreißen, Barren und
 * Silizium liefern, Industriekomplex bauen. Danach bringt eine Handelsroute Erz und Kohle hin und Barren zurück.
 */
final class IndustrialWorldTest extends IntegrationTestCase
{
    private const TICK = 900;
    private const DAY = 96;
    private const DAYS = 3;
    private const SMELTER_LEVEL = 4;

    private PlayerId $playerId;
    private PlanetId $homeId;
    private PlanetId $colonyId;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $home = $player->getPlanets()->first();
        // Eine ausgebaute Heimat, die Erz und Kohle übrig hat.
        foreach ([
            [BuildingType::WATER_RECLAIMER, 10], [BuildingType::AGRI_DOME, 10], [BuildingType::ATMOSPHERIC_PROCESSOR, 5],
            [BuildingType::COAL_MINE, 5], [BuildingType::HUB, 5],
        ] as [$type, $level]) {
            $home->addBuilding($this->building($type, $level));
        }
        $home->getPopulation()->grow(300);
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(500);
        $home->ensureResource(ResourceType::SILICON)->setAmount(200);

        $colony = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        $player->claimPlanet($colony);
        $home->getSolarSystem()->addPlanet($colony);
        BulkShares::set($colony, ['iron_ore' => 50, 'coal' => 40, 'silicon' => 10]);
        foreach ([
            [BuildingType::HUB, 2], [BuildingType::WATER_RECLAIMER, 4], [BuildingType::AGRI_DOME, 4],
            // Auch eine erdähnliche Kolonie braucht ihn: Die Transporter tanken hier Sauerstoff für den Rückweg.
            [BuildingType::ATMOSPHERIC_PROCESSOR, 1],
            [BuildingType::IRON_MINE, 1], [BuildingType::IRON_SMELTER, self::SMELTER_LEVEL],
        ] as [$type, $level]) {
            $colony->addBuilding($this->building($type, $level));
        }
        $colony->getPopulation()->grow(200);
        foreach (['iron_ore' => 500, 'coal' => 100, 'water' => 500, 'food' => 500] as $resource => $amount) {
            $colony->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->persist($colony);
        $this->em->persist(PlayerResearch::generate($player, 'metallurgy'));
        $this->em->flush();
        [$this->playerId, $this->homeId, $this->colonyId] = [$player->getId(), $home->getId(), $colony->getId()];
    }

    public function test_an_industrial_world_supplied_by_a_route_delivers_more_bars(): void
    {
        $plain = $this->play(withComplex: false);
        $this->tearDown();
        $this->setUp();
        $industrial = $this->play(withComplex: true);

        if (getenv('PLAYTHROUGH_REPORT') !== false) {
            fwrite(STDERR, json_encode(['ohne' => $plain, 'mit' => $industrial], JSON_PRETTY_PRINT) . "\n");
        }

        // Stufe 1: ein Viertel mehr. Der Rest sind Barren, die am letzten Tag noch unterwegs oder auf der Kolonie sind.
        self::assertGreaterThan(0, $plain['delivered']);
        self::assertEqualsWithDelta(1.25, $industrial['made'] / $plain['made'], 0.02);
        self::assertGreaterThan($plain['delivered'], $industrial['delivered']);
        self::assertSame(0, $industrial['mines']);
    }

    /** @return array{delivered: int, made: int, mines: int, trips: int, people: int} */
    private function play(bool $withComplex): array
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $bus->dispatch(new BuildBuildingCommand($this->colonyId, BuildingType::SPACEPORT));
        $this->advance(3);
        foreach ($this->planet($this->colonyId)->getBuildings()->toArray() as $building) {
            if ($building->getType()->isMine()) {
                $bus->dispatch(new DemolishBuildingCommand($this->colonyId, $building->getId()));
            }
        }
        foreach ([[ResourceType::IRON_BAR, 500], [ResourceType::SILICON, 200]] as [$resource, $amount]) {
            $bus->dispatch(new CreateSingleTripCommand($this->playerId, $this->ship(), $this->homeId, $this->colonyId, $resource, $amount));
        }
        $this->advance(self::DAY);
        if ($withComplex) {
            $bus->dispatch(new BuildBuildingCommand($this->colonyId, BuildingType::INDUSTRIAL_COMPLEX));
        } else {
            // Gleicher Start: ohne Komplex lägen sonst 500 Barren mehr im Lager.
            $this->planet($this->colonyId)->getResource(ResourceType::IRON_BAR)->setAmount(
                $this->planet($this->colonyId)->getResourceAmount(ResourceType::IRON_BAR) - 500,
            );
            $this->em->flush();
        }
        $this->advance(1);

        $home = $this->bars($this->homeId);
        $colony = $this->bars($this->colonyId);
        $route = $bus->dispatch(new CreateFixedRouteCommand(
            $this->playerId, $this->ship(), $this->homeId, $this->colonyId,
            [new RouteGood(ResourceType::IRON_ORE, 1000, 0), new RouteGood(ResourceType::COAL, 500, 0)],
            [new RouteGood(ResourceType::IRON_BAR, 1300, 0)],
        ));
        $delivered = 0;
        for ($quarter = 0; $quarter < 4 * self::DAYS; ++$quarter) {
            $this->advance(intdiv(self::DAY, 4));
            // Die Heimat verbraucht die Barren alle 6 Stunden, sonst wäre ihr Lager bald voll.
            $delivered += $this->bars($this->homeId) - $home;
            $this->planet($this->homeId)->getResource(ResourceType::IRON_BAR)->setAmount($home);
            $this->em->flush();
        }

        $route = self::getContainer()->get(TradeRouteRepository::class)->find($route->getId());
        self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus());
        $planet = $this->planet($this->colonyId);
        $aboard = $route->getBoundShip()->getCargo()->getResource(ResourceType::IRON_BAR);

        return [
            'delivered' => $delivered,
            'made' => $delivered + $aboard + $this->bars($this->colonyId) - $colony,
            'mines' => count(array_filter($planet->getBuildings()->toArray(), static fn (Building $b): bool => $b->getType()->isMine())),
            'trips' => $route->getTripCounter(),
            'people' => $planet->getPopulation()->getTotal(),
        ];
    }

    private function building(BuildingType $type, int $level): Building
    {
        $building = Building::createNewBuilding($type);
        $building->setLevel($level);

        return $building;
    }

    private function ship(): ShipId
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        $ship->setPlanet($this->planet($this->homeId));
        $this->em->persist($ship);
        $this->em->flush();

        return $ship->getId();
    }

    private function bars(PlanetId $id): int
    {
        return $this->planet($id)->getResourceAmount(ResourceType::IRON_BAR);
    }

    private function planet(PlanetId $id): Planet
    {
        return $this->em->find(Planet::class, $id);
    }

    private function advance(int $ticks): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $ticks * self::TICK);
    }
}
