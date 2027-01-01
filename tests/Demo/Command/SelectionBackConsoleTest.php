<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\ValueObject\BuildJob;
use App\Building\ValueObject\BuildingId;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingType;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Research\Model\PlayerResearch;
use App\Research\Model\QueuedResearch;
use App\Research\ValueObject\ResearchId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Stargate\Model\Stargate;
use App\Stargate\ValueObject\StargateId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-383: Jede Auswahl hat "[0] Zurück", zeigt keine UUID und lässt sich ohne Zustandsänderung verlassen.
 *
 * Die Welt ist so gebaut, dass jede Auswahlfrage der Konsole erreichbar ist: Heimat (terrestrisch) und
 * eine Kolonie (Eiswelt) in einem anderen System.
 */
final class SelectionBackConsoleTest extends ConsoleTestCase
{
    private const UUID = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

    private Planet $colony;

    protected function setUp(): void
    {
        parent::setUp();
        $now = $this->clock->now();

        $second = new SolarSystem(SolarSystemId::generate(), 'Zweitsystem');
        $second->placeAt(1001, 1000);
        $this->colony = Planet::generatePlanet(PlanetId::generate(), PlanetType::ICE, PlanetSize::MEDIUM);
        $free = Planet::generatePlanet(PlanetId::generate(), PlanetType::DESERT, PlanetSize::MEDIUM);
        $second->addPlanet($this->colony);
        $second->addPlanet($free);
        $this->player->claimPlanet($this->colony);
        $unexplored = new SolarSystem(SolarSystemId::generate(), 'Fernsystem');
        $unexplored->placeAt(1003, 1000);
        foreach ([$second, $this->colony, $free, $unexplored] as $entity) {
            $this->em->persist($entity);
        }
        $explored = PlayerSystemDiscovery::generate($this->player, $second, $now);
        $explored->markExplored($now);
        $this->em->persist($explored);
        $this->em->persist(PlayerSystemDiscovery::generate($this->player, $unexplored, $now));

        foreach ([BuildingType::RESEARCH_LAB, BuildingType::SHIPYARD, BuildingType::PROBE_LAB] as $type) {
            $this->building($this->home, $type);
        }
        $this->building($this->colony, BuildingType::RESEARCH_LAB);
        $this->building($this->home, BuildingType::IRON_MINE)->decay(30);
        $this->building($this->home, BuildingType::COAL_MINE, 1, '2030-01-02');

        foreach ([ResourceType::IRON_ORE, ...Ship::TANK_RESOURCES] as $type) {
            $this->home->ensureResource($type)->setAmount(500);
        }

        // Jeder Transporter hat Fracht: Die Reihenfolge in der Auswahl ist beliebig.
        foreach ([ShipType::TRANSPORT_LARGE, ShipType::TRANSPORT_SMALL] as $type) {
            $this->ship($type)->getCargo()->loadResource(ResourceType::IRON_ORE, 40);
        }
        $this->ship(ShipType::COLONY_SHIP);
        $this->ship(ShipType::SALVAGE);
        $this->ship(ShipType::SALVAGE)->startSalvage((string) PoiId::generate(), ResourceType::IRON_ORE, $now);

        $this->em->persist(new AsteroidField(PoiId::generate(), $this->home->getSolarSystem(), 'Feld', [ResourceType::IRON_ORE->value => 1000]));

        $docked = $this->fleet(FleetStatus::DOCKED);
        $medium = $this->ship(ShipType::TRANSPORT_MEDIUM);
        $medium->getCargo()->loadResource(ResourceType::IRON_ORE, 40);
        $docked->attachShip($medium);
        $route = $this->fleet(FleetStatus::IN_TRANSIT);
        $route->followRoute($this->colony, 1, 2, false);
        $route->setTarget($this->colony);
        $route->setArrivedAt($now->modify('+1 hour'));
        $colonyFlight = $this->fleet(FleetStatus::IN_TRANSIT);
        $colonyFlight->setColonyFlight(ColonyFlight::OUTBOUND);
        $colonyFlight->setTarget($free);
        $colonyFlight->setTargetPlanet($free);
        $colonyFlight->setArrivedAt($now->modify('+1 hour'));

        $probe = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $probe->setPlanet($this->home);
        $probe->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->em->persist($probe);

        $this->em->persist(new Crew(CrewId::generate(), $this->player, CrewType::CAPTAIN, CrewStatus::IDLE));
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->persist(new QueuedResearch(ResearchId::generate(), $this->player, 'basic_mining', 1, $now, (string) $this->home->getId()));

        $this->home->addBuildOrder(new BuildOrder(BuildingId::generate(), $this->home, BuildJob::BUILD, BuildingType::HUB, 1, $now));

        $gate = new Stargate(StargateId::generate(), $this->player);
        $gate->startNextStage();
        $this->em->persist($gate);
        $this->em->flush();
    }

