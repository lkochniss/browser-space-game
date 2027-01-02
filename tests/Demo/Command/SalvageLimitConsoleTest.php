<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;

/**
 * T-405: Höchstbelegung, Warnung und Grenze in der Konsole. Laderaum und Feld sind so groß, dass nur die Grenze stoppt,
 * das Lager hat für Eisenerz nur einen Anteil von 10 %.
 */
final class SalvageLimitConsoleTest extends ConsoleTestCase
{
    private Ship $ship;
    private AsteroidField $field;
    /** Anteil von Eisenerz am Schüttgutlager der Demo-Heimat, in Einheiten. */
    private int $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->home->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(1000);
        }
        $this->field = new AsteroidField(PoiId::generate(), $this->home->getSolarSystem(), 'Kennfeld', ['iron_ore' => 100_000]);
        $this->em->persist($this->field);
        $this->ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, cargoVolumeCapacity: 100_000);
        $this->ship->setPlanet($this->home);
        $this->em->persist($this->ship);
        $this->em->flush();
        $this->room = $this->home->maxAddableQuantity(ResourceType::IRON_ORE, 100_000, $this->clock->now());
        self::assertGreaterThan(0, $this->room);
        self::assertLessThan(3000, $this->room);
    }

    public function test_the_preview_and_warning_come_before_the_start_which_still_works(): void
    {
        $output = $this->play([...$this->choose(), 'Ohne Grenze', 'Beenden']);

        self::assertStringContainsString('Belegt höchstens 100000 m³', $output);
        self::assertStringContainsString(sprintf(': %d m³.', $this->room * 2), $output);
        $flat = (string) preg_replace('/\s+/', ' ', $output);
        self::assertStringContainsString(sprintf('fehlt Lagerplatz für %d Eisenerz', 50_000 - $this->room), $flat);
        self::assertTrue($this->fresh($this->ship)->isSalvaging());
        self::assertNull($this->fresh($this->ship)->getSalvageAmountLeft());
        self::assertNull($this->fresh($this->ship)->getSalvageUntil());
    }

    public function test_the_suggested_amount_is_what_fits_and_the_salvage_ends_there(): void
    {
        // Leere Antwort übernimmt den Vorschlag.
        $output = $this->play([...$this->choose(), 'Menge (Einheiten)', '', 'Status', 'Zeit vorspulen', 'Sekunden eingeben', '3600', 'Beenden']);

        self::assertStringContainsString(sprintf('Belegt höchstens %d m³', $this->room * 2), $output);
        self::assertStringContainsString(sprintf('Hört nach noch %d Einheiten auf.', $this->room), $output);
        self::assertSame($this->room, $this->fresh($this->ship)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(100_000 - $this->room, $this->fresh($this->field)->getAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->fresh($this->ship)->isSalvaging());
    }

    public function test_a_time_limit_ends_the_salvage_during_a_long_jump(): void
    {
        $this->play([...$this->choose(), 'Dauer (Stunden Spielzeit)', '2', 'Zeit vorspulen', 'Sekunden eingeben', '86400', 'Beenden']);

        self::assertSame(6000, $this->fresh($this->ship)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertFalse($this->fresh($this->ship)->isSalvaging());
    }

    public function test_an_invalid_limit_is_refused_in_german_and_nothing_changes(): void
    {
        $this->play(['Beenden']);
        $before = $this->databaseDump();

        $output = $this->play([...$this->choose(), 'Menge (Einheiten)', '-5', 'Beenden']);

        self::assertStringContainsString('Die Grenze der Bergung muss eine ganze Zahl', $output);
        self::assertStringNotContainsString('Bergung gestartet', $output);
        self::assertSame($before, $this->databaseDump());
    }

    /** @return list<string> */
    private function choose(): array
    {
        return ['Bergung starten', (string) $this->ship->getId(), (string) $this->field->getId(), 'Eisenerz'];
    }
}
