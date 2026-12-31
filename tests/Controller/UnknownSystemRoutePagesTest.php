<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-368: Flug mit zwei Sprüngen (Heimat 1000, Mitte 1002, Ziel 1003, Sprungweite 2). Web nennt das mittlere System nur, wenn der
 * Spieler es kennt.
 */
final class UnknownSystemRoutePagesTest extends WebTestCase
{
    private const HIDDEN = 'Sprung zum Rand eines unentdeckten Systems';
    private const MIDDLE = 'Kennwort-Mitte';
    private const TARGET_JUMP = 'Sprung zum Rand von Kennwort-Ziel';

    private KernelBrowser $client;
    private Player $player;
    private Planet $home;
    private SolarSystem $middle;
    private SolarSystem $far;
    private Planet $free;
    private string $fleetId;
    private string $colonyShipId;
    private string $escortId;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->home->getSolarSystem()->placeAt(1000, 1000);
        $this->home->setOrbit(4);
        $this->middle = $this->system(self::MIDDLE, 1002);
        $this->far = $this->system('Kennwort-Ziel', 1003);
        $this->free = $this->planet($this->far);
        $this->em()->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        foreach (['water' => 3000, 'food' => 2600, 'oxygen' => 900, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        // Zwei Sprünge brauchen mehr, als ein Tank fasst: der Rest kommt aus der Fracht des Transporters.
        $transport = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        foreach (Ship::TANK_RESOURCES as $type) {
            $transport->loadResourceCargo($type, 300);
        }
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $transport->setPlanet($this->home);
        $colonyShip->setPlanet($this->home);
        $fleet = new Fleet(FleetId::generate(), $this->player, FleetStatus::DOCKED, $this->home);
        $fleet->attachShip($transport);
        foreach ([$transport, $colonyShip, $fleet] as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();
        $this->fleetId = (string) $fleet->getId();
        $this->colonyShipId = (string) $colonyShip->getId();
        // Begleiter des Kolonieschiffs darf er nur ohne Flotte sein.
        $escort = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        foreach (Ship::TANK_RESOURCES as $type) {
            $escort->loadResourceCargo($type, 300);
        }
        $escort->setPlanet($this->home);
        $this->em()->persist($escort);
        $this->em()->flush();
        $this->escortId = (string) $escort->getId();
    }

    public function test_the_flight_preview_hides_the_undiscovered_middle_system(): void
    {
        $this->explore($this->far);

        $labels = $this->segments($this->flight((string) $this->free->getId()));

        self::assertContains(self::HIDDEN, $labels);
        self::assertContains(self::TARGET_JUMP, $labels);
        self::assertStringNotContainsString(self::MIDDLE, $this->html());

        // Auch nach dem Start steht der Name nirgends.
        $this->client->submit($this->client->getCrawler()->selectButton('Flug starten')->form());
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString(self::MIDDLE, $this->html());
    }

    /** Entdeckt, nicht erkundet, reicht für den Namen. */
    public function test_the_flight_preview_names_a_discovered_middle_system(): void
    {
        $this->explore($this->far);
        $this->discover($this->middle);

        $labels = $this->segments($this->flight((string) $this->free->getId()));

        self::assertContains('Sprung zum Rand von ' . self::MIDDLE, $labels);
        self::assertNotContains(self::HIDDEN, $labels);
    }

    /** Eigene Planeten in Mitte und Ziel, für beide Systeme keine Entdeckung gespeichert. */
    public function test_a_system_with_an_own_planet_is_named_without_a_discovery(): void
    {
        $this->player->claimPlanet($this->planet($this->middle));
        $this->player->claimPlanet($this->free);
        $this->em()->flush();
        self::assertSame(0, (int) $this->em()->getConnection()->fetchOne('SELECT COUNT(*) FROM player_system_discoveries WHERE solar_system_id IN (?, ?)', [(string) $this->middle->getId(), (string) $this->far->getId()]));

        $labels = $this->segments($this->flight((string) $this->free->getId()));

        self::assertContains('Sprung zum Rand von ' . self::MIDDLE, $labels);
        self::assertContains(self::TARGET_JUMP, $labels);
        self::assertNotContains(self::HIDDEN, $labels);
    }

    public function test_the_colony_preview_hides_the_undiscovered_middle_system(): void
    {
        $this->explore($this->far);

        $labels = $this->segments($this->colonyPreview());

        self::assertContains(self::HIDDEN, $labels);
        self::assertContains(self::TARGET_JUMP, $labels);
        self::assertStringNotContainsString(self::MIDDLE, $this->html());
    }

    public function test_the_colony_preview_names_a_system_with_an_own_planet_without_a_discovery(): void
    {
        $this->explore($this->far);
        $this->player->claimPlanet($this->planet($this->middle));
        $this->em()->flush();

        $labels = $this->segments($this->colonyPreview());

        self::assertContains('Sprung zum Rand von ' . self::MIDDLE, $labels);
        self::assertNotContains(self::HIDDEN, $labels);
    }

    public function test_refused_previews_and_starts_do_not_name_the_middle_system(): void
    {
        $this->explore($this->far);
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(0);
        }
        $this->em()->flush();
        $token = (string) $this->client->request('GET', '/')->filter('input[name="_token"]')->first()->attr('value');

        self::assertCount(1, $this->flight((string) $this->free->getId())->filter('[data-refusal]'));
        self::assertStringNotContainsString(self::MIDDLE, $this->html());
        self::assertCount(1, $this->colonyPreview()->filter('[data-refusal]'));
        self::assertStringNotContainsString(self::MIDDLE, $this->html());

        $this->client->request('POST', sprintf('/fleets/%s/move', $this->fleetId), ['_token' => $token, 'target' => (string) $this->free->getId()]);
        self::assertResponseRedirects();
        self::assertCount(1, $this->client->followRedirect()->filter('[data-flash="error"]'));
        self::assertStringNotContainsString(self::MIDDLE, $this->html());

        $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $this->colonyShipId, 'target' => (string) $this->free->getId(), 'escorts' => [$this->escortId]]);
        self::assertResponseRedirects();
        self::assertCount(1, $this->client->followRedirect()->filter('[data-flash="error"]'));
        self::assertStringNotContainsString(self::MIDDLE, $this->html());
    }

    private function flight(string $target): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/fleets/%s/flight?target=%s', $this->fleetId, $target));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function colonyPreview(): Crawler
    {
        $crawler = $this->client->request('GET', '/galaxy/colonize?' . http_build_query(['ship' => $this->colonyShipId, 'target' => (string) $this->free->getId(), 'escorts' => [$this->escortId]]));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /** @return list<string> */
    private function segments(Crawler $crawler): array
    {
        $labels = $crawler->filter('[data-segment]')->each(static fn (Crawler $segment): string => explode(':', $segment->text())[0]);
        // Zum Rand, zwei Sprünge, vom Rand zum Planeten.
        self::assertGreaterThanOrEqual(4, count($labels));

        return $labels;
    }

    private function html(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    private function system(string $name, int $x): SolarSystem
    {
        $system = new SolarSystem(SolarSystemId::generate(), $name);
        $system->placeAt($x, 1000);
        $this->em()->persist($system);

        return $system;
    }

    private function planet(SolarSystem $system): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(4);
        $system->addPlanet($planet);
        $this->em()->persist($planet);

        return $planet;
    }

    private function discover(SolarSystem $system): PlayerSystemDiscovery
    {
        $discovery = PlayerSystemDiscovery::generate($this->player, $system, new \DateTimeImmutable('2030-01-01'));
        $this->em()->persist($discovery);
        $this->em()->flush();

        return $discovery;
    }

    private function explore(SolarSystem $system): void
    {
        $this->discover($system)->markExplored(new \DateTimeImmutable('2030-01-01'));
        $this->em()->flush();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