    /**
     * Name => [Eingaben bis vor die Frage, Frage, auch Enter führt zurück (keine Vorgabe)].
     *
     * @return iterable<string, array{list<string>, string, bool}>
     */
    public static function questions(): iterable
    {
        $cases = [
            'Planet' => [['Gebäude bauen'], 'Planet'],
            'Gebäudetyp' => [['Gebäude bauen', '1'], 'Gebäudetyp'],
            'Lagerart' => [['Gebäude bauen', '1', 'Depot'], 'Lagerart (+'],
            'Ausbau' => [['Gebäude ausbauen', '1'], 'Gebäude zum Ausbauen'],
            'Bauabbruch' => [['Bau abbrechen', '1'], 'Bau zum Abbrechen'],
            'Bauauftrag' => [['Bauauftrag entfernen', '1'], 'Bauauftrag entfernen'],
            'Abriss' => [['Gebäude abreißen', '1'], 'Gebäude zum Abreißen'],
            'Reparatur' => [['Gebäude reparieren', '1'], 'Gebäude zum Reparieren'],
            'Lagergrenze' => [['Lagergrenzen', '1'], 'Rohstoff'],
            'Bestand' => [['Bestand abwerfen', '1'], 'Rohstoff'],
            'Schiffstyp' => [['Schiff bauen', '1'], 'Schiffstyp'],
            'Sondentyp' => [['Sonde bauen', '1'], 'Sondentyp'],
            'Sondenziel' => [['Sonde losschicken'], 'Ziel'],
            'Sonde' => [['Sonde losschicken', '1'], 'Sonde'],
            'neue Flotte' => [['Flotte bilden'], 'Schiff für die neue Flotte'],
            'Flotte' => [['Flug starten'], 'Flotte'],
            'Flugziel' => [['Flug starten', '1'], 'Ziel'],
            'Flugabbruch' => [['Flug abbrechen'], 'Flug'],
            'Auflösen' => [['Flotte auflösen'], 'Flotte'],
            'Transporter' => [['Fracht laden'], 'Transporter'],
            'Laderohstoff' => [['Fracht laden', '1'], 'Rohstoff'],
            'Abwurfschiff' => [['Fracht abwerfen'], 'Schiff'],
            'Abwurfrohstoff' => [['Fracht abwerfen', '1'], 'Rohstoff'],
            'Bergungsschiff' => [['Bergung starten'], 'Bergungsschiff'],
            'Bergungsziel' => [['Bergung starten', '1'], 'Bergungsziel'],
            'Bergungsgut' => [['Bergung starten', '1', '1'], 'Rohstoff zum Bergen'],
            'Bergungsende' => [['Bergung beenden'], 'Bergungsschiff'],
            'Kolonieschiff' => [['Planet kolonisieren'], 'Kolonieschiff'],
            'Zielplanet' => [['Planet kolonisieren', '1', 'keine'], 'Zielplanet'],
            'Kolonieflug' => [['Kolonieflug abbrechen'], 'Kolonieflug'],
            'Uhr' => [['Zeit vorspulen'], 'Uhr vorstellen um'],
            'Forschung' => [['Forschung', '1', 'keine'], 'Forschung starten'],
            'Vormerkung' => [['Vormerkung entfernen'], 'Vormerkung entfernen'],
            'Sternentor' => [['Sternentor'], 'Was tun'],
            'Captain' => [['Captain zuweisen'], 'Captain'],
            'Captainschiff' => [['Captain zuweisen', '1'], 'Schiff'],
            'Förderung' => [['Captain fördern'], 'Captain fördern'],
            'Herkunft' => [['Herkunft wählen'], 'Herkunft'],
        ];
        foreach ($cases as $name => [$path, $question]) {
            yield $name => [$path, $question, true];
        }
        yield 'Begleiter (mit Vorgabe)' => [['Planet kolonisieren', '1'], 'Begleiter', false];
        yield 'Hauptlabor (mit Vorgabe)' => [['Forschung'], 'Hauptlabor', false];
        yield 'Hilfslabore (mit Vorgabe)' => [['Forschung', '1'], 'Hilfslabore', false];
    }

