<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\GameState\ValueObject\ObjectLabel;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Trade\Service\StrandedFleetService;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-307: Konsole vor dem Start, unterwegs, beim Warten und beim Abbruch.
 */
final class RouteConsoleTest extends IntegrationTestCase
{
    private string $tmpDir;
    private AdjustableClock $clock;
    private Player $player;
    private Planet $home;
    private Planet $a;
    private Planet $b;
    private Planet $target;
    private Ship $ship;
    private Fleet $fleet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/route-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        // Eigene Reihe weit weg von der Demo-Galaxie: Stopps bei 2 und 4, Ziel bei 6.
        $this->home->getSolarSystem()->placeAt(1000, 1000);
        $this->home->setOrbit(4);
        $this->a = $this->planet(1002);
        $this->b = $this->planet(1004);
        $this->target = $this->planet(1006);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        foreach ([$this->home, $this->a, $this->b] as $planet) {
            foreach (Ship::TANK_RESOURCES as $type) {
                $planet->ensureResource($type)->setAmount($planet === $this->b ? 0 : 130);
            }
        }
        $this->ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $this->ship->setPlanet($this->home);
        $this->em->persist($this->ship);
        $this->em->flush();
        $this->fleet = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new CreateFleetCommand($this->player->getId(), [$this->ship->getId()]));
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_stops_duration_and_consumption_are_shown_and_declining_changes_nothing(): void
    {
        $output = $this->play(['Flug starten', (string) $this->fleet->getId(), (string) $this->target->getId(), '', 'no', 'Beenden']);

        self::assertStringContainsString('Flug: 11 h 20 min, 48 Ticks, Verbrauch je Schiff je 342 Wasser, Nahrung und Sauerstoff.', $output);
        self::assertStringContainsString(sprintf('Zwischenstopps (2): %s; %s', $this->label($this->a), $this->label($this->b)), $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertTrue($this->fleet->isDocked());
        self::assertNull($this->fleet->getRouteDestination());
        self::assertSame([0, 130], [$this->ship->getTankTicks(), $this->home->getResourceAmount(ResourceType::WATER)]);
    }

    /** T-383: Die Rückfrage hat die Vorgabe "ja". 0 darf sie nicht nehmen, die Flotte bleibt liegen. */
    public function test_zero_at_the_stopover_confirmation_does_not_start_the_flight(): void
    {
        $output = $this->play(['Flug starten', (string) $this->fleet->getId(), (string) $this->target->getId(), '', '0', 'Beenden']);

        self::assertStringContainsString('Flug über die Zwischenstopps starten? (ja/nein, [0] Zurück)', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertTrue($this->fleet->isDocked());
        self::assertNull($this->fleet->getRouteDestination());
        self::assertSame([0, 130], [$this->ship->getTankTicks(), $this->home->getResourceAmount(ResourceType::WATER)]);
    }

    public function test_status_shows_the_current_leg_and_then_why_the_fleet_waits(): void
    {
        $output = $this->play(['Flug starten', (string) $this->fleet->getId(), (string) $this->target->getId(), '', '', 'Status', 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString('erster Zwischenstopp erreicht', $output);
        self::assertStringContainsString(
            sprintf('Etappe 1/3 bis %s, Ziel %s', ObjectLabel::planetChoice($this->a), ObjectLabel::planetChoice($this->target)),
            $output,
        );

        $this->arriveLeg();
        self::assertStringContainsString(sprintf('Etappe 2/3 bis %s', ObjectLabel::planetChoice($this->b)), $this->play(['Status', 'Beenden']));

        $this->arriveLeg();
        $output = $this->play(['Status', 'Beenden']);
        self::assertStringContainsString(
            sprintf('wartet auf %s, Ziel %s: ', ObjectLabel::planetChoice($this->b), ObjectLabel::planetChoice($this->target)),
            $output,
        );
        self::assertMatchesRegularExpression('/wartet auf [^:]+, Ziel [^:]+: .*Wasser/', $output);
    }

    /** T-366 */
    public function test_status_warns_about_the_emergency_flight_until_the_fleet_can_leave(): void
    {
        self::assertTrue($this->home->isHomePlanet());
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $ship->setPlanet($this->b);
        $this->em->persist($ship);
        $this->em->flush();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
        self::getContainer()->get(StrandedFleetService::class)->runTickForPlayer($this->player, $this->clock->now());
        $this->clock->advanceSeconds(1350);

        $output = $this->play(['Status', 'Beenden']);

        // Einmal: die Flotte zu Hause bekommt keine Warnung.
        self::assertSame(1, substr_count($output, 'Warnung: Die Flotte sitzt fest.'));
        self::assertStringContainsString('Notheimflug in 23 h 37 min 30 s, die Fracht an Bord verfällt dabei.', $output);

        foreach (Ship::TANK_RESOURCES as $type) {
            $this->b->ensureResource($type)->setAmount(1000);
        }
        $this->em->flush();

        self::assertStringNotContainsString('Notheimflug', $this->play(['Status', 'Beenden']));
    }

    /** T-383: Auch die Routenwahl hat eine Vorgabe. 0 führt trotzdem zurück. */
    public function test_zero_at_the_route_selection_returns_without_flying(): void
    {
        $rich = $this->planet(1002);
        $rich->setOrbit(1);
        foreach (Ship::TANK_RESOURCES as $type) {
            $rich->ensureResource($type)->setAmount(900);
        }
        $this->em->flush();

        $output = $this->play(['Flug starten', (string) $this->fleet->getId(), (string) $this->b->getId(), '0', 'Beenden']);

        self::assertStringContainsString('[0] Zurück', $output);
        self::assertStringContainsString('Route: Größter Überschuss', $output);
        self::assertStringNotContainsString('Tanks ganz füllen', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertTrue($this->fleet->isDocked());
    }

    /** T-332 */
    public function test_the_console_offers_routes_and_flies_the_chosen_one(): void
    {
        $rich = $this->planet(1002);
        $rich->setOrbit(1);
        foreach (Ship::TANK_RESOURCES as $type) {
            $rich->ensureResource($type)->setAmount(900);
        }
        $this->em->flush();

        $output = $this->play(['Flug starten', (string) $this->fleet->getId(), (string) $this->b->getId(), 'Größter Überschuss', '', '', 'Status', 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString('Route: Schnellste, Wenigste Stopps', $output);
        self::assertStringContainsString('Route: Größter Überschuss', $output);
        self::assertMatchesRegularExpression(sprintf('/%s tankt die Flotte: \d+ Wasser, \d+ Nahrung, \d+ Sauerstoff\./', $this->label($rich)), $output);
        self::assertStringContainsString(sprintf('Etappe 1/2 bis %s', ObjectLabel::planetChoice($rich)), $output);
        self::assertSame([], $this->fleet->getRouteStops());
    }

    /** T-332 */
    public function test_the_status_says_that_the_chosen_route_was_dropped(): void
    {
        $rich = $this->planet(1002);
        foreach (Ship::TANK_RESOURCES as $type) {
            $rich->ensureResource($type)->setAmount(900);
            $this->b->ensureResource($type)->setAmount(900);
        }
        $this->em->flush();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new MoveFleetCommand(
            $this->fleet->getId(),
            $this->target->getId(),
            stops: [$rich->getId(), $this->a->getId(), $this->b->getId()],
        ));
        self::assertStringNotContainsString('die gewählte Route ging nicht mehr', $this->play(['Status', 'Beenden']));
        $this->player->getPlanets()->removeElement($this->a);
        $this->a->setPlayer(null);
        $this->em->flush();

        $this->arriveLeg();

        self::assertStringContainsString('die gewählte Route ging nicht mehr, die Flotte nahm einen anderen Weg', $this->play(['Status', 'Beenden']));
    }

    /** T-332 */
    public function test_the_console_offers_colony_routes_and_flies_the_chosen_one(): void
    {
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 500, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $rich = $this->planet(1002);
        $rich->setOrbit(1);
        foreach (Ship::TANK_RESOURCES as $type) {
            $rich->ensureResource($type)->setAmount(900);
        }
        // Sonst ließe das Planeten-Limit keine Kolonie zu.
        $this->player->getPlanets()->removeElement($this->target);
        $this->target->setPlayer(null);
        $free = $this->planet(1004, false);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $colonyShip->setPlanet($this->home);
        $this->em->persist($colonyShip);
        $this->em->flush();

        $output = $this->play(['Planet kolonisieren', (string) $colonyShip->getId(), 'keine', (string) $free->getId(), 'Größter Überschuss', 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString('Route: Schnellste, Wenigste Stopps', $output);
        self::assertStringContainsString('Route: Größter Überschuss', $output);
        $colonyShip = $this->fresh($colonyShip);
        self::assertSame($this->fresh($rich), $colonyShip->getFleet()?->getTargetPlanet());
        self::assertSame($this->fresh($free), $colonyShip->getFleet()?->getRouteDestination());
        self::assertSame([], $colonyShip->getFleet()?->getRouteStops());
    }

    public function test_the_console_aborts_a_flight_with_stopovers(): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(
            new MoveFleetCommand($this->fleet->getId(), new PlanetId((string) $this->target->getId())),
        );
        $this->clock->advanceSeconds(1350);

        $output = $this->play(['Flug abbrechen', (string) $this->fleet->getId(), 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString(sprintf('Flug abgebrochen — die Flotte erreicht %s', ObjectLabel::planetChoice($this->home)), $output);
        self::assertNull($this->fleet->getRouteDestination());
        self::assertSame($this->home, $this->fleet->getTargetPlanet());
    }

    /** T-333 */
    public function test_the_console_flies_to_a_rim_and_back_and_names_the_segments(): void
    {
        $system = $this->a->getSolarSystem();
        $fleetId = (string) $this->fleet->getId();

        $output = $this->play(['Flug starten', $fleetId, (string) $system->getId(), '', 'Status', 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString(sprintf('Zum Rand von %s: 0 h 33 min, je 17 Wasser', $this->home->getSolarSystem()->getName()), $output);
        self::assertStringContainsString(sprintf('Sprung zum Rand von %s: 2 h 40 min, je 80 Wasser', $system->getName()), $output);
        self::assertStringContainsString(sprintf('zum Rand von %s', $system->getName()), $output);

        $this->arriveLeg();
        $output = $this->play(['Status', 'Flotte auflösen', $fleetId, 'Flug abbrechen', $fleetId, 'Beenden']);

        self::assertStringContainsString(sprintf('am Rand von %s', $system->getName()), $output);
        self::assertStringContainsString('liegt am Rand eines Systems. Auflösen geht nur auf einem deiner Planeten.', $output);
        self::assertStringContainsString(sprintf('die Flotte erreicht %s', ObjectLabel::planetChoice($this->a)), $output);
        // Die abgelehnte Auflösung hat den EntityManager geleert.
        $this->fleet = $this->em->find(Fleet::class, $this->fleet->getId());
        $this->arriveLeg();
        self::assertTrue($this->fleet->getOriginPlanet()?->getId()->equals($this->a->getId()));
    }

    public function test_the_colony_target_list_names_the_stopovers(): void
    {
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 500, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $free = $this->planet(1004, false);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $colonyShip->setPlanet($this->home);
        $this->em->persist($colonyShip);
        $this->em->flush();

        $output = $this->play(['Planet kolonisieren', (string) $colonyShip->getId(), 'keine', (string) $free->getId(), 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertMatchesRegularExpression(
            sprintf('/%s — Flug 6 h 28 min, 26 Ticks, [^\[]*? über %s/', $this->label($free), $this->label($this->a)),
            $output,
        );
        self::assertStringContainsString('erster Zwischenstopp erreicht', $output);
    }

    public function test_a_colony_target_behind_a_dry_stop_is_marked_and_refused_with_the_same_reason(): void
    {
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 500, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->a->ensureResource(ResourceType::OXYGEN)->setAmount(0);
        $free = $this->planet(1004, false);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $colonyShip->setPlanet($this->home);
        $this->em->persist($colonyShip);
        $this->em->flush();

        $output = $this->play(['Planet kolonisieren', (string) $colonyShip->getId(), 'keine', (string) $free->getId(), 'Beenden']);

        $reason = 'Auf dem Zwischenstopp [^\]]*? kann das Schiff nicht genug tanken\. Es fehlt: 78 Sauerstoff';
        self::assertMatchesRegularExpression(
            sprintf('/%s — [^\[]*\[nicht möglich: %s/', $this->label($free), $reason),
            $output,
        );
        self::assertMatchesRegularExpression(sprintf('/\[ERROR\] Fehler: %s/', $reason), $output);
        self::assertNull($this->fresh($colonyShip)->getFleet());
        self::assertSame($this->home, $this->fresh($colonyShip)->getPlanet());
        self::assertSame(500, $this->home->getResourceAmount(ResourceType::OXYGEN));
    }

    /** T-328 */
    public function test_the_console_starts_a_colony_ship_with_an_escort(): void
    {
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 500, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $this->a->ensureResource($type)->setAmount(500);
        }
        $this->a->ensureResource(ResourceType::OXYGEN)->setAmount(0);
        $free = $this->planet(1004, false);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $escort = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 200);
        $escort->loadResourceCargo(ResourceType::OXYGEN, 150);
        foreach ([$colonyShip, $escort] as $ship) {
            $ship->setPlanet($this->home);
            $this->em->persist($ship);
        }
        $this->em->flush();

        $output = $this->play(['Planet kolonisieren', (string) $colonyShip->getId(), (string) $escort->getId(), (string) $free->getId(), 'Status', 'Beenden']);

        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringContainsString('aus der Fracht der Transporter: 144 Sauerstoff', $output);
        [$colonyShip, $escort] = [$this->fresh($colonyShip), $this->fresh($escort)];
        self::assertSame($colonyShip->getFleet(), $escort->getFleet());
        self::assertNotNull($escort->getFleet());
    }

    /** T-320 AC4: 2880 Vorräte und der Tank passen nicht in 2000. */
    public function test_a_colony_target_needing_more_than_the_storage_holds_says_so(): void
    {
        foreach (['water' => 2000, 'food' => 2000, 'oxygen' => 500, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $desert = Planet::generatePlanet(PlanetId::generate(), PlanetType::DESERT);
        $this->home->getSolarSystem()->addPlanet($desert);
        $this->em->persist($desert);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $colonyShip->setPlanet($this->home);
        $this->em->persist($colonyShip);
        $this->em->flush();

        $output = $this->play(['Planet kolonisieren', (string) $colonyShip->getId(), 'keine', (string) $desert->getId(), 'Beenden']);

        self::assertMatchesRegularExpression(
            sprintf('/%s — [^\[]*\[nicht möglich: [^\]]*Das Lager ist zu klein: Wassertank fasst höchstens \d+ Wasser/u', $this->label($desert)),
            $output,
        );
        self::assertMatchesRegularExpression('/\[ERROR\] Fehler: .*Wassertank fasst .*Kühllager fasst /u', $output);
        self::assertNull($this->fresh($colonyShip)->getFleet());
        self::assertSame(2000, $this->home->getResourceAmount(ResourceType::WATER));
    }

    /** T-335 */
    public function test_the_console_refuses_to_disband_at_a_free_planet_in_german_and_offers_no_unload(): void
    {
        $free = Planet::generatePlanet(PlanetId::generate());
        $this->home->getSolarSystem()->addPlanet($free);
        $this->em->persist($free);
        $freighter = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 200);
        $freighter->setPlanet($this->home);
        $freighter->loadResourceCargo(ResourceType::IRON_ORE, 20);
        $this->em->persist($freighter);
        $this->em->flush();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $atHome = (string) $this->fleet->getShips()->first()->getId();
        $this->fleet = $bus->dispatch(new CreateFleetCommand($this->player->getId(), [$freighter->getId()]));
        $bus->dispatch(new MoveFleetCommand($this->fleet->getId(), $free->getId()));
        $this->arriveLeg();
        $fleetId = $this->fleet->getId();
        $shipId = $freighter->getId();

        $output = $this->play(['Flotte auflösen', (string) $fleetId, 'Beenden']);

        self::assertStringContainsString('liegt auf keinem deiner Planeten. Auflösen geht nur dort', $output);
        self::assertStringNotContainsString('Flotte aufgelöst', $output);
        self::assertSame((string) $fleetId, (string) $this->em->find(Ship::class, $shipId)->getFleet()?->getId());

        // Die Konsole bietet zum Entladen nur Schiffe auf eigenen Planeten an.
        $output = $this->play(['Fracht entladen', $atHome, 'Beenden']);

        self::assertStringContainsString('#' . strtoupper(substr($atHome, 0, 4)), $output);
        self::assertStringNotContainsString('#' . strtoupper(substr((string) $shipId, 0, 4)), $output);
        self::assertSame(20, $this->em->find(Ship::class, $shipId)->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** T-350 */
    public function test_the_console_asks_before_jettisoning(): void
    {
        $freighter = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 500);
        $freighter->setPlanet($this->home);
        $freighter->loadResourceCargo(ResourceType::IRON_ORE, 30);
        $this->em->persist($freighter);
        $this->em->flush();
        $ship = (string) $freighter->getId();

        $output = $this->play(['Fracht abwerfen', $ship, 'Eisenerz', '', 'no', 'Beenden']);

        self::assertStringContainsString('30 Eisenerz unwiderruflich ins All abwerfen?', $output);
        self::assertSame(30, $this->em->find(Ship::class, new ShipId($ship))->getCargo()->getResource(ResourceType::IRON_ORE));

        $output = $this->play(['Fracht abwerfen', $ship, 'Eisenerz', '31', 'Fracht abwerfen', $ship, 'Eisenerz', '12', 'yes', 'Beenden']);

        self::assertStringContainsString('Zu wenig Eisenerz an Bord', $output);
        self::assertStringContainsString('12 Eisenerz abgeworfen.', $output);
        self::assertSame(18, $this->em->find(Ship::class, new ShipId($ship))->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** T-331 */
    public function test_the_console_shows_what_arrives_without_a_spaceport_before_and_after_unloading(): void
    {
        $colony = Planet::generatePlanet(PlanetId::generate());
        $this->home->getSolarSystem()->addPlanet($colony);
        $this->player->claimPlanet($colony);
        $freighter = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 500);
        $freighter->setPlanet($colony);
        $freighter->loadResourceCargo(ResourceType::IRON_ORE, 100);
        $freighter->loadResourceCargo(ResourceType::IRON_BAR, 20);
        $this->em->persist($colony);
        $this->em->persist($freighter);
        $this->em->flush();
        $ship = (string) $freighter->getId();
        $colonyId = $colony->getId();

        $output = $this->play(['Fracht entladen', $ship, 'Eisenerz', '100', 'Fracht entladen', $ship, 'Eisenbarren', '20', 'Beenden']);

        self::assertStringContainsString('Eisenerz: 100 an Bord, 80 würden ankommen', $output);
        self::assertStringContainsString('Eisenbarren: 20 an Bord, nicht entladbar', $output);
        self::assertStringContainsString('100 Eisenerz entladen: 80 kamen an, 20 gingen beim Eintritt verloren', $output);
        self::assertStringContainsString('Eisenbarren bleibt an Bord: Ohne fertigen Raumhafen', $output);
        self::assertSame(80, $this->em->find(Planet::class, $colonyId)->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(20, $this->em->find(Ship::class, new ShipId($ship))->getCargo()->getResource(ResourceType::IRON_BAR));
    }

    /** T-331: Steht der Raumhafen vorn, stimmen die Nummern der übrigen Gebäude trotzdem. */
    public function test_the_console_offers_no_upgrade_for_a_spaceport(): void
    {
        $colony = Planet::generatePlanet(PlanetId::generate());
        $this->home->getSolarSystem()->addPlanet($colony);
        $this->player->claimPlanet($colony);
        $this->em->persist($colony);
        $colony->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $this->em->flush();
        $planet = (string) $colony->getId();

        $output = $this->play(['Gebäude ausbauen', $planet, 'Beenden']);
        self::assertStringContainsString('Auf diesem Planeten lässt sich nichts ausbauen.', $output);

        $colony = $this->em->find(Planet::class, new PlanetId($planet));
        $colony->addBuilding(Building::createNewBuilding(BuildingType::HUB));
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);
        $colony->ensureResource(ResourceType::COAL)->setAmount(1000);
        $this->em->flush();

        $output = $this->play(['Gebäude ausbauen', $planet, '1', 'Beenden']);
        self::assertStringNotContainsString('Raumhafen →', $output);
        self::assertStringContainsString('Ausbau gestartet: Hub', $output);
    }

    /** T-331 */
    public function test_the_console_builds_a_spaceport_for_the_exact_cost_and_refuses_a_second(): void
    {
        $this->a->ensureResource(ResourceType::IRON_ORE)->setAmount(1200);
        $this->a->ensureResource(ResourceType::COAL)->setAmount(300);
        $this->a->getPopulation()->grow(30);
        $this->em->flush();
        $free = $this->a->getPopulation()->getFree();
        $slots = $this->a->getBuildingSlotsUsed();
        $state = fn (): array => [
            $this->a->getResourceAmount(ResourceType::IRON_ORE),
            $this->a->getResourceAmount(ResourceType::COAL),
            $this->a->getPopulation()->getFree(),
            $this->a->getBuildingSlotsUsed(),
        ];

        $output = $this->play(['Gebäude bauen', (string) $this->a->getId(), 'Raumhafen', 'Beenden']);

        self::assertStringContainsString('Raumhafen (500 Eisenerz, 100 Kohle, 10 Bevölkerung, 2 Bauplätze)', $output);
        self::assertStringContainsString('Bau gestartet: Raumhafen', $output);
        self::assertSame([700, 200, $free - 10, $slots + 2], $state());

        $output = $this->play(['Gebäude bauen', (string) $this->a->getId(), 'Raumhafen', 'Beenden']);

        self::assertStringContainsString('[ERROR]', $output);
        self::assertStringContainsString('Raumhafen gibt es auf jedem Planeten nur einmal.', $output);
        self::assertSame([700, 200, $free - 10, $slots + 2], $state());
    }

    /** T-331 */
    public function test_the_console_refuses_a_spaceport_on_the_home_planet(): void
    {
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(1200);
        $this->home->ensureResource(ResourceType::COAL)->setAmount(300);
        $this->em->flush();
        $slots = $this->home->getBuildingSlotsUsed();

        $output = $this->play(['Gebäude bauen', (string) $this->home->getId(), 'Raumhafen', 'Beenden']);

        self::assertStringContainsString('Dein Heimatplanet hat schon einen Raumhafen', $output);
        self::assertSame([1200, 300, $slots], [
            $this->home->getResourceAmount(ResourceType::IRON_ORE),
            $this->home->getResourceAmount(ResourceType::COAL),
            $this->home->getBuildingSlotsUsed(),
        ]);
    }

    private function arriveLeg(): void
    {
        $this->clock->reset($this->fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
    }

    private function planet(int $x, bool $own = true): Planet
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $planet = Planet::generatePlanet(PlanetId::generate());
        // Sonst würfelt der Spielstand die Umlaufbahn beim Laden aus (T-333).
        $planet->setOrbit(4);
        $system->addPlanet($planet);
        if ($own) {
            $this->player->claimPlanet($planet);
        }
        $this->em->persist($system);
        $this->em->persist($planet);
        $this->em->flush();
        if (!$own) {
            $this->explore($this->player, $system);
        }

        return $planet;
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
        foreach (['player', 'home', 'a', 'b', 'target', 'ship', 'fleet'] as $entity) {
            $this->$entity = $this->fresh($this->$entity);
        }

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
