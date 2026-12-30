<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Crew\Command\AssignCrewCommand;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\ColonyFlightAlreadyUnderwayException;
use App\Planet\Exception\ColonyShipNotDockedException;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Exception\NoColonyFlightException;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Trade\BindsRoutes;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\ValueObject\RouteGood;
use App\Tests\Integration\EnforcesForeignKeys;
use App\Tests\Planet\BulkShares;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Model\TradeRoute;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-294: Das Kolonieschiff fliegt. Alle Ziele sind erdähnlich: 1920 Wasser, 1920 Nahrung, 300 Eisen, 25 Kohle.
 */
final class ColonyFlightTest extends IntegrationTestCase
{
    use BindsRoutes;
    use EnforcesForeignKeys;

    private const LOAD = ['water' => 1920, 'food' => 1920, 'iron_ore' => 300, 'coal' => 25];

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    /** @var array<int, SolarSystem> */
    private array $systems = [];
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, $this->player);
        $this->supply($this->home);
        (new StockLedger())->growPopulation($this->home, 100);
        $this->em->flush();
    }

    public function test_the_colony_is_founded_on_arrival_and_everything_leaves_at_departure(): void
    {
        $target = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        $before = $this->stock($this->home);

        $fleet = $this->colonize($ship, $target);

        // 4 min / 0,7 = 5 min 43 s, 2 / 0,7 sind aufgerundet 3 Vorrat. Der Tank bekommt nur den Hinweg.
        self::assertSame(343, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        self::assertSame(3, $ship->getTankTicks());
        self::assertSame(self::LOAD, $ship->getColonySupplies());
        self::assertSame(
            ['water' => $before['water'] - 1923, 'food' => $before['food'] - 1923, 'oxygen' => $before['oxygen'] - 3,
                'iron_ore' => $before['iron_ore'] - 300, 'coal' => $before['coal'] - 25],
            $this->stock($this->home),
        );
        self::assertNull($ship->getPlanet());
        self::assertNull($target->getPlayer());
        self::assertSame([], array_filter($this->stock($target)));

        // Eine Sekunde vorher ist noch nichts passiert.
        $arrivals = self::getContainer()->get(FleetArrivalService::class);
        self::assertSame(0, $arrivals->resolveArrivedFleets($fleet->getArrivedAt()->modify('-1 second')));
        self::assertNull($target->getPlayer());

        [$shipId, $fleetId] = [$ship->getId(), $fleet->getId()];
        $this->arrive($fleet);
        $this->em->clear();
        $target = $this->em->find(Planet::class, $target->getId());
        self::assertEquals($this->player->getId(), $target->getPlayer()?->getId());
        self::assertSame(self::LOAD, array_filter($this->stock($target)));
        self::assertSame(50, $target->getPopulation()->getTotal());
        self::assertSame(50, $this->em->find(Planet::class, $this->home->getId())->getPopulation()->getTotal());
        self::assertNull($this->em->find(Ship::class, $shipId));
        self::assertNull($this->em->find(Fleet::class, $fleetId));
        self::assertSame(0, $arrivals->resolveArrivedFleets($this->clock->now()->modify('+1 day')), 'nur einmal');
    }

    /** T-355 */
    public function test_a_captain_on_the_colony_ship_is_free_again_after_founding(): void
    {
        $this->enforceForeignKeys();
        $target = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        $captain = Crew::startTraining($this->player, CrewType::CAPTAIN, $this->clock->now());
        $captain->completeTraining();
        $this->em->persist($captain);
        $this->em->flush();
        $this->bus->dispatch(new AssignCrewCommand($captain->getId(), $ship->getId()));
        $fleet = $this->colonize($ship, $target);

        $this->arrive($fleet);

        $this->em->clear();
        $captain = $this->em->find(Crew::class, $captain->getId());
        self::assertSame(CrewStatus::IDLE, $captain->getStatus());
        self::assertNull($captain->getAssignedShip());
        self::assertEquals($this->player->getId(), $this->em->find(Planet::class, $target->getId())->getPlayer()?->getId());
    }

    /** T-296 */
    public function test_cargo_lands_in_the_colony_and_the_surplus_is_named(): void
    {
        $target = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        // Wassertank 2100, davon 1920 Vorräte: 240 sind 60 zu viel.
        $ship->getCargo()->loadResource(ResourceType::WATER, 240);
        $ship->getCargo()->loadResource(ResourceType::IRON_BAR, 40);
        $ship->getCargo()->loadResource(ResourceType::IRON_ORE, 7);
        $this->em->flush();
        $fleet = $this->colonize($ship, $target);
        $stock = self::getContainer()->get(StockLedger::class);
        $stock->pullOverflow();

        $this->arrive($fleet);

        $this->em->clear();
        $colony = $this->em->find(Planet::class, $target->getId());
        self::assertSame([...self::LOAD, 'water' => 2100, 'iron_ore' => 307], array_filter($this->stock($colony)));
        self::assertSame(40, $colony->getResourceAmount(ResourceType::IRON_BAR));
        $lost = $stock->pullOverflow();
        self::assertCount(1, $lost);
        self::assertEquals([$target->getId(), ResourceType::WATER, 60], [$lost[0]->planetId, $lost[0]->resource, $lost[0]->amount]);
    }

    public function test_cargo_stays_aboard_when_the_flight_is_aborted(): void
    {
        $ship = $this->colonyShip($this->home);
        $ship->getCargo()->loadResource(ResourceType::IRON_BAR, 40);
        $fleet = $this->colonize($ship, $this->planet(0));
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));

        $this->arrive($fleet);

        self::assertSame(40, $ship->getCargo()->getResource(ResourceType::IRON_BAR));
        self::assertSame(0, $this->home->getResourceAmount(ResourceType::IRON_BAR));
    }

    public function test_world_ticks_bring_the_ship_to_its_target(): void
    {
        $target = $this->planet(0);
        $this->colonize($this->colonyShip($this->home), $target);
        $time = self::getContainer()->get(TimeAdvanceService::class);

        $time->advance($this->player->getId(), 300);
        self::assertNull($this->em->find(Planet::class, $target->getId())->getPlayer());
        self::assertSame(1, $time->advance($this->player->getId(), 600)->fleetsArrived);

        $this->em->clear();
        self::assertNotNull($this->em->find(Planet::class, $target->getId())->getPlayer());
    }

    public function test_another_system_needs_the_hyperdrive_and_only_the_way_there(): void
    {
        $target = $this->planet(2);
        $this->supplyForTwoSteps($this->home);
        $ship = $this->colonyShip($this->home);
        $this->assertRejected(InterSystemTravelLockedException::class, $ship, $target);

        $this->researchHyperdrive();
        $fleet = $this->colonize($ship, $target);

        // 2 Schritte zu 24 bei Tempo 0,7 sind 69, die Wege zu und von den Rändern je 15. Hin und zurück (198) wäre außer Reichweite.
        self::assertSame(99, $ship->getTankTicks());
        $this->arrive($fleet);
        self::assertSame($this->player, $target->getPlayer());
    }

    /** T-333: Die gewünschte Dauer, gemessen an der echten Heimatbahn. Alle anderen Flüge folgen aus derselben Konstante. */
    public function test_the_neighbour_system_is_two_hours_away(): void
    {
        $this->researchHyperdrive();
        $target = $this->planet(1);
        $target->setOrbit(4);
        $this->home->setOrbit(5);
        $ship = $this->colonyShip($this->home);

        $fleet = $this->colonize($ship, $target);

        self::assertSame(7200, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        self::assertSame(62, $ship->getTankTicks());

        // Sofort umgekehrt kostet je Weg nur eine Einheit, keinen ganzen Tick (hier fast 8).
        $this->clock->advanceSeconds(1);
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
        $this->arrive($fleet);
        self::assertSame(60, $ship->getTankTicks());
    }

    /** T-333: 2 Schritte zwischen innersten Bahnen, der teuerste Fall: 1920 Vorräte und 115 im Tank. */
    public function test_two_steps_to_a_terran_planet_fit_into_the_basic_storage(): void
    {
        $this->researchHyperdrive();
        $target = $this->planet(2);
        $target->setOrbit(1);
        $this->home->setOrbit(1);
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $this->setStock($this->home, $type, $this->home->getStorageCapacityQuantity($type));
        }

        $ship = $this->colonyShip($this->home);
        $this->colonize($ship, $target);

        self::assertSame(115, $ship->getTankTicks());
        self::assertSame(2100 - 1920 - 115, $this->home->getResourceAmount(ResourceType::WATER));
    }

    public function test_tank_and_provisions_come_from_the_same_stock(): void
    {
        $target = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        $this->setStock($this->home, ResourceType::WATER, 1922);
        $e = $this->assertRejected(InsufficientColonyProvisionsException::class, $ship, $target);
        self::assertSame([ResourceType::WATER, 1923, 1922], [$e->resource, $e->required, $e->available]);

        $this->setStock($this->home, ResourceType::WATER, 1923);
        $this->setStock($this->home, ResourceType::OXYGEN, 2);
        $this->assertRejected(InsufficientShipSuppliesException::class, $ship, $target);

        $this->setStock($this->home, ResourceType::OXYGEN, 3);
        $this->colonize($ship, $target);
        self::assertSame([0, 0], [$this->stock($this->home)['water'], $this->stock($this->home)['oxygen']]);
    }

    /** Zwei Spieler, ein Ziel: Das zweite Schiff kehrt mit allem um, obwohl der Tank leer ist. */
    public function test_a_target_taken_in_flight_sends_ship_and_load_back(): void
    {
        $this->researchHyperdrive();
        $target = $this->planet(1);
        $ship = $this->colonyShip($this->home);
        $before = $this->stock($this->home);
        $fleet = $this->colonize($ship, $target);
        $outbound = $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp();
        $stranger = new Player(PlayerId::generate());
        $stranger->claimPlanet($target);
        $this->em->persist($stranger);

        $this->arrive($fleet);

        self::assertSame($stranger, $target->getPlayer());
        self::assertSame([], array_filter($this->stock($target)));
        self::assertSame(ColonyFlight::RETURNING, $fleet->getColonyFlight());
        self::assertSame($outbound, $fleet->getArrivedAt()->getTimestamp() - $this->clock->now()->getTimestamp());
        self::assertSame(self::LOAD, $ship->getColonySupplies());

        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());
        self::assertNull($ship->getFleet());
        self::assertSame([], $ship->getColonySupplies());
        // Verbraucht ist nur der Tank für den Hinweg: 24 / 0,7 sind 35, dazu je 15 zum und vom Rand.
        foreach ($this->stock($this->home) as $resource => $amount) {
            self::assertSame($before[$resource] - (in_array($resource, ['iron_ore', 'coal'], true) ? 0 : 65), $amount, $resource);
        }
        self::assertSame([100, 50], [$this->home->getPopulation()->getTotal(), $this->home->getPopulation()->getAssigned()]);

        // Das Schiff ist sofort wieder einsatzbereit.
        $this->colonize($ship, $this->planet(0));
    }

    public function test_reaching_the_planet_cap_in_flight_sends_the_ship_back(): void
    {
        $target = $this->planet(0);
        $fleet = $this->colonize($this->colonyShip($this->home), $target);
        for ($i = 0; $i < 4; $i++) {
            $this->planet(0, $this->player);
        }

        $this->arrive($fleet);

        self::assertNull($target->getPlayer());
        self::assertSame(ColonyFlight::RETURNING, $fleet->getColonyFlight());
    }

    public function test_aborting_returns_everything_after_the_time_already_flown(): void
    {
        $this->researchHyperdrive();
        $ship = $this->colonyShip($this->home);
        $target = $this->planet(1);
        $before = $this->stock($this->home);

        for ($round = 1; $round <= 2; $round++) {
            $fleet = $this->colonize($ship, $target);
            $this->clock->advanceSeconds(480);
            $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
            self::assertSame(480, $fleet->getArrivedAt()->getTimestamp() - $this->clock->now()->getTimestamp());
            $this->assertNoAbort($this->player, $fleet->getId());

            $this->arrive($fleet);
            self::assertSame($this->home, $ship->getPlanet());
            self::assertNull($target->getPlayer());
            // Nie ein Gewinn: Hin und zurück kosten je 5 (480 von 7543 s, je Weg aufgerundet), der Rest im Tank bleibt an Bord.
            $left = $this->stock($this->home);
            self::assertSame($before['iron_ore'], $left['iron_ore']);
            self::assertSame($before['water'], $left['water'] + $ship->getSupply(ResourceType::WATER) + 10 * $round);
        }
    }

    public function test_only_an_own_flight_under_way_can_be_aborted(): void
    {
        $fleet = $this->colonize($this->colonyShip($this->home), $this->planet(0));
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $this->em->flush();

        $this->assertNoAbort($stranger, $fleet->getId());
        $this->assertNoAbort($this->player, FleetId::generate());
        self::assertSame(ColonyFlight::OUTBOUND, $fleet->getColonyFlight());

        // Angekommen, aber noch kein Tick
        $this->clock->reset($fleet->getArrivedAt());
        $this->assertNoAbort($this->player, $fleet->getId());
    }

    public function test_load_that_no_longer_fits_stays_aboard_and_counts_for_the_next_start(): void
    {
        $ship = $this->colonyShip($this->home);
        $target = $this->planet(0);
        $fleet = $this->colonize($ship, $target);
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
        $this->setStock($this->home, ResourceType::WATER, 2000);

        $this->arrive($fleet);

        self::assertSame(2100, $this->stock($this->home)['water']);
        self::assertSame(['water' => 1820], $ship->getColonySupplies());
        self::assertSame([], self::getContainer()->get(StockLedger::class)->pullOverflow(), 'nichts verfällt');

        $this->setStock($this->home, ResourceType::WATER, 101);
        $this->colonize($ship, $target);
        self::assertSame(self::LOAD['water'], $ship->getColonySupply(ResourceType::WATER));
        self::assertSame(0, $this->stock($this->home)['water']);
    }

    /** @return iterable<string, array{int, int, int}> Bestand bei Rückkehr, Bestand danach, noch an Bord */
    public static function roomAtHome(): iterable
    {
        // Grundlager 2100, Wüstenvorrat 2880.
        yield 'room for 100' => [2000, 2100, 2780];
        yield 'already over the limit' => [2500, 2500, 2880];
    }

    /** T-320 AC3 */
    #[DataProvider('roomAtHome')]
    public function test_aborting_a_desert_flight_with_little_room_loses_nothing(int $atHome, int $after, int $aboard): void
    {
        $target = Planet::generatePlanet(PlanetId::generate(), PlanetType::DESERT);
        $this->systems[0]->addPlanet($target);
        $this->em->persist($target);
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $this->setStock($this->home, $type, 4000);
        }
        $this->setStock($this->home, ResourceType::OXYGEN, 2500);
        $this->setStock($this->home, ResourceType::IRON_ORE, 800);
        $ship = $this->colonyShip($this->home);
        $fleet = $this->colonize($ship, $target);
        $this->clock->advanceSeconds(240);
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $this->setStock($this->home, $type, $atHome);
        }
        $iron = $this->stock($this->home)['iron_ore'];

        $this->arrive($fleet);

        self::assertSame([], self::getContainer()->get(StockLedger::class)->pullOverflow());
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            self::assertSame($after, $this->home->getResourceAmount($type), $type->value);
            self::assertSame($aboard, $ship->getColonySupply($type), $type->value);
            self::assertSame($atHome + 2880, $this->home->getResourceAmount($type) + $ship->getColonySupply($type));
        }
        // Eisen hat Platz und kommt ganz zurück.
        self::assertSame($iron + 800, $this->stock($this->home)['iron_ore']);
        self::assertSame(0, $ship->getColonySupply(ResourceType::IRON_ORE));

        // Was an Bord blieb, zählt beim nächsten Start: die Kolonie bekommt den vollen Vorrat.
        $second = $this->colonize($ship, $target);
        self::assertSame(2880, $ship->getColonySupply(ResourceType::WATER));
        self::assertSame(2880, $ship->getColonySupply(ResourceType::FOOD));
        $this->arrive($second);
        self::assertSame(2880, $target->getResourceAmount(ResourceType::WATER));
        self::assertSame(2880, $target->getResourceAmount(ResourceType::FOOD));
    }

    /** Die Heimat (0) reicht bis 2, die Kolonie dort bis 4. */
    public function test_a_supplied_colony_opens_a_system_out_of_reach_from_home(): void
    {
        $this->researchHyperdrive();
        $stopover = $this->planet(2);
        $far = $this->planet(4);
        $this->supplyForTwoSteps($this->home);
        $second = $this->colonyShip($this->home);
        $this->arrive($this->colonize($this->colonyShip($this->home), $stopover));
        $this->supplyForTwoSteps($this->home);
        // T-307: Von zu Hause aus führt der Weg über die Kolonie, T-317: sobald sie das Schiff betanken kann.
        $this->supply($stopover);
        $preview = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($second->getId(), $far->getId());
        self::assertNull($preview->blocker);
        self::assertSame([$stopover], $preview->stops);

        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$second->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $stopover->getId()));
        $this->arrive($fleet);
        self::assertSame($stopover, $second->getPlanet());
        $this->supplyForTwoSteps($stopover);
        $home = $this->stock($this->home);

        $fleetId = $fleet->getId();
        $flight = $this->colonize($second, $far);
        self::assertSame($home, $this->stock($this->home), 'der Abflugplanet zahlt');
        self::assertNull($this->em->find(Fleet::class, $fleetId), 'keine leere Flotte bleibt zurück');
        $this->arrive($flight);

        self::assertSame($this->player, $far->getPlayer());
    }

    public function test_the_same_target_and_the_planet_cap_count_ships_under_way(): void
    {
        $target = $this->planet(0);
        $first = $this->colonize($this->colonyShip($this->home), $target);
        $this->supply($this->home);
        $second = $this->colonyShip($this->home);
        $this->assertRejected(ColonyFlightAlreadyUnderwayException::class, $second, $target);

        // 4 Planeten und 1 Schiff unterwegs: die 5 Plätze sind vergeben.
        for ($i = 0; $i < 3; $i++) {
            $this->planet(0, $this->player);
        }
        $other = $this->planet(0);
        $this->assertRejected(PlanetCapReachedException::class, $second, $other);

        // Ein umgekehrtes Schiff gibt seinen Platz frei.
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $first->getId()));
        $this->colonize($second, $other);
    }

    public function test_foreign_ports_and_trade_routes_are_rejected(): void
    {
        $target = $this->planet(0);
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $foreign = $this->planet(0, $stranger);
        $this->supply($foreign);
        $ship = $this->colonyShip($this->home);
        $ship->setPlanet($foreign);
        $this->assertRejected(ColonyShipNotDockedException::class, $ship, $target);

        $ship->setPlanet($this->home);
        $this->bindRoute($ship, $this->home, $this->planet(0, $this->player), new RouteGood(ResourceType::COAL, 1, 0));
        $this->assertRejected(ShipAlreadyBoundException::class, $ship, $target);
    }

    /** T-347 */
    public function test_a_ship_with_an_ended_route_can_found_a_colony(): void
    {
        $target = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        $route = $this->bindRoute($ship, $this->home, $this->planet(0, $this->player), new RouteGood(ResourceType::COAL, 1, 0));
        $this->bus->dispatch(new CancelRouteCommand($route->getId()));
        [$shipId, $routeId] = [$ship->getId(), $route->getId()];
        $this->enforceForeignKeys();

        $this->arrive($this->colonize($ship, $target));

        $this->em->clear();
        self::assertNotNull($this->em->find(Planet::class, $target->getId())->getPlayer());
        self::assertNull($this->em->find(Ship::class, $shipId));
        self::assertNull($this->em->find(TradeRoute::class, $routeId));
    }

    public function test_the_preview_names_time_and_reason_without_changing_anything(): void
    {
        $colonize = self::getContainer()->get(ColonizePlanetCommandService::class);
        $ship = $this->colonyShip($this->home);
        $before = $this->stock($this->home);

        $near = $colonize->preview($ship->getId(), $this->planet(0)->getId());
        self::assertSame([343, 1, null], [$near->durationSeconds, $near->ticks, $near->blocker]);

        $locked = $colonize->preview($ship->getId(), $this->planet(3)->getId());
        self::assertNull($locked->durationSeconds);
        self::assertStringContainsString('ftl_hyperdrive', $locked->blocker);

        $this->researchHyperdrive();
        $far = $colonize->preview($ship->getId(), $this->planet(3)->getId());
        self::assertSame(18, $far->ticks);
        self::assertStringContainsString('hyperdrive drive reaches only 2', $far->blocker);
        self::assertSame($before, $this->stock($this->home));
        self::assertSame($this->home, $ship->getPlanet());
    }

    private function colonize(Ship $ship, Planet $target): Fleet
    {
        return $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
    }

    private function arrive(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::assertSame(1, self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets());
    }

    /**
     * @template T of \Throwable
     * @param class-string<T> $class
     * @return T
     */
    private function assertRejected(string $class, Ship $ship, Planet $target): \Throwable
    {
        $this->em->flush();
        $state = [$this->stock($this->home), $ship->getPlanet(), $ship->getTankTicks(), $ship->getColonySupplies()];
        try {
            $this->colonize($ship, $target);
        } catch (\Throwable $e) {
            self::assertInstanceOf($class, $e, $e->getMessage());
            $this->em->flush();
            $this->em->refresh($ship);
            self::assertSame($state, [$this->stock($this->home), $ship->getPlanet(), $ship->getTankTicks(), $ship->getColonySupplies()]);

            return $e;
        }
        self::fail($class . ' expected');
    }

    private function assertNoAbort(Player $player, FleetId $fleetId): void
    {
        try {
            $this->bus->dispatch(new AbortColonyFlightCommand($player->getId(), $fleetId));
            self::fail('Kein Abbruch möglich');
        } catch (NoColonyFlightException) {
            $this->addToAssertionCount(1);
        }
    }

    private function planet(int $steps, ?Player $owner = null): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        if (!isset($this->systems[$steps])) {
            $this->systems[$steps] = SolarSystem::generate(SolarSystemId::generate());
            $this->systems[$steps]->placeAt($steps, 0);
            $this->em->persist($this->systems[$steps]);
        }
        $this->systems[$steps]->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();
        if ($owner !== $this->player) {
            $this->explore($this->player, $planet->getSolarSystem());
        }

        return $planet;
    }

    private function colonyShip(Planet $home): Ship
    {
        $home->getPopulation()->assign(50);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 50, cargoVolumeCapacity: 300);
        $ship->setPlanet($home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function supply(Planet $planet): void
    {
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        foreach (['water' => 2000, 'food' => 2000, 'oxygen' => 500, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
            $this->setStock($planet, ResourceType::from($resource), $amount);
        }
    }

    /** T-333: Vorräte (1920) und Tank (99): 2019 passen ins Grundlager (2100). */
    private function supplyForTwoSteps(Planet $planet): void
    {
        $this->supply($planet);
        $this->setStock($planet, ResourceType::WATER, 2100);
        $this->setStock($planet, ResourceType::FOOD, 2100);
    }

    private function setStock(Planet $planet, ResourceType $type, int $amount): void
    {
        $planet->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function researchHyperdrive(): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
    }

    /** @return array<string, int> */
    private function stock(Planet $planet): array
    {
        $stock = [];
        foreach (['water', 'food', 'oxygen', 'iron_ore', 'coal'] as $resource) {
            $stock[$resource] = $planet->getResourceAmount(ResourceType::from($resource));
        }

        return $stock;
    }
}
