<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\EventListener\LogWebAction;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoGoalChecker;
use App\Demo\Service\DemoSession;
use App\Demo\ValueObject\DemoGoal;
use App\Planet\Model\Planet;
use App\Player\Repository\PlayerRepository;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-207: Ziele auf der Startseite, neues Spiel und Aktionsprotokoll im Web.
 */
final class GoalsResetLogPageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->deleteLog();
    }

    protected function tearDown(): void
    {
        $this->deleteLog();
        parent::tearDown();
    }

    // --- AC1 ---------------------------------------------------------------

    public function test_home_shows_the_next_open_goal_and_every_goal_with_its_state(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        // Ziel 1 und das letzte sind erreicht: "das erste Ziel" wäre nicht das nächste offene.
        $hq = null;
        foreach ($player->getPlanets()->first()->getBuildings() as $building) {
            if ($building->getType() === BuildingType::HQ) {
                $hq = $building;
            }
        }
        if ($hq === null) {
            $hq = new Building(BuildingId::generate(), BuildingType::HQ, 1);
            $player->getPlanets()->first()->addBuilding($hq);
            $this->em()->persist($hq);
        }
        $hq->setLevel(2);
        $this->em()->persist(PlayerResearch::generate($player, 'metallurgy'));
        $this->em()->flush();

        $crawler = $this->home();

        $expected = self::getContainer()->get(DemoGoalChecker::class)->check(self::getContainer()->get(DemoSession::class)->findPlayer());
        self::assertTrue($expected[0]->completed);
        self::assertFalse($expected[1]->completed);
        self::assertTrue($expected[5]->completed);
        self::assertSame(
            array_map(static fn (DemoGoal $g): array => [$g->label, $g->completed ? 'done' : 'open', $g->progressHint], $expected),
            $crawler->filter('[data-goals] details [data-goal]')->each(static fn (Crawler $g): array => [
                $g->filter('[data-name]')->text(),
                $g->attr('data-state'),
                $g->filter('[data-progress]')->text(),
            ]),
        );
        $next = $crawler->filter('[data-next-goal]');
        self::assertStringContainsString($expected[1]->label, $next->text());
        self::assertStringContainsString($expected[1]->progressHint, $next->text());
        self::assertStringNotContainsString($expected[0]->label, $next->text());
        // Die nächste Zeile ist ohne Aufklappen sichtbar, die Liste zugeklappt.
        self::assertCount(0, $crawler->filter('details [data-next-goal]'));
        self::assertNull($crawler->filter('[data-goals] details')->attr('open'));
        $done = count(array_filter($expected, static fn (DemoGoal $g): bool => $g->completed));
        self::assertSame((string) $done, $crawler->filter('[data-goals-done]')->text());
    }

    // --- AC2 / AC5 ---------------------------------------------------------

    public function test_typing_neu_deletes_the_save_and_starts_a_new_game(): void
    {
        $oldId = $this->markedGame();
        $this->logger()->log('Vorher', [], []);
        $form = $this->home()->filter('[data-new-game] form')->form();

        $this->client->submit($form, ['confirm' => 'neu']);

        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Neues Spiel begonnen.', $crawler->filter('[data-flash="success"]')->text());
        $this->em()->clear();
        $players = self::getContainer()->get(PlayerRepository::class)->findAll();
        self::assertCount(1, $players);
        self::assertNotSame($oldId, (string) $players[0]->getId());
        self::assertNotSame(7, $players[0]->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
        // Wie in der Konsole: das alte Protokoll ist gesichert, das neue beginnt mit dem Zurücksetzen.
        self::assertSame(['Demo zurücksetzen'], array_column($this->logger()->readLast(10), 'action'));
        $backups = glob(dirname($this->logger()->getLogPath()) . '/demo-log-*.jsonl.bak');
        self::assertCount(1, $backups);
        self::assertStringContainsString('Vorher', (string) file_get_contents($backups[0]));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function wrongWords(): iterable
    {
        yield 'leer' => [['confirm' => '']];
        yield 'fehlt' => [[]];
        yield 'groß' => [['confirm' => 'Neu']];
        yield 'Leerzeichen' => [['confirm' => 'neu ']];
        yield 'anderes Wort' => [['confirm' => 'ja']];
        yield 'enthält neu' => [['confirm' => 'erneut']];
    }

    /** @param array<string, string> $input */
    #[DataProvider('wrongWords')]
    public function test_any_other_input_changes_nothing(array $input): void
    {
        $this->markedGame();
        $token = $this->token();
        $this->logger()->log('Vorher', [], []);
        $before = $this->snapshot();

        $this->client->request('POST', '/demo/reset', ['_token' => $token] + $input);

        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Nichts gelöscht.', $crawler->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->snapshot());
        self::assertSame(['Vorher', 'Demo zurücksetzen'], array_column($this->logger()->readLast(10), 'action'));
        self::assertFalse($this->logger()->readLast(1)[0]['success']);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function badTokens(): iterable
    {
        yield 'ohne' => [[]];
        yield 'falsch' => [['_token' => str_repeat('0', 64)]];
    }

    /** @param array<string, string> $token */
    #[DataProvider('badTokens')]
    public function test_a_new_game_needs_the_csrf_token(array $token): void
    {
        $this->markedGame();
        $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', '/demo/reset', ['confirm' => 'neu'] + $token);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($before, $this->snapshot());
        $entry = $this->logger()->readLast(1)[0];
        self::assertSame(['Demo zurücksetzen', false, 'HTTP 403'], [$entry['action'], $entry['success'], $entry['error']]);
    }

    // --- AC3 ---------------------------------------------------------------

    /** @return iterable<string, array{string, bool}> */
    public static function environments(): iterable
    {
        yield 'demo' => ['demo', true];
        yield 'test' => ['test', true];
        yield 'dev' => ['dev', false];
        yield 'prod' => ['prod', false];
    }

    #[DataProvider('environments')]
    public function test_the_reset_route_exists_only_in_the_demo_environment(string $environment, bool $exists): void
    {
        self::ensureKernelShutdown();
        $kernel = self::createKernel(['environment' => $environment, 'debug' => true]);
        $kernel->boot();
        try {
            $routes = $kernel->getContainer()->get('router')->getRouteCollection();

            self::assertNotNull($routes->get('home'));
            self::assertSame($exists, $routes->get('demo_reset') !== null);
        } finally {
            $kernel->shutdown();
            restore_exception_handler();
        }
    }

    public function test_outside_the_demo_environment_home_has_no_new_game_button(): void
    {
        // Spielstand über eine eigene Instanz anlegen, die Seite bekommt danach eine aus der Umgebung "dev".
        $this->demoSession('test')->getOrCreatePlayer();
        self::getContainer()->set(DemoSession::class, $this->demoSession('dev'));

        $crawler = $this->home();

        self::assertCount(1, $crawler->filter('[data-goals]'));
        self::assertCount(0, $crawler->filter('[data-new-game], input[name="confirm"], form[action="/demo/reset"]'));
    }

    public function test_in_the_demo_environment_home_has_the_new_game_button(): void
    {
        self::assertCount(1, $this->home()->filter('[data-new-game] form[action="/demo/reset"] input[name="confirm"]'));
    }

    // --- AC4 ---------------------------------------------------------------

    public function test_every_writing_route_has_an_action_name(): void
    {
        $writing = [];
        foreach (self::getContainer()->get('router')->getRouteCollection() as $name => $route) {
            if (array_diff($route->getMethods() ?: ['ANY'], ['GET', 'HEAD', 'OPTIONS']) !== [] && !str_starts_with($name, '_')) {
                $writing[] = $name;
            }
        }
        // ship_cargo wird je nach Richtung benannt.
        $named = [...array_keys((new ReflectionClass(LogWebAction::class))->getConstant('ACTIONS')), 'ship_cargo'];

        self::assertContains('ship_salvage_start', $writing);
        self::assertSame([], array_values(array_diff($writing, $named)));
        self::assertSame([], array_values(array_diff($named, $writing)));
    }

    public function test_a_successful_action_is_appended_to_the_existing_log(): void
    {
        $token = $this->token();
        $this->logger()->log('Konsolenaktion', [], []);

        $this->client->request('POST', '/time', ['_token' => $token] + $this->timeForm());

        self::assertResponseRedirects();
        $entries = $this->logger()->readLast(10);
        self::assertSame(['Konsolenaktion', 'Zeit vorspulen'], array_column($entries, 'action'));
        self::assertTrue($entries[1]['success']);
        self::assertArrayNotHasKey('error', $entries[1]);
        self::assertArrayNotHasKey('_token', $entries[1]['params']);
        self::assertNotSame([], $entries[1]['snapshot']);
    }

    public function test_a_refused_action_is_logged_with_its_reason_and_an_old_message_is_not_counted(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $token = $this->token();

        // Ohne Raumwerft abgelehnt. Die Meldung bleibt stehen, weil der Umleitung nicht gefolgt wird.
        $this->client->request('POST', sprintf('/planets/%s/ships', $home->getId()), ['_token' => $token, 'type' => 'transport_small']);
        $refused = $this->logger()->readLast(1)[0];
        self::assertSame(['Schiff bauen', false], [$refused['action'], $refused['success']]);
        self::assertStringContainsString('Raumwerft', $refused['error']);
        self::assertSame('transport_small', $refused['params']['type']);
        self::assertSame((string) $home->getId(), $refused['params']['planetId']);

        $this->client->request('POST', '/time', ['_token' => $token] + $this->timeForm());

        $next = $this->logger()->readLast(1)[0];
        self::assertSame(['Zeit vorspulen', true], [$next['action'], $next['success']]);
    }

    public function test_a_route_refused_on_the_trade_page_itself_is_logged_as_refused(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0);
        $ship->setPlanet($home);
        $this->em()->persist($ship);
        $this->em()->flush();
        $token = $this->token();

        // Start gleich Ziel: die Seite zeigt den Grund selbst, ohne Flash und mit Status 200 oder 422.
        $this->client->request('POST', '/trade', ['_token' => $token, 'source' => (string) $home->getId(), 'target' => (string) $home->getId(), 'ship' => (string) $ship->getId()]);

        $entry = $this->logger()->readLast(1)[0];
        self::assertSame(['Handelsroute anlegen', false], [$entry['action'], $entry['success']]);
        self::assertStringNotContainsString('HTTP', $entry['error']);
    }

    public function test_reading_pages_writes_nothing(): void
    {
        $this->home();
        $this->client->request('GET', '/fleets');
        $this->client->request('GET', '/galaxy');

        self::assertSame(0, $this->logger()->lineCount());
    }

    // --- Helfer ------------------------------------------------------------

    /** @return array<string, string> was das Formular zum Vorspulen schickt */
    private function timeForm(): array
    {
        $form = $this->home()->filter('[data-time-advance] form')->first();
        $button = $form->filter('button[name]');
        $values = $form->form()->getPhpValues();
        unset($values['_token']);

        return $values + ($button->count() > 0 ? [$button->first()->attr('name') => $button->first()->attr('value')] : []);
    }

    /** Ein Spielstand, dem man ein Zurücksetzen ansieht. @return string Spieler-ID */
    private function markedGame(): string
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em()->flush();

        return (string) $player->getId();
    }

    private function demoSession(string $environment): DemoSession
    {
        $args = [];
        foreach ((new ReflectionClass(DemoSession::class))->getConstructor()->getParameters() as $parameter) {
            if ($parameter->isDefaultValueAvailable()) {
                continue;
            }
            $args[$parameter->getName()] = $parameter->getName() === 'kernelEnv'
                ? $environment
                : self::getContainer()->get((string) $parameter->getType());
        }

        return new DemoSession(...$args);
    }

    private function home(): Crawler
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function token(): string
    {
        return (string) $this->home()->filter('input[name="_token"]')->first()->attr('value');
    }

    private function logger(): DemoActionLogger
    {
        return self::getContainer()->get(DemoActionLogger::class);
    }

    private function deleteLog(): void
    {
        $path = self::getContainer()->get(DemoActionLogger::class)->getLogPath();
        foreach ([$path, ...glob(dirname($path) . '/demo-log-*.jsonl.bak') ?: []] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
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
