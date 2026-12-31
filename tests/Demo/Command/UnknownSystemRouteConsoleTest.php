<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Common\Interface\CommandBusInterface;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;

/**
 * T-368: Flug mit zwei Sprüngen (Heimat 1000, Mitte 1002, Ziel 1003, Sprungweite 2). Die Konsole nennt das mittlere System nur, wenn
 * der Spieler es kennt.
 */
final class UnknownSystemRouteConsoleTest extends ConsoleTestCase
{
    private const HIDDEN = 'Sprung zum Rand eines unentdeckten Systems';
    private const MIDDLE = 'Kennwort-Mitte';
    private const TARGET_JUMP = 'Sprung zum Rand von Kennwort-Ziel';

    private SolarSystem $middle;
    private SolarSystem $far;
    private Planet $free;
    private string $fleetId;
    private string $colonyShipId;
    private string $escortId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->home->getSolarSystem()->placeAt(1000, 1000);
        $this->home->setOrbit(4);
        $this->middle = $this->system(self::MIDDLE, 1002);
        $this->far = $this->system('Kennwort-Ziel', 1003);
        $this->free = $this->planet($this->far);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 900, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        // Zwei Sprünge brauchen mehr, als ein Tank fasst: der Rest kommt aus der Fracht des Transporters.
        $transport = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        foreach (Ship::TANK_RESOURCES as $type) {
            $transport->loadResourceCargo($type, 300);
        }
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        foreach ([$transport, $colonyShip] as $ship) {
            $ship->setPlanet($this->home);
            $this->em->persist($ship);
        }
        $this->explore($this->player, $this->far);
        $this->em->flush();
        $fleet = self::getContainer()->get(CommandBusInterface::class)->dispatch(new CreateFleetCommand($this->player->getId(), [$transport->getId()]));
        $this->fleetId = (string) $fleet->getId();
        $this->colonyShipId = (string) $colonyShip->getId();
        // Begleiter darf nur ein Schiff ohne Flotte sein.
        $escort = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        foreach (Ship::TANK_RESOURCES as $type) {
            $escort->loadResourceCargo($type, 300);
        }
        $escort->setPlanet($this->home);
        $this->em->persist($escort);
        $this->em->flush();
        $this->escortId = (string) $escort->getId();
    }

    public function test_fleet_move_and_status_hide_the_undiscovered_middle_system(): void
    {
        $output = $this->flat(['Flug starten', $this->fleetId, (string) $this->free->getId(), '', 'Status', 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertSame(1, substr_count($output, self::HIDDEN));
        self::assertStringContainsString(self::TARGET_JUMP, $output);
        self::assertStringNotContainsString(self::MIDDLE, $output);
        self::assertTrue($this->em->find(Fleet::class, new FleetId($this->fleetId))->isInTransit());
    }

    public function test_fleet_move_names_a_system_with_an_own_planet_without_a_discovery(): void
    {
        $this->player->claimPlanet($this->planet($this->middle));
        $this->em->flush();

        $output = $this->flat(['Flug starten', $this->fleetId, (string) $this->free->getId(), '0', 'Beenden']);

        self::assertStringContainsString('Sprung zum Rand von ' . self::MIDDLE, $output);
        self::assertStringNotContainsString(self::HIDDEN, $output);
    }

    public function test_colonize_hides_the_undiscovered_middle_system(): void
    {
        $output = $this->colonize();

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString(self::HIDDEN, $output);
        self::assertStringContainsString(self::TARGET_JUMP, $output);
        self::assertStringNotContainsString(self::MIDDLE, $output);
        self::assertNotNull($this->em->find(Ship::class, new ShipId($this->colonyShipId))->getFleet());
    }

    public function test_colonize_names_a_discovered_middle_system(): void
    {
        $this->explore($this->player, $this->middle);

        $output = $this->colonize();

        self::assertStringContainsString('Sprung zum Rand von ' . self::MIDDLE, $output);
        self::assertStringNotContainsString(self::HIDDEN, $output);
    }

    /** Die Zielliste zeigt auch bei abgelehnten Zielen die Abschnitte. */
    public function test_refusals_do_not_name_the_middle_system(): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(0);
        }
        $this->em->flush();

        $colonize = $this->colonize();
        $move = $this->flat(['Flug starten', $this->fleetId, (string) $this->free->getId(), 'Beenden']);

        self::assertStringContainsString('nicht möglich', $colonize);
        self::assertStringContainsString(self::HIDDEN, $colonize);
        self::assertStringContainsString('[ERROR]', $colonize);
        self::assertStringContainsString('[ERROR]', $move);
        self::assertStringNotContainsString(self::MIDDLE, $colonize . $move);
    }

    private function colonize(): string
    {
        return $this->flat(['Planet kolonisieren', $this->colonyShipId, $this->escortId, (string) $this->free->getId(), 'Beenden']);
    }

    /**
     * @param list<string> $inputs
     *
     * @return string Ausgabe in einer Zeile
     */
    private function flat(array $inputs): string
    {
        return (string) preg_replace('/\s+/', ' ', $this->play($inputs));
    }

    private function system(string $name, int $x): SolarSystem
    {
        $system = new SolarSystem(SolarSystemId::generate(), $name);
        $system->placeAt($x, 1000);
        $this->em->persist($system);

        return $system;
    }

    private function planet(SolarSystem $system): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(4);
        $system->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }
}
