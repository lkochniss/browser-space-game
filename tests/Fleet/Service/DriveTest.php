<?php

declare(strict_types=1);

namespace App\Tests\Fleet\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\ValueObject\Drive;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightSegmentKind;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchTree;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\PropulsionType;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-295: Zwei Antriebe je Schiff, Sprungweite und Effizienzforschung.
 */
final class DriveTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private FlightPlanner $planner;
    /** @var array<int, SolarSystem> */
    private array $systems = [];
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->planner = self::getContainer()->get(FlightPlanner::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, $this->player);
        $this->supply($this->home);
    }

    /** Dasselbe, schon vorher gebaute Schiff wird mit jeder Forschung schneller. T-333: die Wege zu und von den Rändern mit dem Systemantrieb. */
    public function test_a_ship_uses_the_best_researched_drive_of_each_kind_without_rebuilding(): void
    {
        $near = $this->planet(0);
        $far = $this->planet(1);
        $ship = $this->ship(ShipType::GENERIC);
        $this->research('ftl_hyperdrive');
        self::assertSame([240, 5280], [$this->seconds($near), $this->seconds($far)]);

        $this->research('propulsion_ion');
        self::assertSame([200, 4880], [$this->seconds($near), $this->seconds($far)]);
        $this->research('propulsion_fusion');
        self::assertSame([171, 4594], [$this->seconds($near), $this->seconds($far)]);
        $this->research('ftl_warp');
        self::assertSame([171, 3930], [$this->seconds($near), $this->seconds($far)]);
        $this->research('propulsion_antimatter');
        $this->research('ftl_jumpdrive');
        self::assertSame([150, 3300], [$this->seconds($near), $this->seconds($far)]);

        $fleet = $this->fleet($ship);
        $this->move($fleet, $near);
        self::assertSame(150, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
    }

    /** Alte Schiffe haben einen Antrieb gespeichert, er zählt nicht mehr. */
    public function test_the_drive_stored_with_an_old_ship_is_ignored(): void
    {
        $ship = $this->ship(ShipType::GENERIC);
        $this->em->getConnection()->executeStatement("UPDATE ships SET propulsion = 'jumpdrive'");
        $this->em->refresh($ship);
        $fleet = $this->fleet($ship);

        $this->move($fleet, $this->planet(0));

        self::assertSame(240, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
    }

    /** @return iterable<string, array{list<string>, int}> */
    public static function jumpRanges(): iterable
    {
        yield 'hyperdrive' => [['ftl_hyperdrive'], 2];
        yield 'warp' => [['ftl_hyperdrive', 'ftl_warp'], 4];
        yield 'jump drive' => [['ftl_hyperdrive', 'ftl_warp', 'ftl_jumpdrive'], 10];
    }

    /** @param list<string> $research */
    #[DataProvider('jumpRanges')]
    public function test_targets_beyond_the_jump_range_are_rejected_before_departure(array $research, int $range): void
    {
        array_map($this->research(...), $research);
        // T-333: Kein System dazwischen, sonst spränge die Flotte über seinen Rand: das erreichbare liegt auf der anderen Seite.
        // Das zu weite Ziel ist eigen, sonst zählte der Tank für den Rückweg mit.
        $reachable = $this->planet(-$range);
        $tooFar = $this->planet($range + 1, $this->player);
        $this->planner->assertInJumpRange($this->home, $reachable, $this->player);

        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $stock = $this->stock($this->home);
        try {
            $this->move($fleet, $tooFar);
            self::fail('außer Sprungweite');
        } catch (JumpRangeExceededException $e) {
            self::assertSame($range + 1, $e->steps);
        }
        self::assertTrue($fleet->isDocked());
        self::assertSame($this->home, $ship->getPlanet());
        self::assertSame($stock, $this->stock($this->home));

        $colonyShip = $this->ship(ShipType::COLONY_SHIP);
        $blocker = self::getContainer()->get(ColonizePlanetCommandService::class)
            ->preview($colonyShip->getId(), $this->planet($range + 1)->getId())->blocker;
        self::assertStringContainsString(sprintf('reaches only %d', $range), $blocker);
    }

    /** T-333: Heimat 0, frei 1, eigen 3. Bis 3 reicht kein einzelner Sprung, über den Rand von 1 geht es in zweien. */
    public function test_the_range_counts_per_jump(): void
    {
        $this->research('ftl_hyperdrive');
        $target = $this->planet(3, $this->player);
        try {
            $this->planner->assertInJumpRange($this->home, $target, $this->player);
            self::fail('außer Sprungweite');
        } catch (JumpRangeExceededException) {
        }
        $between = $this->planet(1);

        $flight = $this->planner->flight($this->home, $target, $this->player, 1.0);

        self::assertSame(
            [FlightSegmentKind::TO_RIM, FlightSegmentKind::JUMP, FlightSegmentKind::JUMP, FlightSegmentKind::TO_PLANET],
            array_column($flight->segments, 'kind'),
        );
        self::assertSame([$this->systems[0], $this->systems[1], $this->systems[3], $target], array_column($flight->segments, 'to'));
        self::assertSame([1200, 2880, 5760, 1200], array_column($flight->segments, 'seconds'));

        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $between, fullTank: true);
        $this->arrive($fleet);
        // 192 im Tank, 74 bis hierher, 114 von hier aus.
        $this->move($fleet, $target);
        $this->arrive($fleet);
        self::assertSame([$target, 4], [$ship->getPlanet(), $ship->getTankTicks()]);
    }

    /** Alte Spielstände: 3 Schritte von zu Hause, nur Hyperraum. */
    public function test_the_way_home_is_never_beyond_the_jump_range(): void
    {
        $this->research('ftl_hyperdrive');
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $far = $this->planet(3);
        $this->strand($fleet, $far, 96);

        try {
            $this->move($fleet, $this->planet(6));
            self::fail('außer Sprungweite');
        } catch (JumpRangeExceededException $e) {
            self::assertSame(3, $e->steps, 'es zählt, wo die Flotte liegt');
        }
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());
    }

    public function test_each_efficiency_counts_only_for_its_drive(): void
    {
        $this->research('ftl_hyperdrive');
        [$near, $far] = [$this->planet(0), $this->planet(1)];

        $this->research(DriveService::SYSTEM_EFFICIENCY, 10);
        self::assertSame([140, [800]], $this->flight($near));
        self::assertSame([1400 + 2880, [800, 1000, 800]], $this->flight($far));

        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 5);
        self::assertSame([1400 + 1851, [800, 920, 800]], $this->flight($far));
    }

    public function test_both_efficiency_researches_are_affordable_after_the_hyperdrive(): void
    {
        $tree = new ResearchTree();
        $config = new ResearchDurationConfig();
        $hyperdrive = $tree->get('ftl_hyperdrive');
        foreach ([DriveService::SYSTEM_EFFICIENCY => 'propulsion_ion', DriveService::INTERSTELLAR_EFFICIENCY => 'ftl_hyperdrive'] as $slug => $needs) {
            $node = $tree->get($slug);
            self::assertLessThanOrEqual($hyperdrive->requiredLabLevel, $node->requiredLabLevel);
            self::assertStringContainsString($needs, $node->prerequisites[0]->describe());
            self::assertLessThan($hyperdrive->resourceCostBase['iron_bar'], $config->resourceCost($node, 1)['iron_bar']);
        }
    }

    /** @return iterable<string, array{int, float, int}> Schritte, Schiffstempo, Verbrauch ohne Forschung */
    public static function efficientFlights(): iterable
    {
        yield 'in system' => [0, 1.0, 2];
        yield 'one step' => [1, 1.0, 44];
        yield 'two steps' => [2, 1.0, 68];
        yield 'two steps, slow ship' => [2, 0.6, 114];
    }

    /** T-300: Der Tempobonus spart nicht noch einmal, Stufe 10 verbraucht 80 % auch bis zur Ankunft. */
    #[DataProvider('efficientFlights')]
    public function test_efficiency_saves_only_what_the_consumption_curve_promises(int $steps, float $speed, int $without): void
    {
        $this->research('ftl_hyperdrive');
        $target = $this->planet($steps);
        self::assertSame($without, $this->planner->flight($this->home, $target, $this->player, $speed)->supplies());
        $this->research(DriveService::SYSTEM_EFFICIENCY, 10);
        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 10);

        $plan = $this->planner->flight($this->home, $target, $this->player, $speed);
        $expected = (int) ceil($without * 800 / 1000);
        self::assertSame($expected, $plan->supplies());

        $departed = $this->clock->now();
        $fleet = $this->fleet($this->ship(ShipType::GENERIC));
        $fleet->setDepartedAt($departed);
        $fleet->setArrivedAt($departed->modify(sprintf('+%d seconds', $plan->seconds)));
        $fleet->setConsumptionPermille($plan->permillePerFlownTick());
        self::assertSame($expected, $fleet->getUsedSupplies($fleet->getArrivedAt()));
    }

    /** Ein Flug von vorher behält seinen Satz: 18,4 Ticks zu 800 sind aufgerundet 15. */
    public function test_a_fleet_already_in_flight_keeps_its_rate(): void
    {
        $departed = $this->clock->now();
        $fleet = $this->fleet($this->ship(ShipType::GENERIC));
        $fleet->setDepartedAt($departed);
        $fleet->setArrivedAt($departed->modify('+16577 seconds'));
        $fleet->setConsumptionPermille(800);

        self::assertSame(15, $fleet->getUsedSupplies($fleet->getArrivedAt()));
    }

    /** Zu einem freien Planeten: 24 ohne Tempobonus, minus 20 % = 20, und je 10 zum und vom Rand: 40 je Richtung. */
    public function test_tank_way_home_and_arrival_use_the_same_values(): void
    {
        $this->research('ftl_hyperdrive');
        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 10);
        $target = $this->planet(1);
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->setTankStock(79);
        try {
            $this->move($fleet, $target);
            self::fail('hin und zurück sind 80');
        } catch (InsufficientShipSuppliesException $e) {
            self::assertSame([80, 40], [$e->supplies, $e->reserve]);
        }
        $this->setTankStock(80);
        $this->move($fleet, $target);
        self::assertSame(80, $ship->getTankTicks());

        $this->arrive($fleet);

        self::assertSame(40, $ship->getTankTicks());
        self::assertSame(40, $this->planner->reserveOf($ship));
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame(0, $ship->getTankTicks());
    }

    /** Kolonieschiff: Sprung 2400 s, verbraucht 35 (ohne Tempobonus) minus 20 % = 28. Die Wege am Rand je 1714 s und 15. */
    public function test_the_colony_preview_matches_the_flight(): void
    {
        $this->research('ftl_hyperdrive');
        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 10);
        $target = $this->planet(1);
        $ship = $this->ship(ShipType::COLONY_SHIP);

        $preview = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId());
        self::assertSame([5829, 7, 58, null], [$preview->durationSeconds, $preview->ticks, $preview->supplies, $preview->blocker]);

        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        self::assertSame(5829, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        self::assertSame(58, $ship->getTankTicks());

        // Abbruch nach 600 s: hin und zurück je 600/5829 von 58, aufgerundet 6
        $this->clock->advanceSeconds(600);
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
        $this->arrive($fleet);
        self::assertSame(46, $ship->getTankTicks());
    }

    public function test_research_during_a_flight_changes_neither_arrival_nor_consumption(): void
    {
        $this->research('ftl_hyperdrive');
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $this->planet(1));
        $arrival = $fleet->getArrivedAt();

        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 10);
        $this->arrive($fleet);

        self::assertEquals($arrival, $this->clock->now());
        self::assertSame(88 - 44, $ship->getTankTicks());
    }

    /** Auch der kleine Transporter: sein Tank fasst 96, der Heimweg über 4 Schritte braucht 98. */
    public function test_an_old_save_fills_tanks_away_from_home_once_so_that_all_ships_return(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $this->research('ftl_hyperdrive');
        $far = $this->planet(4);
        $this->home->setOrbit(4);
        $far->setOrbit(4);

        $small = $this->ship(ShipType::TRANSPORT_SMALL);
        $stranded = $this->fleet($small);
        $this->strand($stranded, $far, 3);
        // Unterwegs dorthin, mit einem Tank für einen kurzen Rückweg
        $flying = $this->ship(ShipType::GENERIC);
        $underway = $this->fleet($flying);
        $this->strand($underway, $far, 10);
        $flying->setPlanet(null);
        $underway->setStatus(FleetStatus::IN_TRANSIT);
        $underway->setOriginPlanet($this->home);
        $underway->setTargetPlanet($far);
        $underway->setDepartedAt($this->clock->now()->modify('-1 hour'));
        $underway->setArrivedAt($this->clock->now()->modify('+1 hour'));
        $docked = $this->ship(ShipType::GENERIC);
        $this->em->flush();
        $ids = array_map(static fn (Ship $ship): ShipId => $ship->getId(), [$small, $flying, $docked]);
        $homeId = $this->home->getId();
        $this->em->clear();
        $this->rebuildFleetsAsBefore295();

        self::assertNotNull($session->findPlayer());

        $this->em->clear();
        [$small, $flying, $docked] = array_map(fn (ShipId $id): Ship => $this->em->find(Ship::class, $id), $ids);
        self::assertSame([98, 8 + 116, 0], [$small->getTankTicks(), $flying->getTankTicks(), $docked->getTankTicks()]);

        // Nur einmal
        $docked->setSupplies(5, 5, 5);
        $small->setSupplies(97, 97, 97);
        $this->em->flush();
        self::assertNotNull($session->findPlayer());
        $this->em->refresh($small);
        self::assertSame(97, $small->getTankTicks());
        $small->overfillSupplies(98);
        $this->em->flush();

        // Beide kommen wirklich heim
        $home = $this->em->find(Planet::class, $homeId);
        $this->arrive($flying->getFleet());
        self::assertSame(116, $flying->getTankTicks());
        foreach ([$flying, $small] as $ship) {
            $this->move($ship->getFleet(), $home);
            $this->arrive($ship->getFleet());
            self::assertSame($home, $ship->getPlanet());
            self::assertSame(0, $ship->getTankTicks());
        }
    }

    /** @return iterable<string, array{ShipType, list<int>}> Tank bis Hyperraum, mit Warp, mit Sprungantrieb */
    public static function tanks(): iterable
    {
        yield 'generic' => [ShipType::GENERIC, [96, 144, 288]];
        yield 'colony_ship' => [ShipType::COLONY_SHIP, [120, 180, 360]];
        yield 'transport_small' => [ShipType::TRANSPORT_SMALL, [96, 144, 288]];
        yield 'transport_medium' => [ShipType::TRANSPORT_MEDIUM, [144, 216, 432]];
        yield 'transport_large' => [ShipType::TRANSPORT_LARGE, [192, 288, 576]];
        yield 'salvage' => [ShipType::SALVAGE, [144, 216, 432]];
        yield 'salvage_large' => [ShipType::SALVAGE_LARGE, [144, 216, 432]];
    }

    public function test_the_tank_table_lists_every_ship_type(): void
    {
        self::assertSame(ShipType::cases(), array_column(array_values(iterator_to_array(self::tanks())), 0));
    }

    /**
     * T-301: Der Tank desselben, schon gebauten Schiffs wächst mit dem besten Sternenantrieb und reicht einfach
     * bis an die Sprungweite.
     *
     * @param list<int> $tanks
     */
    #[DataProvider('tanks')]
    public function test_the_tank_grows_with_the_interstellar_drive_and_covers_its_range(ShipType $type, array $tanks): void
    {
        $ship = $this->ship($type);
        $fleet = $this->fleet($ship);
        $this->research('propulsion_ion');
        $near = $this->planet(0, $this->player);
        $this->move($fleet, $near, fullTank: true);
        self::assertSame($tanks[0], $ship->getTankTicks(), 'ohne Sternenantrieb');
        $this->arrive($fleet);

        foreach ([['ftl_hyperdrive', 2, $tanks[0]], ['ftl_warp', 4, $tanks[1]], ['ftl_jumpdrive', 10, $tanks[2]]] as [$slug, $range, $tank]) {
            $this->research($slug);
            $this->strand($fleet, $this->home, 0);
            $this->supply($this->home);
            $edge = $this->planet($range, $this->player);

            $this->move($fleet, $edge, fullTank: true);
            self::assertSame($tank, $ship->getTankTicks(), $slug);
            $this->arrive($fleet);
            self::assertSame($edge, $ship->getPlanet());
        }
    }

    /** Die Forschung füllt nichts auf: ein Schiff im Flug hat danach nur einen größeren, leereren Tank. */
    public function test_a_new_drive_during_the_flight_adds_no_supplies(): void
    {
        $this->research('ftl_hyperdrive');
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->move($fleet, $this->planet(1, $this->player));
        $this->research('ftl_warp');
        $this->research('ftl_jumpdrive');

        $this->arrive($fleet);

        self::assertSame(88 - 44, $ship->getTankTicks());
        // Am Ziel ohne Bestand reicht der Rest für den Heimweg.
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());
    }

    /** Auch die Ablehnung nennt die neue Größe: klein neben groß, 4 Schritte Warp hin und zurück sind 316. */
    public function test_a_flight_beyond_the_grown_tank_names_its_size(): void
    {
        $this->research('ftl_warp');
        $small = $this->ship(ShipType::TRANSPORT_SMALL);
        $large = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$small->getId(), $large->getId()]));
        $target = $this->planet(4);
        $stock = $this->stock($this->home);

        try {
            $this->move($fleet, $target);
            self::fail('Tank zu klein');
        } catch (FlightOutOfRangeException $e) {
            self::assertStringContainsString('tank of transport_small holds only 144', $e->getMessage());
        }
        self::assertSame($stock, $this->stock($this->home));
        self::assertSame(0, $small->getTankTicks());
    }

    private function seconds(Planet $target): int
    {
        return $this->planner->flight($this->home, $target, $this->player, 1.0)->seconds;
    }

    /** @return array{int, list<int>} Dauer und Verbrauch in Promille je Abschnitt */
    private function flight(Planet $target): array
    {
        $flight = $this->planner->flight($this->home, $target, $this->player, 1.0);

        return [$flight->seconds, array_column($flight->segments, 'consumptionPermille')];
    }

    private function research(string $slug, int $level = 1): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, $slug, $level));
        $this->em->flush();
    }

    private function fleet(Ship $ship): Fleet
    {
        return $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
    }

    private function move(Fleet $fleet, Planet $target, bool $fullTank = false): void
    {
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId(), $fullTank));
    }

    private function arrive(Fleet $fleet): void
    {
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertFalse($fleet->isInTransit() && $fleet->getArrivedAt() <= $this->clock->now());
    }

    /** Wie in alten Spielständen: liegt dort, ohne Flug dorthin. */
    private function strand(Fleet $fleet, Planet $planet, int $tank): void
    {
        $fleet->setOriginPlanet($planet);
        foreach ($fleet->getShips() as $ship) {
            $ship->setPlanet($planet);
            $ship->setSupplies($tank, $tank, $tank);
        }
        $this->em->flush();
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

    private function ship(ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function supply(Planet $planet): void
    {
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 1000, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
    }

    private function setTankStock(int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }

    /** @return list<int> */
    private function stock(Planet $planet): array
    {
        return array_map($planet->getResourceAmount(...), Ship::TANK_RESOURCES);
    }

    /** SQLite kann eine Spalte mit Fremdschlüssel nicht einzeln löschen: Tabelle neu anlegen. */
    private function rebuildFleetsAsBefore295(): void
    {
        $added = ['consumption_permille', 'origin_rim_id', 'target_rim_id', 'route_rim_id'];
        $connection = $this->em->getConnection();
        $table = (new SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata())
            ->getTable('fleets');
        foreach ($table->getForeignKeys() as $name => $key) {
            if (array_intersect($key->getLocalColumns(), $added) !== []) {
                $table->removeForeignKey($name);
            }
        }
        foreach ($table->getIndexes() as $name => $index) {
            if (array_intersect($index->getColumns(), $added) !== []) {
                $table->dropIndex($name);
            }
        }
        array_map($table->dropColumn(...), $added);
        $columns = implode(', ', array_map(static fn ($column): string => $column->getName(), $table->getColumns()));

        $connection->executeStatement(sprintf('CREATE TEMPORARY TABLE fleets_copy AS SELECT %s FROM fleets', $columns));
        $connection->executeStatement('DROP TABLE fleets');
        foreach ($connection->getDatabasePlatform()->getCreateTableSQL($table) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->executeStatement(sprintf('INSERT INTO fleets (%1$s) SELECT %1$s FROM fleets_copy', $columns));
        $connection->executeStatement('DROP TABLE fleets_copy');
    }
}
