<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Stargate\StargateWorld;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-279: Seite Sternentor. */
final class StargatePageTest extends WebTestCase
{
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

    public function test_every_stage_shows_amount_delivered_reward_and_state(): void
    {
        $crawler = $this->page();

        self::assertSame('Sternentor', $crawler->filter('[data-nav] [aria-current]')->text());
        self::assertSame(['1', '2', '3', '4'], $crawler->filter('[data-stage]')->extract(['data-stage']));
        self::assertSame(['locked', 'locked', 'locked', 'locked'], $crawler->filter('[data-stage]')->extract(['data-state']));
        foreach ([1 => ['steel', '1000', 'Planeten mehr'], 2 => ['hull_plate', '300', '25 %'], 3 => ['shield_module', '400', '20 %'], 4 => ['titanium_bar', '600', 'Außencluster']] as $number => [$good, $amount, $reward]) {
            $stage = $crawler->filter("[data-stage=\"$number\"]");
            self::assertSame('0', $stage->filter("[data-good=\"$good\"] [data-delivered]")->text());
            self::assertSame($amount, $stage->filter("[data-good=\"$good\"] [data-amount]")->text());
            self::assertStringContainsString($reward, $stage->filter('[data-reward]')->text());
        }
        self::assertStringContainsString('du hast 1', $crawler->filter('[data-stage="1"] [data-blocker]')->text());
        self::assertCount(0, $crawler->filter('[data-start], [data-pause], [data-resume]'));
    }

    public function test_start_pause_and_resume_from_the_page(): void
    {
        $this->secondPlanet();
        $crawler = $this->page();
        self::assertSame(['available', 'locked', 'locked', 'locked'], $crawler->filter('[data-stage]')->extract(['data-state']));
        self::assertCount(1, $crawler->filter('[data-start]'));

        $crawler = $this->submit($crawler->filter('[data-stage="1"] [data-start]'));
        self::assertStringContainsString('Stufe 1 begonnen', $crawler->filter('[data-flash="success"]')->text());
        self::assertSame('running', $crawler->filter('[data-stage="1"]')->attr('data-state'));

        $this->grant($this->home, ResourceType::STEEL, 300);
        $this->tick();
        $crawler = $this->submit($this->page()->filter('[data-pause]'));
        self::assertSame('paused', $crawler->filter('[data-stage="1"]')->attr('data-state'));
        self::assertSame('300', $crawler->filter('[data-stage="1"] [data-delivered]')->text());
        self::assertTrue($this->gate()->isPaused());

        $crawler = $this->submit($crawler->filter('[data-resume]'));
        self::assertSame('running', $crawler->filter('[data-stage="1"]')->attr('data-state'));
        self::assertFalse($this->gate()->isPaused());

        $this->grant($this->home, ResourceType::STEEL, 700);
        $this->tick();
        $crawler = $this->page();
        self::assertSame(['done', 'available', 'locked', 'locked'], $crawler->filter('[data-stage]')->extract(['data-state']));
        self::assertSame('1000', $crawler->filter('[data-stage="1"] [data-delivered]')->text());
    }

    public function test_refused_actions_show_a_text_and_need_the_token(): void
    {
        $this->secondPlanet();
        $token = (string) $this->page()->filter('input[name="_token"]')->attr('value');
        foreach (['/stargate/stages/2/start' => 'Zuerst muss Stufe 1', '/stargate/stages/9/start' => 'Diese Stufe hat das Sternentor nicht', '/stargate/pause' => 'keine Stufe begonnen', '/stargate/resume' => 'keine Stufe begonnen'] as $url => $text) {
            $this->client->request('POST', $url, ['_token' => $token]);
            self::assertResponseRedirects('/stargate', 303);
            self::assertStringContainsString($text, $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        }
        foreach (['/stargate/stages/1/start', '/stargate/pause', '/stargate/resume'] as $url) {
            $this->client->request('POST', $url);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertNull($this->gate());
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/stargate');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function submit(Crawler $form): Crawler
    {
        $this->client->submit($form->form());
        self::assertResponseRedirects('/stargate', 303);

        return $this->client->followRedirect();
    }
}
