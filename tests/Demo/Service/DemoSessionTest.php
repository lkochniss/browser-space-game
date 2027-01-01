<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\AdvanceableClockInterface;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Demo\Exception\OutdatedSaveException;
use App\Demo\Service\DemoSession;
use App\Demo\Service\FlatWorkerUpgrade;
use App\Faction\Service\FactionSeedService;
use App\Fleet\Service\FlightPlanner;
use App\Planet\Service\HomeSystemPlanetService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\Service\ColonyRuinService;
use App\Player\Repository\PlayerRepository;
use App\POI\Model\SpaceStation;
use App\POI\Repository\PoiRepository;
use App\POI\Service\PirateNestPlacement;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\Service\PlanetOrbitService;
use App\SolarSystem\Service\SystemPlacementService;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use App\Tick\Service\ConstructionCompletionService;
use App\Tick\Service\WorldTickStore;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\RequestStack;

final class DemoSessionTest extends IntegrationTestCase
{
    public function test_get_or_create_creates_the_player_with_start_setup_when_missing(): void
    {
        $players = self::getContainer()->get(PlayerRepository::class);
        self::assertCount(0, $players->findAll());

        $id = (string) self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getId();

        // Aus der DB neu laden: der Startzustand muss gespeichert sein.
        $this->em->clear();
        $all = $players->findAll();
        self::assertCount(1, $all);
        self::assertSame($id, (string) $all[0]->getId());
        self::assertCount(1, $all[0]->getPlanets());
        $planet = $all[0]->getPlanets()->first();

        $buildings = [];
        foreach ($planet->getBuildings() as $building) {
            $buildings[] = $building->getType()->value . ':' . $building->getLevel();
        }
        sort($buildings);
        self::assertSame(
            [BuildingType::HQ->value . ':1', BuildingType::HUB->value . ':1', BuildingType::IRON_MINE->value . ':5'],
            $buildings,
        );

        foreach ([
            [ResourceType::IRON_ORE, 900],
            [ResourceType::WATER, 1950],
            [ResourceType::FOOD, 1950],
            [ResourceType::OXYGEN, 300],
        ] as [$type, $amount]) {
            self::assertSame($amount, $planet->getResource($type)->getAmount(), $type->value);
        }
        // T-213: das Guthaben passt ins Lager, und die Förderung hat noch Platz.
        foreach (StorageKind::cases() as $kind) {
            // T-305: Wasser und Nahrung reichen für den ersten Tag, ihre Lager sind fast voll.
            $free = in_array($kind, [StorageKind::WATER_TANK, StorageKind::COLD_STORAGE], true) ? 50 : 500;
            self::assertGreaterThanOrEqual($free, $planet->getStorageVolumeFree($kind), $kind->value);
        }
        self::assertSame([], self::getContainer()->get(StockLedger::class)->pullOverflow());
        // T-364: Auch die geschenkte Kohle passt in ihren Anteil.
        $now = self::getContainer()->get(ClockInterface::class)->now();
        self::assertSame(2131, $planet->getStorageLimitQuantity(ResourceType::IRON_ORE, $now));
        foreach ($planet->getResources() as $resource) {
            self::assertLessThanOrEqual(
                $planet->getStorageLimitQuantity($resource->getType(), $now),
                $resource->getAmount(),
                $resource->getType()->value,
            );
        }
    }

    public function test_the_start_credit_pays_supply_lab_and_hq_upgrade(): void
    {
        $planet = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $costs = self::getContainer()->get(BuildingCostConfig::class);

        $needed = [];
        foreach ([
            [BuildingType::WATER_RECLAIMER, 0],
            [BuildingType::AGRI_DOME, 0],
            [BuildingType::ATMOSPHERIC_PROCESSOR, 0],
            [BuildingType::RESEARCH_LAB, 0],
            [BuildingType::HQ, 1],
        ] as [$type, $level]) {
            foreach ($costs->getCost($type, $level)->resources as $resource => $amount) {
                $needed[$resource] = ($needed[$resource] ?? 0) + $amount;
            }
        }

        foreach ($needed as $resource => $amount) {
            self::assertGreaterThanOrEqual(
                $amount,
                $planet->getResource(ResourceType::from($resource))->getAmount(),
                $resource,
            );
        }
    }

