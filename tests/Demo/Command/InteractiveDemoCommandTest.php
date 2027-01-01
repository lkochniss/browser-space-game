<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\GameState\ValueObject\ObjectLabel;
use App\Planet\ValueObject\PlanetType;
use App\Planet\ValueObject\PlanetId;
use App\Building\Command\BuildBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Model\Planet;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Exception\OutdatedSaveException;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Smoke-Test Status, Tick Forward, Upgrade-Ablehnung und Start mit veraltetem Spielstand. Der Command wird mit kernelEnv "demo"
 * gebaut, läuft aber auf der In-Memory-DB und loggt in ein Temp-Verzeichnis.
 */
final class InteractiveDemoCommandTest extends IntegrationTestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/demo-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_status_and_tick_forward_run_through_the_menu(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $logger = new DemoActionLogger($this->tmpDir);

        $tester = new CommandTester($this->buildCommand($logger));
        $tester->setInputs(['Status', 'Zeit vorspulen', '+15 min', 'Beenden']);
        $exit = $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $exit);
        self::assertStringContainsString('Spielstand von Spieler', $output);
        self::assertStringContainsString(sprintf('Status — %s — Uhr: 2030-01-01 12:00:00', ObjectLabel::player($player)), $output);
        self::assertStringContainsString('Planeten: 1/5', $output);
        self::assertStringContainsString('Bevölkerung: 50/225 (gebunden 0)', $output);
        self::assertStringContainsString('Eisenerz=900', $output);
        self::assertStringContainsString('Hauptquartier Stufe 1 (fertig)', $output);
        self::assertStringContainsString('Bauschlange: baut 0/1, wartend 0/2', $output);
        self::assertStringContainsString('Bauplätze: 5/22', $output);
        self::assertStringContainsString('Strom: 75/17 (Quote 1.00)', $output);
        self::assertStringContainsString('Vorgespult um 900 s — Uhr: 2030-01-01 12:15:00 | Ticks: 1 |', $output);
        self::assertStringContainsString('Flotten angekommen: 0', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringNotContainsString('Log konnte nicht geschrieben werden', $output);
        self::assertEquals(new DateTimeImmutable('2030-01-01 12:15:00'), $clock->now());

        $entries = $logger->readLast(10);
        self::assertSame(['Status', 'Zeit vorspulen'], array_column($entries, 'action'));
        self::assertSame([true, true], array_column($entries, 'success'));
        self::assertSame(900, $entries[1]['params']['advance_seconds']);
    }

    public function test_status_shows_supply_warnings_per_good(): void
    {
        $planet = $this->startWithFoodStock(200);

        $output = $this->play(new DemoActionLogger($this->tmpDir), ['Status', 'Beenden']);

        self::assertStringContainsString('WARNUNG Wasser: Vorrat und Produktion reichen noch 60 Ticks.', $output);
        self::assertStringContainsString('WARNUNG Nahrung: Vorrat und Produktion reichen noch 40 Ticks.', $output);
        self::assertStringContainsString('WARNUNG Wasser: Die fertigen Versorger reichen nicht für die Wohnraum-Grenze.', $output);
        self::assertStringContainsString('WARNUNG Nahrung: Die fertigen Versorger reichen nicht für die Wohnraum-Grenze.', $output);
        self::assertSame(50, $planet->getPopulation()->getTotal());
    }

    public function test_tick_forward_shows_the_warnings_of_the_state_after_the_tick(): void
    {
        $planet = $this->startWithFoodStock(200);
        $where = sprintf('(Planet %s)', ObjectLabel::planetChoice($planet));

        // Ohne "Status": die Zeilen stammen vom Vorspulen. Danach 54 Einwohner (Bedarf 6).
        $output = $this->play(new DemoActionLogger($this->tmpDir), ['Zeit vorspulen', '+15 min', 'Beenden']);

        self::assertStringContainsString('WARNUNG Wasser ' . $where . ': Vorrat und Produktion reichen noch 49 Ticks.', $output);
        self::assertStringContainsString('WARNUNG Nahrung ' . $where . ': Vorrat und Produktion reichen noch 32 Ticks.', $output);
        self::assertStringContainsString('WARNUNG Wasser ' . $where . ': Die fertigen Versorger reichen nicht für die Wohnraum-Grenze.', $output);
    }

    public function test_the_console_shows_no_warning_for_a_supplied_planet(): void
    {
        $planet = $this->startWithFoodStock(300);
        foreach ([[BuildingType::WATER_RECLAIMER, 3], [BuildingType::AGRI_DOME, 2]] as [$type, $level]) {
            $building = new Building(\App\Building\ValueObject\BuildingId::generate(), $type, $level);
            $building->setFinishedAt(new DateTimeImmutable('2030-01-01 12:00:00'));
            $planet->addBuilding($building, new DateTimeImmutable('2030-01-01 12:00:00'));
        }
        $this->em->flush();

        $output = $this->play(
            new DemoActionLogger($this->tmpDir),
            ['Status', 'Zeit vorspulen', '+15 min', 'Beenden'],
        );

        self::assertStringContainsString('Vorgespult um 900 s', $output);
        self::assertStringNotContainsString('WARNUNG', $output);
    }

    private function startWithFoodStock(int $food): Planet
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $planet = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $planet->getResource(ResourceType::WATER)->setAmount(300);
        $planet->getResource(ResourceType::FOOD)->setAmount($food);
        $this->em->flush();

        return $planet;
    }

    public function test_upgrading_an_unfinished_building_queues_the_order(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planetId = $player->getPlanets()->first()->getId();
        $building = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER));
        $finishedAt = $building->getFinishedAt();
        $logger = new DemoActionLogger($this->tmpDir);

        $tester = new CommandTester($this->buildCommand($logger));
        $planet = $player->getPlanets()->first();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(900);
        $this->em->flush();
        $index = (string) ($planet->getBuildings()->indexOf($building) + 1);
        $tester->setInputs(['Gebäude ausbauen', $index, 'Status', 'Bauauftrag entfernen', '1', 'Beenden']);
        $exit = $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $exit);
        self::assertStringContainsString('noch im Bau', $output);
        self::assertStringContainsString('Ausbau eingereiht: Wasseraufbereitung Stufe 2', $output);
        self::assertStringContainsString('1. wartet: Ausbau Wasseraufbereitung Stufe 2', $output);
        self::assertStringContainsString('Auftrag entfernt: Ausbau Wasseraufbereitung Stufe 2', $output);
        $this->em->clear();
        $reloaded = $this->em->find(Building::class, $building->getId());
        self::assertSame(1, $reloaded->getLevel());
        self::assertEquals($finishedAt, $reloaded->getFinishedAt());
    }

    public function test_the_console_demolishes_a_building(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $depot = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::DEPOT, StorageKind::BULK));
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(99999);
        $label = sprintf('%s Stufe 1 [%s]', BuildingType::DEPOT->getLabel(), StorageKind::BULK->getLabel());

        $tester = new CommandTester($this->buildCommand(new DemoActionLogger($this->tmpDir)));
        $tester->setInputs(['Gebäude abreißen', $label, 'Status', 'Beenden']);
        $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertStringContainsString('Abriss gestartet: Depot', $output);
        self::assertStringContainsString('(Abriss läuft)', $output);
        $this->em->clear();
        self::assertNotNull($this->em->find(Building::class, $depot->getId())->getDemolishAt());
    }

    public function test_the_console_reports_once_what_a_full_storage_lost(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $planetId = $planet->getId();
        $building = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER));
        // Randvolles Lager: jede Erstattung verfällt ganz.
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(5000);
        $this->em->flush();
        $label = sprintf('%s Neubau', BuildingType::WATER_RECLAIMER->getLabel());
        $logger = new DemoActionLogger($this->tmpDir);

        $tester = new CommandTester($this->buildCommand($logger));
        $tester->setInputs(['Bau abbrechen', $label, 'Status', 'Beenden']);
        $exit = $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        $lost = sprintf('50 Eisenerz auf Planet %s', ObjectLabel::planetChoice($this->em->find(\App\Planet\Model\Planet::class, $planetId)));
        self::assertSame(0, $exit);
        self::assertSame(1, substr_count($output, 'Lager voll, Überschuss verfallen:'));
        self::assertStringContainsString('50 Eisenerz auf Planet', $output);
        $entries = $logger->readLast(10);
        self::assertSame([$lost], $entries[0]['params']['storage_overflow']);
        self::assertArrayNotHasKey('storage_overflow', $entries[1]['params']);
    }

    public function test_reset_option_discards_an_outdated_save(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $oldId = (string) $session->getOrCreatePlayer()->getId();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('ALTER TABLE players DROP COLUMN background');

        $tester = new CommandTester($this->buildCommand(new DemoActionLogger($this->tmpDir)));
        $tester->setInputs(['Beenden']);
        $exit = $tester->execute(['--reset' => true]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $exit);
        self::assertStringContainsString('Der Spielstand wird zurückgesetzt', $output);
        $this->em->clear();
        $player = $session->findPlayer();
        self::assertNotNull($player);
        self::assertNotSame($oldId, (string) $player->getId());
    }

    public function test_an_outdated_save_stops_the_command_without_reset(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $oldId = (string) $session->getOrCreatePlayer()->getId();
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE players DROP COLUMN background');

        $tester = new CommandTester($this->buildCommand(new DemoActionLogger($this->tmpDir)));
        try {
            $tester->execute([]);
            self::fail('Der veraltete Spielstand muss gemeldet werden.');
        } catch (OutdatedSaveException $e) {
            self::assertStringContainsString('--reset', $e->getMessage());
        }

        self::assertSame($oldId, $connection->fetchOne('SELECT id FROM players'));
    }

    public function test_status_shows_usage_per_kind_and_the_depot_asks_the_kind_on_build_and_upgrade(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planetId = $player->getPlanets()->first()->getId();
        $logger = new DemoActionLogger($this->tmpDir);

        $output = $this->play($logger, ['Status', 'Gebäude bauen', 'Depot', 'Wassertank', 'Status', 'Beenden']);

        self::assertStringContainsString(
            'Lager: Wassertank 1950/2100 m³, Gasbehälter 90/1000 m³, Kühllager 2340/2520 m³, Schüttgutlager 3100/7750 m³, Lagerhaus 150/2000 m³',
            $output,
        );
        self::assertStringContainsString('Lagerart (+1000 m³)', $output);
        self::assertStringContainsString('Depot Stufe 1 [Wassertank] (im Bau)', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertSame('water_tank', $logger->readLast(10)[1]['params']['storage_kind']);

        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(99999);
        $this->em->clear();
        $depot = null;
        foreach ($this->em->find(Planet::class, $planetId)->getBuildings() as $building) {
            if ($building->getType() === BuildingType::DEPOT) {
                $depot = $building;
            }
        }
        self::assertNotNull($depot);
        $label = (string) $depot->getId();

        $output = $this->play($logger, ['Gebäude ausbauen', $label, 'Gasbehälter', 'Status', 'Beenden']);

        self::assertStringContainsString('Lagerart (+1000 m³)', $output);
        self::assertStringContainsString('Wassertank 1950/3100 m³', $output);
        self::assertStringContainsString('Depot Stufe 2 [Wassertank, Gasbehälter] (im Bau)', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        $this->em->clear();
        self::assertSame(
            [StorageKind::WATER_TANK, StorageKind::GAS_TANK],
            $this->em->find(Building::class, $depot->getId())->getStorageKinds(),
        );
    }

    public function test_the_console_sets_a_storage_limit_and_shows_it(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planetId = $player->getPlanets()->first()->getId();

        $output = $this->play(
            new DemoActionLogger($this->tmpDir),
            ['Status', 'Lagergrenzen', 'Eisenbarren', '40', 'Status', 'Beenden'],
        );

        // T-357: Eisenerz startet mit 55 % von 7.750 m³ / 2 m³ = 2131, das Lagerhaus fasst 2.000 m³ zu 1,5 m³
        self::assertStringContainsString('Eisenerz 55 % (900/2131)', $output);
        self::assertStringContainsString('Eisenbarren 25 % (100/333)', $output);
        self::assertStringContainsString('Grenze in % von Lagerhaus (0-100)', $output);
        self::assertStringContainsString('Eisenbarren 40 % (100/533)', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        $this->em->clear();
        self::assertSame(40, $this->em->find(Planet::class, $planetId)->getStorageLimitPercent(ResourceType::IRON_BAR));
    }

    #[DataProvider('invalidLimitAnswers')]
    public function test_the_console_rejects_an_invalid_storage_limit(string $answer): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planetId = $player->getPlanets()->first()->getId();
        $logger = new DemoActionLogger($this->tmpDir);

        $output = $this->play($logger, ['Lagergrenzen', 'Eisenbarren', $answer, 'Beenden']);

        self::assertStringContainsString('[ERROR]', $output);
        self::assertStringContainsString('Eine Lagergrenze liegt zwischen 0 und 100 %.', $output);
        self::assertSame([false], array_column($logger->readLast(10), 'success'));
        $this->em->clear();
        self::assertSame(25, $this->em->find(Planet::class, $planetId)->getStorageLimitPercent(ResourceType::IRON_BAR));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLimitAnswers(): iterable
    {
        yield 'zu groß' => ['101'];
        yield 'negativ' => ['-1'];
        yield 'keine Zahl' => ['viel'];
        yield 'Kommazahl' => ['40.5'];
    }

    /** T-287: auch unterwegs, dort zählt der Tank mit der Flugzeit herunter. */
    public function test_status_shows_tank_and_range_of_every_ship(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        foreach (Ship::TANK_RESOURCES as $resource) {
            $home->ensureResource($resource)->setAmount(500);
        }
        $target = $home->getSolarSystem()->getPlanets()->filter(static fn (Planet $p): bool => $p !== $home)->first();
        $docked = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $flying = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0);
        foreach ([$docked, $flying] as $ship) {
            $ship->setPlanet($home);
            $this->em->persist($ship);
        }
        $this->em->flush();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $fleet = $bus->dispatch(new CreateFleetCommand($player->getId(), [$flying->getId()]));
        $bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));

        $output = $this->play(
            new DemoActionLogger($this->tmpDir),
            ['Status', 'Zeit vorspulen', 'Sekunden eingeben', '100', 'Status', 'Zeit vorspulen', '+15 min', 'Status', 'Beenden'],
        );

        self::assertStringNotContainsString('Log konnte nicht geschrieben werden', $output);
        self::assertStringContainsString(sprintf('%s (Fracht 0/0 m³, Tank 0 von 192)', ObjectLabel::ship($docked)), $output);
        self::assertStringContainsString('[hier kein Tanken, je 2 Vorrat für den Rückweg behalten]', $output);
        // Start, nach der halben Flugzeit (200 s), nach der Ankunft am freien Planeten (weiter gelistet)
        foreach ([4, 3, 2] as $ticks) {
            self::assertStringContainsString(
                sprintf('%s (Fracht 0/0 m³, Tank %d von 96)', ObjectLabel::ship($flying), $ticks),
                $output,
            );
        }
    }

    /** T-303 */
    public function test_the_console_queues_names_the_waiting_reason_and_removes(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $home->addBuilding(new Building(\App\Building\ValueObject\BuildingId::generate(), BuildingType::RESEARCH_LAB, 1));
        $home->getResource(ResourceType::IRON_ORE)->setAmount(250);
        $home->getResource(ResourceType::COAL)->setAmount(0);
        $this->em->flush();
        $planetId = (string) $home->getId();

        $output = $this->play(new DemoActionLogger($this->tmpDir), [
            'Vormerkung entfernen',
            'Forschung vormerken', $planetId, 'Grundlagen-Bergbau',
            'Forschung vormerken', $planetId, 'Fördertechnik',
            'Status', 'Zeit vorspulen', '+15 min', 'Vormerkung entfernen', '1', 'Status', 'Beenden',
        ]);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringNotContainsString('Log konnte nicht geschrieben werden', $output);
        self::assertStringContainsString('Keine Forschung vorgemerkt.', $output);
        self::assertStringContainsString('Forschung gestartet: Grundlagen-Bergbau', $output);
        self::assertStringContainsString('Forschung vorgemerkt: Fördertechnik', $output);
        self::assertStringContainsString('1. Fördertechnik Stufe 1 ', $output);
        // Nach dem Tick ist Eisen da, Kohle fehlt.
        self::assertMatchesRegularExpression('/Vorgespult.*Fördertechnik Stufe 1 wartet: [^>]*Kohle/u', $output);
        self::assertStringContainsString('Vormerkung entfernt: Fördertechnik', $output);
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM research_queue'));
    }

    /** T-306: die Frage nach dem vollen Tank ist mit Nein vorbelegt. */
    public function test_the_console_asks_for_a_full_tank_before_a_flight(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $target = $home->getSolarSystem()->getPlanets()->filter(static fn (Planet $p): bool => $p !== $home)->first();
        $tanks = [];
        foreach (['', 'yes'] as $answer) {
            $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0);
            $ship->setPlanet($home);
            $this->em->persist($ship);
            $this->em->flush();
            $fleet = self::getContainer()->get(CommandBusInterface::class)
                ->dispatch(new CreateFleetCommand($player->getId(), [$ship->getId()]));

            $output = $this->play(new DemoActionLogger($this->tmpDir), ['Flug starten', (string) $fleet->getId(), (string) $target->getId(), $answer, 'Beenden']);

            self::assertStringNotContainsString('[ERROR]', $output);
            $tanks[] = $this->fresh($ship)->getTankTicks();
            [$home, $target] = [$this->fresh($home), $this->fresh($target)];
        }

        self::assertSame([4, 96], $tanks);
    }

    /** T-329 */
    public function test_the_console_offers_the_small_transporter_for_80_iron_bars_and_charges_them(): void
    {
        $home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $home->addBuilding(new Building(\App\Building\ValueObject\BuildingId::generate(), BuildingType::SHIPYARD, 1));
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(80);
        $this->em->flush();

        $output = $this->play(new DemoActionLogger($this->tmpDir), ['Schiff bauen', 'Kleiner Transporter', 'Beenden']);

        self::assertStringContainsString('Kleiner Transporter (80 Eisenbarren, 15 Bevölkerung, 30 min, Fracht 200 m³)', $output);
        self::assertStringContainsString('Bau gestartet: Kleiner Transporter', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertSame(0, $this->fresh($home)->getResourceAmount(ResourceType::IRON_BAR));
    }

    /** T-294 */
    public function test_the_console_shows_time_and_reason_before_a_colony_flight_and_can_abort_it(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        // T-320: genug für jeden Planetentyp, auch über das Grundlager hinaus.
        foreach (['water' => 3100, 'food' => 3100, 'oxygen' => 2000, 'iron_ore' => 900, 'coal' => 300] as $resource => $amount) {
            $home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $ship->setPlanet($home);
        $this->em->persist($ship);
        $this->em->flush();
        $target = $home->getSolarSystem()->getPlanets()->filter(static fn (Planet $p): bool => $p !== $home)->first();
        [$shipId, $targetId] = [(string) $ship->getId(), (string) $target->getId()];
        $this->explore($player);

        $output = $this->play(new DemoActionLogger($this->tmpDir), [
            'Galaxie', 'Kolonieflug abbrechen', 'Planet kolonisieren', $shipId, $targetId, 'Status', 'Beenden',
        ]);
        $fleetId = (string) $this->em->getRepository(Fleet::class)->findOneBy([])->getId();
        $output .= $this->play(new DemoActionLogger($this->tmpDir), [
            'Kolonieflug abbrechen', $fleetId, 'Status', 'Zeit vorspulen', '+15 min', 'Status', 'Beenden',
        ]);

        self::assertStringContainsString('— Heimat', $output);
        self::assertStringContainsString('Kein Kolonieschiff ist zu einem Planeten unterwegs.', $output);
        self::assertStringContainsString('Flug 0 h 05 min, 1 Tick,', $output);
        self::assertStringContainsString('kein Flug [nicht möglich: Flüge in andere Systeme', $output);
        self::assertStringContainsString('gründet eine Kolonie auf ' . ObjectLabel::planetChoice($this->em->find(Planet::class, new \App\Planet\ValueObject\PlanetId($targetId))), $output);
        self::assertStringContainsString('[Siedlervorräte Wasser=', $output);
        self::assertStringContainsString('Das Kolonieschiff kehrt mit seiner Ladung zurück', $output);
        self::assertStringContainsString('Kolonieschiff kehrt nach ' . ObjectLabel::planetChoice($home), $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringNotContainsString('Log konnte nicht geschrieben werden', $output);
        $this->em->clear();
        $ship = $this->em->find(Ship::class, $ship->getId());
        self::assertSame((string) $home->getId(), (string) $ship->getPlanet()?->getId());
        self::assertNull($ship->getFleet());
    }

    /** T-338: gleiche Angaben wie die Statusseite im Web. */
    public function test_status_shows_the_supply_factor_and_warns_of_missing_oxygen(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::DESERT);
        $player->getPlanets()->first()->getSolarSystem()->addPlanet($planet);
        $player->claimPlanet($planet);
        $planet->addBuilding(Building::createNewBuilding(BuildingType::WATER_RECLAIMER));
        $planet->getPopulation()->grow(50);
        $this->em->persist($planet);
        $this->em->flush();

        $output = $this->play(new DemoActionLogger($this->tmpDir), ['Status', 'Beenden']);

        self::assertStringContainsString('Wasseraufbereitung Stufe 1 (fertig) [Ertrag 25 %]', $output);
        self::assertStringContainsString('Hub Stufe 1 (fertig),', $output);
        self::assertStringContainsString('WARNUNG Sauerstoff: Vorrat und Produktion reichen noch 0 Ticks.', $output);
    }

    /**
     * @param list<string> $inputs
     */
    private function play(DemoActionLogger $logger, array $inputs): string
    {
        $tester = new CommandTester($this->buildCommand($logger));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    private function buildCommand(DemoActionLogger $logger): InteractiveDemoCommand
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => $logger,
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }

        return new InteractiveDemoCommand(...$args);
    }
}
