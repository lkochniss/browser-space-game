<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\ColonyWorld;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-384: Bedarf einer Kolonie auf der Seite Galaxie und die Ablehnung im Web. */
final class ColonyDemandPageTest extends WebTestCase
{
    use ColonyWorld;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    public function test_free_planets_and_ruins_show_demand_and_home_stock_without_a_colony_ship(): void
    {
        $this->setStocks($this->home, self::HOME_STOCK);
        $desert = $this->freePlanet($this->home, PlanetType::DESERT);
        $ruin = $this->ruin($this->home);
        $foreign = $this->foreignPlanet($this->home);
        $hidden = $this->unexploredPlanet($this->player, $this->home);

        $crawler = $this->page();

        foreach ([[$desert, self::DESERT_DEMAND], [$ruin, self::TERRAN_DEMAND]] as [$planet, $demand]) {
            $text = $crawler->filter(sprintf('[data-planet="%s"] [data-colony-demand]', $planet->getId()))->text();
            foreach ($demand as $resource => $amount) {
                self::assertStringContainsString(sprintf('%d %s (%d)', $amount, ResourceType::from($resource)->getLabel(), self::HOME_STOCK[$resource]), $text);
            }
            self::assertStringContainsString('Ohne Tankfüllung, die kommt beim Flug dazu.', $text);
        }
        self::assertStringNotContainsString('Sauerstoff', $crawler->filter(sprintf('[data-planet="%s"] [data-colony-demand]', $ruin->getId()))->text());
        foreach ([$foreign, $hidden, $this->home] as $planet) {
            self::assertCount(0, $crawler->filter(sprintf('[data-planet="%s"] [data-colony-demand]', $planet->getId())));
        }
        self::assertCount(0, $crawler->filter(sprintf('[data-planet="%s"]', $hidden->getId())));
    }

    public function test_the_refusal_names_every_missing_good(): void
    {
        $target = $this->freePlanet($this->home, PlanetType::VOLCANIC);
        $this->colonyShip($this->home);
        $this->setStocks($this->home, ['water' => 10, 'food' => 20, 'oxygen' => 2000, 'iron_ore' => 900, 'coal' => 3]);
        $form = $this->page()->filter('[data-colony-form]')->form();
        $form['target']->select((string) $target->getId());

        $text = $this->client->submit($form)->filter('body')->text();

        foreach (['Wasser 2496 nötig, 10 vorhanden', 'Nahrung 2304 nötig, 20 vorhanden', 'Kohle 25 nötig, 3 vorhanden'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/galaxy');
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}