    /** @param list<string> $path */
    #[DataProvider('questions')]
    public function test_zero_and_enter_return_to_the_menu_and_no_uuid_is_listed(array $path, string $question, bool $enterGoesBack): void
    {
        $this->play(['Status', 'Beenden']);

        foreach ($enterGoesBack ? ['0', ''] : ['0'] as $back) {
            $before = $this->databaseDump();

            // Nach dem Rückweg nimmt das Hauptmenü "Status" an.
            $output = $this->play([...$path, $back, 'Status', 'Beenden']);

            $lines = $this->choiceLines($output, $question);
            self::assertMatchesRegularExpression('/^\s*\[0\s*\] Zurück$/m', $lines);
            self::assertDoesNotMatchRegularExpression(self::UUID, $lines);
            self::assertStringContainsString('Status — Spieler', $output);
            self::assertStringNotContainsString('[ERROR]', $output);
            [$cancelled] = $this->logEntries(2);
            self::assertSame([$path[0], true, true], [$cancelled['action'], $cancelled['success'], $cancelled['params']['cancelled'] ?? false]);
            self::assertSame($before, $this->databaseDump());
        }
    }

    /** Eine Null in einer Mehrfachauswahl führt zurück, auch wenn daneben etwas gewählt ist. */
    public function test_zero_next_to_a_chosen_helper_lab_returns_without_starting(): void
    {
        $output = $this->play(['Forschung', '1', '1,0', 'Status', 'Beenden']);

        self::assertStringNotContainsString('wirksame Laborstufe', $output);
        self::assertStringContainsString('Status — Spieler', $output);
    }

    public function test_enter_takes_the_default_of_a_selection_instead_of_returning(): void
    {
        $output = $this->play(['Forschung', '', '', '0', 'Beenden']);

        self::assertStringContainsString('Hauptlabor Stufe 1 + 0 Hilfslabore', $output);
        self::assertStringContainsString('Forschung starten', $output);
    }

    public function test_planets_are_listed_with_type_and_system_and_chosen_by_number(): void
    {
        $output = $this->play(['Gebäude bauen', '2', 'Eisenmine', 'Beenden']);

        $lines = $this->choiceLines($output, 'Planet');
        self::assertMatchesRegularExpression('/^\s*\[1\] ' . PlanetType::TERRAN->getLabel() . ', .+ #[0-9A-F]{4}$/m', $lines);
        self::assertMatchesRegularExpression('/^\s*\[2\] ' . PlanetType::ICE->getLabel() . ', Zweitsystem #[0-9A-F]{4}$/m', $lines);
        self::assertSame((string) $this->colony->getId(), $this->logEntries(1)[0]['params']['planet_id']);
    }