    public function test_get_or_create_returns_the_existing_player_without_resetting(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $first = $session->getOrCreatePlayer();
        $id = (string) $first->getId();
        // Abweichung vom Startwert: ein Reset würde wieder 900 liefern.
        $first->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $this->em->clear();

        $second = $session->getOrCreatePlayer();

        self::assertSame($id, (string) $second->getId());
        self::assertSame(7, $second->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertCount(1, self::getContainer()->get(PlayerRepository::class)->findAll());
    }

    public function test_a_temporary_read_error_is_reported_and_keeps_the_save(): void
    {
        $container = self::getContainer();
        $stored = $container->get(DemoSession::class)->getOrCreatePlayer();
        $id = (string) $stored->getId();
        $stored->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $this->em->clear();

        // Nur der erste Zugriff scheitert, danach liest das Repository wieder.
        $real = $container->get(PlayerRepository::class);
        $failed = false;
        $players = $this->createMock(PlayerRepository::class);
        $players->method('findAll')->willReturnCallback(static function () use ($real, &$failed): array {
            if (!$failed) {
                $failed = true;
                throw new RuntimeException('database is locked');
            }

            return $real->findAll();
        });
        $session = new DemoSession(
            $this->em,
            $players,
            $container->get(SolarSystemRepository::class),
            $container->get(PoiRepository::class),
            $container->get(FactionSeedService::class),
            $container->get(CommandBusInterface::class),
            $container->get(ClockInterface::class),
            $container->get(WorldTickStore::class),
            new HomeSystemPlanetService(),
            self::getContainer()->get(SystemPlacementService::class),
            self::getContainer()->get(PlanetOrbitService::class),
            self::getContainer()->get(FlightPlanner::class),
            self::getContainer()->get(FlatWorkerUpgrade::class),
            'test',
            self::getContainer()->get(ConstructionCompletionService::class),
            new RequestStack(),
            new PopulationConsumptionConfig(),
            self::getContainer()->get(ColonyRuinService::class),
            new PirateNestPlacement(),
        );

        try {
            $session->getOrCreatePlayer();
            self::fail('Der Lesefehler muss durchgereicht werden.');
        } catch (RuntimeException $e) {
            self::assertSame('database is locked', $e->getMessage());
        }

        $this->em->clear();
        $all = $real->findAll();
        self::assertCount(1, $all);
        self::assertSame($id, (string) $all[0]->getId());
        self::assertSame(7, $all[0]->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_a_database_without_tables_is_built(): void
    {
        $this->dropAllTables();
        $session = self::getContainer()->get(DemoSession::class);

        // Nur lesen baut nichts auf.
        self::assertNull($session->findPlayer());
        self::assertFalse($session->schemaExists());

        $id = (string) $session->getOrCreatePlayer()->getId();

        $this->em->clear();
        $all = self::getContainer()->get(PlayerRepository::class)->findAll();
        self::assertCount(1, $all);
        self::assertSame($id, (string) $all[0]->getId());
        self::assertSame(900, $all[0]->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    #[DataProvider('outdatedSchemas')]
    public function test_an_outdated_save_is_reported_and_left_unchanged(string $sql, string $missing, string $read): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement($sql);
        $before = $this->dumpDatabase();

        try {
            $session->{$read}();
            self::fail('Der veraltete Spielstand muss gemeldet werden.');
        } catch (OutdatedSaveException $e) {
            self::assertStringContainsString('(fehlt: ' . $missing . ')', $e->getMessage());
            self::assertStringContainsString('--reset', $e->getMessage());
        }

        // Weder Zeilen noch Tabellen oder Spalten sind angefasst.
        self::assertSame($before, $this->dumpDatabase());
    }

    #[DataProvider('schemaChanges')]
    public function test_reset_rebuilds_an_outdated_save(string $sql): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $oldId = $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement($sql);

        $newId = (string) $session->reset()->getId();

        self::assertNotSame($oldId, $newId);
        $this->em->clear();
        // Wirft, falls nach dem Reset noch etwas am Schema fehlt.
        $player = $session->findPlayer();
        self::assertNotNull($player);
        self::assertSame($newId, (string) $player->getId());
        self::assertSame(900, $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function schemaChanges(): iterable
    {
        yield 'missing column' => ['ALTER TABLE players DROP COLUMN background', 'players.background'];
        yield 'missing table' => ['DROP TABLE player_research', 'player_research'];
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function outdatedSchemas(): iterable
    {
        foreach (self::schemaChanges() as $name => [$sql, $missing]) {
            foreach (['findPlayer', 'getOrCreatePlayer'] as $read) {
                yield $name . ', ' . $read => [$sql, $missing, $read];
            }
        }
    }

    public function test_a_missing_world_clock_is_added_instead_of_reported(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $id = $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement('DROP TABLE world_clock');

        $player = $session->getOrCreatePlayer();

        self::assertSame($id, (string) $player->getId());
        self::assertSame(7, $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertTrue($this->em->getConnection()->createSchemaManager()->tablesExist(['world_clock']));
    }

    public function test_a_save_from_before_209_starts_counting_on_load_without_a_flood_of_ticks(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $id = $this->createSaveWithChangedStock($session);
        $this->em->getConnection()->executeStatement('DROP TABLE world_ticks');
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        // Der Spielstand ist alt und weit vorgespult.
        $clock->advanceSeconds(90 * 86_400);
        $store = self::getContainer()->get(WorldTickStore::class);

        $player = $session->getOrCreatePlayer();

        self::assertSame($id, (string) $player->getId());
        self::assertSame($clock->now()->getTimestamp(), $store->get()->startedAt);
        self::assertSame(0, $store->get()->lastTick);

        $result = self::getContainer()->get(TimeAdvanceService::class)->advance($player->getId(), 900);
        self::assertSame([1, 0], [$result->ticksProcessed, $result->ticksPending]);

        // Erneutes Laden setzt die Zählung nicht zurück.
        $session->findPlayer();
        self::assertSame(1, $store->get()->lastTick);
    }

    public function test_small_transporters_built_before_329_get_the_larger_hold(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $home = $session->getOrCreatePlayer()->getPlanets()->first();
        $small = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $other = new Ship(ShipId::generate(), ShipType::GENERIC, 20, cargoVolumeCapacity: 100);
        foreach ([$small, $other] as $ship) {
            $ship->setPlanet($home);
            $this->em->persist($ship);
        }
        $this->em->flush();
        [$smallId, $otherId] = [$small->getId(), $other->getId()];
        $this->em->clear();

        // Ein zweites Laden ändert nichts mehr
        foreach ([1, 2] as $load) {
            self::assertNotNull($session->findPlayer());
            $this->em->clear();
            self::assertSame(200, $this->em->find(Ship::class, $smallId)->getCargoVolumeCapacity(), "Laden $load");
            self::assertSame(100, $this->em->find(Ship::class, $otherId)->getCargoVolumeCapacity(), "Laden $load");
        }
    }

    public function test_missing_ship_columns_from_before_213_are_added_and_filled(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $colony = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($colony);
        $this->em->persist($colony);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $ship->setPlanet($colony);
        $ship->loadPopCargo(4);
        $this->em->persist($ship);
        $this->em->flush();
        $playerId = (string) $player->getId();
        [$shipId, $homeId] = [$ship->getId(), (string) $home->getId()];
        $this->em->clear();
        $this->rebuildShipsAsBefore213();

        $loaded = $session->getOrCreatePlayer();

        self::assertSame($playerId, (string) $loaded->getId());
        $ship = $this->em->find(Ship::class, $shipId);
        self::assertSame($homeId, (string) $ship->getHomePlanet()?->getId());
        self::assertSame([$homeId => 4], $ship->getCargo()->getPopOrigins());
        // Ein zweites Laden ändert nichts mehr
        self::assertNotNull($session->findPlayer());
    }

    public function test_upgraded_ships_keep_their_people_bound_where_213_expects_them(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        // Kolonie mit Werft: ein dort liegendes Schiff wurde vermutlich dort gebaut.
        $colony = Planet::generatePlanet(PlanetId::generate());
        $yard = Building::createNewBuilding(BuildingType::SHIPYARD);
        $yard->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $colony->addBuilding($yard);
        $player->claimPlanet($colony);
        $this->em->persist($colony);

        $atColony = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $atColony->setPlanet($colony);
        $travelling = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $travelling->loadPopCargo(4);
        $atHome = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $atHome->setPlanet($home);
        $atHome->loadPopCargo(6);
        // Stand vor 213: die Passagiere sind am Startplaneten gebunden.
        $home->getPopulation()->assign(10);
        foreach ([$atColony, $travelling, $atHome] as $ship) {
            $this->em->persist($ship);
        }
        $this->em->flush();
        [$homeId, $colonyId] = [(string) $home->getId(), (string) $colony->getId()];
        $total = $home->getPopulation()->getTotal();
        $this->em->clear();
        $this->rebuildShipsAsBefore213();

        $session->getOrCreatePlayer();
        $this->em->clear();

        $homeOf = fn (Ship $ship): string => (string) $this->em->find(Ship::class, $ship->getId())->getHomePlanet()?->getId();
        self::assertSame($colonyId, $homeOf($atColony));
        self::assertSame($homeId, $homeOf($travelling));
        self::assertSame($homeId, $homeOf($atHome));
        self::assertSame([], $this->em->find(Ship::class, $atColony->getId())->getCargo()->getPopOrigins());
        self::assertSame(
            [$homeId => 4],
            $this->em->find(Ship::class, $travelling->getId())->getCargo()->getPopOrigins(),
        );

        // Entladen zu Hause nach dem Upgrade: frei, aber nicht verdoppelt.
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new UnloadCargoCommand($atHome->getId(), popCount: 6));
        $this->em->clear();
        $population = $this->em->find(Planet::class, new PlanetId($homeId))->getPopulation();
        self::assertSame([$total, 4], [$population->getTotal(), $population->getAssigned()]);
    }

    public function test_upgraded_passengers_stay_unbound_when_they_may_come_from_a_station(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $this->em->persist(new SpaceStation(PoiId::generate(), $home->getSolarSystem(), $player));
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $ship->setPlanet($home);
        $ship->loadPopCargo(6);
        // Arbeitskräfte eines Gebäudes, keine Passagiere.
        $home->getPopulation()->assign(10);
        $this->em->persist($ship);
        $this->em->flush();
        [$homeId, $total] = [$home->getId(), $home->getPopulation()->getTotal()];
        $this->em->clear();
        $this->rebuildShipsAsBefore213();

        $session->getOrCreatePlayer();
        $this->em->clear();

        $loaded = $this->em->find(Ship::class, $ship->getId());
        self::assertSame((string) $homeId, (string) $loaded->getHomePlanet()?->getId());
        self::assertSame([], $loaded->getCargo()->getPopOrigins());
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new UnloadCargoCommand($ship->getId(), popCount: 6));
        $this->em->clear();
        $population = $this->em->find(Planet::class, $homeId)->getPopulation();
        self::assertSame([$total + 6, 10], [$population->getTotal(), $population->getAssigned()]);
    }

    public function test_save_with_warehouses_from_before_257_loads_without_losing_stocks(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $depot = Building::createNewBuilding(BuildingType::DEPOT);
        $depot->setLevel(3);
        $depot->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $planet->addBuilding($depot);
        // Im gemeinsamen Lager möglich, für die Lagerarten zu viel
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(6000);
        $planet->getResource(ResourceType::WATER)->setAmount(4000);
        $planet->getResource(ResourceType::IRON_BAR)->setAmount(2000);
        $this->em->flush();
        [$planetId, $depotId] = [$planet->getId(), $depot->getId()];
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement("UPDATE buildings SET type = 'warehouse' WHERE type = 'depot'");
        $connection->executeStatement('ALTER TABLE buildings DROP COLUMN storage_kinds');
        $connection->executeStatement('ALTER TABLE planets DROP COLUMN storage_limits');
        $connection->executeStatement('ALTER TABLE planets DROP COLUMN resettlement_wait_ticks');
        $stocks = $connection->fetchAllAssociative('SELECT * FROM resources ORDER BY id');
        self::assertNotSame([], $stocks);

        self::assertNotNull($session->findPlayer());
        $this->em->clear();

        self::assertSame($stocks, $connection->fetchAllAssociative('SELECT * FROM resources ORDER BY id'));
        $loaded = $this->em->find(Building::class, $depotId);
        self::assertSame(BuildingType::DEPOT, $loaded->getType());
        self::assertSame(3, $loaded->getLevel());
        self::assertSame([StorageKind::BULK, StorageKind::BULK, StorageKind::BULK], $loaded->getStorageKinds());
        $planet = $this->em->find(Planet::class, $planetId);
        // 5.000 Grundlager + 3 Stufen + HQ 2.500 + Eisenmine 250
        self::assertSame(10750, $planet->getStorageVolumeCapacity(StorageKind::BULK, new DateTimeImmutable()));
        self::assertSame(2100, $planet->getStorageVolumeCapacity(StorageKind::WATER_TANK));
        // T-357: Ohne gesetzte Werte gilt die Startaufteilung
        self::assertSame(55, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertFalse($planet->hasCustomStorageLimit(ResourceType::IRON_ORE));
        // Ein zweites Laden ändert nichts mehr
        self::assertNotNull($session->findPlayer());
        self::assertSame($stocks, $connection->fetchAllAssociative('SELECT * FROM resources ORDER BY id'));
    }

    public function test_save_from_before_260_gets_the_wait_column_and_the_dead_home_starts_waiting(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $planet->getPopulation()->kill($planet->getPopulation()->getTotal());
        $this->em->flush();
        [$playerId, $planetId] = [$player->getId(), $planet->getId()];
        $this->em->clear();
        $this->em->getConnection()->executeStatement('ALTER TABLE planets DROP COLUMN resettlement_wait_ticks');

        self::assertNotNull($session->findPlayer());
        $this->em->clear();
        self::assertSame(0, $this->em->find(Planet::class, $planetId)->getResettlementWaitTicks());

        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, 900);
        $this->em->clear();
        self::assertSame(1, $this->em->find(Planet::class, $planetId)->getResettlementWaitTicks());
    }

    public function test_tables_without_a_player_are_filled_and_keep_their_rows(): void
    {
        // Ein Neuaufbau würde die Uhr-Zeile verwerfen und den Namen neu säen.
        $connection = $this->em->getConnection();
        $connection->executeStatement('INSERT INTO world_clock (id, offset_seconds) VALUES (1, 4242)');
        $connection->executeStatement("UPDATE factions SET name = 'Eigener Name' WHERE slug = 'merchant_guild'");

        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();

        self::assertCount(1, self::getContainer()->get(PlayerRepository::class)->findAll());
        self::assertSame(4242, (int) $connection->fetchOne('SELECT offset_seconds FROM world_clock'));
        self::assertSame(
            'Eigener Name',
            $connection->fetchOne("SELECT name FROM factions WHERE slug = 'merchant_guild'"),
        );
    }

    #[DataProvider('forbiddenEnvironments')]
    public function test_reset_outside_demo_and_test_throws_before_touching_the_database(string $env): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method(self::anything());
        $players = $this->createMock(PlayerRepository::class);
        $players->expects(self::never())->method(self::anything());
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->expects(self::never())->method(self::anything());

        $session = new DemoSession(
            $em,
            $players,
            $this->createMock(SolarSystemRepository::class),
            $this->createMock(PoiRepository::class),
            self::getContainer()->get(FactionSeedService::class),
            $bus,
            self::getContainer()->get(ClockInterface::class),
            self::getContainer()->get(WorldTickStore::class),
            new HomeSystemPlanetService(),
            self::getContainer()->get(SystemPlacementService::class),
            self::getContainer()->get(PlanetOrbitService::class),
            self::getContainer()->get(FlightPlanner::class),
            self::getContainer()->get(FlatWorkerUpgrade::class),
            $env,
            self::getContainer()->get(ConstructionCompletionService::class),
            new RequestStack(),
            new PopulationConsumptionConfig(),
            self::getContainer()->get(ColonyRuinService::class),
            new PirateNestPlacement(),
        );

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($env);
        $session->reset();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenEnvironments(): iterable
    {
        yield 'dev' => ['dev'];
        yield 'prod' => ['prod'];
    }

    /**
     * Spielstand mit 7 Eisenerz; ein Neuaufbau hätte wieder 900 und eine neue ID.
     */
    private function createSaveWithChangedStock(DemoSession $session): string
    {
        $player = $session->getOrCreatePlayer();
        $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $id = (string) $player->getId();
        $this->em->clear();

        return $id;
    }

    /**
     * SQLite kann eine Spalte mit Fremdschlüssel nicht einzeln löschen: Tabelle mit dem alten Schema neu anlegen.
     */
    private function rebuildShipsAsBefore213(): void
    {
        $connection = $this->em->getConnection();
        $table = (new SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata())
            ->getTable('ships');
        foreach ($table->getForeignKeys() as $name => $key) {
            if ($key->getLocalColumns() === ['home_planet_id']) {
                $table->removeForeignKey($name);
            }
        }
        foreach ($table->getIndexes() as $name => $index) {
            if ($index->getColumns() === ['home_planet_id']) {
                $table->dropIndex($name);
            }
        }
        $table->dropColumn('home_planet_id');
        $table->dropColumn('cargo_pop_origins');
        $columns = implode(', ', array_map(static fn ($column): string => $column->getName(), $table->getColumns()));

        $connection->executeStatement(sprintf('CREATE TEMPORARY TABLE ships_copy AS SELECT %s FROM ships', $columns));
        $connection->executeStatement('DROP TABLE ships');
        foreach ($connection->getDatabasePlatform()->getCreateTableSQL($table) as $sql) {
            $connection->executeStatement($sql);
        }
        $connection->executeStatement(sprintf('INSERT INTO ships (%1$s) SELECT %1$s FROM ships_copy', $columns));
        $connection->executeStatement('DROP TABLE ships_copy');
    }

    private function dropAllTables(): void
    {
        (new SchemaTool($this->em))->dropSchema($this->em->getMetadataFactory()->getAllMetadata());
        $this->em->clear();
    }

    /**
     * @return array<string, array{columns: list<string>, rows: list<array<string, mixed>>}>
     */
    private function dumpDatabase(): array
    {
        $connection = $this->em->getConnection();
        $schemaManager = $connection->createSchemaManager();
        $tables = $schemaManager->listTableNames();
        sort($tables);

        $dump = [];
        foreach ($tables as $table) {
            $dump[$table] = [
                'columns' => array_keys($schemaManager->listTableColumns($table)),
                'rows' => $connection->fetchAllAssociative(sprintf('SELECT * FROM %s ORDER BY rowid', $table)),
            ];
        }

        return $dump;
    }
}
