<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\ValueObject\BuildJob;
use App\Building\Model\BuildOrder;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewType;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Fleet\Model\Fleet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\Nebula;
use App\POI\Model\SpaceStation;
use App\POI\Model\Wormhole;
use App\POI\ValueObject\PoiId;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Research\Model\PlayerResearch;
use App\Research\Service\ResearchTree;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Integration\IntegrationTestCase;
use BackedEnum;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-343: Jeder Menüpunkt der Konsole spricht Deutsch und gibt keinen Enum-Wert aus.
 */
final class GermanConsoleTest extends IntegrationTestCase
{
    /** Menüpunkt => [Eingaben danach (Platzhalter in {}), erwartete Texte] */
    private const MENU = [
        'Status' => [[], ['Planeten: 1/5', 'Bevölkerung:', 'Rohstoffe: ', 'Eisenerz=', 'Gebäude: ', 'Hauptquartier Stufe 1', '(fertig)', 'Bauschlange:', 'Bauplätze:', 'Strom:', 'Schiffe:', 'Kleiner Transporter', 'Flotten:', '[angedockt]', 'Trümmerfeld, Inhalt', 'Asteroidenfeld, Inhalt', 'Nebel, Tarnung', 'Wurmloch', 'Raumstation, aktiv']],
        'Ziele' => [[], ['Ziele der Demo', 'auf Stufe 2 ausbauen', 'Fortschritt:']],
        'Galaxie' => [[], ['Galaxie', '— eigen', '— Heimat', 'Trümmerfeld, Inhalt', 'Wurmloch, Gegenstück']],
        'Log anzeigen' => [[], ['Aktions-Log der Demo', 'Einträge:']],
        'Gebäude bauen' => [['Eisenmine'], ['Gebäudetyp', 'Eisenmine (', 'Bevölkerung', 'Bau eingereiht: Eisenmine']],
        'Gebäude ausbauen' => [['1'], ['Gebäude zum Ausbauen', 'Hauptquartier → Stufe 2', 'Ausbau eingereiht: Hauptquartier']],
        'Bau abbrechen' => [['1'], ['Bau zum Abbrechen', 'Neubau', 'Auftrag abgebrochen']],
        'Bauauftrag entfernen' => [['1'], ['Bauauftrag entfernen', 'Neubau Hub Stufe 1', 'Auftrag entfernt: Neubau Hub Stufe 1']],
        'Gebäude abreißen' => [['{shipyard}'], ['Gebäude zum Abreißen', 'Abriss eingereiht']],
        'Gebäude reparieren' => [['1'], ['Gebäude zum Reparieren', 'Eisenmine Stufe 5, Zustand 90 %', 'Repariert: Eisenmine Stufe 5, Zustand wieder 100 %.']],
        'Lagergrenzen' => [['Eisenbarren', '50'], ['Rohstoff', 'Grenze in % von', 'Eisenbarren wird bis 50 %']],
        'Schüttgut aufteilen' => [['60', '40', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0'], ['Eisenerz in %', 'noch 40 % frei', 'Summe: 100 %', 'Schüttgutlager neu verteilt.']],
        'Bestand abwerfen' => [['Eisenerz', '5', 'ja'], ['Rohstoff', 'unwiderruflich', '5 Eisenerz abgeworfen.']],
        'Schiff bauen' => [['Kleiner Transporter'], ['Schiffstyp', 'Fracht 200 m³', 'Bau gestartet: Kleiner Transporter']],
        'Schiff reparieren' => [[], ['Kein Schiff ist beschädigt.']],
        'Sonde bauen' => [['Systemsonde'], ['Sondentyp', 'Systemsonde (30 Eisenbarren, 10 min)', 'Bau gestartet: Systemsonde']],
        'Sonde losschicken' => [['{found}', '{probe}'], ['Ziel', 'Schritt', 'Sonde', 'Flugzeit', ' fliegt nach Sol-', 'Ankunft 2030-01-01 ']],
        'Flotte bilden' => [['{freeShip}'], ['Schiff für die neue Flotte', 'Flotte ', ' gebildet auf ']],
        'Flug starten' => [['{fleet}', '{target}', 'ja'], ['Flotte', 'Ziel', 'Tanks ganz füllen', '(ja/nein, [0] Zurück)', 'Flug: ', 'ist unterwegs']],
        'Flug abbrechen' => [[], ['Kein Flug mit Zwischenstopps']],
        'Flotte auflösen' => [['{fleet}'], ['Flotte aufgelöst.']],
        'Fracht laden' => [['{transport}', 'Eisenerz', '10'], ['Transporter', 'Menge', '10 Eisenerz geladen auf']],
        'Fracht entladen' => [['{transport}', 'Eisenerz', '5'], ['Rohstoff', '5 Eisenerz entladen']],
        'Fracht abwerfen' => [['{transport}', 'Eisenerz', '5', 'ja'], ['an Bord', 'unwiderruflich', '5 Eisenerz abgeworfen.']],
        'Passagiere einladen' => [['{transport}', '2'], ['Freie Einwohner', 'Anzahl', '2 Einwohner geladen auf']],
        'Passagiere ausladen' => [[], ['Kein Schiff hat Passagiere an Bord']],
        'Bergung starten' => [['{salvage}', '{debris}', '1', '1'], ['Bergungsschiff', 'Bergungsziel', 'Trümmerfeld', 'Rohstoff zum Bergen', 'Belegt höchstens', 'Grenze', 'Bergung gestartet']],
        'Bergung beenden' => [[], ['Kein Schiff birgt gerade.']],
        'Pendelbergung starten' => [['{salvage}', '{debris}', '1'], ['Bergungsschiff', 'Bergungsziel', 'Trümmerfeld', 'Zielplanet', 'pendelt jetzt und bringt alles nach']],
        'Pendelbergung beenden' => [[], ['Kein Schiff pendelt gerade.']],
        'Piratennest angreifen' => [['1'], ['Piratennest #', 'schwach, Hülle 1500, Schaden 60 je Runde', 'Diese Flotte hat kein Kampfschiff.']],
        'Planet kolonisieren' => [['{colony}', 'keine', '{free}'], ['Kolonieschiff', 'Begleiter', 'Zielplanet', 'Kolonieschiff unterwegs nach']],
        'Kolonieflug abbrechen' => [[], ['Kein Kolonieschiff ist zu einem Planeten unterwegs.']],
        'Zeit vorspulen' => [['+1 h'], ['Uhr vorstellen um', '+1 Tag', 'Sekunden eingeben', 'Vorgespult um 3600 s', 'Flotten angekommen:']],
        'Forschung' => [['{home}', 'Fördertechnik'], ['Hauptlabor', 'Forschung starten', 'Bereits erforscht:', 'Grundlagen-Bergbau — Stufe 1', 'Forschung gestartet: Fördertechnik']],
        'Forschung vormerken' => [['{home}', 'Fördertechnik'], ['Forschung vormerken', 'gestartet']],
        'Vormerkung entfernen' => [[], ['Keine Forschung vorgemerkt.']],
        'Sternentor' => [[], ['Sternentor', 'Stufe 1: Fundament', 'Stahl: 0 von 1000 geliefert', 'Belohnung: ', 'Gesperrt', 'braucht mindestens 2 eigene Planeten']],
        'Captain ausbilden' => [[], ['Captain ausbilden (Akademie)', 'Kader:', 'Ausbildung gestartet']],
        'Captain zuweisen' => [['{captain}', '{transport}'], ['Captain zuweisen', 'Schiff', 'Kleiner Transporter', 'Captain zugewiesen.']],
        'Captain fördern' => [['{captain}'], ['Captain fördern (500 Eisenbarren', '[Frei]', 'Gefördert']],
        'Herkunft wählen' => [['Aufsteiger', 'ja'], ['Herkunft', 'DAUERHAFT wählen: Aufsteiger?', 'Herkunft gewählt: Aufsteiger']],
        'Demo zurücksetzen' => [['nein'], ['Wirklich alles löschen und neu beginnen? (ja/nein, [0] Zurück)']],
    ];

    private string $tmpDir;
    private Player $player;
    /** @var array<string, string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/german-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    /** @return iterable<string, array{string}> */
    public static function menuEntries(): iterable
    {
        foreach (array_keys(self::MENU) as $entry) {
            yield $entry => [$entry];
        }
    }

    #[DataProvider('menuEntries')]
    public function test_menu_entry_is_german_and_shows_no_enum_value(string $entry): void
    {
        $this->buildWorld();
        [$inputs, $expected] = self::MENU[$entry];
        $inputs = array_map(fn (string $input): string => strtr($input, $this->ids), $inputs);

        // "Status" vorweg, damit auch das Log etwas zu zeigen hat.
        $output = $this->play(['Status', $entry, ...$inputs, 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output, $output);
        foreach ($expected as $text) {
            self::assertStringContainsString($text, $output);
        }
        $this->assertNoEnumValue($output);
        // T-391: Das Log zeigt technische Parameter, alles andere keine volle UUID.
        if ($entry !== 'Log anzeigen') {
            self::assertDoesNotMatchRegularExpression('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $output);
        }
    }

    public function test_the_menu_is_german_and_every_entry_is_covered(): void
    {
        $this->buildWorld();

        $output = $this->play(['Beenden']);

        foreach ([...array_keys(self::MENU), 'Beenden'] as $entry) {
            self::assertStringContainsString('] ' . $entry . ' ', $output);
        }
        // Zählt die Einträge [0] bis [n]: kein Menüpunkt ohne Fall oben.
        self::assertStringContainsString(sprintf('[%d] Beenden', count(self::MENU)), $output);
        $this->assertNoEnumValue($output);
    }

    /** Dieselbe Quelle wie im Web: `getLabel()` an den Enums und der Name der Forschung. */
    public function test_the_menus_list_the_names_the_web_uses(): void
    {
        $this->buildWorld();
        ['{home}' => $home, '{transport}' => $transport] = $this->ids;

        // Jede Liste wird geöffnet und mit dem letzten sinnvollen Eintrag verlassen.
        $output = $this->play([
            'Gebäude bauen', 'Eisenmine',
            'Schiff bauen', 'Kleiner Transporter',
            'Sonde bauen', 'Systemsonde',
            'Fracht laden', $transport, 'Eisenerz', '1',
            'Forschung', $home, 'Fördertechnik',
            'Beenden',
        ]);

        foreach ([...BuildingType::cases(), ...ShipType::cases(), ...ShipClass::cases(), ProbeType::SYSTEM, ...ResourceType::cases()] as $case) {
            self::assertStringContainsString('] ' . $case->getLabel(), str_replace(['] 🔒 ', '] ✓ '], '] ', $output));
        }
        foreach (self::getContainer()->get(ResearchTree::class)->all() as $node) {
            self::assertStringContainsString('] ' . $node->name . ' ', $output);
        }
    }

    /** T-376: einladen, zur Ruine, dort aussteigen. */
    public function test_passengers_resettle_a_ruin_from_the_console(): void
    {
        $this->buildWorld();
        ['{transport}' => $transport, '{free}' => $free] = $this->ids;
        $this->play(['Passagiere einladen', $transport, '2', 'Beenden']);
        $this->em->clear();
        $ruin = $this->em->find(Planet::class, new PlanetId($free));
        $ruin->becomeRuin(self::getContainer()->get(AdjustableClock::class)->now());
        $this->em->find(Ship::class, new ShipId($transport))->setPlanet($ruin);
        $this->em->flush();

        $output = $this->play(['Passagiere ausladen', $transport, '2', 'Beenden']);

        self::assertStringContainsString('2 Einwohner ausgestiegen, die Ruine ist wieder besiedelt', $output, $output);
        $this->em->clear();
        self::assertSame(2, $this->em->find(Planet::class, new PlanetId($free))->getPopulation()->getTotal());
    }

    public function test_an_invalid_choice_is_rejected_in_german(): void
    {
        $this->buildWorld();

        $output = $this->play(['Gebäude bauen', 'iron_mine', 'Eisenmine', 'Beenden']);

        self::assertStringContainsString('Ungültige Eingabe: "iron_mine".', $output);
        self::assertStringContainsString('Bau eingereiht: Eisenmine', $output);
    }

    public function test_a_running_queue_and_a_flight_use_research_and_place_names(): void
    {
        $this->buildWorld();
        ['{home}' => $home, '{fleet}' => $fleet, '{target}' => $target] = $this->ids;

        $output = $this->play([
            'Forschung', $home, 'Fördertechnik',
            'Forschung vormerken', $home, 'Fördertechnik',
            'Flug starten', $fleet, $target, 'ja',
            'Status', 'Vormerkung entfernen', '1', 'Beenden',
        ]);

        self::assertStringNotContainsString('[ERROR]', $output, $output);
        self::assertStringContainsString('1. Fördertechnik Stufe 2', $output);
        self::assertStringContainsString('[unterwegs (Ankunft ', $output);
        self::assertStringContainsString('Vormerkung entfernt: Fördertechnik', $output);
        $this->assertNoEnumValue($output);
    }

    private function assertNoEnumValue(string $output): void
    {
        $values = [];
        foreach (glob(dirname(__DIR__, 3) . '/src/*/ValueObject/*.php') ?: [] as $file) {
            $class = 'App\\' . basename(dirname($file, 2)) . '\\ValueObject\\' . basename($file, '.php');
            if (!enum_exists($class) || !is_subclass_of($class, BackedEnum::class)) {
                continue;
            }
            foreach ($class::cases() as $case) {
                $values[] = (string) $case->value;
            }
        }
        // Forschungs-Slugs sind keine Enums, aber genauso intern.
        foreach (self::getContainer()->get(ResearchTree::class)->all() as $node) {
            $values[] = $node->slug;
        }
        self::assertGreaterThan(100, count($values));

        foreach (array_unique($values) as $value) {
            self::assertDoesNotMatchRegularExpression(
                '/(?<![\p{L}\d_])' . preg_quote($value, '/') . '(?![\p{L}\d_])/u',
                $output,
                $value,
            );
        }
    }

    private function buildWorld(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $this->player->getPlanets()->first();
        $system = $home->getSolarSystem();

        foreach ([
            BuildingType::SHIPYARD, BuildingType::PROBE_LAB, BuildingType::RESEARCH_LAB, BuildingType::ACADEMY,
            BuildingType::OFFICER_QUARTERS,
        ] as $type) {
            $building = new Building(BuildingId::generate(), $type, 1);
            $building->setFinishedAt($clock->now());
            $home->addBuilding($building, $clock->now());
            if ($type === BuildingType::SHIPYARD) {
                $this->ids['{shipyard}'] = sprintf('%s Stufe 1', $type->getLabel());
            }
        }
        // Beschädigt, für "Gebäude reparieren".
        foreach ($home->getBuildings() as $building) {
            if ($building->getType() === BuildingType::IRON_MINE) {
                $building->decay(10);
            }
        }
        // Läuft noch, für "Bau abbrechen".
        $unfinished = new Building(BuildingId::generate(), BuildingType::COPPER_MINE, 1);
        $unfinished->setFinishedAt($clock->now()->modify('+1 hour'));
        $home->addBuilding($unfinished, $clock->now());
        // Wartet dahinter, für "Bauauftrag entfernen".
        $home->addBuildOrder(new BuildOrder(BuildingId::generate(), $home, BuildJob::BUILD, BuildingType::HUB, 1, $clock->now()));
        foreach (ResourceType::cases() as $type) {
            $home->ensureResource($type)->setAmount(match (true) {
                in_array($type, [ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN], true) => 3000,
                // T-357: Platz im Schüttgutlager, sonst bleibt entladenes Erz an Bord.
                $type->getStorageKind() === StorageKind::BULK && $type !== ResourceType::IRON_ORE => 200,
                default => 700,
            });
        }

        $ship = function (ShipType $type) use ($home): string {
            $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 200);
            $ship->setPlanet($home);
            $this->em->persist($ship);

            return (string) $ship->getId();
        };
        $transport = $ship(ShipType::TRANSPORT_SMALL);
        $this->em->find(Ship::class, new ShipId($transport))?->loadResourceCargo(ResourceType::IRON_ORE, 20);
        $freeShip = $ship(ShipType::TRANSPORT_SMALL);
        $fleetShip = $ship(ShipType::TRANSPORT_LARGE);
        $salvage = $ship(ShipType::SALVAGE);
        $colony = $ship(ShipType::COLONY_SHIP);

        $free = Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($free);
        $this->em->persist($free);

        $debris = new DebrisField(PoiId::generate(), $system, 'Alte Schlacht', [ResourceType::DEBRIS_LOW->value => 200]);
        $this->em->persist($debris);
        $this->em->persist(new AsteroidField(PoiId::generate(), $system, 'Gürtel', [ResourceType::IRON_ORE->value => 500]));
        $this->em->persist(new Nebula(PoiId::generate(), $system, 'Schleier', 3));
        $this->em->persist(new Wormhole(PoiId::generate(), $system, 'Riss'));
        $this->em->persist(new SpaceStation(PoiId::generate(), $system, $this->player, 'Außenposten'));

        $found = null;
        foreach ($this->em->getRepository(SolarSystem::class)->findAll() as $candidate) {
            $found = $candidate === $system ? $found : $candidate;
        }
        $this->em->persist(PlayerSystemDiscovery::generate($this->player, $found, $clock->now()));
        $probe = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $probe->setPlanet($home);
        $this->em->persist($probe);

        $this->em->persist(PlayerResearch::generate($this->player, 'basic_mining', 1));
        $captain = Crew::startTraining($this->player, CrewType::CAPTAIN, $clock->now());
        $captain->completeTraining();
        $this->em->persist($captain);
        $this->em->flush();

        $fleet = self::getContainer()->get(\App\Common\Interface\CommandBusInterface::class)->dispatch(
            new \App\Fleet\Command\CreateFleetCommand($this->player->getId(), [new ShipId($fleetShip)]),
        );
        self::assertInstanceOf(Fleet::class, $fleet);

        $this->ids += [
            '{home}' => (string) $home->getId(),
            '{fleet}' => (string) $fleet->getId(),
            '{target}' => (string) $free->getId(),
            '{free}' => (string) $free->getId(),
            '{transport}' => $transport,
            '{freeShip}' => $freeShip,
            '{salvage}' => $salvage,
            '{colony}' => $colony,
            '{found}' => (string) $found->getId(),
            '{probe}' => (string) $probe->getId(),
            '{debris}' => (string) $debris->getId(),
            '{captain}' => (string) $captain->getId(),
        ];
    }

    /** @param list<string> $inputs */
    private function play(array $inputs): string
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $args[$parameter->getName()] = match ($parameter->getName()) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
