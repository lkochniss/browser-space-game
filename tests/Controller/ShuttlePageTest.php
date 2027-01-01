<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Tests\Ship\ShuttleWorld;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-397: Pendeln nur mit den Formularen der Seite Schiffe. */
final class ShuttlePageTest extends WebTestCase
{
    use ShuttleWorld;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Planet $home;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
    }

    public function test_the_page_starts_shows_and_ends_a_shuttle(): void
    {
        self::assertStringContainsString('Kein freies Bergungsschiff', $this->page()->filter('[data-shuttle-blocker]')->text());
        $this->prepareHome($this->home);
        $field = $this->farField($this->home->getPlayer(), ['iron_bar' => 6000, 'steel' => 300]);
        $ship = $this->salvager($this->home);
        $id = (string) $ship->getId();

        $form = $this->page()->filter('[data-shuttle-start]')->form(['ship' => $id, 'field' => (string) $field->getId(), 'target' => (string) $this->home->getId()]);
        $this->client->submit($form);
        $crawler = $this->assertDone();
        self::assertStringContainsString('pendelt jetzt', $crawler->filter('[data-flash="success"]')->text());
        $shuttle = $crawler->filter(sprintf('[data-shuttle="%s"]', $id));
        self::assertStringContainsString('Trümmerfeld', $shuttle->filter('[data-shuttle-field]')->text());
        self::assertCount(0, $shuttle->filter('[data-shuttle-reason]'));
        self::assertCount(0, $crawler->filter(sprintf('[data-salvage-ship="%s"]', $id)));

        $this->advance('1h');
        $crawler = $this->page();
        self::assertStringContainsString('fliegt nach', $crawler->filter(sprintf('[data-shuttle="%s"] [data-shuttle-activity]', $id))->text());
        self::assertStringContainsString('pendelt zwischen', $crawler->filter(sprintf('[data-ship="%s"] [data-ship-shuttle]', $id))->text());
        $this->advance('1d');
        $this->em->clear();
        self::assertGreaterThan(0, $this->em->find(Planet::class, $this->home->getId())->getResourceAmount(ResourceType::IRON_BAR));

        $this->client->submit($this->page()->filter(sprintf('[data-shuttle="%s"] [data-shuttle-stop]', $id))->form());
        self::assertCount(0, $this->assertDone()->filter(sprintf('[data-shuttle="%s"]', $id)));
        $this->em->clear();
        self::assertFalse($this->em->find(Ship::class, $ship->getId())->isShuttling());
    }

    public function test_the_page_names_what_the_ship_waits_for(): void
    {
        $this->prepareHome($this->home, 0);
        $this->farField($this->home->getPlayer(), ['iron_bar' => 600]);
        $ship = $this->salvager($this->home);
        $form = $this->page()->filter('[data-shuttle-start]')->form();
        $far = $this->page()->filter('[data-shuttle-start] select[name="field"] option')->reduce(static fn (Crawler $option): bool => str_contains($option->text(), 'in Fern'));
        $this->client->submit($form, ['ship' => (string) $ship->getId(), 'field' => $far->attr('value')]);

        self::assertStringContainsString('Wasser', $this->assertDone()->filter('[data-shuttle-reason]')->text());
    }

    public function test_unknown_ids_and_a_missing_token_are_refused(): void
    {
        $field = $this->farField($this->home->getPlayer(), ['iron_bar' => 600]);
        $ship = $this->salvager($this->home);
        $valid = ['ship' => (string) $ship->getId(), 'field' => (string) $field->getId(), 'target' => (string) $this->home->getId()];
        $token = $this->page()->filter('[data-shuttle-start] input[name="_token"]')->attr('value');
        $foreign = (string) $field->getSolarSystem()->getPlanets()->first()->getId();
        foreach ([
            [403, $valid],
            [404, ['_token' => $token, 'ship' => 'x'] + $valid],
            [400, ['_token' => $token, 'field' => 'x'] + $valid],
            [404, ['_token' => $token, 'target' => $foreign] + $valid],
        ] as [$status, $values]) {
            $this->client->request('POST', '/shuttles', $values);
            self::assertResponseStatusCodeSame($status);
        }
        $this->client->request('POST', sprintf('/ships/%s/shuttle/stop', $foreign), ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $this->em->clear();
        self::assertFalse($this->em->find(Ship::class, $ship->getId())->isShuttling());
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/fleets');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function advance(string $step): void
    {
        $token = $this->client->request('GET', '/')->filter('[data-time-advance] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/time', ['_token' => $token, 'step' => $step]);
        self::assertResponseStatusCodeSame(303);
    }

    private function assertDone(): Crawler
    {
        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->followRedirect();
        self::assertCount(0, $crawler->filter('[data-flash="error"]'));

        return $crawler;
    }
}
