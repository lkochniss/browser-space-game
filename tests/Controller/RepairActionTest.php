<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** T-361: Zustand und Reparatur auf der Statusseite, Ruine auf der Galaxie-Seite. */
final class RepairActionTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    public function test_the_status_page_shows_the_condition_and_repairs(): void
    {
        $this->client->request('GET', '/');
        $smelter = $this->damagedSmelter(1000);

        $crawler = $this->client->request('GET', '/');

        $card = $crawler->filter(sprintf('[data-building="%s"]', $smelter));
        self::assertStringContainsString('Zustand: 40 %', $card->filter('[data-condition]')->text());
        self::assertStringContainsString('120 Eisenerz, 60 Kohle', $card->filter('[data-repair] [data-cost]')->text());
        self::assertCount(0, $card->filter('[data-repair] button[disabled]'));
        self::assertCount(1, $crawler->filter('[data-repair]'), 'nur Beschädigtes');

        $this->client->submit($card->filter('[data-repair] form')->form());
        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        self::assertCount(0, $crawler->filter('[data-condition]'));
        self::assertCount(0, $crawler->filter('[data-repair]'));
        self::assertSame(880, $this->home()->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(940, $this->home()->getResourceAmount(ResourceType::COAL));
    }

    public function test_without_resources_the_repair_button_is_locked(): void
    {
        $this->client->request('GET', '/');
        $smelter = $this->damagedSmelter(0);

        $card = $this->client->request('GET', '/')->filter(sprintf('[data-building="%s"]', $smelter));

        self::assertCount(1, $card->filter('[data-repair] button[disabled]'));
        self::assertCount(1, $card->filter('[data-repair] [data-blocker]'));
    }

    public function test_status_and_galaxy_pages_work_after_an_extinction_and_name_the_ruin(): void
    {
        $this->client->request('GET', '/');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $home = $this->home();
        $ruin = Planet::generatePlanet(PlanetId::generate());
        $home->getSolarSystem()->addPlanet($ruin);
        $ruin->addBuilding(Building::createNewBuilding(BuildingType::IRON_MINE));
        $ruin->becomeRuin(new \DateTimeImmutable());
        $em->persist($ruin);
        $em->flush();
        $id = (string) $ruin->getId();

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $crawler = $this->client->request('GET', '/galaxy');

        self::assertResponseIsSuccessful();
        self::assertSame('frei, Ruine mit 1 Gebäude', $crawler->filter(sprintf('[data-planet="%s"] [data-owner-label]', $id))->text());
    }

    private function damagedSmelter(int $stock): BuildingId
    {
        $home = $this->home();
        $smelter = new Building(BuildingId::generate(), BuildingType::IRON_SMELTER, 1);
        $smelter->decay(60);
        $home->addBuilding($smelter);
        $home->ensureResource(ResourceType::IRON_ORE)->setAmount($stock);
        $home->ensureResource(ResourceType::COAL)->setAmount($stock);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        return $smelter->getId();
    }

    private function home(): Planet
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);

        return $player->getPlanets()->first();
    }
}
