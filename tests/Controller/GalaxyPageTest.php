<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-316: Seite Galaxie mit Kolonisieren.
 *
 * Demo-Heimatsystem bei x=1000. Entdeckt: `near` bei 1002 und `far` bei 1004. Unentdeckt: `hidden` bei 1001.
 * Ein Kolonieschiff (Faktor 0,7) braucht je Schritt 6 h / 0,7 und reicht 2 Schritte, nach 1004 geht es also
 * nur über einen eigenen Planeten bei 1002.
 */
final class GalaxyPageTest extends WebTestCase
{
    private const NOW = '2030-01-01 12:00:00';
    private const SUPPLIES = ['water' => 4000, 'food' => 4000, 'oxygen' => 2500, 'iron_ore' => 800, 'coal' => 100];

    use CountdownAssertion;

    private KernelBrowser $client;
    private string $homeId;
    private string $homeSystemId;
    private string $nearSystemId;
    private string $farSystemId;
    private string $hiddenSystemId;
    /** freie Wüstenwelt (groß) in `near` */
    private string $desertId;
    /** freie Erdähnliche (mittel) in `far` */
    private string $farId;
    /** freie Erdähnliche im unentdeckten `hidden` */
    private string $hiddenId;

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
        $this->homeSystemId = (string) $home->getSolarSystem()->getId();
        // Das entferntere System zuerst: eine Liste in Anlage-Reihenfolge wäre falsch sortiert.
        $this->farSystemId = $this->addSystem(1004, true);
        $this->nearSystemId = $this->addSystem(1002, true);
        $this->hiddenSystemId = $this->addSystem(1001, false);
        $this->desertId = $this->addPlanet($this->nearSystemId, null, PlanetType::DESERT, PlanetSize::LARGE);
        $this->farId = $this->addPlanet($this->farSystemId);
        $this->hiddenId = $this->addPlanet($this->hiddenSystemId);
        $this->em()->persist(PlayerResearch::generate($this->player(), 'ftl_hyperdrive', 1));
        $this->supply($this->homeId);
    }

    // --- AC1 ---------------------------------------------------------------

    public function test_discovered_systems_show_distance_and_planets_with_type_size_and_owner(): void
    {
        $own = $this->addPlanet($this->nearSystemId, $this->player(), PlanetType::ICE, PlanetSize::TINY);
        $foreign = $this->addPlanet($this->nearSystemId, $this->stranger(), PlanetType::OCEAN, PlanetSize::HUGE);

        $crawler = $this->page();

        self::assertSame(
            [$this->homeSystemId, $this->nearSystemId, $this->farSystemId],
            $crawler->filter('[data-system]')->each(static fn (Crawler $s): string => $s->attr('data-system')),
        );
        self::assertSame(
            ['Heimat', '2 Schritte von der Heimat', '4 Schritte von der Heimat'],
            $crawler->filter('[data-distance]')->each(static fn (Crawler $s): string => $s->text()),
        );
        $near = $crawler->filter(sprintf('[data-system="%s"]', $this->nearSystemId));
        self::assertSame($this->em()->find(SolarSystem::class, new SolarSystemId($this->nearSystemId))->getName(), $near->filter('h2')->text());
        self::assertCount(3, $near->filter('[data-planet]'));
        $this->assertPlanet($near, $this->desertId, 'Wüstenwelt, groß', 'free', 'frei');
        $this->assertPlanet($near, $own, 'Eiswelt, winzig', 'own', 'eigen');
        $this->assertPlanet($near, $foreign, 'Ozeanwelt, riesig', 'foreign', 'fremd');
        self::assertSame('own', $crawler->filter(sprintf('[data-planet="%s"]', $this->homeId))->attr('data-owner'));

        // Unentdeckt: weder System noch Planet, nur gezählt.
        self::assertCount(0, $crawler->filter(sprintf('[data-system="%s"], [data-planet="%s"]', $this->hiddenSystemId, $this->hiddenId)));
        self::assertStringNotContainsString($this->shortId($this->hiddenId), $crawler->filter('body')->text());
        $total = $this->em()->getRepository(SolarSystem::class)->count([]);
        self::assertSame((string) ($total - 3), $crawler->filter('[data-unknown-systems]')->text());
    }

    // --- AC2 ---------------------------------------------------------------

    public function test_only_free_discovered_planets_can_be_chosen(): void
    {
        $own = $this->addPlanet($this->nearSystemId, $this->player());
        $foreign = $this->addPlanet($this->nearSystemId, $this->stranger());
        $ship = $this->addColonyShip();

        $crawler = $this->page();

        $targets = $crawler->filter('[data-colony-form] select[name="target"] option')->each(static fn (Crawler $o): string => $o->attr('value'));
        self::assertContains($this->desertId, $targets);
        self::assertContains($this->farId, $targets);
        self::assertSame([], array_intersect([$own, $foreign, $this->homeId, $this->hiddenId], $targets));
        self::assertSame([$ship], $crawler->filter('[data-colony-form] select[name="ship"] option')->each(static fn (Crawler $o): string => $o->attr('value')));
        self::assertCount(1, $crawler->filter(sprintf('[data-planet="%s"] [data-colonize-link]', $this->desertId)));
        self::assertCount(count($targets), $crawler->filter('[data-colonize-link]'));
        self::assertCount(0, $crawler->filter(sprintf('[data-planet="%s"] [data-colonize-link]', $own)));
        self::assertCount(0, $crawler->filter('[data-no-ship], [data-no-target]'));
    }

    public function test_preview_names_duration_and_provisions_changes_nothing_and_confirming_starts_the_flight(): void
    {
        $ship = $this->addColonyShip();
        $form = $this->page()->filter('[data-colony-form]')->form();
        $form['target']->select($this->desertId);
        $before = $this->snapshot();

        $crawler = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        $preview = $crawler->filter(sprintf('[data-colony-preview="%s"]', $ship));
        self::assertStringContainsString($this->shortId($this->desertId), $preview->filter('[data-target]')->text());
        // 2 Schritte und die Wege zu und von den Rändern (T-333): 2 h 16 min / 0,7.
        self::assertSame('3 h 14 min 17 s', $preview->filter('[data-duration]')->text());
        self::assertSame('13', $preview->filter('[data-ticks]')->text());
        self::assertSame('99', $preview->filter('[data-supplies]')->text());
        self::assertCount(0, $preview->filter('[data-stops]'));
        // Wüstenwelt: 1,5-facher Verbrauch (je Tick aufgerundet) und 400 Eisen mehr als eine Erdähnliche (1920/1920/300/25),
        // dazu Sauerstoff und Eisen für einen Atmosphärenprozessor (T-338).
        self::assertSame(['1920', '25', '2880', '2880', '800'], $this->sorted($preview->filter('[data-provisions] [data-required]')));
        self::assertSame($before, $this->snapshot());

        $this->client->submit($preview->filter('[data-confirm]')->form());

        self::assertResponseRedirects('/galaxy', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Ankunft und Gründung in 3 h 14 min 17 s.', $crawler->filter('[data-flash="success"]')->text());
        $fleet = $this->onlyFleet();
        self::assertSame(ColonyFlight::OUTBOUND, $fleet->getColonyFlight());
        self::assertSame($this->desertId, (string) $fleet->getTargetPlanet()?->getId());
        self::assertSame((string) $fleet->getId(), (string) $this->ship($ship)->getFleet()?->getId());
        // 2880 Vorräte und 99 im Tank.
        self::assertSame(4000 - 2880 - 99, $this->planet($this->homeId)->getResourceAmount(ResourceType::WATER));
    }

    public function test_preview_lists_the_stopover_of_a_far_target(): void
    {
        $stop = $this->addPlanet($this->nearSystemId, $this->player());
        $this->supply($stop);
        $ship = $this->addColonyShip();
        $before = $this->snapshot();

        $crawler = $this->preview($ship, $this->farId);

        $stops = $crawler->filter('[data-stops] li')->each(static fn (Crawler $li): string => $li->text());
        self::assertCount(1, $stops);
        self::assertStringContainsString($this->shortId($stop), $stops[0]);
        self::assertSame('26', $crawler->filter('[data-ticks]')->text());
        self::assertSame($before, $this->snapshot());

        $this->client->submit($crawler->filter('[data-confirm]')->form());

        self::assertStringContainsString('Erster Zwischenstopp in 3 h 14 min 17 s.', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        self::assertSame($stop, (string) $this->onlyFleet()->getTargetPlanet()?->getId());
        self::assertSame($this->farId, (string) $this->onlyFleet()->getRouteDestination()?->getId());
    }

    public function test_a_stop_without_supplies_is_refused_in_preview_and_on_start(): void
    {
        $stop = $this->addPlanet($this->nearSystemId, $this->player());
        $this->supply($stop);
        // 21 Rest im Tank und 77 reichen für die 99 der zweiten Etappe nicht.
        $this->planet($stop)->ensureResource(ResourceType::OXYGEN)->setAmount(77);
        $this->em()->flush();
        $ship = $this->addColonyShip();
        $message = 'kann das Schiff nicht genug tanken. Es fehlt: 1 Sauerstoff.';
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->preview($ship, $this->farId);

        $refusal = $crawler->filter('[data-refusal]')->text();
        self::assertStringContainsString($message, $refusal);
        self::assertStringContainsString($this->shortId($stop), $refusal);
        self::assertCount(0, $crawler->filter('[data-confirm], [data-duration]'));
        self::assertSame($before, $this->snapshot());

        $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $ship, 'target' => $this->farId]);

        $this->assertRefused($message, $before);
    }

    /** T-328: Der leere Stopp wird mit Begleiter erreichbar, die Auswahl reist von der Seite über die Vorschau bis zum Start. */
    public function test_an_escort_is_chosen_on_the_page_and_feeds_the_colony_ship(): void
    {
        $stop = $this->addPlanet($this->nearSystemId, $this->player());
        $this->supply($stop);
        $this->planet($stop)->ensureResource(ResourceType::OXYGEN)->setAmount(0);
        $escort = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 200);
        $escort->setPlanet($this->planet($this->homeId));
        $escort->loadResourceCargo(ResourceType::OXYGEN, 150);
        $this->em()->persist($escort);
        $this->em()->flush();
        $escortId = (string) $escort->getId();
        $this->addColonyShip();

        $form = $this->page()->filter('[data-colony-form]')->form();
        $form['target']->select($this->farId);
        $form['escorts'][0]->tick();
        $crawler = $this->client->submit($form);

        self::assertCount(0, $crawler->filter('[data-refusal]'));
        // Je Schiff 228, im Tank höchstens 120 und 192: zusammen fehlen 144.
        self::assertSame('144 Sauerstoff', $crawler->filter('[data-cargo-use]')->text());
        self::assertStringContainsString('Großer Transporter', $crawler->filter('[data-escort-list]')->text());

        $this->client->submit($crawler->filter('[data-confirm]')->form());

        $page = $this->client->followRedirect();
        self::assertStringContainsString('Kolonieschiff', $page->filter('[data-colony-flights] [data-name]')->text());
        self::assertStringContainsString('Großer Transporter', $page->filter('[data-escort-list]')->text());
        self::assertSame((string) $this->onlyFleet()->getId(), (string) $this->ship($escortId)->getFleet()?->getId());
    }

    /** T-332: Beide Stopps in `near` können tanken. Der äußere ist schneller, der innere hat mehr Vorrat. */
    public function test_a_colony_route_is_chosen_on_the_page_and_flown(): void
    {
        $fast = $this->addPlanet($this->nearSystemId, $this->player());
        $rich = $this->addPlanet($this->nearSystemId, $this->player());
        foreach ([$fast => [6, 200], $rich => [2, 900]] as $id => [$orbit, $stock]) {
            $this->planet($id)->setOrbit($orbit);
            foreach (Ship::TANK_RESOURCES as $type) {
                $this->planet($id)->ensureResource($type)->setAmount($stock);
            }
        }
        $this->em()->flush();
        $ship = $this->addColonyShip();

        $crawler = $this->preview($ship, $this->farId);

        $routes = $crawler->filter('[data-routes] [data-route]');
        self::assertSame(
            ['Schnellste, Wenigste Stopps', 'Größter Überschuss'],
            $routes->filter('[data-route-names]')->each(static fn (Crawler $names): string => $names->text()),
        );
        $radios = $routes->filter('input[name="stops"]');
        self::assertSame([$fast, $rich], $radios->each(static fn (Crawler $radio): string => $radio->attr('value')));
        // Die Wahl steht über dem Formular und gehört über `form` dazu.
        self::assertSame('colony-start', $radios->first()->attr('form'));
        self::assertMatchesRegularExpression('/^(\d+) Wasser, \1 Nahrung, \1 Sauerstoff$/', $routes->last()->filter('[data-stop-refuels]')->text());
        $form = $crawler->filter('[data-confirm]')->form();
        self::assertSame($fast, $form['stops']->getValue());

        $values = $form->getPhpValues();
        $before = $this->snapshot();
        $this->client->request('POST', $form->getUri(), ['stops' => $rich . ',' . $rich] + $values);
        $this->assertRefused('Die gewählte Route geht nicht mehr.', $before);
        $this->client->request('POST', $form->getUri(), ['stops' => 'x'] + $values);
        self::assertResponseStatusCodeSame(400);
        self::assertSame($before, $this->snapshot());

        $form['stops']->select($rich);
        $this->client->submit($form);

        self::assertResponseRedirects('/galaxy', 303);
        self::assertSame($rich, (string) $this->onlyFleet()->getTargetPlanet()?->getId());
        self::assertSame($this->farId, (string) $this->onlyFleet()->getRouteDestination()?->getId());
        self::assertSame([], $this->onlyFleet()->getRouteStops());
    }

    /** T-328: Auch ein untergeschobener Begleiter eines anderen Spielers ist eine fremde ID. */
    public function test_a_foreign_or_unknown_escort_id_is_404_and_changes_nothing(): void
    {
        $colony = $this->addColonyShip();
        $own = $this->addTransport();
        $foreignPort = $this->addPlanet($this->nearSystemId, $this->stranger());
        $foreign = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $foreign->setPlanet($this->planet($foreignPort));
        $this->em()->persist($foreign);
        $this->em()->flush();
        $token = $this->token();
        $before = $this->snapshot();

        foreach (['fremd' => (string) $foreign->getId(), 'unbekannt' => (string) ShipId::generate(), 'kaputt' => 'kein-uuid'] as $case => $bad) {
            $data = ['ship' => $colony, 'target' => $this->desertId, 'escorts' => [$own, $bad]];
            $this->client->request('GET', '/galaxy/colonize?' . http_build_query($data));
            self::assertResponseStatusCodeSame(404, 'GET ' . $case);
            $this->client->request('POST', '/galaxy/colonize', ['_token' => $token] + $data);
            self::assertResponseStatusCodeSame(404, 'POST ' . $case);
            self::assertSame($before, $this->snapshot(), $case);
        }

        // Gegenprobe: ohne die fremde ID geht die Vorschau.
        $this->client->request('GET', '/galaxy/colonize?' . http_build_query(['ship' => $colony, 'target' => $this->desertId, 'escorts' => [$own]]));
        self::assertResponseIsSuccessful();
    }

    /** T-320 AC4: die Wüste in `near` braucht 2880 + 99 im Tank, das Grundlager fasst 2100. */
    public function test_a_target_needing_more_than_the_storage_holds_says_so_in_preview_and_on_start(): void
    {
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $this->planet($this->homeId)->ensureResource($type)->setAmount(2000);
        }
        $this->em()->flush();
        $ship = $this->addColonyShip();
        $message = 'Das Lager ist zu klein: Wassertank fasst höchstens 2100 Wasser, nötig sind 2979.';
        $token = $this->token();
        $before = $this->snapshot();

        $refusal = $this->preview($ship, $this->desertId)->filter('[data-refusal]')->text();

        self::assertStringContainsString($message, $refusal);
        self::assertStringContainsString('Kühllager fasst höchstens 2100 Nahrung, nötig sind 2979.', $refusal);
        self::assertSame($before, $this->snapshot());

        $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $ship, 'target' => $this->desertId]);

        $this->assertRefused($message, $before);
    }

    // --- AC3 ---------------------------------------------------------------

    public function test_a_running_colony_flight_shows_the_remaining_time_and_a_normal_fleet_is_not_listed(): void
    {
        $fleetId = $this->launch($this->addColonyShip(), $this->desertId);
        $normal = $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($this->addTransport())]));
        $this->clock()->advanceSeconds(1350);

        $crawler = $this->page();

        self::assertSame([$fleetId], $crawler->filter('[data-colony-flights] [data-fleet]')->each(static fn (Crawler $f): string => $f->attr('data-fleet')));
        self::assertCount(0, $crawler->filter(sprintf('[data-fleet="%s"]', $normal->getId())));
        $box = $this->fleetBox($crawler, $fleetId);
        self::assertSame('in_transit', $box->attr('data-state'));
        self::assertStringContainsString($this->shortId($this->desertId), $box->filter('[data-destination]')->text());
        // 11657 s minus 1350 s.
        self::assertCountdown($box, 10_307, '2 h 51 min 47 s');
        self::assertCount(0, $box->filter('[data-waiting]'));
        self::assertCount(1, $box->filter('[data-abort]'));
    }

    public function test_a_colony_ship_under_construction_carries_the_seconds_of_the_server(): void
    {
        $ship = $this->addColonyShip(600);
        $this->clock()->advanceSeconds(100);

        $crawler = $this->page();

        self::assertCountdown($crawler->filter(sprintf('[data-other-ships] [data-ship="%s"]', $ship)), 500, '8 min 20 s');
    }

    public function test_a_waiting_colony_flight_shows_the_reason_and_can_be_aborted_at_the_stopover(): void
    {
        [$ship, $fleetId, $stop] = $this->waitingFlight();

        $box = $this->fleetBox($this->page(), $fleetId);

        self::assertSame('waiting', $box->attr('data-state'));
        self::assertStringStartsWith('Wartet: Die Vorräte der Schiffe reichen nicht.', $box->filter('[data-waiting]')->text());
        self::assertStringContainsString($this->shortId($stop), $box->filter('[data-location]')->text());
        self::assertStringContainsString($this->shortId($this->farId), $box->filter('[data-destination]')->text());
        self::assertCount(0, $box->filter('[data-remaining]'));

        $this->client->submit($box->filter('[data-abort]')->form());

        self::assertResponseRedirects('/galaxy', 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Erfolg: Kolonieflug abgebrochen, das Schiff bleibt am Zwischenstopp.', $crawler->filter('[data-flash="success"]')->text());
        self::assertCount(0, $crawler->filter('[data-fleet]'));
        $this->em()->clear();
        self::assertCount(0, $this->em()->getRepository(Fleet::class)->findAll());
        self::assertSame($stop, (string) $this->ship($ship)->getPlanet()?->getId());
        self::assertNull($this->planet($this->farId)->getPlayer());
    }

    /** @return iterable<string, array{int, bool}> */
    public static function abortMoments(): iterable
    {
        yield 'nah am Start: umkehren' => [1350, false];
        // Ein fester Rückflug zum Abflugplaneten bestünde diesen Fall nicht.
        yield 'nah am Stopp: weiter dorthin' => [7000, true];
    }

    #[DataProvider('abortMoments')]
    public function test_a_flight_in_progress_is_aborted_to_the_nearer_own_planet(int $after, bool $toStop): void
    {
        $stop = $this->addPlanet($this->nearSystemId, $this->player());
        $this->supply($stop);
        $fleetId = $this->launch($this->addColonyShip(), $this->farId);
        $legSeconds = $this->fleet($fleetId)->getArrivedAt()->getTimestamp() - $this->clock()->now()->getTimestamp();
        $this->clock()->advanceSeconds($after);

        $this->client->submit($this->fleetBox($this->page(), $fleetId)->filter('[data-abort]')->form());

        self::assertResponseRedirects('/galaxy', 303);
        $crawler = $this->client->followRedirect();
        $port = $toStop ? $stop : $this->homeId;
        $message = $crawler->filter('[data-flash="success"]')->text();
        self::assertStringContainsString('fliegt mit seiner Ladung nach', $message);
        self::assertStringContainsString($this->shortId($port), $message);
        $fleet = $this->fleet($fleetId);
        self::assertSame(ColonyFlight::RETURNING, $fleet->getColonyFlight());
        self::assertSame($port, (string) $fleet->getTargetPlanet()?->getId());
        self::assertSame($toStop ? $legSeconds - $after : $after, $fleet->getArrivedAt()->getTimestamp() - $this->clock()->now()->getTimestamp());
        $box = $this->fleetBox($crawler, $fleetId);
        self::assertCount(1, $box->filter('[data-remaining]'));
        self::assertCount(0, $box->filter('[data-abort]'));
    }

    // --- AC4 ---------------------------------------------------------------

    public function test_without_a_colony_ship_the_reason_is_shown(): void
    {
        $this->addTransport();

        $crawler = $this->page();

        self::assertStringContainsString('Kein Kolonieschiff startbereit', $crawler->filter('[data-no-ship]')->text());
        self::assertCount(0, $crawler->filter('[data-colony-form], [data-colonize-link], [data-colony-flights]'));
    }

    public function test_a_colony_ship_under_construction_cannot_be_started(): void
    {
        $ship = $this->addColonyShip(600);
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->page();
        self::assertCount(1, $crawler->filter('[data-no-ship]'));
        self::assertCount(1, $crawler->filter(sprintf('[data-other-ships] [data-ship="%s"][data-state="building"]', $ship)));

        $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $ship, 'target' => $this->desertId]);

        $this->assertRefused('ist noch im Bau', $before);
    }

    public function test_without_a_free_known_planet_the_reason_is_shown(): void
    {
        $this->addColonyShip();
        $stranger = $this->stranger();
        foreach ($this->em()->getRepository(Planet::class)->findBy(['player' => null]) as $planet) {
            if ((string) $planet->getId() !== $this->hiddenId) {
                $stranger->claimPlanet($planet);
            }
        }
        $this->em()->flush();

        $crawler = $this->page();

        self::assertStringContainsString('Kein freier Planet', $crawler->filter('[data-no-target]')->text());
        self::assertCount(0, $crawler->filter('[data-colony-form], [data-colonize-link]'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function refusals(): iterable
    {
        yield 'Vorräte fehlen' => ['provisions', 'Die Kolonie braucht 25 Kohle'];
        yield 'Planeten-Limit' => ['cap', 'Dein Planeten-Limit ist erreicht'];
        yield 'Ziel inzwischen besetzt' => ['taken', 'gehört schon einem Spieler'];
        yield 'zweiter Flug zum selben Ziel' => ['second', 'ist schon ein Kolonieschiff von dir unterwegs'];
    }

    #[DataProvider('refusals')]
    public function test_refusal_is_shown_in_preview_and_on_start_and_changes_nothing(string $case, string $message): void
    {
        $ship = $this->addColonyShip();
        if ($case === 'provisions') {
            $this->planet($this->homeId)->ensureResource(ResourceType::COAL)->setAmount(0);
        } elseif ($case === 'cap') {
            for ($i = 0; $i < 4; $i++) {
                $this->addPlanet($this->nearSystemId, $this->player());
            }
        } elseif ($case === 'taken') {
            $this->stranger()->claimPlanet($this->planet($this->desertId));
        } else {
            $this->launch($this->addColonyShip(), $this->desertId);
            $this->supply($this->homeId);
        }
        $this->em()->flush();
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->preview($ship, $this->desertId);

        self::assertStringContainsString($message, $crawler->filter('[data-refusal]')->text());
        self::assertCount(0, $crawler->filter('[data-confirm], [data-duration]'));
        self::assertSame($before, $this->snapshot());

        $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $ship, 'target' => $this->desertId]);

        $this->assertRefused($message, $before);
    }

    public function test_abort_of_a_normal_fleet_is_refused(): void
    {
        // Ein Flug mit Zwischenstopp: der normale Flottenabbruch (Seite Schiffe) wäre hier erlaubt.
        $this->addPlanet($this->nearSystemId, $this->player());
        // Ohne eigenes Ziel zählte der Tank für den Rückweg mit.
        $this->player()->claimPlanet($this->planet($this->farId));
        $this->em()->flush();
        $fleetId = (string) $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($this->addTransport())]))->getId();
        $this->bus()->dispatch(new MoveFleetCommand(new FleetId($fleetId), new PlanetId($this->farId)));
        self::assertNotNull($this->fleet($fleetId)->getRouteDestination());
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/galaxy/flights/%s/abort', $fleetId), ['_token' => $token]);

        $this->assertRefused('ist nicht unterwegs, um eine Kolonie zu gründen', $before);
    }

    public function test_foreign_unknown_and_undiscovered_ids_are_404_and_change_nothing(): void
    {
        $own = $this->addColonyShip();
        $other = $this->stranger();
        $foreignPort = $this->addPlanet($this->nearSystemId, $other);
        $this->supply($foreignPort);
        $foreignFlying = $this->addColonyShip(0, $foreignPort);
        $foreignDocked = $this->addColonyShip(0, $foreignPort);
        // Ein wirklicher Kolonieflug eines anderen Spielers: sein Abbruch gelänge ihm.
        $foreignFleet = (string) $this->bus()->dispatch(new ColonizePlanetCommand(new ShipId($foreignFlying), new PlanetId($this->desertId)))->getId();
        $this->supply($foreignPort);
        $this->supply($this->homeId);
        $token = $this->token();
        $before = $this->snapshot();

        $crawler = $this->page();
        self::assertCount(0, $crawler->filter('[data-fleet]'));
        self::assertSame([$own], $crawler->filter('select[name="ship"] option')->each(static fn (Crawler $o): string => $o->attr('value')));

        $pairs = [
            'fremdes Schiff' => [$foreignDocked, $this->farId],
            'unbekanntes Schiff' => [(string) ShipId::generate(), $this->farId],
            'unentdecktes Ziel' => [$own, $this->hiddenId],
            'unbekanntes Ziel' => [$own, (string) PlanetId::generate()],
            'kaputtes Ziel' => [$own, 'kein-uuid'],
        ];
        foreach ($pairs as $case => [$ship, $target]) {
            $this->client->request('GET', sprintf('/galaxy/colonize?ship=%s&target=%s', $ship, $target));
            self::assertResponseStatusCodeSame(404, 'GET ' . $case);
            $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $ship, 'target' => $target]);
            self::assertResponseStatusCodeSame(404, 'POST ' . $case);
            self::assertSame($before, $this->snapshot(), $case);
        }
        foreach ([$foreignFleet, (string) FleetId::generate()] as $fleet) {
            $this->client->request('POST', sprintf('/galaxy/flights/%s/abort', $fleet), ['_token' => $token]);
            self::assertResponseStatusCodeSame(404);
            self::assertSame($before, $this->snapshot());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        yield 'start' => ['start'];
        yield 'abort' => ['abort'];
    }

    #[DataProvider('actions')]
    public function test_missing_or_wrong_csrf_token_is_403_and_changes_nothing(string $action): void
    {
        $ship = $this->addColonyShip();
        if ($action === 'start') {
            $url = '/galaxy/colonize';
            $data = ['ship' => $ship, 'target' => $this->desertId];
        } else {
            $url = sprintf('/galaxy/flights/%s/abort', $this->launch($ship, $this->desertId));
            $data = [];
            $this->clock()->advanceSeconds(1350);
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
        self::assertResponseRedirects('/galaxy', 303);
        self::assertNotSame($before, $this->snapshot());
    }

    // --- AC5 ---------------------------------------------------------------

    public function test_a_founded_colony_appears_on_the_status_page(): void
    {
        // Beide ganz außen: der Flug dauert weniger als einen Tag.
        $this->home()->setOrbit(7);
        $this->planet($this->desertId)->setOrbit(7);
        $this->em()->flush();
        $ship = $this->addColonyShip();
        $status = $this->client->request('GET', '/');
        self::assertSame('1', $status->filter('[data-planets-used]')->text());
        self::assertCount(0, $status->filter(sprintf('[data-planet="%s"]', $this->desertId)));

        $this->client->submit($this->preview($ship, $this->desertId)->filter('[data-confirm]')->form());
        self::assertResponseRedirects('/galaxy', 303);
        // Unterwegs ist noch keine Kolonie da.
        $status = $this->client->request('GET', '/');
        self::assertCount(0, $status->filter(sprintf('[data-planet="%s"]', $this->desertId)));

        $this->client->submit($status->selectButton('+1 Tag')->form());
        $status = $this->client->followRedirect();

        self::assertSame('2', $status->filter('[data-planets-used]')->text());
        $colony = $status->filter(sprintf('[data-planet="%s"]', $this->desertId));
        self::assertCount(1, $colony);
        // 50 Siedler vom Schiff, danach wächst die Kolonie mit den restlichen Ticks.
        self::assertGreaterThanOrEqual(50, (int) $colony->filter('[data-population-total]')->text());
        $galaxy = $this->page();
        self::assertSame('own', $galaxy->filter(sprintf('[data-planet="%s"]', $this->desertId))->attr('data-owner'));
        self::assertCount(0, $galaxy->filter('[data-fleet]'));
    }

    // --- Helfer ------------------------------------------------------------

    public function test_the_preview_never_shows_the_stock_of_a_foreign_planet(): void
    {
        $system = $this->home()->getSolarSystem()?->getId();
        self::assertNotNull($system);
        $foreign = $this->addPlanet((string) $system, $this->stranger());
        $target = $this->addPlanet((string) $system);
        $this->supply($foreign);
        // Heimat bleibt die eigene, das Schiff liegt nur beim Fremden.
        $ship = $this->addColonyShip();
        $this->ship($ship)->setPlanet($this->planet($foreign));
        $this->em()->flush();
        self::assertGreaterThan(0, $this->planet($foreign)->getResourceAmount(ResourceType::COAL));

        $preview = $this->preview($ship, $target);

        $stock = $preview->filter('[data-provisions]')->text();
        self::assertStringContainsString('im Lager 0', $stock);
        self::assertStringNotContainsString('im Lager ' . $this->planet($foreign)->getResourceAmount(ResourceType::COAL), $stock);
    }

    /** T-333: Kürzeste Kette über ein unentdecktes System. Warp springt 4 Schritte, das Ziel liegt bei 6. */
    public function test_the_preview_hides_the_name_of_an_undiscovered_system_on_the_way(): void
    {
        $hidden = $this->addSystem(996, false);
        $target = $this->addPlanet($this->addSystem(994, true));
        foreach (['ftl_warp', 'propulsion_antimatter'] as $slug) {
            $this->em()->persist(PlayerResearch::generate($this->player(), $slug, 1));
        }
        $this->em()->flush();

        $crawler = $this->preview($this->addColonyShip(), $target);

        $labels = $crawler->filter('[data-segment]')->each(static fn (Crawler $segment): string => $segment->text());
        self::assertCount(4, $labels);
        self::assertStringStartsWith('Sprung zum Rand eines unentdeckten Systems: ', $labels[1]);
        self::assertStringStartsWith(sprintf('Sprung zum Rand von %s: ', $this->planet($target)->getSolarSystem()->getName()), $labels[2]);
        $name = $this->em()->find(SolarSystem::class, new SolarSystemId($hidden))->getName();
        self::assertStringNotContainsString($name, (string) $this->client->getResponse()->getContent());
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/galaxy');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function preview(string $shipId, string $targetId): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/galaxy/colonize?ship=%s&target=%s', $shipId, $targetId));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function token(): string
    {
        return (string) $this->client->request('GET', '/')->filter('input[name="_token"]')->first()->attr('value');
    }

    private function assertPlanet(Crawler $system, string $id, string $label, string $owner, string $ownerText): void
    {
        $planet = $system->filter(sprintf('[data-planet="%s"]', $id));
        self::assertCount(1, $planet);
        self::assertSame($label . ' ' . $this->shortId($id), $planet->filter('[data-name]')->text());
        self::assertSame($owner, $planet->attr('data-owner'));
        self::assertSame($ownerText, $planet->filter('[data-owner-label]')->text());
    }

    /** @return list<string> */
    private function sorted(Crawler $nodes): array
    {
        $texts = $nodes->each(static fn (Crawler $n): string => $n->text());
        sort($texts, SORT_STRING);

        return $texts;
    }

    private function fleetBox(Crawler $crawler, string $fleetId): Crawler
    {
        $box = $crawler->filter(sprintf('[data-fleet="%s"]', $fleetId));
        self::assertCount(1, $box);

        return $box;
    }

    /** @param array<string, mixed> $before */
    private function assertRefused(string $message, array $before): void
    {
        self::assertResponseRedirects('/galaxy', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString($message, $crawler->filter('[data-flash="error"]')->text());
        self::assertCount(0, $crawler->filter('[data-flash="success"]'));
        self::assertSame($before, $this->snapshot());
    }

    /** Fliegt die erste Etappe und bleibt am Stopp liegen, dessen Vorräte inzwischen verbraucht sind (T-317). @return array{string, string, string} */
    private function waitingFlight(): array
    {
        $stop = $this->addPlanet($this->nearSystemId, $this->player());
        $this->supply($stop);
        $ship = $this->addColonyShip();
        $fleetId = $this->launch($ship, $this->farId);
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->planet($stop)->ensureResource($type)->setAmount(0);
        }
        $this->em()->flush();
        $this->clock()->reset($this->fleet($fleetId)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertTrue($this->fleet($fleetId)->isWaitingAtStopover());

        return [$ship, $fleetId, $stop];
    }

    private function launch(string $shipId, string $targetId): string
    {
        return (string) $this->bus()->dispatch(new ColonizePlanetCommand(new ShipId($shipId), new PlanetId($targetId)))->getId();
    }

    private function onlyFleet(): Fleet
    {
        $this->em()->clear();
        $fleets = $this->em()->getRepository(Fleet::class)->findAll();
        self::assertCount(1, $fleets);

        return $fleets[0];
    }

    private function addColonyShip(int $buildSeconds = 0, ?string $planetId = null): string
    {
        $planet = $this->planet($planetId ?? $this->homeId);
        // Ein zweites Schiff findet keine freie Besatzung mehr, für den Start ist das egal.
        if ($planet->getPopulation()->getFree() >= 50) {
            $planet->getPopulation()->assign(50);
        }
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 50, cargoVolumeCapacity: 300);
        $ship->setPlanet($planet);
        if ($buildSeconds > 0) {
            $ship->setFinishedAt($this->clock()->now()->modify(sprintf('+%d seconds', $buildSeconds)));
        }
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    private function addTransport(): string
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $ship->setPlanet($this->planet($this->homeId));
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    private function addSystem(int $x, bool $discovered): string
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $this->em()->persist($system);
        if ($discovered) {
            $this->em()->persist(PlayerSystemDiscovery::generate($this->player(), $system, $this->clock()->now()));
        }
        $this->em()->flush();

        return (string) $system->getId();
    }

    private function addPlanet(string $systemId, ?Player $owner = null, PlanetType $type = PlanetType::TERRAN, PlanetSize $size = PlanetSize::MEDIUM): string
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type, $size);
        // Sonst würfelt der Spielstand die Umlaufbahn beim ersten Laden aus (T-333).
        $planet->setOrbit(4);
        // Sonst ergänzt der Spielstand die Vorkommen des Typs beim ersten Laden (T-339).
        foreach ($type->generateDeposits($size) as $resource => $amount) {
            (new StockLedger())->createDeposit($planet, ResourceType::from($resource), $amount);
        }
        $this->em()->find(SolarSystem::class, new SolarSystemId($systemId))->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em()->persist($planet);
        $this->em()->flush();

        return (string) $planet->getId();
    }

    private function supply(string $planetId): void
    {
        foreach (self::SUPPLIES as $resource => $amount) {
            $this->planet($planetId)->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em()->flush();
    }

    private function stranger(): Player
    {
        $player = new Player(PlayerId::generate());
        $this->em()->persist($player);
        $this->em()->flush();

        return $player;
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
