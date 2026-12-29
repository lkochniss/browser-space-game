<?php

declare(strict_types=1);

namespace App\Tests\Trade;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-358: Systeme in einer Reihe (x = 10 die Heimat, dahinter je ein Schritt), Planeten ohne Einwohner: nichts verbraucht Vorrat außer
 * den Schiffen.
 *
 * @property EntityManagerInterface $em
 */
trait RoundTripWorld
{
    private const TICK = 900;
    private const DAY = 96;

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private PlayerId $playerId;
    /** @var array<int, SolarSystem> Schritte ab der Heimat => System */
    private array $systems = [];
    private Planet $home;

    private function buildWorld(): void
    {
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $player = new Player(PlayerId::generate());
        $this->playerId = $player->getId();
        $this->em->persist($player);
        $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        for ($steps = 0; $steps <= 4; ++$steps) {
            $system = new SolarSystem(SolarSystemId::generate(), 'System ' . $steps);
            $system->placeAt(10 + $steps, 10);
            $this->em->persist($system);
            $this->systems[$steps] = $system;
        }
        $this->em->flush();
        $this->home = $this->planet(0);
        $this->stockUp($this->home, 5000);
    }

    private function planet(int $steps, ?Player $owner = null, PlanetType $type = PlanetType::TERRAN): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        ($owner ?? $this->player())->claimPlanet($planet);
        $this->em->find(SolarSystem::class, $this->systems[$steps]->getId())->addPlanet($planet);
        $planet->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    private function set(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->fresh($planet)->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function stockUp(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->set($planet, $type, $amount);
        }
    }

    private function amount(Planet $planet, ResourceType $type = ResourceType::WATER): int
    {
        return $this->fresh($planet)->getResourceAmount($type);
    }

    private function ship(Planet $planet, ShipType $type = ShipType::TRANSPORT_MEDIUM, int $capacity = 500): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $capacity);
        $ship->setPlanet($this->fresh($planet));
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function route(Planet $source, Planet $target, ?Ship $ship = null, ResourceType $good = ResourceType::IRON_BAR): TradeRoute
    {
        $ship ??= $this->ship($source);

        return $this->bus->dispatch(new CreateFixedRouteCommand($this->playerId, $ship->getId(), $source->getId(), $target->getId(), [new RouteGood($good, 100_000, 0)], []));
    }

    private function fly(Ship $ship, Planet|SolarSystem $target): Fleet
    {
        $fleet = $this->fresh($ship)->getFleet() ?? $this->bus->dispatch(new CreateFleetCommand($this->playerId, [$ship->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        $this->advanceUntilDocked($ship);

        return $this->fleetOf($ship);
    }

    private function advanceUntilDocked(Ship $ship): void
    {
        for ($tick = 0; $tick < 3 * self::DAY; ++$tick) {
            $this->advance();
            $fleet = $this->fleetOf($ship);
            if ($fleet->isDocked() && $fleet->getRouteDestination() === null) {
                return;
            }
        }
        self::fail('Die Flotte kommt nicht an');
    }

    private function fleetOf(Ship $ship): Fleet
    {
        return $this->fresh($ship)->getFleet() ?? self::fail('Schiff ohne Flotte');
    }

    private function emptyTank(Ship $ship): void
    {
        $this->fresh($ship)->setSupplies(0, 0, 0);
        $this->em->flush();
    }

    private function advance(int $ticks = 1): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $ticks * self::TICK);
    }
}
