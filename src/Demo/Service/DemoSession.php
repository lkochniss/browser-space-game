<?php

declare(strict_types=1);

namespace App\Demo\Service;

use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Model\WorldClock;
use App\Demo\Exception\OutdatedSaveException;
use App\Discovery\Service\ExploredSystemsUpgrade;
use App\Faction\Service\FactionSeedService;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\ValueObject\ColonyFlight;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\Service\ColonyRuinService;
use App\Planet\Service\HomeSystemPlanetService;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\FieldRespawn;
use App\POI\Model\Wormhole;
use App\POI\Repository\PoiRepository;
use App\POI\Service\PirateNestPlacement;
use App\POI\ValueObject\PoiId;
use App\Governor\Model\GovernorPost;
use App\Building\Model\BuildOrder;
use App\Research\Model\QueuedResearch;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\ResourceProductionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\Service\PlanetOrbitService;
use App\SolarSystem\Service\SystemPlacementService;
use App\SolarSystem\ValueObject\ClusterKind;
use App\Stargate\Model\Stargate;
use App\Tick\Model\WorldTicks;
use App\Tick\Service\ConstructionCompletionService;
use App\Tick\Service\WorldTickStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * T-198: Demo-Einstieg für Konsole und Web. Nur hier steht, welcher Spieler
 * gespielt wird; alle anderen Services bekommen die Spieler-ID.
 */
