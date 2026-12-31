<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\POI\Model\Wormhole;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-391: Gleiche Gebäude sind in jeder Auswahl unterscheidbar, keine volle UUID in Status, Galaxie und Meldungen.
 */
final class ConsoleLabelsTest extends ConsoleTestCase
{
    private const UUID = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

    /** Zwei Depots verschiedener Art, zwei gleicher Art und Stufe, zwei gleiche Minen. */
    private const WORLD = [
        'aaaa' => [BuildingType::DEPOT, StorageKind::BULK, 1],
        'bbbb' => [BuildingType::DEPOT, StorageKind::WAREHOUSE, 1],
        'cccc' => [BuildingType::DEPOT, StorageKind::GAS_TANK, 1],
        'dddd' => [BuildingType::DEPOT, StorageKind::GAS_TANK, 1],
        'eeee' => [BuildingType::COPPER_MINE, null, 3],
        'ffff' => [BuildingType::COPPER_MINE, null, 3],
    ];

    /** @return iterable<string, array{string, string, bool}> Menü, Frage, Bau läuft noch */
    public static function lists(): iterable
    {
        yield 'Ausbauen' => ['Gebäude ausbauen', 'Gebäude zum Ausbauen', false];
        yield 'Abreißen' => ['Gebäude abreißen', 'Gebäude zum Abreißen', false];
        yield 'Reparieren' => ['Gebäude reparieren', 'Gebäude zum Reparieren', false];
        yield 'Abbrechen' => ['Bau abbrechen', 'Bau zum Abbrechen', true];
    }

    #[DataProvider('lists')]
    public function test_no_two_lines_are_equal_and_depots_name_their_kind(string $menu, string $question, bool $unfinished): void
    {
        $this->buildWorld($unfinished);

        $lines = $this->lines($this->play([$menu, '0', 'Beenden']), $question);

        self::assertSame(array_values(array_unique($lines)), $lines);
        $depot = BuildingType::DEPOT->getLabel();
        $mine = BuildingType::COPPER_MINE->getLabel();
        $depots = array_values(array_filter($lines, static fn (string $line): bool => str_starts_with($line, $depot)));
        self::assertCount(4, $depots);
        foreach ([StorageKind::BULK->getLabel() => 1, StorageKind::WAREHOUSE->getLabel() => 1, StorageKind::GAS_TANK->getLabel() => 2] as $kind => $count) {
            self::assertCount($count, array_filter($depots, static fn (string $line): bool => str_contains($line, '[' . $kind . ']')), $kind);
        }
        // Kennzeichen nur, wo sonst zwei gleich wären.
        foreach (['#AAAA' => false, '#BBBB' => false, '#CCCC' => true, '#DDDD' => true, '#EEEE' => true, '#FFFF' => true] as $mark => $shown) {
            self::assertCount($shown ? 1 : 0, array_filter($lines, static fn (string $line): bool => str_contains($line, $mark)), $mark);
        }
        self::assertCount(2, array_filter($lines, static fn (string $line): bool => str_starts_with($line, $mine) && preg_match('/#(EEEE|FFFF)/', $line) === 1));
    }

    public function test_the_line_with_the_mark_demolishes_exactly_that_building_and_the_message_names_it(): void
    {
        $this->buildWorld(false);
        $label = BuildingType::COPPER_MINE->getLabel() . ' Stufe 3 #FFFF';

        $output = $this->play(['Gebäude abreißen', $label, 'Beenden']);

        self::assertStringContainsString('Abriss gestartet: ' . $label, $this->flat($output));
        $this->em->clear();
        self::assertNotNull($this->find('ffff')->getDemolishAt());
        self::assertNull($this->find('eeee')->getDemolishAt());
    }

    /** @return iterable<string, array{string, string, bool, string}> Menü, Auswahl, Bau läuft noch, Meldung */
    public static function actions(): iterable
    {
        $mine = BuildingType::COPPER_MINE->getLabel();
        yield 'Ausbauen' => ['Gebäude ausbauen', '{ffff}', false, "Ausbau gestartet: $mine Stufe 4 #FFFF"];
        yield 'Reparieren' => ['Gebäude reparieren', '{ffff}', false, "Repariert: $mine Stufe 3 #FFFF, Zustand wieder 100 %."];
        yield 'Abbrechen' => ['Bau abbrechen', '{ffff}', true, "Auftrag abgebrochen: $mine Stufe 3 #FFFF."];
    }

