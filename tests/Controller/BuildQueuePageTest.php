<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Service\TimeAdvanceService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-365: Die Bauschlange auf der Statusseite. */
final class BuildQueuePageTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    public function test_page_lists_running_and_waiting_orders_in_order_and_removes_one(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('[data-build-queue]'));
        $this->build($crawler, BuildingType::WATER_RECLAIMER);
        $this->build($this->client->getCrawler(), BuildingType::AGRI_DOME);
        $iron = $this->planet()->getResourceAmount(ResourceType::IRON_ORE);
        $crawler = $this->build($this->client->getCrawler(), BuildingType::IRON_MINE);

        self::assertCount(1, $crawler->filter('[data-build-queue] [data-running]'));
        self::assertStringContainsString(BuildingType::WATER_RECLAIMER->getLabel(), $crawler->filter('[data-running]')->text());
        self::assertSame(
            [
                sprintf('Neubau %s Stufe 1', BuildingType::AGRI_DOME->getLabel()),
                sprintf('Neubau %s Stufe 1', BuildingType::IRON_MINE->getLabel()),
            ],
            $this->waiting($crawler),
        );

        $this->client->submit($crawler->filter('[data-waiting]')->last()->filter('[data-remove]')->form());
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        self::assertSame([sprintf('Neubau %s Stufe 1', BuildingType::AGRI_DOME->getLabel())], $this->waiting($crawler));
        self::assertSame($iron, $this->planet()->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_page_names_why_the_first_waiting_order_does_not_start(): void
    {
        $this->client->request('GET', '/');
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $playerId = self::getContainer()->get(DemoSession::class)->findPlayer()->getId();
        $time->advance($playerId, 1);
        $this->build($this->client->request('GET', '/'), BuildingType::HUB);
        $this->build($this->client->getCrawler(), BuildingType::IRON_MINE);
        $this->build($this->client->getCrawler(), BuildingType::IRON_MINE);
        $population = $this->planet()->getPopulation();
        $population->assign($population->getFree());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $time->advance($playerId, 60);

        $crawler = $this->client->request('GET', '/');

        self::assertCount(2, $crawler->filter('[data-waiting]'));
        self::assertCount(1, $crawler->filter('[data-waiting] [data-blocker]'));
        self::assertStringContainsString('Zu wenig freie Bevölkerung', $crawler->filter('[data-waiting]')->first()->filter('[data-blocker]')->text());
    }

    private function build(Crawler $crawler, BuildingType $type): Crawler
    {
        $this->client->submit($crawler->filter(sprintf('[data-option="%s"] form', $type->value))->form());
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('[data-flash="success"]'), $crawler->filter('[data-flash]')->text(''));

        return $crawler;
    }

    /** @return list<string> */
    private function waiting(Crawler $crawler): array
    {
        return $crawler->filter('[data-waiting] [data-name]')->each(static fn (Crawler $node): string => trim($node->text()));
    }

    private function planet(): Planet
    {
        return self::getContainer()->get(DemoSession::class)->findPlayer()->getPlanets()->first();
    }
}
