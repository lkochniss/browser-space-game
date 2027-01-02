<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\POI\Model\AsteroidField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-405: Höchstbelegung, Warnung und Grenze auf der Flottenseite. Laderaum 3000 m³ (1500 Einheiten), Eisenerz hat
 * 10 % des Schüttgutlagers, Kupfer 90 %.
 */
final class SalvageLimitPageTest extends WebTestCase
{
    private const NOW = '2030-01-01 12:00:00';

    private KernelBrowser $client;
    private string $ship;
    private string $field;
    /** Anteil von Eisenerz am Schüttgutlager der Demo-Heimat in m³ und in Einheiten. */
    private int $ironFree;
    private int $ironRoom;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));
        $home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $home->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);
        $home->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $home->ensureResource(ResourceType::COPPER_ORE)->setAmount(0);
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount(1000);
        }
        // Die ausgewürfelten Felder der Heimat dürfen nicht mitspielen, vorbelegt ist die erste Wahl.
        foreach (self::getContainer()->get(PoiRepository::class)->findBySolarSystem($home->getSolarSystem()) as $poi) {
            $this->em()->remove($poi);
        }
        $field = new AsteroidField(PoiId::generate(), $home->getSolarSystem(), 'Kennfeld', ['iron_ore' => 100_000, 'copper_ore' => 60]);
        $this->em()->persist($field);
        $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, cargoVolumeCapacity: 3000);
        $ship->setPlanet($home);
        $this->em()->persist($ship);
        $this->em()->flush();
        $this->ironRoom = $home->maxAddableQuantity(ResourceType::IRON_ORE, 100_000, new DateTimeImmutable(self::NOW));
        $this->ironFree = $this->ironRoom * 2;
        // Der Laderaum muss mehr fassen als das Lager, sonst gäbe es keine Warnung.
        self::assertLessThan(1500 - 140, $this->ironRoom);
        self::assertGreaterThan(140, $this->ironRoom);
        $this->field = (string) $field->getId();
        $this->ship = (string) $ship->getId();
    }

    public function test_each_choice_shows_its_volume_the_free_space_and_the_warning_only_when_it_does_not_fit(): void
    {
        $box = $this->box();
        $iron = $box->filter(sprintf('[data-salvage-preview="%s:iron_ore"]', $this->field));
        $copper = $box->filter(sprintf('[data-salvage-preview="%s:copper_ore"]', $this->field));

        self::assertSame(['3000', (string) $this->ironFree, (string) (1500 - $this->ironRoom)], [$iron->filter('[data-volume]')->text(), $iron->filter('[data-free]')->text(), $iron->filter('[data-missing]')->text()]);
        self::assertNull($iron->filter('[data-salvage-warning]')->attr('hidden'));
        self::assertStringContainsString(sprintf('fehlt Lagerplatz für %d Eisenerz.', 1500 - $this->ironRoom), $iron->filter('[data-salvage-warning]')->text());
        self::assertSame('120', $copper->filter('[data-volume]')->text());
        self::assertGreaterThan($this->ironFree, (int) $copper->filter('[data-free]')->text());
        self::assertNotNull($copper->filter('[data-salvage-warning]')->attr('hidden'));
        // Vorschlag für die erste Wahl: so viel, wie ins Lager passt.
        self::assertSame((string) $this->ironRoom, $box->filter('input[name="limit"]')->attr('value'));
    }

    public function test_the_start_goes_through_despite_the_warning_and_without_a_limit(): void
    {
        $this->post('', '');

        self::assertSame('success', $this->flash());
        self::assertTrue($this->ship()->isSalvaging());
        self::assertNull($this->ship()->getSalvageAmountLeft());
        self::assertNull($this->ship()->getSalvageUntil());
    }

    public function test_an_amount_limit_from_the_form_stops_there_and_is_shown_while_running(): void
    {
        $this->post('amount', '140');
        self::assertSame('success', $this->flash());
        self::assertSame('Hört nach noch 140 Einheiten auf.', $this->box()->filter('[data-salvage-limit]')->text());

        $this->tickAt('+1 hour');

        self::assertSame(140, $this->ship()->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertFalse($this->ship()->isSalvaging());
    }

    public function test_a_time_limit_from_the_form_is_taken_as_hours(): void
    {
        $this->post('hours', '3');
        self::assertSame('success', $this->flash());

        self::assertSame('2030-01-01 15:00:00', $this->ship()->getSalvageUntil()?->format('Y-m-d H:i:s'));
        self::assertNull($this->ship()->getSalvageAmountLeft());
        self::assertSame('Hört in 3 h 00 min Spielzeit auf.', $this->box()->filter('[data-salvage-limit]')->text());
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidLimits(): iterable
    {
        yield 'leer' => ['amount', ''];
        yield 'null' => ['amount', '0'];
        yield 'negativ' => ['amount', '-5'];
        yield 'Kommazahl' => ['amount', '1.5'];
        yield 'Text' => ['amount', 'abc'];
        yield 'riesig' => ['amount', '99999999999999999999'];
        yield 'zu viele Stunden' => ['hours', '10001'];
    }

    #[DataProvider('invalidLimits')]
    public function test_an_invalid_limit_is_refused_without_a_change(string $type, string $value): void
    {
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/ships/%s/salvage', $this->ship), [
            '_token' => $token, 'target' => $this->field . ':iron_ore', 'limit_type' => $type, 'limit' => $value,
        ]);

        self::assertResponseRedirects('/fleets', 303);
        self::assertStringContainsString('Die Grenze der Bergung muss eine ganze Zahl', $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->snapshot());
    }

    private function post(string $type, string $value): void
    {
        $this->client->request('POST', sprintf('/ships/%s/salvage', $this->ship), [
            '_token' => $this->token(), 'target' => $this->field . ':iron_ore', 'limit_type' => $type, 'limit' => $value,
        ]);
        self::assertResponseRedirects('/fleets', 303);
    }

    private function flash(): string
    {
        return (string) $this->client->followRedirect()->filter('[data-flash]')->attr('data-flash');
    }

    private function box(): Crawler
    {
        $crawler = $this->client->request('GET', '/fleets');
        self::assertResponseIsSuccessful();

        return $crawler->filter(sprintf('[data-salvage-ship="%s"]', $this->ship));
    }

    private function token(): string
    {
        return (string) $this->box()->filter('input[name="_token"]')->first()->attr('value');
    }

    private function tickAt(string $offset): void
    {
        self::getContainer()->get(SalvageProcessor::class)->runTick((new DateTimeImmutable(self::NOW))->modify($offset));
    }

    private function ship(): Ship
    {
        $this->em()->clear();

        return $this->em()->find(Ship::class, new ShipId($this->ship));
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
