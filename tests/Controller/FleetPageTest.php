<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\FleetId;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\SpaceStation;
use App\POI\ValueObject\PoiId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Trade\Service\StrandedFleetService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-315: Seite Schiffe und Flotten.
 *
 * Galaxie wie in RouteConsoleTest: Heimat x=1000, eigene Planeten bei 1002 (a) und 1004 (b, ohne Vorräte),
 * Ziel bei 1006. Zum Ziel: 11 h 20 min, 48 Ticks, 342 Vorrat, 3 Etappen über a und b.
 */
final class FleetPageTest extends WebTestCase
{
    private const NOW = '2030-01-01 12:00:00';
    private const LEG_SECONDS = 13_600;

    use CountdownAssertion;

    private KernelBrowser $client;
    private string $homeId;
    private string $aId;
    private string $bId;
    private string $targetId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->clock()->reset(new DateTimeImmutable(self::NOW));
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();

        $home = $this->home();
        $home->getSolarSystem()->placeAt(1000, 1000);
        $home->setOrbit(4);
        $this->homeId = (string) $home->getId();
        $this->aId = $this->addPlanet(1002, $this->player());
        $this->bId = $this->addPlanet(1004, $this->player());
        $this->targetId = $this->addPlanet(1006, $this->player());
        $this->em()->persist(PlayerResearch::generate($this->player(), 'ftl_hyperdrive', 1));
        foreach ([$this->homeId => 130, $this->aId => 120, $this->bId => 0] as $id => $amount) {
            $this->stock($id, $amount);
        }
        $this->em()->flush();
    }

    // --- AC1 ---------------------------------------------------------------

    public function test_every_planet_lists_exactly_its_ships_with_type_state_and_tank(): void
    {
        $ready = $this->addShip($this->homeId, ShipType::TRANSPORT_SMALL, 7);
        $building = $this->addShip($this->homeId, ShipType::COLONY_SHIP, 0, 600);
        $salvaging = $this->addShip($this->aId, ShipType::SALVAGE, 33);
        $this->ship($salvaging)->startSalvage('00000000-0000-4000-8000-000000000001', ResourceType::IRON_ORE, new DateTimeImmutable(self::NOW));
        $this->em()->flush();

        $crawler = $this->page();

        self::assertCount(4, $crawler->filter('[data-planet]'));
        $home = $crawler->filter(sprintf('[data-planet="%s"]', $this->homeId));
        self::assertEqualsCanonicalizing([$ready, $building], $home->filter('[data-ship]')->each(static fn (Crawler $s): string => $s->attr('data-ship')));
        $this->assertShip($home, $ready, 'Kleiner Transporter', 'ready', 'bereit', '7', '96');
        $this->assertShip($home, $building, 'Kolonieschiff', 'building', 'im Bau, Restzeit 10 min', '0', '120');
        $a = $crawler->filter(sprintf('[data-planet="%s"]', $this->aId));
        self::assertCount(1, $a->filter('[data-ship]'));
        $this->assertShip($a, $salvaging, 'Bergungsschiff', 'salvaging', 'birgt Eisenerz', '33', '144');
        self::assertCount(1, $crawler->filter(sprintf('[data-planet="%s"] [data-no-ships]', $this->bId)));
        // Nur fertige Schiffe ohne Flotte sind wählbar.
        self::assertSame([$ready, $salvaging], array_values(array_intersect([$ready, $building, $salvaging], $crawler->filter('input[name="ships[]"]')->each(static fn (Crawler $i): string => $i->attr('value')))));
        self::assertCount(2, $crawler->filter('input[name="ships[]"]'));
    }

    public function test_a_ship_under_construction_carries_the_rest_not_the_build_time(): void
    {
        $building = $this->addShip($this->homeId, ShipType::COLONY_SHIP, 0, 600);
        $this->clock()->advanceSeconds(100);

        $crawler = $this->page();

        self::assertCountdown($crawler->filter(sprintf('[data-ship="%s"]', $building)), 500, '8 min 20 s');
        self::assertCount(1, $crawler->filter('[data-remaining]'));
    }

    public function test_the_flight_preview_shows_a_duration_that_does_not_count_down(): void
    {
        $crawler = $this->preview($this->addFleet(), $this->targetId);

        self::assertCount(1, $crawler->filter('[data-duration]'));
        self::assertCount(0, $crawler->filter('[data-remaining], [data-controller~="countdown"]'));
    }

    public function test_docked_fleet_shows_its_location_and_no_destination_or_time(): void
    {
        $fleetId = $this->addFleet();

        $fleet = $this->fleetBox($this->page(), $fleetId);

        self::assertSame('docked', $fleet->attr('data-state'));
        self::assertStringContainsString($this->shortId($this->homeId), $fleet->filter('[data-location]')->text());
        self::assertCount(1, $fleet->filter('[data-ship]'));
        self::assertCount(0, $fleet->filter('[data-destination], [data-remaining], [data-leg], [data-waiting], [data-abort]'));
        self::assertCount(1, $fleet->filter('[data-target-form]'));
        self::assertCount(1, $fleet->filter('[data-disband]'));
    }

    public function test_fleet_in_flight_shows_destination_leg_remaining_time_and_current_tank(): void
    {
        $fleetId = $this->addFleet();
        $this->move($fleetId, $this->targetId);
        $filled = $this->ship($this->shipIdOf($fleetId))->getTankTicks();
        $this->clock()->advanceSeconds(1350);

        $fleet = $this->fleetBox($this->page(), $fleetId);

        self::assertSame('in_transit', $fleet->attr('data-state'));
        self::assertStringContainsString($this->shortId($this->targetId), $fleet->filter('[data-destination]')->text());
        self::assertSame('1/3', $fleet->filter('[data-leg]')->text());
        self::assertStringContainsString($this->shortId($this->aId), $fleet->filter('[data-leg-target]')->text());
        // 13600 s Etappe minus 1350 s.
        self::assertCountdown($fleet, 12_250, '3 h 24 min 10 s');
        // 1350 von 13600 s sind aufgerundet 12 Vorrat, gebucht wird erst bei Ankunft.
        // Die Etappe braucht 114, aufgefüllt wird so weit der Bestand (130) reicht.
        self::assertSame(130, $filled);
        self::assertSame('118', $fleet->filter('[data-tank]')->text());
        self::assertSame('in_flight', $fleet->filter('[data-ship]')->attr('data-state'));
        self::assertCount(0, $fleet->filter('[data-target-form], [data-disband], [data-location], [data-waiting]'));
        self::assertCount(1, $fleet->filter('[data-abort]'));
    }

    public function test_fleet_past_its_arrival_shows_no_remaining_time(): void
    {
        $fleetId = $this->addFleet();
        $this->move($fleetId, $this->aId);
        $this->clock()->advanceSeconds(self::LEG_SECONDS + 500);

        $fleet = $this->fleetBox($this->page(), $fleetId);

        self::assertSame('in_transit', $fleet->attr('data-state'));
        self::assertCount(1, $fleet->filter('[data-arrived]'));
        self::assertCount(0, $fleet->filter('[data-remaining]'));
        // Direkter Flug: keine Etappe, nichts abzubrechen.
        self::assertCount(0, $fleet->filter('[data-leg], [data-abort]'));
    }

    public function test_waiting_fleet_shows_stopover_leg_destination_and_reason(): void
    {
        $fleetId = $this->waitingFleet();

        $fleet = $this->fleetBox($this->page(), $fleetId);

        self::assertSame('waiting', $fleet->attr('data-state'));
        self::assertStringContainsString($this->shortId($this->bId), $fleet->filter('[data-location]')->text());
        self::assertStringContainsString($this->shortId($this->targetId), $fleet->filter('[data-destination]')->text());
        self::assertSame('2/3', $fleet->filter('[data-leg]')->text());
        self::assertStringStartsWith('Wartet: Die Vorräte der Schiffe reichen nicht.', $fleet->filter('[data-waiting]')->text());
        self::assertStringContainsString('Wasser', $fleet->filter('[data-waiting]')->text());
        self::assertCount(0, $fleet->filter('[data-remaining]'));
        self::assertCount(1, $fleet->filter('[data-abort]'));
    }

    // --- T-366: Warnung vor dem Notheimflug ----------------------------------

    public function test_a_stranded_fleet_is_warned_with_the_remaining_time_until_it_can_leave(): void
    {
        self::assertTrue($this->home()->isHomePlanet());
        $ship = $this->addShip($this->bId, ShipType::TRANSPORT_LARGE);
        $stranded = (string) $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($ship)]))->getId();
        // Kann weg: liegt zu Hause.
        $free = $this->addFleet();
        self::getContainer()->get(StrandedFleetService::class)->runTickForPlayer($this->player(), $this->clock()->now());
        $this->clock()->advanceSeconds(1350);

        $crawler = $this->page();

        $warning = $this->fleetBox($crawler, $stranded)->filter('[data-emergency-warning]');
        self::assertCount(1, $warning);
        self::assertStringContainsString('Notheimflug', $warning->text());
        self::assertStringContainsString('Die Fracht an Bord verfällt dabei.', $warning->text());
        self::assertCountdown($warning, 96 * 900 - 1350, '23 h 37 min 30 s');
        self::assertCount(0, $this->fleetBox($crawler, $free)->filter('[data-emergency-warning]'));

        // Vorrat ist da: die Warnung verschwindet sofort, noch vor dem nächsten Tick.
        $this->stock($this->bId, 1000);
        $this->em()->flush();
        self::assertNotNull($this->fleet($stranded)->getStrandedSince());

        self::assertCount(0, $this->page()->filter('[data-emergency-warning]'));
    }

    // --- AC2 ---------------------------------------------------------------

    public function test_without_a_shipyard_every_type_names_the_reason_and_is_disabled(): void
    {
        $home = $this->page()->filter(sprintf('[data-planet="%s"]', $this->homeId));

        self::assertCount(count(ShipType::cases()) + count(ShipClass::OFFERED), $home->filter('[data-option]'));
        foreach (ShipType::cases() as $type) {
            $option = $home->filter(sprintf('[data-option="%s"]', $type->value));
            self::assertSame(
                sprintf('Gesperrt: Auf dem Planeten %s fehlt eine fertige Raumwerft.', ObjectLabel::planet($this->home())),
                $option->filter('[data-blocker]')->text(),
                $type->value,
            );
            self::assertNotNull($option->filter('button')->attr('disabled'), $type->value);
        }
    }

    public function test_missing_resources_lock_a_type_with_reason_and_a_storage_limit_adds_a_hint(): void
    {
        $this->addShipyard();
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(60);
        $this->home()->setStorageLimitPercent(ResourceType::IRON_BAR, 0);
        $this->em()->flush();

        $option = $this->page()->filter(sprintf('[data-planet="%s"] [data-option="transport_small"]', $this->homeId));

        self::assertSame('Gesperrt: Zu wenig Eisenbarren: 80 nötig, 60 vorhanden.', $option->filter('[data-blocker]')->text());
        self::assertGreaterThan(0, $option->filter('[data-storage-hint]')->count());
        self::assertNotNull($option->filter('button')->attr('disabled'));
    }

    public function test_the_colony_ship_shows_its_price_of_150_iron_bars(): void
    {
        $this->addShipyard();
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(149);
        $this->em()->flush();

        $option = $this->page()->filter(sprintf('[data-planet="%s"] [data-option="colony_ship"]', $this->homeId));

        self::assertStringContainsString('Kosten: 150 Eisenbarren, 50 Bevölkerung.', $option->filter('[data-cost]')->text());
        self::assertSame('Gesperrt: Zu wenig Eisenbarren: 150 nötig, 149 vorhanden.', $option->filter('[data-blocker]')->text());
    }

    public function test_the_small_transporter_shows_its_price_of_80_iron_bars(): void
    {
        $this->addShipyard();
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(79);
        $this->em()->flush();

        $option = $this->page()->filter(sprintf('[data-planet="%s"] [data-option="transport_small"]', $this->homeId));

        self::assertStringContainsString('Kosten: 80 Eisenbarren, 15 Bevölkerung.', $option->filter('[data-cost]')->text());
        self::assertSame('Gesperrt: Zu wenig Eisenbarren: 80 nötig, 79 vorhanden.', $option->filter('[data-blocker]')->text());
    }

    /** T-339: Titanbarren statt Titanerz. */
    public function test_the_large_transporter_shows_its_price_with_25_titanium_bars(): void
    {
        $this->addShipyard();

        $option = $this->page()->filter(sprintf('[data-planet="%s"] [data-option="transport_large"]', $this->homeId));

        self::assertStringContainsString(
            'Kosten: 1000 Eisenbarren, 200 Aluminiumerz, 25 Titanbarren, 100 Bevölkerung.',
            $option->filter('[data-cost]')->text(),
        );
    }

    public function test_building_a_ship_creates_it_and_pays_its_cost(): void
    {
        $this->addShipyard();
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(200);
        $this->em()->flush();
        $free = $this->home()->getPopulation()->getFree();
        $option = $this->page()->filter(sprintf('[data-planet="%s"] [data-option="transport_small"]', $this->homeId));
        self::assertCount(0, $option->filter('[data-blocker]'));

        $this->client->submit($option->filter('form')->form());

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Erfolg: Bau gestartet: Kleiner Transporter.', $crawler->filter('[data-flash="success"]')->text());
        $ships = $this->em()->getRepository(Ship::class)->findAll();
        self::assertCount(1, $ships);
        self::assertSame(ShipType::TRANSPORT_SMALL, $ships[0]->getType());
        self::assertSame($this->homeId, (string) $ships[0]->getPlanet()?->getId());
        self::assertSame(120, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
        self::assertSame($free - 15, $this->home()->getPopulation()->getFree());
        $box = $crawler->filter(sprintf('[data-planet="%s"] [data-ship]', $this->homeId));
        self::assertSame('building', $box->attr('data-state'));
        self::assertSame('im Bau, Restzeit 30 min', $box->filter('[data-ship-state]')->text());
    }

    public function test_building_a_locked_type_shows_the_reason_and_changes_nothing(): void
    {
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/planets/%s/ships', $this->homeId), ['_token' => $token, 'type' => 'transport_small']);

        $this->assertRefused('fehlt eine fertige Raumwerft', $before);
    }

    public function test_unknown_ship_type_is_a_bad_request_and_changes_nothing(): void
    {
        $this->addShipyard();
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/planets/%s/ships', $this->homeId), ['_token' => $token, 'type' => 'todesstern']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame($before, $this->snapshot());
    }

    // --- AC3 ---------------------------------------------------------------

    public function test_a_fleet_is_formed_from_exactly_the_selected_ships_and_disbanded_again(): void
    {
        // Drei Schiffe, zwei gewählt (das erste und das letzte): "alle" oder "das erste" besteht nicht.
        $ids = [
            $this->addShip($this->homeId, ShipType::TRANSPORT_SMALL),
            $this->addShip($this->homeId, ShipType::TRANSPORT_MEDIUM),
            $this->addShip($this->homeId, ShipType::TRANSPORT_LARGE),
        ];
        $form = $this->page()->filter(sprintf('[data-planet="%s"] [data-create-fleet]', $this->homeId))->form();
        $values = $form->getPhpValues();
        $values['ships'] = [$ids[0], $ids[2]];

        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('gebildet.', $crawler->filter('[data-flash="success"]')->text());
        $fleets = $this->em()->getRepository(Fleet::class)->findAll();
        self::assertCount(1, $fleets);
        self::assertSame($this->homeId, (string) $fleets[0]->getOriginPlanet()?->getId());
        $fleetId = (string) $fleets[0]->getId();
        self::assertSame($fleetId, (string) $this->ship($ids[0])->getFleet()?->getId());
        self::assertNull($this->ship($ids[1])->getFleet());
        self::assertSame($fleetId, (string) $this->ship($ids[2])->getFleet()?->getId());
        self::assertCount(2, $this->fleetBox($crawler, $fleetId)->filter('[data-ship]'));

        $this->client->submit($this->fleetBox($crawler, $fleetId)->filter('[data-disband]')->form());

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('aufgelöst.', $crawler->filter('[data-flash="success"]')->text());
        self::assertCount(0, $crawler->filter('[data-fleet]'));
        $this->em()->clear();
        self::assertCount(0, $this->em()->getRepository(Fleet::class)->findAll());
        foreach ($ids as $id) {
            self::assertNull($this->ship($id)->getFleet());
            self::assertSame($this->homeId, (string) $this->ship($id)->getPlanet()?->getId());
        }
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function badSelections(): iterable
    {
        yield 'nichts gewählt' => [[], 'Wähle mindestens ein Schiff'];
        yield 'zwei Planeten' => [['home', 'a'], 'Alle Schiffe einer Flotte müssen auf demselben Planeten liegen'];
        yield 'im Bau' => [['home', 'building'], 'ist noch im Bau'];
    }

    /** @param list<string> $selection */
    #[DataProvider('badSelections')]
    public function test_refused_selection_shows_message_and_forms_no_fleet(array $selection, string $message): void
    {
        $ships = [
            'home' => $this->addShip($this->homeId),
            'a' => $this->addShip($this->aId),
            'building' => $this->addShip($this->homeId, ShipType::TRANSPORT_SMALL, 0, 600),
        ];
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', '/fleets', ['_token' => $token, 'ships' => array_map(static fn (string $k): string => $ships[$k], $selection)]);

        $this->assertRefused($message, $before);
    }

    // --- AC4 ---------------------------------------------------------------

    public function test_preview_shows_the_route_changes_nothing_and_confirming_starts_it(): void
    {
        $fleetId = $this->addFleet();
        $form = $this->fleetBox($this->page(), $fleetId)->filter('[data-target-form]')->form();
        $form['target']->setValue($this->targetId);
        $before = $this->snapshot();

        $crawler = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        $flight = $crawler->filter(sprintf('[data-flight="%s"]', $fleetId));
        self::assertStringContainsString($this->shortId($this->targetId), $flight->filter('[data-target]')->text());
        self::assertSame('11 h 20 min', $flight->filter('[data-duration]')->text());
        self::assertSame('48', $flight->filter('[data-ticks]')->text());
        self::assertSame('342', $flight->filter('[data-supplies]')->text());
        $stops = $flight->filter('[data-stops] li')->each(static fn (Crawler $li): string => $li->text());
        self::assertCount(2, $stops);
        self::assertStringContainsString($this->shortId($this->aId), $stops[0]);
        self::assertStringContainsString($this->shortId($this->bId), $stops[1]);
        self::assertSame($before, $this->snapshot());

        $this->client->submit($flight->filter('[data-confirm]')->form());

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Erster Zwischenstopp in 3 h 46 min 40 s.', $crawler->filter('[data-flash="success"]')->text());
        $fleet = $this->fleet($fleetId);
        self::assertTrue($fleet->isInTransit());
        self::assertSame($this->aId, (string) $fleet->getTargetPlanet()?->getId());
        self::assertSame($this->targetId, (string) $fleet->getRouteDestination()?->getId());
        self::assertFalse($fleet->isRouteFullTank());
        self::assertSame('in_transit', $this->fleetBox($crawler, $fleetId)->attr('data-state'));
    }

    /** T-332: Der innere Planet neben Stopp A ist langsamer, hat aber mehr Vorrat. */
    public function test_the_chosen_route_is_flown_and_an_impossible_one_refused(): void
    {
        $rich = $this->addPlanet(1002, $this->player());
        $this->planet($rich)->setOrbit(1);
        $this->stock($rich, 900);
        $this->em()->flush();
        $fleetId = $this->addFleet();

        $crawler = $this->preview($fleetId, $this->bId);

        $routes = $crawler->filter('[data-routes] [data-route]');
        self::assertCount(2, $routes);
        self::assertSame(
            ['Schnellste, Wenigste Stopps', 'Größter Überschuss'],
            $routes->filter('[data-route-names]')->each(static fn (Crawler $names): string => $names->text()),
        );
        self::assertSame([$this->aId, $rich], $routes->filter('input[name="stops"]')->each(static fn (Crawler $radio): string => $radio->attr('value')));
        self::assertMatchesRegularExpression('/^(\d+) Wasser, \1 Nahrung, \1 Sauerstoff$/', $routes->last()->filter('[data-stop-refuels]')->text());
        $form = $crawler->filter('[data-confirm]')->form();
        self::assertSame($this->aId, $form['stops']->getValue());

        // Unmögliche und kaputte Stopps ändern nichts.
        $values = $form->getPhpValues();
        $this->client->request('POST', $form->getUri(), ['stops' => $this->targetId . ',' . $this->targetId] + $values);
        self::assertStringContainsString('Die gewählte Route geht nicht mehr.', $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        $this->client->request('POST', $form->getUri(), ['stops' => 'x'] + $values);
        self::assertResponseStatusCodeSame(400);
        self::assertTrue($this->fleet($fleetId)->isDocked());

        $form['stops']->select($rich);
        $this->client->submit($form);

        self::assertResponseRedirects('/fleets', 303);
        self::assertSame($rich, (string) $this->fleet($fleetId)->getTargetPlanet()?->getId());
        self::assertSame([], $this->fleet($fleetId)->getRouteStops());
    }

    /** T-332: Gewählt sind drei Stopps, a geht unterwegs verloren: von dort aus geht es über b weiter. */
    public function test_the_page_says_that_the_chosen_route_was_dropped_until_the_next_start(): void
    {
        $rich = $this->addPlanet(1002, $this->player());
        $this->stock($rich, 900);
        $this->stock($this->bId, 900);
        $this->em()->flush();
        $fleetId = $this->addFleet();
        $this->bus()->dispatch(new MoveFleetCommand(
            new FleetId($fleetId),
            new PlanetId($this->targetId),
            stops: [new PlanetId($rich), new PlanetId($this->aId), new PlanetId($this->bId)],
        ));
        self::assertCount(0, $this->fleetBox($this->page(), $fleetId)->filter('[data-route-changed]'));
        $a = $this->planet($this->aId);
        $a->getPlayer()?->getPlanets()->removeElement($a);
        $a->setPlayer(null);
        $this->em()->flush();

        $this->arriveLeg($fleetId);

        self::assertSame(
            'Die gewählte Route ging nicht mehr. Die Flotte hat einen anderen Weg genommen.',
            $this->fleetBox($this->page(), $fleetId)->filter('[data-route-changed]')->text(),
        );
        while (!$this->fleet($fleetId)->isDocked()) {
            $this->arriveLeg($fleetId);
        }
        self::assertSame($this->targetId, (string) $this->fleet($fleetId)->getOriginPlanet()?->getId());
        self::assertCount(1, $this->fleetBox($this->page(), $fleetId)->filter('[data-route-changed]'));

        $this->stock($this->targetId, 1000);
        $this->em()->flush();
        $this->move($fleetId, $this->bId);
        self::assertCount(0, $this->fleetBox($this->page(), $fleetId)->filter('[data-route-changed]'));
    }

    private function arriveLeg(string $fleetId): void
    {
        $this->clock()->reset($this->fleet($fleetId)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
    }

    /** @return iterable<string, array{bool, int}> */
    public static function tankChoices(): iterable
    {
        yield 'nur nötig' => [false, 148];
        yield 'ganz voll' => [true, 192];
    }

    #[DataProvider('tankChoices')]
    public function test_direct_flight_fills_the_tank_as_chosen(bool $full, int $tank): void
    {
        $this->stock($this->homeId, 1000);
        $this->em()->flush();
        $near = $this->addPlanet(1001, $this->player());
        $fleetId = $this->addFleet();
        $crawler = $this->preview($fleetId, $near);
        self::assertSame('2 h 26 min 40 s', $crawler->filter('[data-duration]')->text());
        self::assertSame('10', $crawler->filter('[data-ticks]')->text());
        self::assertCount(1, $crawler->filter('[data-direct]'));
        self::assertCount(0, $crawler->filter('[data-stops]'));
        $form = $crawler->filter('[data-confirm]')->form();
        if ($full) {
            $form['full_tank']->tick();
        }

        $this->client->submit($form);

        self::assertStringContainsString('Ankunft in 2 h 26 min 40 s.', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        self::assertSame($tank, $this->ship($this->shipIdOf($fleetId))->getTankTicks());
        self::assertSame(1000 - $tank, $this->planet($this->homeId)->getResourceAmount(ResourceType::WATER));
    }

    public function test_full_tank_is_remembered_for_the_last_leg_of_a_route(): void
    {
        $fleetId = $this->addFleet();
        $form = $this->preview($fleetId, $this->targetId)->filter('[data-confirm]')->form();
        $form['full_tank']->tick();

        $this->client->submit($form);

        self::assertResponseRedirects('/fleets', 303);
        self::assertTrue($this->fleet($fleetId)->isRouteFullTank());
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusedFlights(): iterable
    {
        yield 'keine Vorräte' => ['no_supplies', 'Die Vorräte der Schiffe reichen nicht.'];
        yield 'ohne FTL' => ['no_ftl', 'die Forschung Hyperraum-Antrieb (FTL Tier-1) auf Stufe 1'];
        yield 'Ziel ist Start' => ['same', 'Start und Ziel sind gleich'];
    }

    #[DataProvider('refusedFlights')]
    public function test_refused_flight_shows_the_reason_in_the_preview_and_on_start_and_changes_nothing(string $case, string $message): void
    {
        $fleetId = $this->addFleet();
        $target = $this->targetId;
        if ($case === 'no_supplies') {
            $this->stock($this->homeId, 0);
        } elseif ($case === 'no_ftl') {
            $this->em()->getConnection()->executeStatement("DELETE FROM player_research WHERE node_slug = 'ftl_hyperdrive'");
        } else {
            $target = $this->homeId;
        }
        $this->em()->flush();
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->preview($fleetId, $target);

        self::assertStringContainsString($message, $crawler->filter('[data-refusal]')->text());
        self::assertCount(0, $crawler->filter('[data-confirm], [data-duration]'));
        self::assertSame($before, $this->snapshot());

        $this->client->request('POST', sprintf('/fleets/%s/move', $fleetId), ['_token' => $token, 'target' => $target]);

        $this->assertRefused($message, $before);
    }

    // --- AC5 ---------------------------------------------------------------

    /** @return iterable<string, array{int, string, int}> */
    public static function abortMoments(): iterable
    {
        // Näher am Start: umkehren, Rückweg so lang wie der Hinweg bisher.
        yield 'früh' => [1350, 'home', 1350];
        // Näher am Stopp: weiterfliegen.
        yield 'spät' => [8000, 'a', 5600];
    }

    #[DataProvider('abortMoments')]
    public function test_a_flight_in_progress_is_aborted_to_the_nearest_own_planet(int $after, string $port, int $remaining): void
    {
        $fleetId = $this->addFleet();
        $this->move($fleetId, $this->targetId);
        $this->clock()->advanceSeconds($after);
        $portId = $port === 'home' ? $this->homeId : $this->aId;

        $this->client->submit($this->fleetBox($this->page(), $fleetId)->filter('[data-abort]')->form());

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Flug abgebrochen', $crawler->filter('[data-flash="success"]')->text());
        $fleet = $this->fleet($fleetId);
        self::assertNull($fleet->getRouteDestination());
        self::assertSame($portId, (string) $fleet->getTargetPlanet()?->getId());
        self::assertSame($this->clock()->now()->getTimestamp() + $remaining, $fleet->getArrivedAt()?->getTimestamp());
        $box = $this->fleetBox($crawler, $fleetId);
        self::assertStringContainsString($this->shortId($portId), $box->filter('[data-destination]')->text());
        self::assertCount(0, $box->filter('[data-abort], [data-leg]'));
    }

    public function test_a_waiting_flight_is_aborted_and_the_fleet_stays(): void
    {
        $fleetId = $this->waitingFleet();

        $this->client->submit($this->fleetBox($this->page(), $fleetId)->filter('[data-abort]')->form());

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('bleibt am Zwischenstopp', $crawler->filter('[data-flash="success"]')->text());
        $fleet = $this->fleet($fleetId);
        self::assertTrue($fleet->isDocked());
        self::assertNull($fleet->getRouteDestination());
        self::assertSame($this->bId, (string) $fleet->getOriginPlanet()?->getId());
        self::assertSame('docked', $this->fleetBox($crawler, $fleetId)->attr('data-state'));
    }

    // --- AC6 ---------------------------------------------------------------

    public function test_abort_of_a_direct_flight_is_refused(): void
    {
        $fleetId = $this->addFleet();
        $this->move($fleetId, $this->aId);
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/fleets/%s/abort', $fleetId), ['_token' => $token]);

        $this->assertRefused('ist auf keinem Flug, der sich jetzt abbrechen lässt', $before);
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function inTransitActions(): iterable
    {
        yield 'disband' => ['disband', []];
        yield 'move' => ['move', ['target' => 'b']];
    }

    /** @param array<string, string> $data */
    #[DataProvider('inTransitActions')]
    public function test_a_fleet_in_flight_cannot_be_moved_or_disbanded(string $action, array $data): void
    {
        $fleetId = $this->addFleet();
        $this->move($fleetId, $this->aId);
        if ($data !== []) {
            $data = ['target' => $this->bId];
        }
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/fleets/%s/%s', $fleetId, $action), ['_token' => $token] + $data);

        $this->assertRefused('ist gerade unterwegs', $before);
    }

    public function test_foreign_and_unknown_ids_are_404_and_change_nothing(): void
    {
        $own = $this->addShip($this->homeId);
        $other = new Player(PlayerId::generate());
        $this->em()->persist($other);
        $foreignPlanet = $this->addPlanet(1008, $other);
        $foreignAway = $this->addPlanet(1010, $other);
        $this->stock($foreignPlanet, 1000);
        $this->em()->flush();
        $foreignShip = $this->addShip($foreignPlanet);
        $foreignLoose = $this->addShip($foreignPlanet);
        // Eine wirklich vorhandene fremde Flotte, mit der jede Aktion für ihren Besitzer gelänge.
        $foreignFleet = (string) $this->bus()->dispatch(
            new CreateFleetCommand($other->getId(), [new ShipId($foreignShip)]),
        )->getId();
        $unknown = (string) FleetId::generate();
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->page();
        self::assertCount(0, $crawler->filter('[data-fleet]'));
        self::assertSame([$own], $crawler->filter('[data-ship]')->each(static fn (Crawler $s): string => $s->attr('data-ship')));

        $requests = [];
        foreach ([$foreignFleet, $unknown] as $fleet) {
            $requests[] = ['GET', sprintf('/fleets/%s/flight?target=%s', $fleet, $foreignAway), []];
            $requests[] = ['POST', sprintf('/fleets/%s/move', $fleet), ['target' => $foreignAway]];
            $requests[] = ['POST', sprintf('/fleets/%s/abort', $fleet), []];
            $requests[] = ['POST', sprintf('/fleets/%s/disband', $fleet), []];
        }
        $requests[] = ['POST', '/fleets', ['ships' => [$foreignLoose]]];
        $requests[] = ['POST', '/fleets', ['ships' => [$own, $foreignLoose]]];
        $requests[] = ['POST', '/fleets', ['ships' => [(string) ShipId::generate()]]];
        $requests[] = ['POST', sprintf('/planets/%s/ships', $foreignPlanet), ['type' => 'transport_small']];
        $requests[] = ['POST', sprintf('/planets/%s/ships', PlanetId::generate()), ['type' => 'transport_small']];

        foreach ($requests as [$method, $url, $data]) {
            $this->client->request($method, $url, $method === 'POST' ? ['_token' => $token] + $data : []);
            self::assertResponseStatusCodeSame(404, $method . ' ' . $url . ' ' . json_encode($data));
            self::assertSame($before, $this->snapshot(), $url);
        }
    }

    public function test_an_unknown_target_of_an_own_fleet_is_404(): void
    {
        $fleetId = $this->addFleet();
        $token = $this->token();
        $before = $this->snapshot();

        foreach ([(string) PlanetId::generate(), 'kein-uuid', ''] as $target) {
            $this->client->request('GET', sprintf('/fleets/%s/flight?target=%s', $fleetId, $target));
            self::assertResponseStatusCodeSame(404);
            $this->client->request('POST', sprintf('/fleets/%s/move', $fleetId), ['_token' => $token, 'target' => $target]);
            self::assertResponseStatusCodeSame(404);
        }

        self::assertSame($before, $this->snapshot());
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        foreach (['build', 'create', 'move', 'abort', 'disband'] as $action) {
            yield $action => [$action];
        }
    }

    #[DataProvider('actions')]
    public function test_missing_or_wrong_csrf_token_is_403_and_changes_nothing(string $action): void
    {
        // Jede Aktion wäre mit gültigem Token erfolgreich und würde den Zustand ändern.
        $this->addShipyard();
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(200);
        $this->em()->flush();
        $data = [];
        if ($action === 'build') {
            $url = sprintf('/planets/%s/ships', $this->homeId);
            $data = ['type' => 'transport_small'];
        } elseif ($action === 'create') {
            $url = '/fleets';
            $data = ['ships' => [$this->addShip($this->homeId)]];
        } else {
            $fleetId = $this->addFleet();
            $url = sprintf('/fleets/%s/%s', $fleetId, $action);
            if ($action === 'move') {
                $data = ['target' => $this->aId];
            } elseif ($action === 'abort') {
                $this->move($fleetId, $this->targetId);
                $this->clock()->advanceSeconds(1350);
            }
        }
        $token = $this->token();
        $before = $this->snapshot();

        foreach ([[], ['_token' => 'falsch']] as $wrong) {
            $this->client->request('POST', $url, $wrong + $data);
            self::assertResponseStatusCodeSame(403);
            self::assertSame($before, $this->snapshot());
        }

        // Gegenprobe.
        $this->client->request('POST', $url, ['_token' => $token] + $data);
        self::assertResponseRedirects('/fleets', 303);
        self::assertNotSame($before, $this->snapshot());
    }

    // --- Helfer ------------------------------------------------------------

    // --- T-327: Fracht ------------------------------------------------------

    public function test_every_docked_ship_shows_its_cargo_and_free_hold_in_cubic_metres(): void
    {
        // Verschiedene Ladungen und Laderäume. Erz braucht 2 m³ je Einheit: in Stück gerechnet wären 175 frei.
        $mixed = $this->addFreighter($this->homeId, ['water' => 20, 'iron_ore' => 5]);
        $empty = $this->addFreighter($this->aId, [], 500);
        $inFleet = $this->addFreighter($this->homeId, ['iron_ore' => 40]);
        $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($inFleet)]));

        $crawler = $this->page();

        foreach ([
            [$this->homeId, $mixed, '20 Wasser, 5 Eisenerz', '170', '200'],
            [$this->aId, $empty, 'leer', '500', '500'],
            [$this->homeId, $inFleet, '40 Eisenerz', '120', '200'],
        ] as [$planetId, $id, $cargo, $free, $capacity]) {
            $ship = $crawler->filter(sprintf('[data-planet="%s"] [data-ship="%s"]', $planetId, $id));
            self::assertCount(1, $ship, $id);
            self::assertSame($cargo, $ship->filter('[data-ship-cargo]')->text());
            self::assertSame($free, $ship->filter('[data-cargo-free]')->text());
            self::assertSame($capacity, $ship->filter('[data-cargo-capacity]')->text());
            self::assertCount(1, $crawler->filter(sprintf('[data-planet="%s"] [data-cargo-actions] [data-cargo-form="%s"]', $planetId, $id)), $id);
        }
        self::assertCount(3, $crawler->filter('[data-cargo-form]'));
    }

    public function test_loading_and_unloading_moves_exactly_the_amount_between_planet_and_ship(): void
    {
        $id = $this->addFreighter($this->homeId);
        $other = $this->addFreighter($this->homeId, ['iron_ore' => 7]);
        $this->setStock($this->homeId, ResourceType::IRON_ORE, 50);

        $this->submitCargo($id, ResourceType::IRON_ORE, 30, 'load');

        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('30 Eisenerz geladen auf', $crawler->filter('[data-flash="success"]')->text());
        self::assertSame(20, $this->planet($this->homeId)->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(30, $this->ship($id)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame('140', $crawler->filter(sprintf('[data-ship="%s"] [data-cargo-free]', $id))->text());

        $this->submitCargo($id, ResourceType::IRON_ORE, 10, 'unload');

        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('10 Eisenerz entladen von', $crawler->filter('[data-flash="success"]')->text());
        self::assertSame(30, $this->planet($this->homeId)->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(20, $this->ship($id)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(7, $this->ship($other)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(130, $this->planet($this->homeId)->getResourceAmount(ResourceType::WATER));
        self::assertSame(0, $this->ship($id)->getTankTicks());
    }

    /** @return iterable<string, array{string, int, string, string}> */
    public static function refusedCargo(): iterable
    {
        yield 'zu wenig Bestand' => ['water', 131, 'load', 'Zu wenig Wasser: 131 nötig, 130 vorhanden.'];
        // 167 Nahrung sind weniger als 200 Stück, aber 201 m³.
        yield 'Laderaum voll' => ['food', 167, 'load', 'Der Laderaum ist zu klein: 201 m³ nötig, 180 m³ frei.'];
        yield 'zu wenig an Bord' => ['water', 21, 'unload', 'Zu wenig Wasser an Bord: 21 nötig, 20 vorhanden.'];
    }

    #[DataProvider('refusedCargo')]
    public function test_a_refused_cargo_action_shows_a_german_reason_and_changes_nothing(string $resource, int $amount, string $action, string $message): void
    {
        $id = $this->addFreighter($this->homeId, ['water' => 20]);
        $this->setStock($this->homeId, ResourceType::FOOD, 500);
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', "/ships/$id/cargo", ['_token' => $token, 'resource' => $resource, 'amount' => (string) $amount, 'action' => $action]);

        $this->assertRefused($message, $before);
    }

    /** T-331 */
    public function test_a_colony_without_a_spaceport_shows_and_names_the_loss(): void
    {
        $colony = $this->addPlanet(1200, $this->player());
        $id = $this->addFreighter($colony, ['water' => 100, 'iron_bar' => 20]);

        $crawler = $this->page();
        self::assertCount(1, $crawler->filter('[data-no-spaceport]'));
        self::assertStringContainsString('nur 80 % an', $crawler->filter(sprintf('[data-planet="%s"] [data-no-spaceport]', $colony))->text());
        $form = $crawler->filter(sprintf('[data-cargo-form="%s"]', $id));
        self::assertSame('Wasser (Planet 0, an Bord 100, davon kommen 80 an)', $form->filter('option[value="water"]')->text());
        self::assertSame('Eisenbarren (Planet 0, an Bord 20, nicht entladbar)', $form->filter('option[value="iron_bar"]')->text());

        $post = ['_token' => $this->token(), 'amount' => '100', 'action' => 'unload', 'resource' => 'water'];
        $this->client->request('POST', "/ships/$id/cargo", $post);
        self::assertStringContainsString('Ohne Raumhafen kamen 80 an, 20 gingen', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        self::assertSame(80, $this->planet($colony)->getResourceAmount(ResourceType::WATER));
        self::assertSame(0, $this->ship($id)->getCargo()->getResource(ResourceType::WATER));

        $before = $this->snapshot();
        $this->client->request('POST', "/ships/$id/cargo", ['resource' => 'iron_bar', 'amount' => '20'] + $post);
        $this->assertRefused('Eisenbarren bleibt an Bord: Ohne fertigen Raumhafen', $before);
    }

    /** T-331: Die Grenze gilt für das, was ankommt: bei 40 freien Plätzen passen 50 Fracht. */
    public function test_a_colony_with_little_room_refuses_only_what_would_not_fit_after_the_loss(): void
    {
        $colony = $this->addPlanet(1200, $this->player());
        $id = $this->addFreighter($colony, ['water' => 100]);
        $water = $this->planet($colony)->ensureResource(ResourceType::WATER);
        $water->setAmount(0);
        $room = $this->planet($colony)->maxAddableQuantity(ResourceType::WATER, PHP_INT_MAX, $this->clock()->now());
        $water->setAmount($room - 40);
        $this->em()->flush();
        $form = ['_token' => $this->token(), 'resource' => 'water', 'amount' => '100', 'action' => 'unload'];
        $before = $this->snapshot();

        $this->client->request('POST', "/ships/$id/cargo", $form);
        $this->assertRefused('Von 100 Wasser passen nur 50 hinein.', $before);

        $this->client->request('POST', "/ships/$id/cargo", ['amount' => '50'] + $form);
        $this->client->followRedirect();

        self::assertSame($room, $this->planet($colony)->getResourceAmount(ResourceType::WATER));
        self::assertSame(50, $this->ship($id)->getCargo()->getResource(ResourceType::WATER));
    }

    public function test_a_ship_in_flight_has_no_cargo_action_and_a_post_is_refused(): void
    {
        $flying = $this->addFreighter($this->homeId, ['water' => 20]);
        $docked = $this->addFreighter($this->homeId);
        $this->stock($this->homeId, 1000);
        $this->em()->flush();
        $fleetId = (string) $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($flying)]))->getId();
        $token = $this->token();
        self::assertCount(1, $this->page()->filter(sprintf('[data-cargo-form="%s"]', $flying)));
        $this->move($fleetId, $this->aId);

        $crawler = $this->page();

        self::assertCount(1, $crawler->filter(sprintf('[data-ship="%s"]', $flying)));
        self::assertCount(0, $crawler->filter(sprintf('[data-cargo-form="%s"]', $flying)));
        self::assertCount(1, $crawler->filter(sprintf('[data-cargo-form="%s"]', $docked)));
        $before = $this->snapshot();
        foreach (['load', 'unload'] as $action) {
            $this->client->request('POST', "/ships/$flying/cargo", ['_token' => $token, 'resource' => 'water', 'amount' => '5', 'action' => $action]);
            $this->assertRefused('liegt an keinem Planeten.', $before);
        }
    }

    public function test_a_ship_under_construction_has_no_cargo_action_and_a_post_is_refused(): void
    {
        $id = $this->addShip($this->homeId, ShipType::TRANSPORT_SMALL, 0, 600);
        $token = $this->token();
        self::assertCount(0, $this->page()->filter(sprintf('[data-cargo-form="%s"]', $id)));
        $before = $this->snapshot();

        $this->client->request('POST', "/ships/$id/cargo", ['_token' => $token, 'resource' => 'water', 'amount' => '5', 'action' => 'load']);

        $this->assertRefused('ist noch im Bau.', $before);
    }

    public function test_cargo_of_foreign_unknown_or_unreachable_ships_is_404_and_changes_nothing(): void
    {
        $other = new Player(PlayerId::generate());
        $this->em()->persist($other);
        $foreignPlanet = $this->addPlanet(1008, $other);
        $this->setStock($foreignPlanet, ResourceType::WATER, 100);
        // Fremdes Schiff am fremden Planeten, und ein fremdes, das am eigenen Planeten liegt.
        $foreign = $this->addFreighter($foreignPlanet, ['water' => 20]);
        $visitor = $this->addFreighter($foreignPlanet, ['water' => 20]);
        $this->ship($visitor)->setPlanet($this->planet($this->homeId));
        // Eigene Schiffe: am fremden Planeten und an einer Raumstation.
        $away = $this->addFreighter($this->homeId, ['water' => 20]);
        $this->ship($away)->setPlanet($this->planet($foreignPlanet));
        $atStation = $this->addFreighter($this->homeId, ['water' => 20]);
        $station = new SpaceStation(PoiId::generate(), $this->home()->getSolarSystem(), $this->player());
        $this->em()->persist($station);
        $this->ship($atStation)->setStation($station);
        $this->em()->flush();
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->page();
        foreach ([$foreign, $visitor, $away, $atStation] as $id) {
            self::assertCount(0, $crawler->filter(sprintf('[data-cargo-form="%s"]', $id)), $id);
        }

        foreach ([$foreign, $visitor, $away, $atStation, (string) ShipId::generate(), 'kein-uuid'] as $id) {
            foreach (['load', 'unload'] as $action) {
                $this->client->request('POST', "/ships/$id/cargo", ['_token' => $token, 'resource' => 'water', 'amount' => '5', 'action' => $action]);
                self::assertResponseStatusCodeSame(404, "$id $action");
                self::assertSame($before, $this->snapshot(), "$id $action");
            }
        }
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function badCargoInput(): iterable
    {
        yield 'unbekannter Rohstoff' => [['resource' => 'gold']];
        yield 'ohne Rohstoff' => [['resource' => '']];
        yield 'unbekannte Aktion' => [['action' => 'jettison']];
        yield 'ohne Aktion' => [['action' => '']];
        yield 'Menge 0' => [['amount' => '0']];
        yield 'negative Menge' => [['amount' => '-5']];
        yield 'Kommazahl' => [['amount' => '1.5']];
        yield 'Text' => [['amount' => '5 Stück']];
        yield 'ohne Menge' => [['amount' => '']];
    }

    /** @param array<string, string> $wrong */
    #[DataProvider('badCargoInput')]
    public function test_bad_cargo_input_is_a_bad_request_and_changes_nothing(array $wrong): void
    {
        $id = $this->addFreighter($this->homeId, ['water' => 20]);
        $data = ['_token' => $this->token(), 'resource' => 'water', 'amount' => '5', 'action' => 'load'];
        $before = $this->snapshot();

        $this->client->request('POST', "/ships/$id/cargo", $wrong + $data);

        self::assertResponseStatusCodeSame(400);
        self::assertSame($before, $this->snapshot());
    }

    public function test_cargo_without_or_with_a_wrong_csrf_token_is_403_and_changes_nothing(): void
    {
        $id = $this->addFreighter($this->homeId, ['water' => 20]);
        $token = $this->token();
        $data = ['resource' => 'water', 'amount' => '5', 'action' => 'load'];
        $before = $this->snapshot();

        foreach ([[], ['_token' => 'falsch']] as $wrong) {
            $this->client->request('POST', "/ships/$id/cargo", $wrong + $data);
            self::assertResponseStatusCodeSame(403);
            self::assertSame($before, $this->snapshot());
        }

        // Gegenprobe.
        $this->client->request('POST', "/ships/$id/cargo", ['_token' => $token] + $data);
        self::assertResponseRedirects('/fleets', 303);
        self::assertSame(25, $this->ship($id)->getCargo()->getResource(ResourceType::WATER));
    }

    public function test_unloading_more_than_the_storage_takes_is_refused_and_changes_nothing(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0, 200);
        $ship->setPlanet($this->planet($this->homeId));
        $ship->loadResourceCargo(ResourceType::WATER, 20);
        $this->em()->persist($ship);
        $water = $this->planet($this->homeId)->ensureResource(ResourceType::WATER);
        $water->setAmount(0);
        $room = $this->planet($this->homeId)->maxAddableQuantity(ResourceType::WATER, PHP_INT_MAX, $this->clock()->now());
        $water->setAmount($room - 5);
        $this->em()->flush();
        $id = (string) $ship->getId();
        $form = ['_token' => $this->token(), 'resource' => 'water', 'amount' => '10', 'action' => 'unload'];
        $before = $this->snapshot();

        $this->client->request('POST', "/ships/$id/cargo", $form);

        $this->assertRefused('Von 10 Wasser passen nur 5 hinein.', $before);

        $this->client->request('POST', "/ships/$id/cargo", ['amount' => '5'] + $form);
        $this->client->followRedirect();

        self::assertSame($room, $this->planet($this->homeId)->getResourceAmount(ResourceType::WATER));
        self::assertSame(15, $this->ship($id)->getCargo()->getResource(ResourceType::WATER));
    }

    // --- T-333: Rand eines Systems ------------------------------------------

    public function test_the_preview_names_every_segment_with_duration_and_supplies(): void
    {
        // a ganz außen: der letzte Abschnitt ist kürzer als der erste.
        $this->planet($this->aId)->setOrbit(7);
        $this->em()->flush();

        $segments = $this->preview($this->addFleet(), $this->aId)->filter('[data-segment]');

        $homeSystem = $this->home()->getSolarSystem()->getName();
        $system = $this->planet($this->aId)->getSolarSystem()->getName();
        self::assertSame([
            sprintf('Zum Rand von %s: 33 min 20 s, je 17 Vorrat', $homeSystem),
            sprintf('Sprung zum Rand von %s: 2 h 40 min, je 80 Vorrat', $system),
            sprintf('Vom Rand zu %s: 13 min 20 s, je 7 Vorrat', ObjectLabel::planet($this->planet($this->aId))),
        ], $segments->each(static fn (Crawler $segment): string => $segment->text()));
    }

    public function test_a_fleet_flies_to_a_rim_waits_there_and_leaves_it_with_the_buttons_of_the_page(): void
    {
        $fleetId = $this->addFleet();
        $system = $this->planet($this->aId)->getSolarSystem();
        $rim = 'Rand von ' . $system->getName();

        $form = $this->fleetBox($this->page(), $fleetId)->filter('[data-target-form]')->form();
        $form['target']->select((string) $system->getId());
        $preview = $this->client->submit($form);
        self::assertCount(2, $preview->filter('[data-segment]'));
        $this->client->submit($preview->filter('form[data-confirm]')->form());
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('fliegt zum ' . $rim, $crawler->filter('[data-flash="success"]')->text());
        $fleet = $this->fleetBox($crawler, $fleetId);
        self::assertSame($rim, $fleet->filter('[data-destination]')->text());
        self::assertSame('Flug abbrechen', $fleet->filter('[data-abort] button')->text());

        $this->clock()->reset($this->fleet($fleetId)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        $fleet = $this->fleetBox($this->page(), $fleetId);
        self::assertSame('docked', $fleet->attr('data-state'));
        self::assertSame($rim, $fleet->filter('[data-location]')->text());
        self::assertCount(1, $fleet->filter('[data-at-rim]'));
        self::assertCount(1, $fleet->filter('[data-ship]'));
        self::assertCount(0, $fleet->filter('[data-disband], [data-disband-blocked]'));
        self::assertCount(0, $fleet->filter(sprintf('[data-target-form] option[value="%s"]', $system->getId())));

        // Von Hand geschickt: auch dann löst sich hier nichts auf, und der eigene Standort ist kein Ziel.
        $token = $this->token();
        $before = $this->snapshot();
        $this->client->request('POST', sprintf('/fleets/%s/disband', $fleetId), ['_token' => $token]);
        $this->assertRefused('Auflösen geht nur auf einem deiner Planeten', $before);
        $this->client->request('POST', sprintf('/fleets/%s/move', $fleetId), ['_token' => $token, 'target' => (string) $system->getId()]);
        $this->assertRefused('Start und Ziel sind gleich: ' . $rim, $before);

        $button = $this->fleetBox($this->page(), $fleetId)->filter('[data-abort] button');
        self::assertSame('Zum nächsten eigenen Planeten', $button->text());
        $this->client->submit($button->form());
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString($this->shortId($this->aId), $crawler->filter('[data-flash="success"]')->text());
        self::assertSame($this->aId, (string) $this->fleet($fleetId)->getTargetPlanet()?->getId());
    }

    /** @return iterable<string, array{bool}> */
    public static function notOwnPorts(): iterable
    {
        yield 'freier Planet' => [false];
        yield 'fremder Planet' => [true];
    }

    /** T-335 */
    #[DataProvider('notOwnPorts')]
    public function test_a_fleet_away_from_own_planets_has_no_disband_button_and_a_post_is_refused(bool $foreign): void
    {
        $port = Planet::generatePlanet(PlanetId::generate());
        $this->home()->getSolarSystem()->addPlanet($port);
        if ($foreign) {
            $stranger = new Player(PlayerId::generate());
            $this->em()->persist($stranger);
            $stranger->claimPlanet($port);
        }
        $this->em()->persist($port);
        $this->em()->flush();
        $portId = (string) $port->getId();
        $fleetId = $this->addFleet();
        $this->move($fleetId, $portId);
        $this->clock()->reset($this->fleet($fleetId)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();

        $fleet = $this->fleetBox($this->page(), $fleetId);
        self::assertSame('docked', $fleet->attr('data-state'));
        self::assertCount(0, $fleet->filter('[data-disband]'));
        self::assertCount(1, $fleet->filter('[data-disband-blocked]'));

        $token = $this->token();
        $before = $this->snapshot();
        $this->client->request('POST', sprintf('/fleets/%s/disband', $fleetId), ['_token' => $token]);

        $this->assertRefused('liegt auf keinem deiner Planeten. Auflösen geht nur dort', $before);
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/fleets');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function preview(string $fleetId, string $targetId): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/fleets/%s/flight?target=%s', $fleetId, $targetId));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function fleetBox(Crawler $crawler, string $fleetId): Crawler
    {
        $box = $crawler->filter(sprintf('[data-fleet="%s"]', $fleetId));
        self::assertCount(1, $box);

        return $box;
    }

    private function assertShip(Crawler $scope, string $id, string $type, string $state, string $stateText, string $tank, string $capacity): void
    {
        $ship = $scope->filter(sprintf('[data-ship="%s"]', $id));
        self::assertCount(1, $ship);
        self::assertSame($type . ' ' . $this->shortId($id), $ship->filter('[data-name]')->text());
        self::assertSame($state, $ship->attr('data-state'));
        self::assertSame($stateText, $ship->filter('[data-ship-state]')->text());
        self::assertSame($tank, $ship->filter('[data-tank]')->text());
        self::assertSame($capacity, $ship->filter('[data-tank-capacity]')->text());
    }

    /** @param array<string, mixed> $before */
    private function assertRefused(string $message, array $before): void
    {
        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString($message, $crawler->filter('[data-flash="error"]')->text());
        self::assertCount(0, $crawler->filter('[data-flash="success"]'));
        self::assertSame($before, $this->snapshot());
    }

    private function token(): string
    {
        return (string) $this->page()->filter('input[name="_token"]')->first()->attr('value');
    }

    private function shortId(string $id): string
    {
        return '#' . strtoupper(substr($id, 0, 4));
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function clock(): AdjustableClock
    {
        return self::getContainer()->get(AdjustableClock::class);
    }

    private function bus(): CommandBusInterface
    {
        return self::getContainer()->get(CommandBusInterface::class);
    }

    private function player(): Player
    {
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);

        return $player;
    }

    private function home(): Planet
    {
        return $this->player()->getPlanets()->first();
    }

    private function planet(string $id): Planet
    {
        return $this->em()->find(Planet::class, new PlanetId($id));
    }

    private function ship(string $id): Ship
    {
        return $this->em()->find(Ship::class, new ShipId($id));
    }

    private function fleet(string $id): Fleet
    {
        return $this->em()->find(Fleet::class, new FleetId($id));
    }

    private function shipIdOf(string $fleetId): string
    {
        return (string) $this->em()->getRepository(Ship::class)->findOneBy(['fleet' => $this->fleet($fleetId)])?->getId();
    }

    /** T-376 */
    public function test_free_people_board_and_leave_at_the_own_planet_within_the_command_limits(): void
    {
        (new StockLedger())->growPopulation($this->home(), 100);
        $id = $this->addFreighter($this->homeId);
        $this->em()->flush();
        $free = $this->planet($this->homeId)->getPopulation()->getFree();

        $this->submitPassengers($id, 10, 'load');
        self::assertStringContainsString('10 Einwohner geladen auf', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        self::assertSame(10, $this->ship($id)->getCargo()->getPopCount());
        self::assertSame($free - 10, $this->planet($this->homeId)->getPopulation()->getFree());

        $this->submitPassengers($id, 4, 'unload');
        self::assertStringContainsString('4 Einwohner ausgestiegen', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        self::assertSame(6, $this->ship($id)->getCargo()->getPopCount());

        $token = $this->token();
        $before = $this->snapshot();
        foreach ([['load', 100_000, 'Laderaum ist zu klein'], ['unload', 7, 'an Bord: 7 nötig, 6 vorhanden']] as [$action, $amount, $reason]) {
            $this->client->request('POST', "/ships/$id/cargo", ['_token' => $token, 'resource' => 'population', 'amount' => (string) $amount, 'action' => $action]);
            $this->assertRefused($reason, $before);
        }
    }

    /** T-376 */
    public function test_a_ruin_is_resettled_by_flying_passengers_there(): void
    {
        (new StockLedger())->growPopulation($this->home(), 100);
        $this->stock($this->homeId, 1000);
        $ship = $this->addFreighter($this->homeId);
        $this->em()->flush();
        $this->submitPassengers($ship, 5, 'load');
        $fleetId = (string) $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($ship)]))->getId();
        $ruinId = $this->addPlanet(1001, $this->player());
        $ruin = $this->planet($ruinId);
        self::getContainer()->get(SystemExplorationService::class)->markExplored($this->player(), $ruin->getSolarSystem(), $this->clock()->now());
        $this->player()->losePlanet($ruin);
        $ruin->becomeRuin($this->clock()->now());
        $this->em()->flush();
        $this->move($fleetId, $ruinId);
        $this->clock()->reset($this->fleet($fleetId)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();

        $form = $this->page()->filter(sprintf('[data-resettle-form="%s"] button', $ship))->form(['amount' => '5']);
        $this->client->submit($form);

        self::assertStringContainsString('Die Ruine ist wieder besiedelt.', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        $ruin = $this->planet($ruinId);
        self::assertFalse($ruin->isRuin());
        self::assertTrue($ruin->isOwnedBy($this->player()));
        self::assertSame(5, $ruin->getPopulation()->getTotal());
    }

    private function submitPassengers(string $shipId, int $amount, string $action): void
    {
        $form = $this->page()->filter(sprintf('[data-passenger-form="%s"] button[value="%s"]', $shipId, $action))->form(['amount' => (string) $amount]);
        $this->client->submit($form);
        self::assertResponseRedirects('/fleets', 303);
    }

    private function addPlanet(int $x, Player $owner): string
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $planet = Planet::generatePlanet(PlanetId::generate());
        // Sonst würfelt der Spielstand die Umlaufbahn beim ersten Laden aus (T-333).
        $planet->setOrbit(4);
        $system->addPlanet($planet);
        $owner->claimPlanet($planet);
        $this->em()->persist($system);
        $this->em()->persist($planet);
        $this->em()->flush();

        return (string) $planet->getId();
    }

    private function stock(string $planetId, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->planet($planetId)->ensureResource($type)->setAmount($amount);
        }
    }

    private function addShipyard(): void
    {
        $yard = new Building(BuildingId::generate(), BuildingType::SHIPYARD, 1);
        $this->home()->addBuilding($yard);
        $this->em()->persist($yard);
        $this->em()->flush();
    }

    private function addShip(string $planetId, ShipType $type = ShipType::TRANSPORT_LARGE, int $tank = 0, int $buildSeconds = 0): string
    {
        $ship = new Ship(ShipId::generate(), $type, 0, $tank, $tank, $tank);
        $ship->setPlanet($this->planet($planetId));
        if ($buildSeconds > 0) {
            $ship->setFinishedAt($this->clock()->now()->modify(sprintf('+%d seconds', $buildSeconds)));
        }
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    /** @param array<string, int> $cargo ResourceType-Wert => Menge */
    private function addFreighter(string $planetId, array $cargo = [], int $capacity = 200): string
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0, $capacity);
        $ship->setPlanet($this->planet($planetId));
        foreach ($cargo as $resource => $amount) {
            $ship->loadResourceCargo(ResourceType::from($resource), $amount);
        }
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    private function setStock(string $planetId, ResourceType $type, int $amount): void
    {
        $this->planet($planetId)->ensureResource($type)->setAmount($amount);
        $this->em()->flush();
    }

    /** Schickt das Formular der Seite ab, mit dem Knopf der Aktion. */
    private function submitCargo(string $shipId, ResourceType $resource, int $amount, string $action): void
    {
        $form = $this->page()->filter(sprintf('[data-cargo-form="%s"] button[value="%s"]', $shipId, $action))
            ->form(['resource' => $resource->value, 'amount' => (string) $amount]);
        $this->client->submit($form);
        self::assertResponseRedirects('/fleets', 303);
    }

    /** Ein großer Transporter in einer Flotte auf der Heimat. */
    private function addFleet(): string
    {
        $ship = $this->addShip($this->homeId);

        return (string) $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($ship)]))->getId();
    }

    private function move(string $fleetId, string $targetId): void
    {
        $this->bus()->dispatch(new MoveFleetCommand(new FleetId($fleetId), new PlanetId($targetId)));
    }

    /** Fliegt zwei Etappen und bleibt am Stopp b ohne Vorräte liegen. */
    private function waitingFleet(): string
    {
        $fleetId = $this->addFleet();
        $this->move($fleetId, $this->targetId);
        foreach ([1, 2] as $leg) {
            $this->clock()->reset($this->fleet($fleetId)->getArrivedAt());
            self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        }
        self::assertTrue($this->fleet($fleetId)->isWaitingAtStopover());

        return $fleetId;
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $this->em()->clear();
        $db = $this->em()->getConnection();
        $snapshot = [];
        foreach ($db->createSchemaManager()->listTableNames() as $table) {
            $rows = array_map(serialize(...), $db->fetchAllAssociative(sprintf('SELECT * FROM "%s"', $table)));
            sort($rows);
            $snapshot[$table] = $rows;
        }

        return $snapshot;
    }
}
