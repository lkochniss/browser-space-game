<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tick\Service\WorldTickService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** T-363: Sonde auf der Seite Galaxie bauen und losschicken, bis das System seine Planeten zeigt. */
final class ProbePageTest extends WebTestCase
{
    private KernelBrowser $client;

    public function test_a_probe_is_built_launched_and_reveals_the_planets(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->clock()->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        // Nur einmal holen: jeder weitere Aufruf lädt neu und verwirft Ungespeichertes.
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $home->getSolarSystem()->placeAt(1000, 1000);
        $lab = Building::createNewBuilding(BuildingType::PROBE_LAB);
        $lab->setFinishedAt($this->clock()->now());
        $home->addBuilding($lab);
        $this->em()->persist($lab);
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(200);
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt(1002, 1000);
        $planet = Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($planet);
        $this->em()->persist($system);
        $this->em()->persist($planet);
        $this->em()->persist(PlayerSystemDiscovery::generate($player, $system, $this->clock()->now()));
        $this->em()->flush();
        $box = sprintf('[data-system="%s"]', $system->getId());

        $crawler = $this->client->request('GET', '/galaxy');
        self::assertCount(1, $crawler->filter($box . ' [data-no-probe]'));
        self::assertStringNotContainsString((string) $planet->getId(), (string) $this->client->getResponse()->getContent());

        $this->client->submit($crawler->filter('[data-probe-yard] form')->form());
        self::assertStringContainsString('Bau gestartet: Systemsonde', $this->client->followRedirect()->filter('[data-flash="success"]')->text());

        $this->clock()->advanceSeconds(600);
        $crawler = $this->client->request('GET', '/galaxy');
        self::assertCount(1, $crawler->filter('[data-probe][data-state="ready"]'));
        $this->client->submit($crawler->filter($box . ' [data-launch-form]')->form());
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Ankunft in 20 min', $crawler->filter('[data-flash="success"]')->text());
        self::assertCount(1, $crawler->filter($box . ' [data-probe-underway]'));

        $this->clock()->advanceSeconds(1200);
        self::getContainer()->get(WorldTickService::class)->advanceTo($this->clock()->now());
        $crawler = $this->client->request('GET', '/galaxy');
        self::assertCount(1, $crawler->filter(sprintf('%s [data-planet="%s"]', $box, $planet->getId())));
        self::assertCount(0, $crawler->filter('[data-probe]'));
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function clock(): AdjustableClock
    {
        return self::getContainer()->get(AdjustableClock::class);
    }
}
