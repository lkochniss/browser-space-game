<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\ValueObject\DurationLabel;
use App\Tests\Stargate\ForecastWorld;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-386: Zufluss und Restzeit auf der Seite Sternentor. */
final class StargateForecastPageTest extends WebTestCase
{
    use ForecastWorld;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    public function test_the_running_stage_shows_inflow_and_remaining_time_and_viewing_changes_nothing(): void
    {
        $this->startStageOne(steelworks: true);
        $this->page();
        $before = $this->dump();

        $crawler = $this->page();

        $text = $crawler->filter('[data-stage="1"] [data-good="steel"] [data-forecast]')->text();
        self::assertSame(1, preg_match('/^Zufluss (\d+) je Tick, noch etwa (\d+) Ticks \((.+)\)$/', $text, $match), $text);
        self::assertSame((int) ceil(1000 / (int) $match[1]), (int) $match[2]);
        self::assertSame(DurationLabel::fromSeconds(900 * (int) $match[2]), $match[3]);
        self::assertCount(1, $crawler->filter('[data-forecast]'));
        self::assertSame($before, $this->dump());
    }

    public function test_without_production_it_cannot_keep_up_and_paused_shows_no_time(): void
    {
        $this->startStageOne(steelworks: false);
        self::assertSame('Zufluss 0 je Tick, kommt nicht nach', $this->page()->filter('[data-forecast]')->text());

        $this->pause();

        self::assertSame('Zufluss 0 je Tick', $this->page()->filter('[data-forecast]')->text());
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/stargate');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function dump(): array
    {
        $connection = $this->em->getConnection();
        $dump = [];
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $rows = array_map(serialize(...), $connection->fetchAllAssociative('SELECT * FROM ' . $table));
            sort($rows);
            $dump[$table] = $rows;
        }

        return $dump;
    }
}
