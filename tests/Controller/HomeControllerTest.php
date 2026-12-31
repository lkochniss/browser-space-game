<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\GameState\ValueObject\ObjectLabel;
use App\Player\Repository\PlayerRepository;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * T-034: Startseite der Web-Demo.
 */
final class HomeControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // SQLite im Speicher: ein Kernel-Reboot zwischen zwei Requests verliert die DB.
        $this->client->disableReboot();
    }

    public function test_home_returns_200_with_layout_title_and_empty_message_area(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertRouteSame('home');
        self::assertPageTitleSame('Browser Space Game');
        self::assertSelectorTextSame('header a[href="/"]', 'Browser Space Game');
        self::assertCount(1, $crawler->filter('main [data-flashes]'));
        self::assertCount(0, $crawler->filter('[data-flash]'));
    }

    public function test_home_shows_flash_messages_from_the_session_in_the_message_area(): void
    {
        $session = self::getContainer()->get('session.factory')->createSession();
        $session->getFlashBag()->add('success', 'Mine gebaut');
        $session->getFlashBag()->add('error', 'Zu wenig Eisen');
        $session->getFlashBag()->add('info', 'Uhr <b>vorgespult</b>');
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        $crawler = $this->client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextSame('[data-flashes] [data-flash="success"]', 'Erfolg: Mine gebaut');
        self::assertSelectorTextSame('[data-flashes] [data-flash="error"]', 'Fehler: Zu wenig Eisen');
        // Meldungstext ist Text, kein HTML.
        self::assertSelectorTextSame('[data-flashes] [data-flash="info"]', 'Hinweis: Uhr <b>vorgespult</b>');
        self::assertCount(0, $crawler->filter('[data-flashes] b'));

        // Meldungen erscheinen nur einmal.
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('[data-flash]'));
    }

    public function test_home_shows_the_player_of_the_existing_game_without_resetting_it(): void
    {
        // Spielstand wie ihn die Konsole anlegt: über DemoSession.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $label = ObjectLabel::player($player);
        // Abweichung vom Startwert 900: ein Reset durch die Webseite fiele auf.
        $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $em->flush();
        $em->clear();

        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-player-id]', $label);
        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-player-id]', $label);

        $em->clear();
        $players = self::getContainer()->get(PlayerRepository::class)->findAll();
        self::assertCount(1, $players);
        self::assertSame(7, $players[0]->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_home_without_a_game_creates_the_player_the_console_will_use(): void
    {
        $this->client->request('GET', '/');
        $shown = $this->client->getCrawler()->filter('[data-player-id]')->text();

        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $stored = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($stored);
        self::assertSame($shown, ObjectLabel::player($stored));

        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-player-id]', $shown);
        self::assertCount(1, self::getContainer()->get(PlayerRepository::class)->findAll());
    }

    public function test_home_shows_supply_warnings_per_good_and_kind(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $planet = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $planet->getResource(ResourceType::WATER)->setAmount(300);
        $planet->getResource(ResourceType::FOOD)->setAmount(200);
        $em->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertSelectorTextContains('[data-supply-warning="water"][data-warning-kind="stock"]', 'WARNUNG Wasser');
        self::assertSelectorTextContains('[data-supply-warning="water"][data-warning-kind="stock"]', 'noch 60 Ticks');
        self::assertSelectorTextContains('[data-supply-warning="food"][data-warning-kind="stock"]', 'WARNUNG Nahrung');
        self::assertSelectorTextContains('[data-supply-warning="food"][data-warning-kind="stock"]', 'noch 40 Ticks');
        self::assertSelectorTextContains('[data-supply-warning="water"][data-warning-kind="cap"]', 'Wohnraum-Grenze');
        self::assertSelectorTextContains('[data-supply-warning="food"][data-warning-kind="cap"]', 'Wohnraum-Grenze');
        self::assertCount(4, $crawler->filter('[data-supply-warning]'));
    }

    public function test_home_shows_no_supply_warning_for_a_supplied_planet(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $planet = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $past = new \DateTimeImmutable('2000-01-01 00:00:00');
        foreach ([[BuildingType::WATER_RECLAIMER, 3], [BuildingType::AGRI_DOME, 2]] as [$type, $level]) {
            $building = new Building(BuildingId::generate(), $type, $level);
            $building->setFinishedAt($past);
            $planet->addBuilding($building, $past);
        }
        $em->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $crawler->filter('[data-supply-warning]'));
    }
}