readonly class DemoSession
{
    /** T-213: Spalten von `ships`, die Spielständen von vorher fehlen dürfen. */
    private const ADDED_SHIP_COLUMNS = [
        'home_planet_id' => 'CHAR(36)',
        'cargo_pop_origins' => 'CLOB',
    ];

    /** T-293, T-294, T-295, T-405: Spalten je Tabelle, die leer bleiben oder danach gefüllt werden. */
    private const ADDED_NULL_COLUMNS = [
        'ships' => ['repair_finished_at' => 'DATETIME', 'colony_supplies' => 'CLOB', 'population_bound' => 'INTEGER', 'shuttle_field_id' => 'VARCHAR(36)', 'shuttle_planet_id' => 'VARCHAR(36)', 'salvage_amount_left' => 'INTEGER', 'salvage_until' => 'DATETIME'],
        'fleets' => [
            'colony_flight' => 'VARCHAR(16)',
            self::DRIVES_MARKER => 'INTEGER',
            'route_destination_id' => 'CHAR(36)',
            'route_leg' => 'INTEGER',
            'route_legs' => 'INTEGER',
            'route_full_tank' => 'BOOLEAN',
            self::RIM_MARKER => 'CHAR(36)',
            'target_rim_id' => 'CHAR(36)',
            'route_rim_id' => 'CHAR(36)',
            'route_stops' => 'CLOB',
            'route_changed' => 'BOOLEAN',
            'return_supplies' => 'INTEGER',
            'stranded_since' => 'DATETIME',
        ],
        'planets' => ['orbit' => 'INTEGER', self::OXYGEN_MARKER => 'INTEGER'],
        'player_system_discoveries' => [self::EXPLORED_MARKER => 'DATETIME'],
        'probes' => ['target_system_id' => 'CHAR(36)', 'launched_by_id' => 'CHAR(36)', 'arrives_at' => 'DATETIME'],
        'solar_systems' => ['position_x' => 'INTEGER', 'position_y' => 'INTEGER', 'gate_system_id' => 'CHAR(36)'],
        'pois' => [self::NEST_MARKER => 'VARCHAR(16)', 'nest_returns_at' => 'DATETIME'],
        'battles' => ['defender_nest_id' => 'CHAR(36)'],
    ];

    /** T-074: Fehlt diese Spalte von `pois`, ist der Spielstand älter als die Piratennester. */
    private const NEST_MARKER = 'nest_strength';

    /** T-295: Fehlt diese Spalte von `fleets`, ist der Spielstand älter als die beiden Antriebe. */
    private const DRIVES_MARKER = 'consumption_permille';

    /** T-333: Fehlt diese Spalte von `fleets`, ist der Spielstand älter als die Wege zu den Systemrändern. */
    private const RIM_MARKER = 'origin_rim_id';

    /** T-338: Fehlt diese Spalte von `planets`, ist der Spielstand älter als der Sauerstoffverbrauch der Bevölkerung. */
    private const OXYGEN_MARKER = 'oxygen_grant';

    /** T-363: Fehlt diese Spalte von `player_system_discoveries`, unterschied der Spielstand noch nicht zwischen entdeckt und erkundet. */
    private const EXPLORED_MARKER = 'explored_at';

    /** T-361: Fehlt diese Spalte von `planets`, blieben ausgestorbene Kolonien bisher im Besitz ihres Spielers. */
    private const RUIN_MARKER = 'ruined_at';

    /** T-257: Spalten von `buildings`, die Spielständen von vorher fehlen dürfen. */
    private const ADDED_BUILDING_COLUMNS = [
        'storage_kinds' => 'CLOB',
        'demolish_at' => 'DATETIME',
        'paid_levels' => 'INTEGER',
        'condition_percent' => 'INTEGER',
    ];

    /** T-257, T-260: Spalten von `planets`, die Spielständen von vorher fehlen dürfen. */
    private const ADDED_PLANET_COLUMNS = [
        'storage_limits' => 'CLOB',
        'resettlement_wait_ticks' => 'INTEGER',
        self::RUIN_MARKER => 'DATETIME',
        'ruin_days' => 'INTEGER',
    ];

    /** T-312, T-240, T-290, T-341, T-353, T-349: Spalten von `trade_routes`, die Spielständen von vorher fehlen dürfen, samt Vorgabe. */
    private const ADDED_TRADE_ROUTE_COLUMNS = [
        'resend_fleet' => 'BOOLEAN NOT NULL DEFAULT 0',
        'single_trip' => 'BOOLEAN NOT NULL DEFAULT 0',
        'pause_reason' => 'VARCHAR(32) DEFAULT NULL',
        'outbound_delivered' => 'BOOLEAN NOT NULL DEFAULT 0',
        'outbound_goods' => "CLOB NOT NULL DEFAULT '[]'",
        'return_goods' => "CLOB NOT NULL DEFAULT '[]'",
        'last_departure_at' => 'DATETIME DEFAULT NULL',
        'daily' => 'CLOB DEFAULT NULL',
    ];

    /** T-349: Spalten von `governor_posts`, die Spielständen von vorher fehlen dürfen. */
    private const ADDED_GOVERNOR_POST_COLUMNS = ['task' => 'CLOB'];

    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $playerRepository,
        private SolarSystemRepository $solarSystemRepository,
        private PoiRepository $poiRepository,
        private FactionSeedService $factionSeed,
        private CommandBusInterface $bus,
        private ClockInterface $clock,
        private WorldTickStore $tickStore,
        private HomeSystemPlanetService $homeSystemPlanets,
        private SystemPlacementService $placement,
        private PlanetOrbitService $orbits,
        private FlightPlanner $flights,
        private FlatWorkerUpgrade $flatWorkers,
        #[Autowire('%kernel.environment%')]
        private string $kernelEnv,
        private ConstructionCompletionService $construction,
        private RequestStack $requests,
        private PopulationConsumptionConfig $consumption,
        private ColonyRuinService $ruins,
        private PirateNestPlacement $nests,
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    /**
     * T-250: Legt den Spieler an, wenn es nachweislich keinen gibt. Verworfen wird
     * dabei nie etwas: ohne Tabellen wird aufgebaut, mit Tabellen nur befüllt.
     */
    public function getOrCreatePlayer(): Player
    {
        $player = $this->findPlayer();
        if ($player !== null) {
            return $player;
        }

        // Nie über reset(): legt gleichzeitig ein anderer Prozess das Schema an, scheitert
        // createSchema(), statt den neuen Spielstand zu verwerfen.
        if (!$this->schemaExists()) {
            $this->assertMayChangeSchema();
            (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        }

        return $this->populate();
    }

    /**
     * Der Demo-Spieler, oder NULL ohne Tabellen bzw. ohne Spieler.
     * Lesefehler werden durchgereicht.
     *
     * @throws OutdatedSaveException
     */
    public function findPlayer(): ?Player
    {
        if (!$this->schemaExists()) {
            return null;
        }
        $this->assertSchemaIsCurrent();
        $this->addMissingWorldClock();
        $this->addMissingWorldTicks();
        $this->addMissingBuildQueue();
        $this->addMissingShipColumns();
        $this->enlargeSmallTransporters();
        $this->addMissingBuildingColumns();
        $needsRuins = $this->mayChangeSchema() && $this->missingColumns('planets', [self::RUIN_MARKER => '']) !== [];
        $this->addMissingPlanetColumns();
        $this->addMissingTradeRouteColumns();
        $upgrade = function (): void {
            $this->addMissingNullColumns();
            $this->addMissingHomeSystemPlanets();
            $this->addMissingHomeUranium();
            $this->addMissingTypeDeposits();
            $this->addMissingSystemPositions();
            $this->addMissingOrbits();
        };
        $needsTanks = $this->mayChangeSchema() && $this->missingColumns('fleets', [self::DRIVES_MARKER => '', self::RIM_MARKER => '']) !== [];
        $needsOxygen = $this->mayChangeSchema() && $this->missingColumns('planets', [self::OXYGEN_MARKER => '']) !== [];
        $needsExploration = $this->mayChangeSchema() && $this->missingColumns('player_system_discoveries', [self::EXPLORED_MARKER => '']) !== [];
        $needsNests = $this->mayChangeSchema() && $this->missingColumns('pois', [self::NEST_MARKER => '']) !== [];
        if ($needsTanks || $needsOxygen || $needsExploration || $needsNests) {
            // Spalten und Vorräte gemeinsam, sonst blieben sie nach einem Abbruch aus.
            $this->em->getConnection()->transactional(function () use ($upgrade, $needsTanks, $needsOxygen, $needsExploration, $needsNests): void {
                // T-338: Hat ein gleichzeitiger Aufruf die Spalte inzwischen angelegt, gibt es keinen zweiten Vorrat.
                $needsOxygen = $needsOxygen && $this->missingColumns('planets', [self::OXYGEN_MARKER => '']) !== [];
                $upgrade();
                if ($needsTanks) {
                    $this->refillTanksAwayFromHome();
                }
                if ($needsOxygen) {
                    $this->grantOxygen();
                }
                if ($needsExploration) {
                    $this->markSystemsInUseExplored();
                }
                if ($needsNests) {
                    $this->addMissingPirateNests();
                }
            });
        } else {
            $upgrade();
        }
        $this->addMissingResearchQueue();
        $this->addMissingGovernorPosts();
        $this->addMissingStargates();
        $this->addMissingFieldRespawns();
        if ($needsRuins) {
            $this->abandonExtinctColonies();
        }

        $player = $this->playerRepository->findAll()[0] ?? null;
        if ($player !== null) {
            $this->completeConstruction($player);
        }

        return $player;
    }

    /**
     * T-313: Fertige Bauten wirken beim Laden. Im Web kommt der Hinweis auf verfallene Rohstoffe sofort
     * in die Meldungen: gebucht ist er auch, wenn die folgende Aktion scheitert. Die Konsole zeigt ihn selbst.
     */
    private function completeConstruction(Player $player): void
    {
        $this->construction->complete($player->getPlanets());

        $session = $this->requests->getCurrentRequest()?->getSession();
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return;
        }
        $systems = [];
        foreach ($player->getPlanets() as $planet) {
            $systems[(string) $planet->getId()] = $planet->getSolarSystem()?->getName();
        }
        foreach ($this->stock->pullOverflow() as $lost) {
            $session->getFlashBag()->add('info', sprintf(
                'Lager voll, Überschuss verfallen: %d %s (%s).',
                $lost->amount,
                $lost->resource->getLabel(),
                $systems[(string) $lost->planetId] ?? 'Unbekanntes System',
            ));
        }
    }

    /**
     * FALSE nur, wenn die Datenbank nachweislich keine Tabelle hat.
     */
    public function schemaExists(): bool
    {
        return $this->em->getConnection()->createSchemaManager()->listTableNames() !== [];
    }

    /**
     * T-169: Verwirft den ganzen Spielstand (Schema-Drop, auch den Uhr-Offset)
     * und legt Spieler, Galaxie und Startguthaben neu an.
     */
    public function reset(): Player
    {
        // reset() löscht alle Tabellen: nie auf einer dev- oder prod-Datenbank.
        $this->assertMayChangeSchema();

        // T-207: in einem Stück, der Hintergrundlauf sieht nie einen halben Spielstand und ein Fehler löscht nichts.
        return $this->em->getConnection()->transactional(function (): Player {
            $tool = new SchemaTool($this->em);
            $metadata = $this->em->getMetadataFactory()->getAllMetadata();
            if ($this->schemaExists()) {
                $tool->dropSchema($metadata);
            }
            $tool->createSchema($metadata);

            return $this->populate();
        });
    }

    /** T-207: Nur hier darf ein Spielstand angelegt, umgebaut oder verworfen werden. */
    public function isDemoEnvironment(): bool
    {
        return $this->mayChangeSchema();
    }

    /** T-207: Der Spieler ohne Nachrüsten und Bauabschluss, für das Protokoll nach einer Aktion. */
    public function peekPlayer(): ?Player
    {
        return $this->schemaExists() ? $this->playerRepository->findAll()[0] ?? null : null;
    }

    private function populate(): Player
    {
        $this->assertMayChangeSchema();
        $this->factionSeed->seed();

        $playerId = PlayerId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));

        $player = $this->playerRepository->find($playerId)
            ?? throw new PlayerNotFoundException($playerId);
        $this->applyDemoBuff($player);
        $this->ensureDemoGalaxyContent();
        $this->tickStore->start($this->clock->now());

        return $player;
    }

    private function assertMayChangeSchema(): void
    {
        if (!$this->mayChangeSchema()) {
            throw new LogicException(sprintf('Demo session must not run in env "%s".', $this->kernelEnv));
        }
    }

    private function mayChangeSchema(): bool
    {
        return in_array($this->kernelEnv, ['demo', 'test'], true);
    }

    /**
     * T-199: Spielstände von vorher haben keine Tabelle für die Weltuhr. Nachrüsten
     * statt zurücksetzen, der Offset beginnt bei 0.
     */
    private function addMissingWorldClock(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(WorldClock::class);
        if ($this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            return;
        }
        (new SchemaTool($this->em))->createSchema([$metadata]);
    }

    /**
     * T-209: Spielstände von vorher zählen ab dem ersten Laden. Für die Zeit davor gibt es keine
     * Ticks, sonst käme beim nächsten Vorspulen alles auf einmal.
     */
    private function addMissingWorldTicks(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(WorldTicks::class);
        if ($this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            return;
        }
        (new SchemaTool($this->em))->createSchema([$metadata]);
        $this->tickStore->start($this->clock->now());
    }

    /**
     * T-303, T-304: Fehlt die Tabelle der Warteschlange, ist der Spielstand auch älter als die gleichmäßig wachsenden
     * Arbeiter. Beides gemeinsam, sonst bliebe nach einem Abbruch das Freigeben aus.
     */
    private function addMissingResearchQueue(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(QueuedResearch::class);
        if ($this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            return;
        }
        $this->em->getConnection()->transactional(function () use ($metadata): void {
            (new SchemaTool($this->em))->createSchema([$metadata]);
            $this->flatWorkers->releaseSurplus();
            $this->em->flush();
        });
    }

    /** T-365: Ohne die Tabelle wartet noch kein Auftrag. Was nach alten Regeln gleichzeitig baut, läuft aus. */
    private function addMissingBuildQueue(): void
    {
        $metadata = $this->em->getClassMetadata(BuildOrder::class);
        if ($this->mayChangeSchema() && !$this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            (new SchemaTool($this->em))->createSchema([$metadata]);
        }
    }

    /** T-348: Ohne die Tabelle hat noch niemand einen Gouverneur eingesetzt. T-349: Ohne die Spalte hat keiner eine Aufgabe. */
    private function addMissingGovernorPosts(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(GovernorPost::class);
        $connection = $this->em->getConnection();
        if (!$connection->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            (new SchemaTool($this->em))->createSchema([$metadata]);

            return;
        }
        foreach ($this->missingColumns($metadata->getTableName(), self::ADDED_GOVERNOR_POST_COLUMNS) as $column => $type) {
            $connection->executeStatement(sprintf('ALTER TABLE %s ADD COLUMN %s %s DEFAULT NULL', $metadata->getTableName(), $column, $type));
        }
    }

    /** T-279: Ohne die Tabelle hat noch niemand das Sternentor begonnen. */
    private function addMissingStargates(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(Stargate::class);
        if (!$this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            (new SchemaTool($this->em))->createSchema([$metadata]);
        }
    }

    /** T-406: Ohne die Tabelle wartet noch kein Feld auf sein Neuentstehen. Früher leer geräumte Felder bleiben weg. */
    private function addMissingFieldRespawns(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(FieldRespawn::class);
        if (!$this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            (new SchemaTool($this->em))->createSchema([$metadata]);
        }
    }

    /**
     * T-213: Schiffe kannten vorher weder ihren Heimatplaneten noch die Herkunft der
     * Passagiere. Nachrüsten und füllen: Heimat ist der Liegeplatz, wenn dort eine Raumwerft
     * steht, sonst der Startplanet.
     *
     * Passagiere von Planeten waren dort gebunden, Passagiere von Stationen nirgends. Ohne
     * Station im Spielstand kommen alle von Planeten und gelten als an der Heimat gebunden.
     * Mit Station ist die Herkunft unbekannt: dann bleiben sie ungebunden, sonst stürben beim
     * Aussteigen zu Hause fremde Arbeitskräfte.
     */
    private function addMissingShipColumns(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $connection = $this->em->getConnection();
        $missing = $this->missingColumns('ships', self::ADDED_SHIP_COLUMNS);
        if ($missing === []) {
            return;
        }

        // Spalten und Inhalt gemeinsam, sonst bliebe nach einem Abbruch die Heimat leer.
        $connection->transactional(static function () use ($connection, $missing): void {
            foreach ($missing as $column => $type) {
                $connection->executeStatement(sprintf('ALTER TABLE ships ADD COLUMN %s %s DEFAULT NULL', $column, $type));
            }
            $connection->executeStatement(<<<'SQL'
                UPDATE ships SET home_planet_id = COALESCE(
                    (SELECT b.planet_id FROM buildings b WHERE b.planet_id = ships.planet_id AND b.type = 'shipyard' LIMIT 1),
                    (SELECT p.id FROM planets p WHERE p.is_home_planet = 1 LIMIT 1),
                    ships.planet_id
                ) WHERE home_planet_id IS NULL
                SQL);
            $connection->executeStatement(<<<'SQL'
                UPDATE ships SET cargo_pop_origins = json_object(home_planet_id, cargo_pop_count)
                WHERE cargo_pop_origins IS NULL AND cargo_pop_count > 0 AND home_planet_id IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM pois WHERE pois.type = 'station')
                SQL);
        });
    }

    /**
     * T-329: Der Laderaum steht am Schiff, vorher gebaute kleine Transporter haben noch 100 m³.
     * Schreibt nur, wenn es solche gibt.
     */
    private function enlargeSmallTransporters(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $connection = $this->em->getConnection();
        $old = "type = 'transport_small' AND cargo_volume_capacity = 100";
        if ($connection->fetchOne('SELECT 1 FROM ships WHERE ' . $old) !== false) {
            $connection->executeStatement('UPDATE ships SET cargo_volume_capacity = 200 WHERE ' . $old);
        }
    }

    /**
     * T-257: Aus dem Lagerhaus wird das Depot. Seine Stufen haben keine gewählte Lagerart und
     * zählen als Schüttgutlager. Bestände bleiben, auch wenn eine Lagerart damit überfüllt ist.
     */
    private function addMissingBuildingColumns(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }
        $missing = $this->missingColumns('buildings', self::ADDED_BUILDING_COLUMNS);
        if ($missing === []) {
            return;
        }

        $connection = $this->em->getConnection();
        $connection->transactional(static function () use ($connection, $missing): void {
            foreach ($missing as $column => $type) {
                $connection->executeStatement(sprintf('ALTER TABLE buildings ADD COLUMN %s %s DEFAULT NULL', $column, $type));
            }
            $connection->executeStatement("UPDATE buildings SET type = 'depot' WHERE type = 'warehouse'");
        });
    }

    /**
     * T-257, T-260: Ohne Eintrag gelten die Vorgaben für die Lagergrenzen, die Wartezeit beginnt bei 0.
     */
    private function addMissingPlanetColumns(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }
        foreach ($this->missingColumns('planets', self::ADDED_PLANET_COLUMNS) as $column => $type) {
            $this->em->getConnection()->executeStatement(
                sprintf('ALTER TABLE planets ADD COLUMN %s %s DEFAULT NULL', $column, $type),
            );
        }
    }

    /** T-312: Vorhandene Routen beginnen mit der Vorgabe, keine schickt ihre Flotte nach. */
    private function addMissingTradeRouteColumns(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }
        $missing = $this->missingColumns('trade_routes', self::ADDED_TRADE_ROUTE_COLUMNS);
        if ($missing === []) {
            return;
        }

        $connection = $this->em->getConnection();
        // Spalten und Inhalt gemeinsam, sonst führe eine Route nach einem Abbruch ohne Waren weiter.
        $connection->transactional(function () use ($connection, $missing): void {
            foreach ($missing as $column => $definition) {
                $connection->executeStatement(sprintf('ALTER TABLE trade_routes ADD COLUMN %s %s', $column, $definition));
            }
            if (isset($missing['single_trip'])) {
                // T-240: Laufende Einzelfahrten behalten ihren Modus.
                $connection->executeStatement("UPDATE trade_routes SET single_trip = 1 WHERE status = 'single_trip'");
            }
            $fixed = ['outbound_resource' => '', 'outbound_qty' => '', 'return_resource' => '', 'return_qty' => ''];
            if (isset($missing['outbound_goods']) && $this->missingColumns('trade_routes', $fixed) === []) {
                // T-341: Aus der festen Menge wird die Zielmenge. Die alten Spalten müssen weg: ohne Vorgabe ließe sich keine Route anlegen.
                $connection->executeStatement(<<<'SQL'
                    UPDATE trade_routes SET
                        outbound_goods = json_array(json_object('resource', outbound_resource, 'target', outbound_qty, 'reserve', 0)),
                        return_goods = CASE WHEN return_resource IS NULL OR return_qty IS NULL THEN '[]'
                            ELSE json_array(json_object('resource', return_resource, 'target', return_qty, 'reserve', 0)) END
                    SQL);
                foreach (array_keys($fixed) as $column) {
                    $connection->executeStatement(sprintf('ALTER TABLE trade_routes DROP COLUMN %s', $column));
                }
            }
        });
    }

    private function addMissingNullColumns(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }
        foreach (self::ADDED_NULL_COLUMNS as $table => $columns) {
            foreach ($this->missingColumns($table, $columns) as $column => $type) {
                $this->em->getConnection()->executeStatement(
                    sprintf('ALTER TABLE %s ADD COLUMN %s %s DEFAULT NULL', $table, $column, $type),
                );
            }
        }
    }

    /** T-292: Einmal je Heimatplanet. Auch ein leeres Vorkommen bleibt als Zeile stehen und zählt. */
    private function addMissingHomeUranium(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $changed = false;
        foreach ($this->em->getRepository(Planet::class)->findBy(['isHomePlanet' => true]) as $home) {
            $hasUranium = $home->getResourceDeposits()->exists(
                static fn (int $key, ResourceDeposit $deposit): bool => $deposit->getResourceType() === ResourceType::URANIUM_ORE,
            );
            if (!$hasUranium) {
                $amount = (new ResourceProductionConfig())->getSmallDepositAmount(ResourceType::URANIUM_ORE);
                $this->stock->createDeposit($home, ResourceType::URANIUM_ORE, $amount);
                $changed = true;
            }
        }
        if ($changed) {
            $this->em->flush();
        }
    }

    /**
     * T-339: Neue Vorkommen je Planetentyp, einmal je Planet. Auch ein leeres Vorkommen bleibt als Zeile stehen
     * und zählt. Der Startplanet hat seine eigene Ausstattung.
     */
    private function addMissingTypeDeposits(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $changed = false;
        foreach ([
            [PlanetType::TERRAN, PlanetType::TERRAN->getSmallDepositResources()],
            [PlanetType::OCEAN, [ResourceType::PLASTIC_RESIN]],
            [PlanetType::ICE, [ResourceType::TRITIUM_ORE]],
            [PlanetType::VOLCANIC, [ResourceType::TRITIUM_ORE]],
        ] as [$type, $resources]) {
            foreach ($resources as $resource) {
                /** @var list<Planet> $planets */
                $planets = $this->em->createQuery(sprintf(
                    'SELECT p FROM %s p WHERE p.isHomePlanet = false AND p.type = :type AND NOT EXISTS
                        (SELECT d.id FROM %s d WHERE d.planet = p AND d.resourceType = :resource)',
                    Planet::class,
                    ResourceDeposit::class,
                ))->setParameters(['type' => $type->value, 'resource' => $resource->value])->getResult();
                foreach ($planets as $planet) {
                    $this->stock->createDeposit($planet, $resource, $type->generateDeposits($planet->getSize())[$resource->value]);
                    $changed = true;
                }
            }
        }
        if ($changed) {
            $this->em->flush();
        }
    }

    /** T-293: Spielstände von vorher kennen keine Karte. */
    private function addMissingSystemPositions(): void
    {
        if (!$this->mayChangeSchema() || $this->solarSystemRepository->findOneBy(['positionX' => null]) === null) {
            return;
        }

        $visited = [];
        foreach ($this->em->getRepository(Ship::class)->findAll() as $ship) {
            foreach ([$ship->getPlanet(), $ship->getFleet()?->getTargetPlanet()] as $planet) {
                $visited[] = (string) $planet?->getSolarSystem()?->getId();
            }
        }
        $this->placement->placeMissing($visited);
    }

    /** T-333: Nach den Planeten des Heimatsystems, die können hier erst entstehen. */
    private function addMissingOrbits(): void
    {
        if (!$this->mayChangeSchema() || $this->em->getRepository(Planet::class)->findOneBy(['orbit' => null]) === null) {
            return;
        }

        $changed = false;
        foreach ($this->solarSystemRepository->findAll() as $system) {
            $changed = $this->orbits->distribute($system) || $changed;
        }
        if ($changed) {
            $this->em->flush();
        }
    }

    /**
     * T-295, T-333: Einmal je Änderung. Der Heimweg ist seit den Entfernungen (T-293) und den Wegen zum Rand länger, als Schiffe an fremden
     * und freien Planeten beim Abflug getankt haben. Schiffe auf dem Weg dorthin bekommen den Rest des Flugs dazu.
     */
    private function refillTanksAwayFromHome(): void
    {
        foreach ($this->em->getRepository(Ship::class)->findAll() as $ship) {
            $fleet = $ship->getFleet();
            try {
                if ($fleet?->isInTransit() !== true) {
                    $this->stock->grantTank($ship, $this->flights->reserveOf($ship));
                    continue;
                }
                $target = $fleet->getTargetPlanet();
                $arrival = $fleet->getArrivedAt();
                // Ein Kolonieschiff kehrt auch mit leerem Tank um.
                if ($target === null || $arrival === null || $fleet->getColonyFlight() !== null) {
                    continue;
                }
                $home = $this->flights->suppliesHome($target, $fleet->getPlayer(), $fleet->getMinSpeed());
                if ($home > 0) {
                    $this->stock->grantTank($ship, $fleet->getUsedSupplies($arrival) + $home);
                }
            } catch (InterSystemTravelLockedException) {
                // Ohne Hyperraum-Antrieb gibt es keinen Heimweg.
            }
        }
        $this->em->flush();
    }

    /**
     * T-338: Einmal je Spielstand. Kolonien ohne Atemluft und Kolonieschiffe auf dem Weg dorthin bekommen den Sauerstoff, den eine
     * Gründung heute mitbringt: ohne ihn stürbe die Bevölkerung ab dem nächsten Tick.
     */
    private function grantOxygen(): void
    {
        $needOf = function (Planet $planet): int {
            $demand = $this->consumption->getDemandPerTick(ResourceType::OXYGEN, $planet->getType(), $planet->getPopulation()->getCap());

            return $demand * ColonizePlanetCommandService::PROVISION_TICKS;
        };
        foreach ($this->em->getRepository(Planet::class)->findAll() as $planet) {
            $amount = $planet->getPlayer() === null ? 0 : $needOf($planet);
            if ($amount > 0) {
                $this->stock->grantStock($planet, ResourceType::OXYGEN, $amount);
                $planet->setOxygenGrant($amount);
            }
        }
        foreach ($this->em->getRepository(Fleet::class)->findBy(['colonyFlight' => ColonyFlight::OUTBOUND]) as $fleet) {
            $ship = $fleet->getColonyShip();
            $target = $fleet->getDestination();
            if ($ship !== null && $target instanceof Planet && $needOf($target) > 0) {
                $this->stock->grantColonySupplies($ship, ResourceType::OXYGEN, $needOf($target));
            }
        }
        $this->em->flush();
    }

    /** T-363: Einmal je Spielstand. Sonst käme kein Schiff mehr zu Kolonien und Zielen, die der Spieler längst kennt. */
    private function markSystemsInUseExplored(): void
    {
        $connection = $this->em->getConnection();
        foreach (ExploredSystemsUpgrade::statements($connection, $this->clock->now()) as [$sql, $values]) {
            $connection->executeStatement($sql, $values);
        }
    }

    /**
     * T-361: Einmal je Spielstand, nach allen anderen Nachrüstungen. Der Verfall zählt ab jetzt, auch wenn noch ältere Ticks offen sind. Bricht
     * es ab, holt der nächste Welt-Tick es nach.
     */
    private function abandonExtinctColonies(): void
    {
        foreach ($this->playerRepository->findAll() as $player) {
            $this->ruins->abandonExtinct($player, $this->clock->now());
        }
    }

    /** T-074: Einmal je Spielstand, nach den Positionen auf der Karte. */
    private function addMissingPirateNests(): void
    {
        $startCluster = $this->solarSystemRepository->findInStartClusters();
        foreach ($this->em->getRepository(Planet::class)->findBy(['isHomePlanet' => true]) as $home) {
            if ($home->getSolarSystem() !== null) {
                $this->nests->placeWeak($home->getSolarSystem(), $startCluster);
            }
        }
        foreach ($this->solarSystemRepository->findAll() as $system) {
            if ($system->getCluster() === ClusterKind::OUTER) {
                $this->nests->placeStrong($system);
            }
        }
        $this->em->flush();
    }

    /** T-283: In Spielständen von vorher besteht das Heimatsystem nur aus dem Startplaneten. */
    private function addMissingHomeSystemPlanets(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $added = [];
        foreach ($this->em->getRepository(Planet::class)->findBy(['isHomePlanet' => true]) as $home) {
            $system = $home->getSolarSystem();
            if ($system !== null) {
                $added = [...$added, ...$this->homeSystemPlanets->fill($system)];
            }
        }
        if ($added === []) {
            return;
        }
        foreach ($added as $planet) {
            $this->em->persist($planet);
        }
        $this->em->flush();
    }

    /**
     * @param array<string, string> $added Spaltenname => SQL-Typ
     *
     * @return array<string, string> die davon fehlenden Spalten
     */
    private function missingColumns(string $table, array $added): array
    {
        $existing = array_map(
            static fn ($column): string => strtolower($column->getName()),
            $this->em->getConnection()->createSchemaManager()->listTableColumns($table),
        );

        return array_diff_key($added, array_flip($existing));
    }

    /**
     * T-250: Jede gemappte Tabelle und Spalte muss da sein. Nachgerüstet statt gemeldet
     * werden die Tabellen für Weltuhr, Welt-Ticks (T-209), Forschungs-Warteschlange (T-303), Bauschlange (T-365), Gouverneure (T-348), Sternentor (T-279) und neu entstehende Felder (T-406) und die Spalten aus T-213 (Schiffe), T-257 (Gebäude, Planeten), T-260 (Planeten), T-261 (Gebäude), T-293 (Systeme), T-294 (Schiffe, Flotten), T-295 (Flotten), T-307 (Flotten), T-312, T-240, T-290, T-341, T-349 (Handelsrouten), T-349 (Gouverneure), T-333 (Flotten, Planeten), T-358 (Flotten), T-363 (Entdeckungen, Sonden), T-074 (POIs, Kämpfe), T-338 (Planeten), T-370 (Systeme), T-392 (Schiffe) und T-361 (Planeten, Gebäude, Schiffe).
     *
     * @throws OutdatedSaveException
     */
    private function assertSchemaIsCurrent(): void
    {
        $schemaManager = $this->em->getConnection()->createSchemaManager();
        $existing = array_map(strtolower(...), $schemaManager->listTableNames());
        $expected = (new SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata());
        $addableColumns = $this->mayChangeSchema()
            ? [
                ...self::ADDED_NULL_COLUMNS,
                'ships' => [...self::ADDED_SHIP_COLUMNS, ...self::ADDED_NULL_COLUMNS['ships']],
                'buildings' => self::ADDED_BUILDING_COLUMNS,
                'planets' => [...self::ADDED_PLANET_COLUMNS, ...self::ADDED_NULL_COLUMNS['planets']],
                'trade_routes' => self::ADDED_TRADE_ROUTE_COLUMNS,
                'governor_posts' => self::ADDED_GOVERNOR_POST_COLUMNS,
            ]
            : [];
        $optional = [$this->em->getClassMetadata(WorldClock::class)->getTableName()];
        if ($this->mayChangeSchema()) {
            $optional[] = $this->em->getClassMetadata(WorldTicks::class)->getTableName();
            $optional[] = $this->em->getClassMetadata(QueuedResearch::class)->getTableName();
            $optional[] = $this->em->getClassMetadata(BuildOrder::class)->getTableName();
            $optional[] = $this->em->getClassMetadata(GovernorPost::class)->getTableName();
            $optional[] = $this->em->getClassMetadata(Stargate::class)->getTableName();
            $optional[] = $this->em->getClassMetadata(FieldRespawn::class)->getTableName();
        }

        $missing = [];
        foreach ($expected->getTables() as $table) {
            $name = $table->getName();
            if (!in_array(strtolower($name), $existing, true)) {
                if (!in_array($name, $optional, true)) {
                    $missing[] = $name;
                }
                continue;
            }

            $columns = [];
            foreach ($schemaManager->listTableColumns($name) as $column) {
                $columns[] = strtolower($column->getName());
            }
            foreach ($table->getColumns() as $column) {
                $addable = isset($addableColumns[$name][$column->getName()]);
                if (!$addable && !in_array(strtolower($column->getName()), $columns, true)) {
                    $missing[] = $name . '.' . $column->getName();
                }
            }
        }

        if ($missing !== []) {
            throw new OutdatedSaveException($missing);
        }
    }

    /**
     * T-082b/T-082e: Start-Planet bekommt einen Resource-Buff.
     * Gebäude (HQ, Hub, Eisenmine) kommen aus dem Claim.
     *
     * Day-1 soll flüssig spielbar sein: Tier-0-Bauten + erste Forschung möglich
     * ohne Mining-Tick abzuwarten + ohne Wasser/Nahrung-Sorge. Long-term-Survival
     * via T-097a Renewable-Producer.
     */
    private function applyDemoBuff(Player $player): void
    {
        $startPlanet = $player->getPlanets()->first();
        if ($startPlanet === false) {
            return;
        }

        // Das Guthaben muss je Lagerart ins Grundlager passen (T-213, T-257) und Platz für die
        // Förderung lassen: 3.100 von 5.000 m³ Schüttgut, 150 von 2.000 m³ Lagerhaus,
        // Sauerstoff 90 von 1.000 m³. Wasser und Nahrung kommen aus dem Claim (T-305).
        //   IRON_ORE    900 — drei Versorger, Labor und HQ L2
        //   COAL        300 — HQ L2 + HUB
        //   COPPER_ORE  200, SILICON 200, IRON_BAR 100 — Labor L2 und Raumschiffbau
        //   OXYGEN      300 — Tank der ersten Schiffe
        $targets = [
            ResourceType::IRON_ORE->value => 900,
            ResourceType::COAL->value => 300,
            ResourceType::COPPER_ORE->value => 200,
            ResourceType::SILICON->value => 200,
            ResourceType::IRON_BAR->value => 100,
            ResourceType::OXYGEN->value => 300,
        ];
        foreach ($targets as $value => $target) {
            $type = ResourceType::from($value);
            $missing = max(0, $target - $startPlanet->ensureResource($type)->getAmount());
            // T-357: Geschenkt, darum ohne Blick auf den Anteil. Ins Grundlager passt alles zusammen.
            $this->stock->grantStock($startPlanet, $type, $missing);
        }

        $this->em->flush();
    }

    /**
     * T-082b: garantiert mindestens 1 AsteroidField + 1 Wormhole-Pair in der
     * Galaxy (für Salvage- und Travel-Demo). Falls Galaxy-Init bereits welche
     * generiert hat, no-op.
     */
    private function ensureDemoGalaxyContent(): void
    {
        $systems = $this->solarSystemRepository->findAll();
        if (count($systems) < 2) {
            return;
        }

        $hasAsteroid = false;
        $hasWormhole = false;
        $hasDebris = false;
        foreach ($this->poiRepository->findAll() as $poi) {
            if ($poi instanceof AsteroidField) {
                $hasAsteroid = true;
            }
            if ($poi instanceof Wormhole) {
                $hasWormhole = true;
            }
            if ($poi instanceof DebrisField) {
                $hasDebris = true;
            }
        }

        if (!$hasAsteroid) {
            // Asteroid auf erstem System (= Heimat-System)
            $asteroid = new AsteroidField(
                id: PoiId::generate(),
                solarSystem: $systems[0],
                name: 'Demo Asteroid Belt',
                contents: [
                    ResourceType::IRON_ORE->value => 400_000,
                    ResourceType::COAL->value => 200_000,
                ],
            );
            $systems[0]->addPoi($asteroid);
            $this->em->persist($asteroid);
        }

        if (!$hasDebris) {
            // T-021: kleines DebrisField im Heim-System für Recycling-Demo
            $debris = new DebrisField(
                id: PoiId::generate(),
                solarSystem: $systems[0],
                name: 'Demo Schlachtfeld',
                contents: [
                    ResourceType::DEBRIS_LOW->value => 6,
                    ResourceType::DEBRIS_MEDIUM->value => 3,
                ],
            );
            $systems[0]->addPoi($debris);
            $this->em->persist($debris);
        }

        if (!$hasWormhole) {
            // Wormhole-Pair zwischen System 0 und letztem System
            $sysA = $systems[0];
            $sysB = $systems[count($systems) - 1];
            $whA = new Wormhole(
                id: PoiId::generate(),
                solarSystem: $sysA,
                name: sprintf('Wurmloch %s ↔ %s', $sysA->getName(), $sysB->getName()),
                requiredTechSlug: 'ftl_warp',
            );
            $whB = new Wormhole(
                id: PoiId::generate(),
                solarSystem: $sysB,
                name: sprintf('Wurmloch %s ↔ %s', $sysB->getName(), $sysA->getName()),
                requiredTechSlug: 'ftl_warp',
            );
            $whA->pairWith($whB);
            $sysA->addPoi($whA);
            $sysB->addPoi($whB);
            $this->em->persist($whA);
            $this->em->persist($whB);
        }

        $this->em->flush();
    }
}
