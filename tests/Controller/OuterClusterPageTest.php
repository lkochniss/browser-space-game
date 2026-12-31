<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Service\OuterClusterService;
use App\Tests\Integration\ExploresSystems;
use App\Tests\Stargate\StargateWorld;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-370: Die Galaxie-Seite kennzeichnet Außensysteme. */
final class OuterClusterPageTest extends WebTestCase
{
    use ExploresSystems;
    use StargateWorld;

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

    public function test_outer_systems_are_marked_before_and_after_exploration(): void
    {
        $page = $this->galaxy();
        $unknown = $page->filter('[data-unknown-systems]')->text();
        self::assertCount(0, $page->filter('[data-cluster="outer"]'));
        self::assertStringNotContainsString('Außencluster', $page->filter('body')->text());

        $player = $this->em->find($this->player::class, $this->player->getId());
        $gate = $player->getPlanets()->first()->getSolarSystem();
        $outer = self::getContainer()->get(OuterClusterService::class)->open($player, $gate, 3);
        $this->explore($player, $outer[0]);
        $ids = array_map(static fn (SolarSystem $s): string => (string) $s->getId(), $outer);

        $page = $this->galaxy();

        self::assertSame($unknown, $page->filter('[data-unknown-systems]')->text());
        $sections = $page->filter('[data-cluster="outer"]');
        self::assertEqualsCanonicalizing($ids, $sections->each(static fn (Crawler $s): string => $s->attr('data-system')));
        self::assertSame(array_fill(0, 3, 'Außencluster, 1 Schritt von der Heimat'), $sections->each(static fn (Crawler $s): string => $s->filter('[data-distance]')->text()));
        $explored = $page->filter(sprintf('[data-system="%s"]', $ids[0]));
        self::assertCount($outer[0]->getPlanets()->count(), $explored->filter('[data-planet]'));
        self::assertCount(0, $page->filter(sprintf('[data-system="%s"] [data-planet]', $ids[1])));
        foreach ($page->filter('[data-cluster="start"]')->each(static fn (Crawler $s): string => $s->text()) as $text) {
            self::assertStringNotContainsString('Außencluster', $text);
        }
    }

    private function galaxy(): Crawler
    {
        $crawler = $this->client->request('GET', '/galaxy');
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}
