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

    /** Dasselbe, schon vorher gebaute Schiff wird mit jeder Forschung schneller. */
    public function test_a_ship_uses_the_best_researched_drive_of_each_kind_without_rebuilding(): void
    {
        $near = $this->planet(0);
        $far = $this->planet(1);
        $ship = $this->ship(ShipType::GENERIC);
        $this->research('ftl_hyperdrive');
        self::assertSame([1800, 21_600], [$this->seconds($near), $this->seconds($far)]);

        $this->research('propulsion_ion');
        self::assertSame([1500, 21_600], [$this->seconds($near), $this->seconds($far)]);
        $this->research('propulsion_fusion');
        self::assertSame([1286, 21_600], [$this->seconds($near), $this->seconds($far)]);
        $this->research('ftl_warp');
        self::assertSame([1286, 16_615], [$this->seconds($near), $this->seconds($far)]);
        $this->research('propulsion_antimatter');
        $this->research('ftl_jumpdrive');
        self::assertSame([1125, 13_500], [$this->seconds($near), $this->seconds($far)]);

        $fleet = $this->fleet($ship);
        $this->move($fleet, $near);
        self::assertSame(1125, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
    }

    /** Alte Schiffe haben einen Antrieb gespeichert, er zählt nicht mehr. */
    public function test_the_drive_stored_with_an_old_ship_is_ignored(): void
    {
        $ship = $this->ship(ShipType::GENERIC);
        $this->em->getConnection()->executeStatement("UPDATE ships SET propulsion = 'jumpdrive'");
        $this->em->refresh($ship);
        $fleet = $this->fleet($ship);

        $this->move($fleet, $this->planet(0));

        self::assertSame(1800, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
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
        // T-307: Kein eigener Planet dazwischen, sonst flöge die Flotte über ihn. Das zu weite Ziel ist eigen,
        // sonst zählte der Tank für den Rückweg mit.
        $reachable = $this->planet($range);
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

    /** Heimat 0, frei 1, 2 und 3: von 1 aus ist 3 nur 2 Schritte weg, vom letzten eigenen Planeten aber 3. */
    public function test_the_range_counts_from_the_last_own_planet(): void
    {
        $this->research('ftl_hyperdrive');
        [$one, $two, $three] = [$this->planet(1), $this->planet(2), $this->planet(3)];
        $fleet = $this->fleet($this->ship(ShipType::TRANSPORT_LARGE));
        // T-306: weitere Ziele ohne eigenen Planeten dazwischen brauchen den vollen Tank.
        $this->move($fleet, $one, fullTank: true);
        $this->arrive($fleet);
        $this->em->flush();
        $this->em->refresh($fleet);
        self::assertSame($this->home, $fleet->getLastOwnPlanet());

        try {
            $this->move($fleet, $three);
            self::fail('außer Sprungweite');
        } catch (JumpRangeExceededException $e) {
            self::assertSame(3, $e->steps);
        }

        // T-307: Mit einer Kolonie dazwischen fliegt die Flotte selbst über sie.
        $colony = $this->planet(2, $this->player);
        $this->supply($colony);
        $this->move($fleet, $three, fullTank: true);
        self::assertSame([$colony, $three], [$fleet->getTargetPlanet(), $fleet->getDestination()]);
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertSame($colony, $fleet->getLastOwnPlanet());
        $this->arrive($fleet);
        $this->move($fleet, $two);
        self::assertTrue($fleet->isInTransit());
    }

    /** Alte Spielstände: 4 Schritte von zu Hause, nur Hyperraum. */
    public function test_the_way_home_is_never_beyond_the_jump_range(): void
    {
        $this->research('ftl_hyperdrive');
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $far = $this->planet(4);
        $this->strand($fleet, $far, 96);

        try {
            $this->move($fleet, $this->planet(7));
            self::fail('außer Sprungweite');
        } catch (JumpRangeExceededException $e) {
            self::assertSame(7, $e->steps, 'ohne gespeicherten Planeten zählt der nächste eigene');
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
        self::assertSame([1050, 800], $this->flight($near));
        self::assertSame([21_600, 1000], $this->flight($far));

        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 5);
        self::assertSame([13_886, 920], $this->flight($far));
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
        yield 'one step' => [1, 1.0, 24];
        yield 'two steps' => [2, 1.0, 48];
        yield 'two steps, slow ship' => [2, 0.6, 80];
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

    /** Ein Flug von vorher behält seinen Satz je Flugtick: 19 Ticks zu 800 sind 16. */
    public function test_a_fleet_already_in_flight_keeps_its_rate(): void
    {
        $departed = $this->clock->now();
        $fleet = $this->fleet($this->ship(ShipType::GENERIC));
        $fleet->setDepartedAt($departed);
        $fleet->setArrivedAt($departed->modify('+16577 seconds'));
        $fleet->setConsumptionPermille(800);

        self::assertSame(16, $fleet->getUsedSupplies($fleet->getArrivedAt()));
    }

    /** Zu einem freien Planeten: 24 Ticks ohne Tempobonus, minus 20 % = 20 je Richtung. */
    public function test_tank_way_home_and_arrival_use_the_same_values(): void
    {
        $this->research('ftl_hyperdrive');
        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 10);
        $target = $this->planet(1);
        $ship = $this->ship(ShipType::GENERIC);
        $fleet = $this->fleet($ship);
        $this->setTankStock(39);
        try {
            $this->move($fleet, $target);
            self::fail('hin und zurück sind 40');
        } catch (InsufficientShipSuppliesException $e) {
            self::assertSame([40, 20], [$e->ticks, $e->reserve]);
        }
        $this->setTankStock(40);
        $this->move($fleet, $target);
        self::assertSame(40, $ship->getTankTicks());

        $this->arrive($fleet);

        self::assertSame(20, $ship->getTankTicks());
        self::assertSame(20, $this->planner->reserveOf($ship));
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame(0, $ship->getTankTicks());
    }

    /** Kolonieschiff: 20 Flugticks, verbraucht 35 (ohne Tempobonus) minus 20 % = 28. */
    public function test_the_colony_preview_matches_the_flight(): void
    {
        $this->research('ftl_hyperdrive');
        $this->research(DriveService::INTERSTELLAR_EFFICIENCY, 10);
        $target = $this->planet(1);
        $ship = $this->ship(ShipType::COLONY_SHIP);

        $preview = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship->getId(), $target->getId());
        self::assertSame([18_000, 20, 28, null], [$preview->durationSeconds, $preview->ticks, $preview->supplies, $preview->blocker]);

        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        self::assertSame(18_000, $fleet->getArrivedAt()->getTimestamp() - $fleet->getDepartedAt()->getTimestamp());
        self::assertSame(28, $ship->getTankTicks());

        // Abbruch nach einem Viertel: 5 Ticks hin und 5 zurück kosten die Hälfte
        $this->clock->advanceSeconds(4500);
        $this->bus->dispatch(new AbortColonyFlightCommand($this->player->getId(), $fleet->getId()));
        $this->arrive($fleet);
        self::assertSame(14, $ship->getTankTicks());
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
        self::assertSame(48 - 24, $ship->getTankTicks());
    }

    /** Auch der kleine Transporter: sein Tank fasst 96, der Heimweg über 4 Schritte braucht 80. */
    public function test_an_old_save_fills_tanks_away_from_home_once_so_that_all_ships_return(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $this->research('ftl_hyperdrive');
        $far = $this->planet(4);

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
        self::assertSame([80, 8 + 96, 0], [$small->getTankTicks(), $flying->getTankTicks(), $docked->getTankTicks()]);

        // Nur einmal
        $docked->setSupplies(5, 5, 5);
        $small->setSupplies(79, 79, 79);
        $this->em->flush();
        self::assertNotNull($session->findPlayer());
        $this->em->refresh($small);
        self::assertSame(79, $small->getTankTicks());
        $small->overfillSupplies(80);
        $this->em->flush();

        // Beide kommen wirklich heim
        $home = $this->em->find(Planet::class, $homeId);
        $this->arrive($flying->getFleet());
        self::assertSame(96, $flying->getTankTicks());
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
        yield 'colony_ship' => [ShipType::COLONY_SHIP, [96, 144, 288]];
        yield 'transport_small' => [ShipType::TRANSPORT_SMALL, [96, 144, 288]];
        yield 'transport_medium' => [ShipType::TRANSPORT_MEDIUM, [144, 216, 432]];
        yield 'transport_large' => [ShipType::TRANSPORT_LARGE, [192, 288, 576]];
        yield 'salvage' => [ShipType::SALVAGE, [144, 216, 432]];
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

        self::assertSame(48 - 24, $ship->getTankTicks());
        // Am Ziel ohne Bestand reicht der Rest für den Heimweg.
        $this->move($fleet, $this->home);
        $this->arrive($fleet);
        self::assertSame($this->home, $ship->getPlanet());
    }

    /** Auch die Ablehnung nennt die neue Größe: klein neben groß, 4 Schritte Warp hin und zurück sind 248 Ticks. */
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
            self::assertStringContainsString('transport_small is only 144', $e->getMessage());
        }
        self::assertSame($stock, $this->stock($this->home));
        self::assertSame(0, $small->getTankTicks());
    }

    private function seconds(Planet $target): int
    {
        return $this->planner->flight($this->home, $target, $this->player, 1.0)->seconds;
    }

    /** @return array{int, int} */
    private function flight(Planet $target): array
    {
        $flight = $this->planner->flight($this->home, $target, $this->player, 1.0);

        return [$flight->seconds, $flight->consumptionPermille];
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

    /** Wie in alten Spielständen: liegt dort, ohne gespeicherten letzten eigenen Planeten. */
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
        $connection = $this->em->getConnection();
        $table = (new SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata())
            ->getTable('fleets');
        foreach ($table->getForeignKeys() as $name => $key) {
            if ($key->getLocalColumns() === ['last_own_planet_id']) {
                $table->removeForeignKey($name);
            }
        }
        foreach ($table->getIndexes() as $name => $index) {
            if ($index->getColumns() === ['last_own_planet_id']) {
                $table->dropIndex($name);
            }
        }
        $table->dropColumn('last_own_planet_id');
        $table->dropColumn('consumption_permille');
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