    /** @return iterable<string, array{list<string>, string}> Weg bis zur Mengenfrage, Frage */
    public static function amounts(): iterable
    {
        yield 'Bestand abwerfen' => [['Bestand abwerfen', '1', 'Eisenerz'], 'Menge ([0] Zurück) [0]'];
        yield 'Fracht laden' => [['Fracht laden', '1', 'Eisenerz'], 'Menge ([0] Zurück) [100]'];
        yield 'Fracht entladen' => [['Fracht entladen', '1', 'Eisenerz'], 'Menge ([0] Zurück) [40]'];
        yield 'Fracht abwerfen' => [['Fracht abwerfen', '1', 'Eisenerz'], 'Menge ([0] Zurück) [40]'];
        yield 'Sekunden' => [['Zeit vorspulen', 'Sekunden eingeben'], 'Sekunden ([0] Zurück) [900]'];
    }

    /** @param list<string> $path */
    #[DataProvider('amounts')]
    public function test_zero_as_amount_runs_no_action(array $path, string $question): void
    {
        $this->play(['Status', 'Beenden']);
        $before = $this->databaseDump();
        $time = $this->clock->now();

        $output = $this->play([...$path, '0', 'Status', 'Beenden']);

        self::assertStringContainsString($question, $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringNotContainsString('[WARNING] Die Menge', $output);
        self::assertStringNotContainsString('Vorgespult', $output);
        self::assertTrue($this->logEntries(2)[0]['params']['cancelled'] ?? false);
        self::assertEquals($time, $this->clock->now());
        self::assertSame($before, $this->databaseDump());
    }

    public function test_enter_at_an_amount_takes_the_default(): void
    {
        $output = $this->play(['Zeit vorspulen', 'Sekunden eingeben', '', 'Fracht laden', '1', 'Eisenerz', '', 'Beenden']);

        self::assertStringContainsString('Vorgespult um 900 s', $output);
        self::assertStringContainsString('100 Eisenerz geladen', $output);
    }

    /** @return iterable<string, array{list<string>, string}> Weg bis zur Rückfrage, Rückfrage */
    public static function confirmations(): iterable
    {
        yield 'Bestand abwerfen' => [['Bestand abwerfen', '1', 'Eisenerz', '5'], '5 Eisenerz unwiderruflich abwerfen?'];
        yield 'Fracht abwerfen' => [['Fracht abwerfen', '1', 'Eisenerz', '5'], '5 Eisenerz unwiderruflich ins All abwerfen?'];
        yield 'Herkunft' => [['Herkunft wählen', '1'], 'DAUERHAFT wählen'];
        yield 'Zurücksetzen' => [['Demo zurücksetzen'], 'Wirklich alles löschen und neu beginnen?'];
    }

    /** @param list<string> $path */
    #[DataProvider('confirmations')]
    public function test_zero_at_a_confirmation_returns(array $path, string $question): void
    {
        $this->play(['Status', 'Beenden']);
        $before = $this->databaseDump();

        $output = $this->play([...$path, '0', 'Status', 'Beenden']);

        self::assertStringContainsString($question, $output);
        self::assertStringContainsString('(ja/nein, [0] Zurück)', $output);
        self::assertTrue($this->logEntries(2)[0]['params']['cancelled'] ?? false);
        self::assertSame($before, $this->databaseDump());
    }

    public function test_enter_at_a_confirmation_takes_the_default(): void
    {
        $output = $this->play(['Bestand abwerfen', '1', 'Eisenerz', '5', '', 'Beenden']);

        self::assertStringContainsString('Nichts abgeworfen.', $output);
        self::assertArrayNotHasKey('cancelled', $this->logEntries(1)[0]['params']);
    }

    /** Die Zeilen der Auswahl, die unter dieser Frage steht. */
    private function choiceLines(string $output, string $question): string
    {
        $pattern = '/^ ' . preg_quote($question, '/') . '[^\n]*:\n((?:[ \t]*\[[^\]\n]*\][^\n]*\n)+)/m';
        self::assertMatchesRegularExpression($pattern, $output);
        preg_match($pattern, $output, $match);

        return $match[1];
    }

    private function ship(ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0);
        $ship->enlargeHold(2000);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);

        return $ship;
    }

    private function fleet(FleetStatus $status): Fleet
    {
        $fleet = new Fleet(FleetId::generate(), $this->player, $status, $this->home);
        $this->em->persist($fleet);

        return $fleet;
    }
}
