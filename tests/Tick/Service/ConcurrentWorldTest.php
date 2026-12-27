<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use PDO;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Process\Process;

/**
 * T-044: Echte Prozesse auf derselben SQLite-Datei, in der Demo-Umgebung wie im Betrieb.
 * Jeder Test hat eine eigene Datei, der Spielstand der Demo bleibt unberührt.
 */
final class ConcurrentWorldTest extends IntegrationTestCase
{
    private const TICKS = 240;

    private string $file;
    private string $undisturbed;
    private string $cookie = '';

    protected function setUp(): void
    {
        parent::setUp();
        $home = self::getContainer()->get(DemoSession::class)->reset()->getPlanets()->first();
        // Platz genug: am Anschlag fiele eine verlorene Buchung nicht auf.
        for ($i = 0; $i < 4; ++$i) {
            $home->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, 40));
        }
        $home->ensureResource(ResourceType::IRON_ORE)->setAmount(5000);
        $home->ensureResource(ResourceType::COAL)->setAmount(5000);
        $this->em->flush();
        self::assertGreaterThan(5000 + self::TICKS * 75, $this->em->find(Planet::class, $home->getId())->getStorageLimitQuantity(ResourceType::IRON_ORE));
        // Ausfall: der letzte Tick liegt Tage zurück. Mitten im Tick, damit während des Tests keiner dazukommt.
        $this->em->getConnection()->executeStatement(
            'UPDATE world_ticks SET last_tick = 0, started_at = ?',
            [time() - self::TICKS * 900 - 300],
        );

        $base = sys_get_temp_dir() . '/world-' . bin2hex(random_bytes(6));
        $this->file = $base . '-a.db';
        $this->undisturbed = $base . '-b.db';
        $this->em->getConnection()->executeStatement('VACUUM INTO ?', [$this->file]);
        copy($this->file, $this->undisturbed);
        // Vergleichslauf ohne Konkurrenz, baut zugleich den Container der Demo-Umgebung.
        $this->process($this->undisturbed, 'app:world:advance')->mustRun();
        self::assertSame(self::TICKS, $this->lastTick($this->undisturbed));
    }

    protected function tearDown(): void
    {
        foreach (glob(substr($this->file, 0, -strlen('-a.db')) . '*') ?: [] as $file) {
            unlink($file);
        }
        parent::tearDown();
    }

    public function test_two_runs_at_once_share_the_ticks_and_book_none_twice(): void
    {
        $runs = [$this->process($this->file, 'app:world:advance'), $this->process($this->file, 'app:world:advance')];
        foreach ($runs as $run) {
            $run->start();
        }

        $booked = [];
        foreach ($runs as $run) {
            $run->wait();
            self::assertSame(0, $run->getExitCode(), $run->getOutput() . $run->getErrorOutput());
            self::assertSame(1, preg_match('/(\d+) Ticks gebucht/', $run->getOutput(), $match), $run->getOutput());
            $booked[] = (int) $match[1];
        }

        self::assertSame(self::TICKS, array_sum($booked));
        self::assertSame(self::TICKS, $this->lastTick($this->file));
        self::assertSame($this->stocks($this->undisturbed), $this->stocks($this->file));
    }

    public function test_web_actions_during_the_run_lose_no_booking_and_show_no_error(): void
    {
        $port = $this->freePort();
        $root = dirname(__DIR__, 3);
        $web = new Process([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', 'public', 'public/index.php'], $root, $this->env($this->file));
        // Sonst liefe die Pipe mit den Debug-Meldungen voll und der Server bliebe stehen.
        $web->disableOutput();
        $web->start();
        $loop = $this->process($this->file, 'app:world:advance', '--loop=1');
        try {
            $this->waitForServer($port);
            $url = "http://127.0.0.1:$port/";
            $page = $this->get($url);
            self::assertSame(0, $this->lastTick($this->file));

            $loop->start();
            $paid = 0;
            $duringRun = 0;
            // Bauen kostet 100 Eisenerz, der Abbruch gibt die Hälfte zurück.
            for ($round = 0; $round < 60 && ($round < 3 || $this->lastTick($this->file) < self::TICKS); ++$round) {
                $before = $this->lastTick($this->file);
                $cost = $this->ironCost($page);
                $page = $this->submit($page->filter('[data-option="water_reclaimer"] button'));
                $page = $this->submit($page->filter('form[action$="/cancel"] button')->first());
                $paid += $cost - intdiv($cost, 2);
                $duringRun += $before > 0 && $before < self::TICKS ? 1 : 0;
            }
            for ($wait = 0; $wait < 300 && $this->lastTick($this->file) < self::TICKS; ++$wait) {
                usleep(100_000);
            }

            self::assertGreaterThan(0, $duringRun, 'Keine Aktion lief während des Nachholens.');
            self::assertTrue($loop->isRunning(), $loop->getErrorOutput());
            self::assertStringNotContainsString('fehlgeschlagen', $loop->getErrorOutput() . $loop->getOutput());
        } finally {
            $loop->stop(1);
            $web->stop(1);
        }

        self::assertSame(self::TICKS, $this->lastTick($this->file));
        $expected = $this->stocks($this->undisturbed);
        $expected['iron_ore'] -= $paid;
        self::assertSame($expected['iron_ore'], $this->stocks($this->file)['iron_ore']);
    }

    private function waitForServer(int $port): void
    {
        for ($try = 0; $try < 100; ++$try) {
            $connection = @fsockopen('127.0.0.1', $port, $code, $message, 1);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }
        self::fail('Der Webserver startet nicht.');
    }

    private function get(string $url): Crawler
    {
        $response = HttpClient::create()->request('GET', $url, ['timeout' => 60, 'headers' => ['Cookie' => $this->cookie]]);
        $page = new Crawler($response->getContent(false), $url);
        self::assertSame(200, $response->getStatusCode(), $page->filter('title')->text());
        $cookie = $response->getHeaders()['set-cookie'][0] ?? null;
        $this->cookie = $cookie === null ? $this->cookie : explode(';', $cookie)[0];

        return $page;
    }

    /** Schickt das Formular ab und lädt danach die Statusseite, wie der Browser nach dem Redirect. */
    private function submit(Crawler $button): Crawler
    {
        $form = $button->form();
        $response = HttpClient::create()->request('POST', $form->getUri(), [
            'timeout' => 60,
            'max_redirects' => 0,
            'headers' => ['Cookie' => $this->cookie],
            'body' => $form->getPhpValues(),
        ]);
        self::assertSame(303, $response->getStatusCode());
        $page = $this->get((string) preg_replace('~(//[^/]+/).*~', '$1', $form->getUri()));
        self::assertCount(0, $page->filter('[data-flash="error"]'), $page->filter('body')->text());

        return $page;
    }

    private function ironCost(Crawler $page): int
    {
        self::assertSame(1, preg_match('/(\d+) Eisenerz/', $page->filter('[data-option="water_reclaimer"]')->text(), $match), $page->filter('[data-option="water_reclaimer"]')->text());

        return (int) $match[1];
    }

    private function process(string $file, string ...$arguments): Process
    {
        return new Process([PHP_BINARY, 'bin/console', ...$arguments], dirname(__DIR__, 3), $this->env($file), timeout: 120);
    }

    /** @return array<string, string|false> */
    private function env(string $file): array
    {
        return [
            'APP_ENV' => 'demo',
            'APP_DEBUG' => '1',
            'DATABASE_URL' => 'sqlite:///' . $file,
            // Sonst gälten die Werte als aus .env geladen, und .env.demo setzte wieder die Datei der Demo.
            'SYMFONY_DOTENV_VARS' => false,
            'SHELL_VERBOSITY' => false,
        ];
    }

    private function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
        fclose($socket);

        return $port;
    }

    private function lastTick(string $file): int
    {
        return (int) (new PDO('sqlite:' . $file))->query('SELECT last_tick FROM world_ticks')->fetchColumn();
    }

    /** @return array<string, int> */
    private function stocks(string $file): array
    {
        return (new PDO('sqlite:' . $file))
            ->query('SELECT type, SUM(amount) FROM resources GROUP BY type ORDER BY type')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
