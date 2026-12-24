<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Demo\Service\DemoSession;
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
        $id = (string) $player->getId();
        // Abweichung vom Startwert 3000: ein Reset durch die Webseite fiele auf.
        $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $em->flush();
        $em->clear();

        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-player-id]', $id);
        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-player-id]', $id);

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
        self::assertSame($shown, (string) $stored->getId());

        $this->client->request('GET', '/');
        self::assertSelectorTextSame('[data-player-id]', $shown);
        self::assertCount(1, self::getContainer()->get(PlayerRepository::class)->findAll());
    }
}
