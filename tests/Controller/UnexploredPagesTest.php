<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Research\Model\PlayerResearch;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * T-363: Web mit je einem erkundeten, nur entdeckten und unbekannten System: Anzeige, Ziellisten und direkt aufgerufene Aktionen.
 */
final class UnexploredPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    /** @var array<string, array{system: string, planet: string}> */
    private array $places = [];
    private string $fleetId;
    private string $shipId;
    private string $probeId;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
        // Nur einmal holen: jeder weitere Aufruf lädt neu und verwirft Ungespeichertes.
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $home->getSolarSystem()->placeAt(1000, 1000);
        foreach (['explored' => 1001, 'discovered' => 1002, 'unknown' => 1003] as $name => $x) {
            $system = new SolarSystem(SolarSystemId::generate(), 'Kennwort-' . $name);
            $system->placeAt($x, 1000);
            $planet = Planet::generatePlanet(PlanetId::generate());
            $planet->setOrbit(4);
            $system->addPlanet($planet);
            $this->em()->persist($system);
            $this->em()->persist($planet);
            if ($name !== 'unknown') {
                $discovery = PlayerSystemDiscovery::generate($player, $system, new \DateTimeImmutable());
                if ($name === 'explored') {
                    $discovery->markExplored(new \DateTimeImmutable());
                }
                $this->em()->persist($discovery);
            }
            $this->places[$name] = ['system' => (string) $system->getId(), 'planet' => (string) $planet->getId()];
        }
        $this->em()->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount(1000);
        }
        $transport = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0);
        $colonyShip = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $fleet = new Fleet(FleetId::generate(), $player, FleetStatus::DOCKED, $home);
        $transport->setPlanet($home);
        $colonyShip->setPlanet($home);
        $fleet->attachShip($transport);
        $probe = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $probe->setPlanet($home);
        foreach ([$transport, $colonyShip, $fleet, $probe] as $entity) {
            $this->em()->persist($entity);
        }
        $this->em()->flush();
        $this->fleetId = (string) $fleet->getId();
        $this->shipId = (string) $colonyShip->getId();
        $this->probeId = (string) $probe->getId();
    }

    public function test_the_galaxy_page_shows_only_name_and_distance_of_a_discovered_system(): void
    {
        $crawler = $this->client->request('GET', '/galaxy');
        $html = (string) $this->client->getResponse()->getContent();

        $box = $crawler->filter(sprintf('[data-system="%s"]', $this->places['discovered']['system']));
        self::assertSame('Kennwort-discovered', $box->filter('[data-name]')->text());
        self::assertSame('2 Schritte von der Heimat', $box->filter('[data-distance]')->text());
        self::assertCount(0, $box->filter('[data-planet]'));
        self::assertStringNotContainsString($this->places['discovered']['planet'], $html);
        self::assertStringNotContainsString('Kennwort-unknown', $html);
        self::assertStringNotContainsString($this->places['unknown']['system'], $html);
        self::assertStringNotContainsString($this->places['unknown']['planet'], $html);

        $targets = $this->options($crawler->filter('[data-colonize] select[name="target"]'));
        self::assertContains($this->places['explored']['planet'], $targets);
        self::assertNotContains($this->places['discovered']['planet'], $targets);
        self::assertNotContains($this->places['unknown']['planet'], $targets);
    }

    public function test_the_fleet_page_offers_no_unexplored_target(): void
    {
        $targets = $this->options($this->client->request('GET', '/fleets')->filter('select[name="target"]'));

        self::assertContains($this->places['explored']['planet'], $targets);
        self::assertContains($this->places['explored']['system'], $targets);
        foreach (['discovered', 'unknown'] as $name) {
            self::assertNotContains($this->places[$name]['planet'], $targets);
            self::assertNotContains($this->places[$name]['system'], $targets);
        }
    }

    public function test_hand_made_requests_to_unexplored_targets_are_404_and_change_nothing(): void
    {
        $token = $this->token();
        $before = $this->state();

        foreach (['discovered', 'unknown'] as $name) {
            foreach ($this->places[$name] as $kind => $target) {
                $this->client->request('GET', sprintf('/fleets/%s/flight?target=%s', $this->fleetId, $target));
                self::assertResponseStatusCodeSame(404, "GET flight $name $kind");
                $this->client->request('POST', sprintf('/fleets/%s/move', $this->fleetId), ['_token' => $token, 'target' => $target]);
                self::assertResponseStatusCodeSame(404, "POST move $name $kind");
            }
            $this->client->request('POST', '/galaxy/colonize', ['_token' => $token, 'ship' => $this->shipId, 'target' => $this->places[$name]['planet']]);
            self::assertResponseStatusCodeSame(404, "POST colonize $name");
        }
        self::assertSame($before, $this->state());

        // Gegenprobe: das erkundete Ziel nimmt dieselbe Anfrage an.
        $this->client->request('POST', sprintf('/fleets/%s/move', $this->fleetId), ['_token' => $token, 'target' => $this->places['explored']['planet']]);
        self::assertResponseRedirects();
        self::assertNotSame($before, $this->state());
    }

    public function test_refused_probe_requests_change_nothing(): void
    {
        $stranger = new Player(PlayerId::generate());
        $port = $this->em()->find(Planet::class, new PlanetId($this->places['unknown']['planet']));
        $stranger->claimPlanet($port);
        $foreign = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $foreign->setPlanet($port);
        $this->em()->persist($stranger);
        $this->em()->persist($foreign);
        $this->em()->flush();
        $foreignId = (string) $foreign->getId();
        $token = $this->token();
        $before = $this->state();
        $url = fn (string $name): string => sprintf('/galaxy/systems/%s/probe', $this->places[$name]['system']);

        $this->client->request('POST', $url('unknown'), ['_token' => $token, 'probe' => $this->probeId]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $url('discovered'), ['_token' => $token, 'probe' => $foreignId]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $url('discovered'), ['probe' => $this->probeId]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', $url('explored'), ['_token' => $token, 'probe' => $this->probeId]);
        self::assertResponseRedirects('/galaxy', 303);
        self::assertCount(1, $this->client->followRedirect()->filter('[data-flash="error"]'));
        self::assertSame($before, $this->state());
    }

    public function test_the_probe_yard_offers_only_the_system_probe(): void
    {
        $text = $this->client->request('GET', '/galaxy')->filter('[data-probes]')->text();

        self::assertStringNotContainsString(ProbeType::ORBITAL->getLabel(), $text);
        self::assertStringNotContainsString(ProbeType::DEEP_SCAN->getLabel(), $text);
    }

    /** @return list<string> */
    private function options(\Symfony\Component\DomCrawler\Crawler $select): array
    {
        self::assertGreaterThan(0, $select->count());

        return $select->filter('option')->each(static fn ($option): string => (string) $option->attr('value'));
    }

    private function token(): string
    {
        return (string) $this->client->request('GET', '/')->filter('input[name="_token"]')->first()->attr('value');
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function state(): array
    {
        $db = $this->em()->getConnection();
        $state = [];
        foreach (['fleets', 'ships', 'probes', 'player_system_discoveries'] as $table) {
            $state[$table] = $db->fetchAllAssociative(sprintf('SELECT * FROM %s ORDER BY id', $table));
        }

        return $state;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
