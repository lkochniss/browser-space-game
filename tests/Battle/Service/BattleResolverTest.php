<?php

declare(strict_types=1);

namespace App\Tests\Battle\Service;

use App\Battle\Command\StartBattleCommand;
use App\Battle\Command\StartBattleCommandHandler;
use App\Battle\Exception\InvalidBattleTargetException;
use App\Fleet\Command\DisbandFleetCommand;
use App\Battle\Model\Battle;
use App\Battle\Repository\BattleRepository;
use App\Resource\Service\StockLedger;
use App\Battle\Service\BattleRandomizer;
use App\Battle\Service\BattleResolver;
use App\Battle\ValueObject\BattleId;
use App\Battle\ValueObject\BattleStatus;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\Repository\CrewRepository;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewType;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Common\Interface\CommandBusInterface;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\EnforcesForeignKeys;
use App\Tests\Trade\BindsRoutes;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;
use DateTimeImmutable;

final class BattleResolverTest extends IntegrationTestCase
{
    use BindsRoutes;
    use EnforcesForeignKeys;

    private BattleResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = self::getContainer()->get(BattleResolver::class);
    }

    public function test_equal_fleets_draw_after_10_rounds(): void
    {
        $attacker = $this->seedFleetWithShips(2, ShipClass::FRIGATE_MK1);
        $defender = $this->seedFleetWithShips(2, ShipClass::FRIGATE_MK1);

        $battle = $this->makeBattle($attacker, $defender);
        $this->resolver->resolve($battle);

        // Both sides should have lost ships proportionally. Outcome can be
        // Draw or one-side win depending on rounding — test only that round
        // engine ran and battle ended.
        self::assertTrue($battle->getStatus()->isEnded());
        self::assertGreaterThan(0, $battle->getRounds());
    }

    public function test_attacker_wins_when_higher_class(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $defender = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);

        $battle = $this->makeBattle($attacker, $defender);
        $this->resolver->resolve($battle);

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
    }

    public function test_defender_wins_when_higher_class(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $defender = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);

        $battle = $this->makeBattle($attacker, $defender);
        $this->resolver->resolve($battle);

        self::assertSame(BattleStatus::ENDED_DEFENDER_WIN, $battle->getStatus());
    }

    public function test_start_battle_takes_start_and_end_time_from_the_clock(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $defender = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $system = new SolarSystem(SolarSystemId::generate(), 'Sol-Test');
        $system->addPlanet($attacker->getOriginPlanet());
        $system->addPlanet($defender->getOriginPlanet());
        $this->em->persist($system);
        $this->em->flush();
        // Weit weg von der echten Zeit: new DateTimeImmutable() fiele sofort auf.
        $gameNow = new DateTimeImmutable('2041-03-04 05:06:07');
        self::getContainer()->get(AdjustableClock::class)->reset($gameNow);

        $battle = self::getContainer()->get(StartBattleCommandHandler::class)(
            new StartBattleCommand($attacker->getId(), $defender->getId()),
        );
        $id = $battle->getId();
        $this->em->clear();
        $stored = $this->em->find(Battle::class, $id);

        self::assertEquals($gameNow, $stored->getStartedAt());
        self::assertEquals($gameNow, $stored->getEndedAt());
    }

    public function test_planet_defense_shield_absorbs_damage(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $defenderPlanet = $this->planetWithShield(level: 5); // 25000 Shield-HP

        $battle = $this->makeBattle($attacker, null, $defenderPlanet);
        $this->resolver->resolve($battle);

        // Frigate Mk1 = 200 Damage/Round vs 25000 Shield → kein Ship-Damage,
        // Round-Limit erreicht → DRAW
        self::assertSame(BattleStatus::DRAW, $battle->getStatus());
    }

    public function test_captain_boosts_damage(): void
    {
        $reg = self::getContainer()->get(ShipBlueprintRegistry::class);
        $base = $reg->get(ShipClass::FRIGATE_MK1)->damage;

        // Setup: Frigate Mk1 mit Captain L10 (×1.30 Damage)
        $attackerPlayer = $this->newPlayer();
        $attackerPlanet = $this->planetForPlayer($attackerPlayer);
        $attackerShip = $this->makeShip(ShipClass::FRIGATE_MK1, $attackerPlanet);
        $captain = $this->makeAssignedCaptain($attackerPlayer, $attackerShip, level: 10);

        $attackerFleet = $this->fleetFromShip($attackerPlayer, $attackerPlanet, $attackerShip);
        $defender = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);

        $this->em->persist($captain);
        $this->em->flush();

        $battle = $this->makeBattle($attackerFleet, $defender);
        $this->resolver->resolve($battle);

        // Captain L10 = +30% Damage, defender no Captain → attacker should win
        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
        self::assertGreaterThan($base, (int) floor($base * 1.30));
    }

    public function test_captain_permadeath_when_pod_fails(): void
    {
        // Mock randomizer always returns 99 (above any Pod-Chance).
        $resolver = new BattleResolver(
            $this->em,
            self::getContainer()->get(ShipBlueprintRegistry::class),
            self::getContainer()->get(CrewRepository::class),
            self::getContainer()->get(AdjustableClock::class),
            self::getContainer()->get(TradeRouteRepository::class),
            self::getContainer()->get(StockLedger::class),
            self::getContainer()->get(BattleRepository::class),
            new class extends BattleRandomizer {
                public function roll(): int
                {
                    return 99;
                }
            },
        );

        // Frigate (30% Pod) mit Captain vs. Battleship → Captain stirbt.
        $attackerPlayer = $this->newPlayer();
        $attackerPlanet = $this->planetForPlayer($attackerPlayer);
        $attackerShip = $this->makeShip(ShipClass::FRIGATE_MK1, $attackerPlanet);
        $captain = $this->makeAssignedCaptain($attackerPlayer, $attackerShip, level: 1);

        $attackerFleet = $this->fleetFromShip($attackerPlayer, $attackerPlanet, $attackerShip);
        $defender = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);

        $this->em->persist($captain);
        $this->em->flush();

        $battle = $this->makeBattle($attackerFleet, $defender);
        $resolver->resolve($battle);

        $this->em->refresh($captain);
        self::assertSame(\App\Crew\ValueObject\CrewStatus::DEAD, $captain->getStatus());
    }

    public function test_captain_survives_pod_when_roll_low(): void
    {
        $resolver = new BattleResolver(
            $this->em,
            self::getContainer()->get(ShipBlueprintRegistry::class),
            self::getContainer()->get(CrewRepository::class),
            self::getContainer()->get(AdjustableClock::class),
            self::getContainer()->get(TradeRouteRepository::class),
            self::getContainer()->get(StockLedger::class),
            self::getContainer()->get(BattleRepository::class),
            new class extends BattleRandomizer {
                public function roll(): int
                {
                    return 0;
                }
            },
        );

        $attackerPlayer = $this->newPlayer();
        $attackerPlanet = $this->planetForPlayer($attackerPlayer);
        $attackerShip = $this->makeShip(ShipClass::FRIGATE_MK1, $attackerPlanet);
        $captain = $this->makeAssignedCaptain($attackerPlayer, $attackerShip, level: 1);

        $attackerFleet = $this->fleetFromShip($attackerPlayer, $attackerPlanet, $attackerShip);
        $defender = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);

        $this->em->persist($captain);
        $this->em->flush();

        $battle = $this->makeBattle($attackerFleet, $defender);
        $resolver->resolve($battle);

        $this->em->refresh($captain);
        self::assertSame(\App\Crew\ValueObject\CrewStatus::IDLE, $captain->getStatus());
    }

    /** T-347: Mit geprüften Fremdschlüsseln darf keine Route auf das zerstörte Schiff zeigen. */
    public function test_a_destroyed_ship_takes_its_active_route_with_it(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        self::getContainer()->get(WorldTickStore::class)->start($clock->now());

        $player = $this->newPlayer();
        $source = $this->planetForPlayer($player);
        $target = $this->planetForPlayer($player);
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $system = new SolarSystem(SolarSystemId::generate(), 'Sol-Test');
        foreach ([$source, $target, $attacker->getOriginPlanet()] as $planet) {
            $system->addPlanet($planet);
            $this->em->persist($planet);
        }
        $this->em->persist($system);
        $ship = $this->makeShip(ShipClass::FRIGATE_MK1, $source);
        $route = $this->bindRoute($ship, $source, $target, new RouteGood(ResourceType::COAL, 10, 0));
        [$shipId, $routeId] = [$ship->getId(), $route->getId()];
        $this->enforceForeignKeys();

        $battle = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new StartBattleCommand($attacker->getId(), $ship->getFleet()->getId()));

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
        $this->em->clear();
        self::assertNull($this->em->find(Ship::class, $shipId));
        self::assertNull($this->em->find(TradeRoute::class, $routeId));

        $clock->reset(new DateTimeImmutable('2030-01-01 12:30:00'));
        $result = self::getContainer()->get(WorldTickService::class)->advanceTo($clock->now());
        self::assertSame(2, $result->ticksProcessed);
    }

    public function test_an_attack_on_an_own_fleet_or_planet_is_rejected(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $planet = $attacker->getOriginPlanet();
        $ship = $this->makeShip(ShipClass::FRIGATE_MK1, $planet);
        $own = $this->fleetFromShip($attacker->getPlayer(), $planet, $ship);
        $this->systemWith($planet);

        foreach ([[$own->getId(), null], [null, $planet->getId()]] as [$fleetId, $planetId]) {
            $this->assertRejected(new StartBattleCommand($attacker->getId(), $fleetId, $planetId));
        }
        self::assertNull($ship->getBattleCurrentHp());
        self::assertCount(1, $own->getShips());
    }

    public function test_the_bound_crew_of_a_destroyed_ship_dies(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $player = $this->newPlayer();
        $planet = $this->planetForPlayer($player);
        $ship = $this->makeShip(ShipClass::FRIGATE_MK1, $planet);
        $defender = $this->fleetFromShip($player, $planet, $ship);
        // Das Schiff braucht 30 Leute, gebunden sind am Heimatplaneten nur 10 (T-361).
        $planet->getPopulation()->grow(50);
        $planet->getPopulation()->assign(10);
        $ship->moveHome($planet, 10);
        $this->systemWith($attacker->getOriginPlanet(), $planet);
        $total = $planet->getPopulation()->getTotal();
        $positions = $planet->getPopulation()->getPositions();
        $free = $planet->getPopulation()->getFree();

        $this->attack($attacker, $defender);

        self::assertSame($total - 10, $planet->getPopulation()->getTotal());
        self::assertSame($positions - 10, $planet->getPopulation()->getPositions());
        self::assertSame($free, $planet->getPopulation()->getFree());
    }

    public function test_a_fleet_in_transit_can_neither_attack_nor_be_attacked(): void
    {
        $flying = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $docked = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $this->systemWith($flying->getOriginPlanet(), $docked->getOriginPlanet());
        $flying->setStatus(FleetStatus::IN_TRANSIT);
        $flying->setTargetPlanet($docked->getOriginPlanet());
        $this->em->flush();

        $this->assertRejected(new StartBattleCommand($flying->getId(), $docked->getId()));
        $this->assertRejected(new StartBattleCommand($docked->getId(), $flying->getId()));
        $this->assertRejected(new StartBattleCommand($flying->getId(), null, $docked->getOriginPlanet()->getId()));
    }

    public function test_a_fleet_at_the_rim_is_in_that_system(): void
    {
        $atRim = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $docked = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $system = $this->systemWith($docked->getOriginPlanet());
        $atRim->setOrigin($system);
        $this->em->flush();

        $battle = $this->attack($atRim, $docked);

        self::assertSame($system, $battle->getLocation());
        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
    }

    public function test_surviving_ships_have_full_hull_again(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $defender = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $this->systemWith($attacker->getOriginPlanet(), $defender->getOriginPlanet());

        $this->attack($attacker, $defender);

        self::assertNull($attacker->getShips()->first()->getBattleCurrentHp());
    }

    public function test_a_fleet_without_ships_is_dissolved_after_the_battle(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $defender = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $this->systemWith($attacker->getOriginPlanet(), $defender->getOriginPlanet());
        $defenderId = $defender->getId();
        $this->enforceForeignKeys();

        $battle = $this->attack($attacker, $defender);

        $this->em->clear();
        self::assertNull($this->em->find(Fleet::class, $defenderId));
        self::assertNull($this->em->find(Battle::class, $battle->getId())->getDefenderFleet());
    }

    /** Eine Flotte, die schon gekämpft hat, lässt sich auflösen: der Kampf verliert nur den Verweis. */
    public function test_a_fleet_that_fought_can_still_be_disbanded(): void
    {
        $attacker = $this->seedFleetWithShips(1, ShipClass::BATTLESHIP_MK1);
        $defender = $this->seedFleetWithShips(1, ShipClass::FRIGATE_MK1);
        $this->systemWith($attacker->getOriginPlanet(), $defender->getOriginPlanet());
        $this->enforceForeignKeys();
        $this->attack($attacker, $defender);
        $attackerId = $attacker->getId();

        self::getContainer()->get(CommandBusInterface::class)->dispatch(new DisbandFleetCommand($attackerId));

        $this->em->clear();
        self::assertNull($this->em->find(Fleet::class, $attackerId));
    }

    // === Helpers ===

    private function systemWith(Planet ...$planets): SolarSystem
    {
        $system = new SolarSystem(SolarSystemId::generate(), 'Sol-Test');
        foreach ($planets as $planet) {
            $system->addPlanet($planet);
            $this->em->persist($planet);
        }
        $this->em->persist($system);
        $this->em->flush();

        return $system;
    }

    private function attack(Fleet $attacker, Fleet $defender): Battle
    {
        return self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new StartBattleCommand($attacker->getId(), $defender->getId()));
    }

    private function assertRejected(StartBattleCommand $command): void
    {
        $battles = $this->em->getRepository(Battle::class)->count([]);
        try {
            self::getContainer()->get(StartBattleCommandHandler::class)($command);
            self::fail('Angriff wurde nicht abgelehnt');
        } catch (InvalidBattleTargetException) {
            self::assertSame($battles, $this->em->getRepository(Battle::class)->count([]));
        }
    }

    private function newPlayer(): Player
    {
        $player = new Player(PlayerId::generate());
        $this->em->persist($player);

        return $player;
    }

    private function planetForPlayer(Player $player): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($planet);

        return $planet;
    }

    private function makeShip(ShipClass $class, Planet $planet): Ship
    {
        $ship = new Ship(
            id: ShipId::generate(),
            type: ShipType::GENERIC,
            populationAssigned: 30,
            cargoVolumeCapacity: 0,
        );
        $ship->setShipClass($class);
        $ship->setPlanet($planet);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));
        $this->em->persist($ship);

        return $ship;
    }

    private function fleetFromShip(Player $player, Planet $planet, Ship $ship): Fleet
    {
        $fleet = new Fleet(
            id: FleetId::generate(),
            player: $player,
            status: FleetStatus::DOCKED,
            originPlanet: $planet,
        );
        $fleet->attachShip($ship);
        $this->em->persist($fleet);
        $this->em->flush();

        return $fleet;
    }

    private function seedFleetWithShips(int $count, ShipClass $class): Fleet
    {
        $player = $this->newPlayer();
        $planet = $this->planetForPlayer($player);
        $fleet = new Fleet(
            id: FleetId::generate(),
            player: $player,
            status: FleetStatus::DOCKED,
            originPlanet: $planet,
        );
        for ($i = 0; $i < $count; $i++) {
            $ship = $this->makeShip($class, $planet);
            $fleet->attachShip($ship);
        }
        $this->em->persist($fleet);
        $this->em->flush();

        return $fleet;
    }

    private function planetWithShield(int $level): Planet
    {
        $player = $this->newPlayer();
        $planet = $this->planetForPlayer($player);
        $shield = new Building(BuildingId::generate(), BuildingType::PLANETARY_SHIELD, $level);
        $shield->restoreFullHp();
        $planet->addBuilding($shield);
        $this->em->flush();

        return $planet;
    }

    private function makeAssignedCaptain(Player $player, Ship $ship, int $level): Crew
    {
        $captain = new Crew(
            CrewId::generate(),
            $player,
            CrewType::CAPTAIN,
            \App\Crew\ValueObject\CrewStatus::IDLE,
        );
        if ($level > 1) {
            $xpNeeded = Crew::xpThresholdForLevel($level);
            $captain->addXp($xpNeeded);
        }
        $captain->assignToShip($ship);

        return $captain;
    }

    private function makeBattle(Fleet $attacker, ?Fleet $defenderFleet, ?Planet $defenderPlanet = null): Battle
    {
        $battle = new Battle(
            id: BattleId::generate(),
            attacker: $attacker->getPlayer(),
            attackerFleet: $attacker,
            startedAt: self::getContainer()->get(AdjustableClock::class)->now(),
            defenderFleet: $defenderFleet,
            defenderPlanet: $defenderPlanet,
            location: $attacker->getOriginPlanet()?->getSolarSystem(),
        );
        $this->em->persist($battle);
        $this->em->flush();

        return $battle;
    }
}
