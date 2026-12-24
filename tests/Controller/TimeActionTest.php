<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-201: Zeit vorspulen auf der Statusseite.
 */
final class TimeActionTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function steps(): iterable
    {
        yield '+15 min' => ['15min', 900, 1];
        yield '+1 h' => ['1h', 3600, 4];
        yield '+4 h' => ['4h', 14400, 16];
        yield '+1 Tag' => ['1d', 86400, 96];
    }

    #[DataProvider('steps')]
    public function test_click_advances_the_game_clock(string $step, int $seconds, int $ticks): void
    {
        $crawler = $this->client->request('GET', '/');
        $shown = $crawler->filter('[data-game-time]')->text();
        $before = $this->now();

        $crawler = $this->click($crawler, $step);

        self::assertSame($before + $seconds, $this->now());
        self::assertNotSame($shown, $crawler->filter('[data-game-time]')->text());
        self::assertStringContainsString(sprintf('Ticks: %d.', $ticks), $crawler->filter('[data-flash="success"]')->text());
    }

    public function test_running_construction_shows_remaining_time_and_finishes(): void
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->filter('[data-option="water_reclaimer"] button')->form());
        $crawler = $this->client->followRedirect();
        $selector = sprintf('[data-building="%s"]', $this->buildingId(BuildingType::WATER_RECLAIMER));

        self::assertMatchesRegularExpression('/\d+ (h|min|s)/', $crawler->filter($selector . ' [data-remaining]')->text());

        for ($i = 0; $i < 3; ++$i) {
            $crawler = $this->click($crawler, '1d');
        }

        self::assertCount(0, $crawler->filter($selector . ' [data-remaining]'));
        self::assertSame('fertig', $crawler->filter($selector . ' [data-state]')->text());
    }

    public function test_supply_warnings_are_shown_after_a_tick(): void
    {
        $crawler = $this->client->request('GET', '/');
        for ($i = 0; $i < 30; ++$i) {
            $crawler = $this->click($crawler, '15min');
        }

        self::assertGreaterThan(0, $crawler->filter('[data-supply-warning]')->count());
    }

    public function test_page_explains_that_a_tick_runs_every_quarter_hour(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertStringContainsString('Alle 15 Minuten Spielzeit läuft ein Produktions-Tick', $crawler->filter('[data-time-advance]')->text());
        self::assertCount(4, $crawler->filter('[data-time-advance] button'));
    }

    public function test_get_changes_no_state(): void
    {
        $this->client->request('GET', '/');
        $before = [$this->now(), $this->snapshot()];

        $this->client->request('GET', '/');
        $this->client->request('GET', '/time');

        self::assertResponseStatusCodeSame(405);
        self::assertSame($before, [$this->now(), $this->snapshot()]);
    }

    /** @return iterable<string, array{array<string, string>, bool, int}> */
    public static function rejected(): iterable
    {
        yield 'kein Token' => [['step' => '1h'], false, 403];
        yield 'falsches Token' => [['step' => '1h', '_token' => 'falsch'], false, 403];
        yield 'riesig' => [['step' => '999999999999'], true, 400];
        yield 'negativ' => [['step' => '-900'], true, 400];
        yield 'ohne Sprung' => [[], true, 400];
    }

    /** @param array<string, string> $data */
    #[DataProvider('rejected')]
    public function test_bad_request_changes_nothing(array $data, bool $withToken, int $status): void
    {
        $crawler = $this->client->request('GET', '/');
        if ($withToken) {
            $data['_token'] = (string) $crawler->filter('[data-time-advance] input[name="_token"]')->attr('value');
        }
        $before = [$this->now(), $this->snapshot()];

        $this->client->request('POST', '/time', $data);

        self::assertResponseStatusCodeSame($status);
        self::assertSame($before, [$this->now(), $this->snapshot()]);
    }

    private function click(Crawler $crawler, string $step): Crawler
    {
        $this->client->submit($crawler->filter(sprintf('[data-time-advance] button[value="%s"]', $step))->form());
        self::assertResponseRedirects('/', 303);

        return $this->client->followRedirect();
    }

    private function now(): int
    {
        return self::getContainer()->get(ClockInterface::class)->now()->getTimestamp();
    }

    private function planet(): Planet
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);

        return $player->getPlanets()->first();
    }

    private function buildingId(BuildingType $type): string
    {
        foreach ($this->planet()->getBuildings() as $building) {
            if ($building->getType() === $type) {
                return (string) $building->getId();
            }
        }
        self::fail('Gebäude fehlt: ' . $type->value);
    }

    /** @return array<string, int> */
    private function snapshot(): array
    {
        $planet = $this->planet();
        $state = ['population' => $planet->getPopulation()->getTotal()];
        foreach ($planet->getResources() as $resource) {
            $state[$resource->getType()->value] = $resource->getAmount();
        }
        ksort($state);

        return $state;
    }
}
