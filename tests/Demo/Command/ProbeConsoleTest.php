<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeType;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\WorldTickService;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-363: Konsole mit je einem erkundeten, nur entdeckten und unbekannten System.
 *
 * Achtung: Eine Eingabe, die in der Auswahl fehlt, läuft endlos. Darum wird nur Gültiges gewählt und die Liste in der Ausgabe geprüft.
 */
final class ProbeConsoleTest extends IntegrationTestCase
{
    private string $tmpDir;
    private AdjustableClock $clock;
    private string $homeId;
    /** @var array<string, array{system: string, planet: string}> */
    private array $places = [];
    private string $fleetId;
    private string $colonyShipId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/probe-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $this->homeId = (string) $home->getId();
        $home->getSolarSystem()->placeAt(1000, 1000);
        $home->setOrbit(4);
        foreach (['explored' => 1001, 'discovered' => 1003, 'unknown' => 1004] as $name => $x) {
            $system = new SolarSystem(SolarSystemId::generate(), 'Kennwort-' . $name);
            $system->placeAt($x, 1000);
            $planet = Planet::generatePlanet(PlanetId::generate());
            $planet->setOrbit(4);
            $system->addPlanet($planet);
            $this->em->persist($system);
            $this->em->persist($planet);
            if ($name !== 'unknown') {
                $discovery = PlayerSystemDiscovery::generate($player, $system, $this->clock->now());
                if ($name === 'explored') {
                    $discovery->markExplored($this->clock->now());
                }
                $this->em->persist($discovery);
            }
            $this->places[$name] = ['system' => (string) $system->getId(), 'planet' => (string) $planet->getId()];
        }
        $lab = Building::createNewBuilding(BuildingType::PROBE_LAB);
        $lab->setFinishedAt($this->clock->now());
        $home->addBuilding($lab);
        $this->em->persist($lab);
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(200);
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount(1000);
        }
        $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        $transport = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED, $home);
        $transport->setPlanet($home);
        $colonyShip->setPlanet($home);
        $fleet->attachShip($transport);
        foreach ([$transport, $colonyShip, $fleet] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        $this->fleetId = (string) $fleet->getId();
        $this->colonyShipId = (string) $colonyShip->getId();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_the_galaxy_shows_name_and_distance_but_no_planets_of_a_discovered_system(): void
    {
        $output = $this->play(['Galaxie', 'Beenden']);

        self::assertStringContainsString('Kennwort-discovered', $output);
        self::assertStringContainsString('3 Schritte von der Heimat', $output);
        self::assertStringContainsString('Nicht erkundet', $output);
        self::assertStringContainsString($this->label($this->places['explored']['planet']), $output);
        self::assertStringNotContainsString($this->label($this->places['discovered']['planet']), $output);
        self::assertStringNotContainsString('Kennwort-unknown', $output);
        self::assertStringNotContainsString($this->label($this->places['unknown']['planet']), $output);
    }

    public function test_the_flight_target_list_holds_only_explored_systems(): void
    {
        $output = $this->play(['Flug starten', $this->fleetId, $this->places['explored']['planet'], 'ja', 'Beenden']);

        self::assertStringContainsString($this->label($this->places['explored']['planet']), $output);
        self::assertStringContainsString('Rand von Kennwort-explored', $output);
        $this->assertHidden($output);
    }

    public function test_the_colony_target_list_holds_only_explored_systems(): void
    {
        $output = $this->play(['Planet kolonisieren', $this->colonyShipId, 'keine', $this->places['explored']['planet'], 'Beenden']);

        self::assertStringContainsString($this->label($this->places['explored']['planet']), $output);
        self::assertStringNotContainsString($this->label($this->places['discovered']['planet']), $output);
        self::assertStringNotContainsString($this->label($this->places['unknown']['planet']), $output);
    }

    public function test_a_probe_is_built_and_launched_and_the_arrival_time_is_shown_underway(): void
    {
        $output = $this->play(['Sonde bauen', 'Systemsonde', 'Beenden']);
        self::assertStringContainsString('Bau gestartet: Systemsonde', $output);
        self::assertStringNotContainsString(ProbeType::ORBITAL->getLabel(), $output);
        self::assertStringNotContainsString(ProbeType::DEEP_SCAN->getLabel(), $output);
        $probes = $this->em->getRepository(Probe::class)->findAll();
        self::assertCount(1, $probes);
        $probeId = (string) $probes[0]->getId();

        $this->clock->advanceSeconds(600);
        $output = $this->play(['Sonde losschicken', $this->places['discovered']['system'], $probeId, 'Status', 'Galaxie', 'Beenden']);

        // 3 Schritte ab 12:10.
        self::assertStringContainsString('fliegt nach Kennwort-discovered — Ankunft 2030-01-01 12:40:00', $output);
        self::assertStringContainsString('ist unterwegs nach Kennwort-discovered, Ankunft 2030-01-01 12:40:00', $output);
        self::assertStringContainsString('Nicht erkundet. Systemsonde', $output);
        $this->assertHidden($output);

        $this->clock->advanceSeconds(1800);
        self::getContainer()->get(WorldTickService::class)->advanceTo($this->clock->now());
        $output = $this->play(['Galaxie', 'Beenden']);

        self::assertStringContainsString($this->label($this->places['discovered']['planet']), $output);
        self::assertStringNotContainsString('Nicht erkundet', $output);
    }

    private function assertHidden(string $output): void
    {
        self::assertStringNotContainsString($this->label($this->places['discovered']['planet']), $output);
        self::assertStringNotContainsString($this->label($this->places['discovered']['planet']), $output);
        self::assertStringNotContainsString('Rand von Kennwort-discovered', $output);
        self::assertStringNotContainsString($this->label($this->places['unknown']['planet']), $output);
        self::assertStringNotContainsString($this->label($this->places['unknown']['planet']), $output);
        self::assertStringNotContainsString('Kennwort-unknown', $output);
    }

    /** T-383: So heißt ein Planet in Auswahlen und Flugrouten. */
    private function label(Planet|string $planet): string
    {
        $planet = $planet instanceof Planet ? $planet : self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class)->find(Planet::class, new PlanetId($planet));

        return \App\GameState\ValueObject\ObjectLabel::planetChoice($planet);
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
