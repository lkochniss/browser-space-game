<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;

/**
 * T-204: Die Konsole lehnt eine Bergung mit vollem Laderaum wie das Web ab.
 */
final class SalvageFullHoldConsoleTest extends ConsoleTestCase
{
    public function test_a_full_hold_is_refused_in_german_and_nothing_is_booked(): void
    {
        // Eigenes System für das einzige Feld, damit die Nummern der Auswahl feststehen.
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt(1001, 1000);
        $this->em->persist($system);
        $system->addPlanet($this->home);
        $this->em->persist(new AsteroidField(PoiId::generate(), $system, 'Kennfeld', ['iron_ore' => 500]));
        $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, 0, 0, 0, 500);
        $ship->setPlanet($this->home);
        $ship->loadResourceCargo(ResourceType::IRON_ORE, $ship->maxAddableResource(ResourceType::IRON_ORE, 100_000));
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(1000);
        }
        $this->em->persist($ship);
        $this->em->flush();
        // Ein Lauf ohne Aktion vorweg, damit Nachrüstungen beim Laden nicht als Änderung zählen.
        $this->play(['Beenden']);
        $before = $this->databaseDump();

        $output = $this->play(['Bergung starten', '1', '1', '1', 'Beenden']);

        self::assertStringContainsString('Der Laderaum ist zu klein', $output);
        self::assertStringNotContainsString('Bergung gestartet', $output);
        self::assertSame($before, $this->databaseDump());
        $entry = $this->logEntries(1)[0];
        self::assertSame(['Bergung starten', false], [$entry['action'], $entry['success']]);
    }
}