    #[DataProvider('actions')]
    public function test_the_success_message_names_the_chosen_building_like_the_selection(string $menu, string $choice, bool $unfinished, string $message): void
    {
        $this->buildWorld($unfinished);

        $output = $this->play([$menu, (string) $this->id('ffff'), 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output, $output);
        self::assertStringContainsString($message, $this->flat($output));
        self::assertDoesNotMatchRegularExpression(self::UUID, $output);
    }

    public function test_status_lists_the_buildings_with_the_labels_of_the_selection_and_no_uuid(): void
    {
        $this->buildWorld(false);

        $output = $this->flat($this->play(['Status', 'Beenden']));

        $gas = BuildingType::DEPOT->getLabel() . ' Stufe 1 [' . StorageKind::GAS_TANK->getLabel() . ']';
        foreach ([
            BuildingType::DEPOT->getLabel() . ' Stufe 1 [' . StorageKind::BULK->getLabel() . '] (fertig)',
            BuildingType::DEPOT->getLabel() . ' Stufe 1 [' . StorageKind::WAREHOUSE->getLabel() . '] (fertig)',
            $gas . ' #CCCC (fertig)',
            $gas . ' #DDDD (fertig)',
            BuildingType::COPPER_MINE->getLabel() . ' Stufe 3 #EEEE (fertig)',
            BuildingType::COPPER_MINE->getLabel() . ' Stufe 3 #FFFF (fertig)',
        ] as $expected) {
            self::assertStringContainsString($expected, $output);
        }
        self::assertDoesNotMatchRegularExpression(self::UUID, $output);
    }

    public function test_galaxy_with_linked_wormholes_overflow_and_reset_show_no_uuid(): void
    {
        $system = $this->home->getSolarSystem();
        $first = new Wormhole(new PoiId('abab0000-0000-4000-8000-000000000001'), $system, 'Riss');
        $second = new Wormhole(new PoiId('cdcd0000-0000-4000-8000-000000000002'), $system, 'Spalt');
        $first->pairWith($second);
        $this->em->persist($first);
        $this->em->persist($second);
        $free = Planet::generatePlanet(new PlanetId('9999aaaa-0000-4000-8000-000000000003'), PlanetType::DESERT);
        $system->addPlanet($free);
        $this->em->persist($free);
        // Voll bis über den Rand: der nächste Tick meldet verfallenen Überschuss.
        $this->building($this->home, BuildingType::IRON_MINE, 3);
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(100000);
        $this->em->flush();

        $output = $this->play(['Status', 'Galaxie', 'Zeit vorspulen', '+1 h', 'Demo zurücksetzen', 'ja', 'Status', 'Beenden']);

        $flat = $this->flat($output);
        self::assertStringNotContainsString('[ERROR]', $output, $output);
        self::assertStringContainsString('POI Wurmloch #ABAB', $flat);
        self::assertStringContainsString('Gegenstück Wurmloch #CDCD', $flat);
        self::assertStringContainsString('#9999', $flat);
        self::assertStringContainsString('Demo zurückgesetzt. Neuer Spieler #', $flat);
        self::assertDoesNotMatchRegularExpression(self::UUID, $output);
    }

    private function buildWorld(bool $unfinished): void
    {
        foreach (self::WORLD as $mark => [$type, $kind, $level]) {
            $building = Building::createNewBuilding($type, $kind, $this->id($mark));
            $building->setLevel($level);
            $building->setFinishedAt(new DateTimeImmutable($unfinished ? '2030-01-02' : '2000-01-01'));
            if (!$unfinished) {
                $building->decay(30);
            }
            $this->home->addBuilding($building);
            $this->em->persist($building);
        }
        $this->home->getPopulation()->grow(150);
        foreach (ResourceType::cases() as $type) {
            $this->home->ensureResource($type)->setAmount(900);
        }
        $this->em->flush();
    }

    private function id(string $mark): BuildingId
    {
        return new BuildingId($mark . '0000-0000-4000-8000-000000000000');
    }

    private function find(string $mark): Building
    {
        return $this->em->find(Building::class, $this->id($mark));
    }

    /** @return list<string> Zeilen der Auswahl unter der Frage, ohne Nummer und ohne Zurück */
    private function lines(string $output, string $question): array
    {
        $pattern = '/^ ' . preg_quote($question, '/') . '[^\n]*:\n((?:[ \t]*\[[^\]\n]*\][^\n]*\n)+)/m';
        self::assertMatchesRegularExpression($pattern, $output);
        preg_match($pattern, $output, $match);
        preg_match_all('/^\s*\[([1-9]\d*)\s*\] (.*)$/m', $match[1], $lines);

        return array_map(trim(...), $lines[2]);
    }

    private function flat(string $output): string
    {
        return preg_replace('/\s+/', ' ', $output);
    }
}
