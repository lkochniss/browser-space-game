<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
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
 * T-204: Bergung auf der Flottenseite und Felder in der Galaxie.
 *
 * Eigene Systeme neben der Heimat, damit die ausgewürfelten Felder der Demo nicht mitspielen: "bay" mit zwei
 * gefüllten und einem leeren Feld, "bare" ohne Feld, "dark" nur entdeckt mit Feld.
 */
final class SalvagePageTest extends WebTestCase
{
    private const NOW = '2030-01-01 12:00:00';

    private KernelBrowser $client;
    private string $bayPlanet;
    private string $barePlanet;
    private string $baySystem;
    private string $darkSystem;
    private string $first;
    private string $second;
    private string $emptied;
    private string $dark;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $player->getPlanets()->first()->getSolarSystem()->placeAt(1000, 1000);

        [$bay, $this->bayPlanet] = $this->system($player, 1001, true, $player);
        [$bare, $this->barePlanet] = $this->system($player, 1002, true, $player);
        [$dark] = $this->system($player, 1003, false, null);
        $this->baySystem = (string) $bay->getId();
        $this->darkSystem = (string) $dark->getId();

        $this->first = $this->field($bay, 'Kennfeld-Alpha', ['iron_ore' => 700]);
        $this->second = $this->field($bay, 'Kennfeld-Beta', ['iron_ore' => 300, 'copper_ore' => 450]);
        $this->emptied = $this->field($bay, 'Kennfeld-Leer', []);
        $this->dark = $this->field($dark, 'Kennfeld-Dunkel', ['iron_ore' => 999]);
        $this->em()->flush();
    }

    // --- AC1 ---------------------------------------------------------------

    public function test_a_ready_salvage_ship_is_offered_exactly_the_filled_fields_of_its_system(): void
    {
        $ship = $this->addShip($this->bayPlanet);
        $building = $this->addShip($this->bayPlanet, buildSeconds: 600);
        $transport = $this->addShip($this->bayPlanet, ShipType::TRANSPORT_SMALL);

        $crawler = $this->page();

        self::assertSame([$ship], $crawler->filter('[data-salvage-ship]')->each(static fn (Crawler $c): string => $c->attr('data-salvage-ship')));
        self::assertCount(0, $crawler->filter(sprintf('[data-salvage-ship="%s"], [data-salvage-ship="%s"]', $building, $transport)));
        $values = $crawler->filter(sprintf('[data-salvage-ship="%s"] select[name=target] option', $ship))->each(static fn (Crawler $o): string => $o->attr('value'));
        self::assertEqualsCanonicalizing(
            [$this->first . ':iron_ore', $this->second . ':iron_ore', $this->second . ':copper_ore'],
            $values,
        );
    }

    public function test_start_salvages_the_chosen_field_and_resource(): void
    {
        $ship = $this->addShip($this->bayPlanet);
        $form = $this->page()->filter(sprintf('[data-salvage-ship="%s"] [data-salvage-start]', $ship))->form();

        // Weder das erste Feld noch der erste Rohstoff.
        $this->client->submit($form, ['target' => $this->second . ':copper_ore']);

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Bergung gestartet', $crawler->filter('[data-flash="success"]')->text());
        self::assertSame($this->second, $this->ship($ship)->getSalvageTargetPoiId());
        self::assertSame(ResourceType::COPPER_ORE, $this->ship($ship)->getSalvageResourceType());
    }

    // --- AC2 ---------------------------------------------------------------

    public function test_a_salvaging_ship_shows_field_and_resource_and_can_be_stopped(): void
    {
        $ship = $this->addShip($this->bayPlanet);
        $this->startByPost($ship, $this->second . ':copper_ore');

        $crawler = $this->page();
        $box = $crawler->filter(sprintf('[data-salvage-ship="%s"]', $ship));

        self::assertSame($this->label($this->second), $box->filter('[data-salvage-field]')->text());
        self::assertSame(ResourceType::COPPER_ORE->getLabel(), $box->filter('[data-salvage-resource]')->text());
        self::assertCount(0, $box->filter('[data-salvage-start]'));

        $this->client->submit($box->filter('[data-salvage-stop]')->form());

        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Bergung beendet.', $crawler->filter('[data-flash="success"]')->text());
        self::assertFalse($this->ship($ship)->isSalvaging());
        self::assertCount(1, $crawler->filter(sprintf('[data-salvage-ship="%s"] [data-salvage-start]', $ship)));
    }

    public function test_starting_the_running_target_again_neither_restarts_nor_books_anything(): void
    {
        $ship = $this->addShip($this->bayPlanet);
        $token = $this->token();
        $this->startByPost($ship, $this->first . ':iron_ore', $token);
        // Kein Seitenaufruf dazwischen: nur ein Neustart durch die zweite Anfrage würde den Stand ändern.
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(90);
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/ships/%s/salvage', $ship), ['_token' => $token, 'target' => $this->first . ':iron_ore']);

        self::assertResponseRedirects('/fleets', 303);
        self::assertSame($before, $this->snapshot());
    }

    // --- AC3 ---------------------------------------------------------------

    public function test_without_a_field_the_page_names_the_reason_instead_of_a_form(): void
    {
        $ship = $this->addShip($this->barePlanet);

        $box = $this->page()->filter(sprintf('[data-salvage-ship="%s"]', $ship));

        self::assertSame('In diesem System gibt es nichts zu bergen (Asteroiden- oder Trümmerfeld).', $box->filter('[data-blocker]')->text());
        self::assertCount(0, $box->filter('form'));
    }

    public function test_a_start_without_a_field_in_the_system_is_refused_without_a_change(): void
    {
        $ship = $this->addShip($this->barePlanet);
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/ships/%s/salvage', $ship), ['_token' => $token, 'target' => $this->first . ':iron_ore']);

        $this->assertRefused($before);
    }

    public function test_a_full_hold_shows_the_reason_instead_of_a_form(): void
    {
        $ship = $this->addShip($this->bayPlanet, full: true);

        $box = $this->page()->filter(sprintf('[data-salvage-ship="%s"]', $ship));

        self::assertSame('Der Laderaum ist voll.', $box->filter('[data-blocker]')->text());
        self::assertCount(0, $box->filter('form'));
    }

    public function test_a_start_with_a_full_hold_is_refused_without_a_change(): void
    {
        // Leerer Tank: ohne die Ablehnung würde der Start ihn aus dem Planetenlager füllen.
        $ship = $this->addShip($this->bayPlanet, full: true);
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/ships/%s/salvage', $ship), ['_token' => $token, 'target' => $this->first . ':iron_ore']);

        self::assertStringContainsString('Der Laderaum ist zu klein', $this->assertRefused($before));
    }

    // --- AC4 ---------------------------------------------------------------

    public function test_the_galaxy_shows_filled_fields_of_explored_systems_only(): void
    {
        $crawler = $this->client->request('GET', '/galaxy');
        self::assertResponseIsSuccessful();

        $bay = $crawler->filter(sprintf('[data-system="%s"]', $this->baySystem));
        self::assertEqualsCanonicalizing(
            [$this->first, $this->second],
            $bay->filter('[data-field]')->each(static fn (Crawler $f): string => $f->attr('data-field')),
        );
        $second = $bay->filter(sprintf('[data-field="%s"]', $this->second))->text();
        self::assertStringContainsString('300 ' . ResourceType::IRON_ORE->getLabel(), $second);
        self::assertStringContainsString('450 ' . ResourceType::COPPER_ORE->getLabel(), $second);

        $dark = $crawler->filter(sprintf('[data-system="%s"]', $this->darkSystem));
        self::assertCount(1, $dark->filter('[data-unexplored]'));
        self::assertCount(0, $dark->filter('[data-field], [data-fields]'));
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString($this->dark, $html);
        self::assertStringNotContainsString('Kennfeld-Dunkel', $html);
    }

    // --- AC5 ---------------------------------------------------------------

    /** @return iterable<string, array{string, ?string}> */
    public static function forgedRequests(): iterable
    {
        foreach (['start' => '/ships/%s/salvage', 'stop' => '/ships/%s/salvage/stop'] as $name => $url) {
            yield $name . ' ohne Token' => [$url, null];
            yield $name . ' mit falschem Token' => [$url, str_repeat('0', 64)];
        }
    }

    #[DataProvider('forgedRequests')]
    public function test_start_and_stop_need_the_csrf_token(string $url, ?string $token): void
    {
        $ship = $this->addShip($this->bayPlanet);
        $this->token();
        if (str_ends_with($url, 'stop')) {
            $this->ship($ship)->startSalvage($this->first, ResourceType::IRON_ORE, new DateTimeImmutable(self::NOW));
            $this->em()->flush();
        }
        $before = $this->snapshot();
        $data = ['target' => $this->first . ':iron_ore'] + ($token === null ? [] : ['_token' => $token]);

        $this->client->request('POST', sprintf($url, $ship), $data);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($before, $this->snapshot());
    }

    /** @return iterable<string, array{string}> */
    public static function salvageUrls(): iterable
    {
        yield 'start' => ['/ships/%s/salvage'];
        yield 'stop' => ['/ships/%s/salvage/stop'];
    }

    #[DataProvider('salvageUrls')]
    public function test_a_foreign_ship_is_not_found_and_stays_as_it_is(string $url): void
    {
        $stranger = new Player(PlayerId::generate());
        $this->em()->persist($stranger);
        $port = Planet::generatePlanet(PlanetId::generate());
        $port->setOrbit(5);
        $this->em()->find(SolarSystem::class, new SolarSystemId($this->baySystem))->addPlanet($port);
        $stranger->claimPlanet($port);
        $this->em()->persist($port);
        $this->em()->flush();
        $foreign = $this->addShip((string) $port->getId());
        if (str_ends_with($url, 'stop')) {
            $this->ship($foreign)->startSalvage($this->first, ResourceType::IRON_ORE, new DateTimeImmutable(self::NOW));
            $this->em()->flush();
        }
        // Ein eigenes Schiff, damit die Seite ein Formular mit Token hat.
        $this->addShip($this->bayPlanet);
        $token = $this->token();
        self::assertCount(0, $this->page()->filter(sprintf('[data-salvage-ship="%s"]', $foreign)));
        $before = $this->snapshot();

        $this->client->request('POST', sprintf($url, $foreign), ['_token' => $token, 'target' => $this->first . ':iron_ore']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame($before, $this->snapshot());
    }

    // --- Helfer ------------------------------------------------------------

    /** @return array{SolarSystem, string} */
    private function system(Player $player, int $x, bool $explored, ?Player $owner): array
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(4);
        $system->addPlanet($planet);
        if ($owner !== null) {
            $owner->claimPlanet($planet);
            foreach (Ship::TANK_RESOURCES as $type) {
                $planet->ensureResource($type)->setAmount(1000);
            }
        }
        $this->em()->persist($system);
        $this->em()->persist($planet);
        $discovery = PlayerSystemDiscovery::generate($player, $system, new DateTimeImmutable(self::NOW));
        if ($explored) {
            $discovery->markExplored(new DateTimeImmutable(self::NOW));
        }
        $this->em()->persist($discovery);

        return [$system, (string) $planet->getId()];
    }

    /** @param array<string, int> $contents */
    private function field(SolarSystem $system, string $name, array $contents): string
    {
        $field = new AsteroidField(PoiId::generate(), $system, $name, $contents);
        $this->em()->persist($field);

        return (string) $field->getId();
    }

    private function addShip(string $planetId, ShipType $type = ShipType::SALVAGE, int $buildSeconds = 0, bool $full = false): string
    {
        $ship = new Ship(ShipId::generate(), $type, 0, 0, 0, 0, 500);
        $ship->setPlanet($this->em()->find(Planet::class, new PlanetId($planetId)));
        if ($buildSeconds > 0) {
            $ship->setFinishedAt(new DateTimeImmutable(sprintf('%s +%d seconds', self::NOW, $buildSeconds)));
        }
        if ($full) {
            $ship->loadResourceCargo(ResourceType::IRON_ORE, $ship->maxAddableResource(ResourceType::IRON_ORE, 100_000));
            self::assertSame(0, $ship->maxAddableResource(ResourceType::IRON_ORE, 1));
            self::assertSame(0, $ship->maxAddableResource(ResourceType::COPPER_ORE, 1));
        }
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    private function startByPost(string $ship, string $target, ?string $token = null): void
    {
        $this->client->request('POST', sprintf('/ships/%s/salvage', $ship), ['_token' => $token ?? $this->token(), 'target' => $target]);
        self::assertResponseRedirects('/fleets', 303);
        $this->client->followRedirect();
        self::assertSelectorExists('[data-flash="success"]');
    }

    /** @param array<string, list<string>> $before */
    private function assertRefused(array $before): string
    {
        self::assertResponseRedirects('/fleets', 303);
        $crawler = $this->client->followRedirect();
        self::assertCount(0, $crawler->filter('[data-flash="success"]'));
        $error = $crawler->filter('[data-flash="error"]')->text();
        self::assertSame($before, $this->snapshot());

        return $error;
    }

    private function label(string $fieldId): string
    {
        return ObjectLabel::poi($this->em()->find(AsteroidField::class, new PoiId($fieldId)));
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/fleets');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function token(): string
    {
        return (string) $this->page()->filter('input[name="_token"]')->first()->attr('value');
    }

    private function ship(string $id): Ship
    {
        return $this->em()->find(Ship::class, new ShipId($id));
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    /** @return array<string, list<string>> */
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
