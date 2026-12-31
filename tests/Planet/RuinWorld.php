<?php

declare(strict_types=1);

namespace App\Tests\Planet;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use DateTimeImmutable;

/**
 * T-361: Spieler mit Heimat in System 0, weitere Planeten nach Wahl, Zeit über den echten Welt-Lauf. Das Aussterben läuft echt.
 */
trait RuinWorld
{
    private const DAY_SECONDS = 86_400;

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    /** @var array<int, SolarSystem> */
    private array $systems = [];

    private function startWorld(): void
    {
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        self::getContainer()->get(WorldTickStore::class)->start($this->clock->now());
    }

    /** Spieler mit versorgter Heimat (100 Einwohner) und Hyperantrieb. */
    private function playerWithHome(int $system = 0): Player
    {
        $player = new Player(PlayerId::generate());
        $this->em->persist($player);
        $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        $home = $this->world($system, $player);
        $home->markAsHome();
        (new StockLedger())->growPopulation($home, 100);
        $this->supply($home);

        return $player;
    }

    private function supply(Planet $planet): void
    {
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        foreach (['water' => 2100, 'food' => 2100, 'oxygen' => 500, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
    }

    private function world(int $system, ?Player $owner = null): Planet
    {
        if (!isset($this->systems[$system])) {
            $new = new SolarSystem(SolarSystemId::generate(), 'System ' . $system);
            $new->placeAt(10 + $system, 10);
            $this->em->persist($new);
            $this->systems[$system] = $new;
        }
        $planet = Planet::generatePlanet(PlanetId::generate());
        $this->em->find(SolarSystem::class, $this->systems[$system]->getId())->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    /** Fertiges, bezahltes Gebäude, dessen Arbeiter gebunden sind, soweit die Kolonie welche hat. */
    private function building(Planet $planet, BuildingType $type, int $level = 1): Building
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->recordPaidLevel();
        $building->restoreFullHp();
        $planet->addBuilding($building);
        $this->em->flush();

        return $building;
    }

    private function colonyShip(Planet $at): Ship
    {
        $at->getPopulation()->assign(50);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 50, cargoVolumeCapacity: 300);
        $ship->setPlanet($at);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function transporter(Planet $at): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_MEDIUM, 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($at);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /** Alle Einwohner weg und ein Tick: jetzt ist die Kolonie eine Ruine. */
    private function dieOut(Planet $colony): Planet
    {
        $colony = $this->fresh($colony);
        (new StockLedger())->killPopulation($colony, $colony->getPopulation()->getTotal());
        $this->em->flush();
        $this->pass(900);

        return $this->fresh($colony);
    }

    /** Zeit vergeht, der Welt-Lauf bucht alle Ticks, ohne Spieleraktion. */
    private function pass(int $seconds): void
    {
        $this->clock->reset($this->clock->now()->modify(sprintf('+%d seconds', $seconds)));
        $ticks = self::getContainer()->get(WorldTickService::class);
        do {
            $result = $ticks->advanceTo($this->clock->now());
        } while ($result->ticksPending > 0);
    }

    /** Bis genau so viele volle Tage seit dem Aussterben vergangen sind. */
    private function passToRuinDay(Planet $ruin, int $day): Planet
    {
        $ruin = $this->fresh($ruin);
        $since = $this->clock->now()->getTimestamp() - $this->clock->now()->getTimestamp() % 900;
        $this->pass($day * self::DAY_SECONDS - $ruin->getRuinAge(new DateTimeImmutable('@' . $since)) * self::DAY_SECONDS);

        return $this->fresh($ruin);
    }

    private function setStock(Planet $planet, ResourceType $type, int $amount): void
    {
        $this->fresh($planet)->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function amount(Planet $planet, ResourceType $type): int
    {
        return $this->fresh($planet)->getResourceAmount($type);
    }

    /** @return array<string, list<array{int, int}>> Gebäudetyp => Stufe und Zustand */
    private function buildingsOf(Planet $planet): array
    {
        $result = [];
        foreach ($this->fresh($planet)->getBuildings() as $building) {
            $result[$building->getType()->value][] = [$building->getLevel(), $building->getCondition()];
        }
        ksort($result);
        foreach ($result as &$levels) {
            sort($levels);
        }

        return $result;
    }
}
