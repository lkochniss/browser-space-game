<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\FleetId;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Research\Model\QueuedResearch;
use App\Research\Service\ResearchTree;
use App\Research\ValueObject\ResearchId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\PropulsionType;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\ExploresSystems;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-324: Sperrgründe, Ablehnungen und Wartegründe der vier Seiten ohne UUIDs und interne Namen.
 */
final class RefusalPagesTest extends WebTestCase
{
    use ExploresSystems;

    private const NOW = '2030-01-01 12:00:00';
    private const REASONS = ['[data-blocker]', '[data-queue-blocker]', '[data-refusal]', '[data-waiting]', '[data-flash="error"]'];

    private KernelBrowser $client;

    /** @var array<string, int> Selektor => geprüfte Texte */
    private array $scanned = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));
    }

    public function test_a_new_game_names_the_missing_shipyard_in_german_without_an_id(): void
    {
        $crawler = $this->get('/fleets');

        $expected = sprintf('Gesperrt: Auf dem Planeten %s fehlt eine fertige Raumwerft.', ObjectLabel::planet($this->home()));
        $blockers = $crawler->filter('[data-option] [data-blocker]')->each(static fn (Crawler $b): string => $b->text());
        self::assertSame(array_fill(0, count(ShipType::cases()) + count(ShipClass::cases()), $expected), $blockers);
        $this->assertReadable($expected);
    }

    public function test_the_four_pages_of_a_new_game_show_no_internal_names(): void
    {
        foreach (['/', '/research', '/fleets', '/galaxy'] as $url) {
            $this->scan($this->get($url));
        }

        self::assertGreaterThan(0, $this->scanned['[data-blocker]'] ?? 0);
        self::assertGreaterThan(0, $this->scanned['[data-queue-blocker]'] ?? 0);
    }

    public function test_rejected_actions_and_previews_show_no_internal_names(): void
    {
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home()->getSolarSystem()->placeAt(1000, 1000);
        // 8 Schritte: weiter, als der Hyperraum-Antrieb reicht.
        $target = $this->addPlanetInNewSystem(1008);
        $this->em()->persist(PlayerResearch::generate($this->player(), 'ftl_hyperdrive', 1));
        $transport = $this->addShip(ShipType::TRANSPORT_LARGE);
        $colonizer = $this->addShip(ShipType::COLONY_SHIP);
        $fleet = (string) $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), [new ShipId($transport)]))->getId();
        $token = (string) $this->get('/')->filter('input[name="_token"]')->first()->attr('value');
        $home = (string) $this->home()->getId();

        $this->rejected('/planets/' . $home . '/buildings', ['_token' => $token, 'type' => BuildingType::SHIPYARD->value], 'Raumwerft braucht die Forschung');
        $this->rejected('/research/start', ['_token' => $token, 'node' => 'basic_mining'], 'fehlt ein fertiges Forschungslabor');
        $this->addLab($this->home());
        $this->rejected('/research/start', ['_token' => $token, 'node' => 'astronomy'], 'Astronomie braucht zuerst');
        $this->rejected('/planets/' . $home . '/ships', ['_token' => $token, 'type' => ShipType::TRANSPORT_SMALL->value], 'fehlt eine fertige Raumwerft');
        $this->rejected('/fleets/' . $fleet . '/move', ['_token' => $token, 'target' => $target], 'Das Ziel ist 8 Schritte');
        $this->rejected('/galaxy/colonize', ['_token' => $token, 'ship' => $colonizer, 'target' => $target], 'Das Ziel ist 8 Schritte');

        foreach ([
            sprintf('/fleets/%s/flight?target=%s', $fleet, $target),
            sprintf('/galaxy/colonize?ship=%s&target=%s', $colonizer, $target),
        ] as $url) {
            $crawler = $this->get($url);
            self::assertStringContainsString('Das Ziel ist 8 Schritte', $crawler->filter('[data-refusal]')->text(), $url);
            $this->scan($crawler);
        }

        self::assertSame(2, $this->scanned['[data-refusal]']);
        self::assertSame(6, $this->scanned['[data-flash="error"]']);
    }

    public function test_the_waiting_reason_of_a_flight_shows_no_internal_names_on_both_pages(): void
    {
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home()->getSolarSystem()->placeAt(1000, 1000);
        $stop = $this->addPlanetInNewSystem(1002, $this->player());
        $target = $this->addPlanetInNewSystem(1004);
        $this->em()->persist(PlayerResearch::generate($this->player(), 'ftl_hyperdrive', 1));
        $ship = $this->addShip(ShipType::COLONY_SHIP);
        foreach ([(string) $this->home()->getId(), $stop] as $id) {
            foreach (['water' => 2100, 'food' => 2100, 'oxygen' => 500, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
                $this->planet($id)->ensureResource(ResourceType::from($resource))->setAmount($amount);
            }
        }
        $this->em()->flush();
        $fleet = (string) $this->bus()->dispatch(new ColonizePlanetCommand(new ShipId($ship), new PlanetId($target)))->getId();
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->planet($stop)->ensureResource($type)->setAmount(0);
        }
        $this->em()->flush();
        self::getContainer()->get(AdjustableClock::class)->reset($this->em()->find(Fleet::class, $fleet)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();

        foreach (['/fleets', '/galaxy'] as $url) {
            $crawler = $this->get($url);
            self::assertStringStartsWith(
                'Wartet: Die Vorräte der Schiffe reichen nicht.',
                $crawler->filter(sprintf('[data-fleet="%s"] [data-waiting]', $fleet))->text(),
                $url,
            );
            $this->scan($crawler);
        }

        self::assertSame(2, $this->scanned['[data-waiting]']);
    }

    /**
     * T-337: 11 große Transporter kommen mit leeren Tanks am Stopp an und brauchen dort für die zweite Etappe weniger, als das
     * Kühllager fasst. Ein Einwohner-Zehner mehr, und nach dem Verbrauch liegt das nie mehr da.
     */
    public function test_a_fleet_waiting_at_a_stop_names_the_depot_when_the_food_is_eaten_away(): void
    {
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home()->getSolarSystem()->placeAt(1000, 1000);
        $stop = $this->addPlanetInNewSystem(1002, $this->player());
        // Nur zum Durchspringen.
        $this->addPlanetInNewSystem(1004);
        $target = $this->addPlanetInNewSystem(1005, $this->player());
        $this->em()->persist(PlayerResearch::generate($this->player(), 'ftl_hyperdrive', 1));
        $ships = [];
        for ($i = 0; $i < 11; ++$i) {
            $ships[] = new ShipId($this->addShip(ShipType::TRANSPORT_LARGE));
        }
        $fleet = $this->bus()->dispatch(new CreateFleetCommand($this->player()->getId(), $ships))->getId();
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home()->ensureResource($type)->setAmount(5000);
        }
        $this->em()->flush();
        $route = self::getContainer()->get(MoveFleetCommandService::class)->preview($fleet, new PlanetId($target));
        self::assertCount(2, $route->legs);
        $need = 11 * $route->legs[1]->flight->supplies();
        $storable = $this->planet($stop)->getStorageCapacityQuantity(ResourceType::FOOD);
        self::assertSame(2100, $storable);
        self::assertLessThan($storable, $need);
        // So viele Einwohner lassen nach einem Tick genau $need übrig, einer mehr nicht.
        $fits = ($storable - $need) * 10;
        $eaten = $storable - $need + 1;
        // Daheim genau die erste Etappe: die Tanks kommen leer an.
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home()->ensureResource($type)->setAmount(11 * $route->first()->flight->supplies());
            $this->planet($stop)->ensureResource($type)->setAmount($type === ResourceType::FOOD ? 0 : 2100);
        }
        $this->em()->flush();
        $this->bus()->dispatch(new MoveFleetCommand($fleet, new PlanetId($target)));
        self::getContainer()->get(AdjustableClock::class)->reset($this->em()->find(Fleet::class, (string) $fleet)->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        $selector = sprintf('[data-fleet="%s"] [data-waiting]', $fleet);
        $reason = fn (): string => (string) self::getContainer()->get(FleetRouteService::class)
            ->waitingReason($this->em()->find(Fleet::class, (string) $fleet));

        $this->inhabit($stop, $fits);
        self::assertStringContainsString($need . ' food', $reason());
        self::assertStringNotContainsString('Storage too small', $reason());
        $text = $this->get('/fleets')->filter($selector)->text();
        self::assertStringStartsWith('Wartet: Die Vorräte der Schiffe reichen nicht.', $text);
        self::assertStringNotContainsString('Depot', $text);

        $this->inhabit($stop, $fits + 1);
        self::assertStringContainsString(sprintf('holds at most 2100 food and the population consumes %d of it every tick, %d needed', $eaten, $need), $reason());
        $crawler = $this->get('/fleets');
        $text = $crawler->filter($selector)->text();
        self::assertStringContainsString(sprintf('Kühllager fasst höchstens 2100 Nahrung, davon verbraucht die Bevölkerung je Tick %d, nötig sind %d. Baue dort ein Depot', $eaten, $need), $text);
        self::assertStringNotContainsString('Wassertank', $text);
        $this->scan($crawler);
    }

    private function inhabit(string $planetId, int $people): void
    {
        $planet = $this->planet($planetId);
        $planet->getPopulation()->setCap($people);
        (new StockLedger())->growPopulation($planet, $people - $planet->getPopulation()->getTotal());
        self::assertSame($people, $planet->getPopulation()->getTotal());
        $this->em()->flush();
    }

    /** @return iterable<string, array{string, string}> */
    public static function unusableBoosters(): iterable
    {
        yield 'Planet verloren' => ['lost', 'wartet: Der Planet %s mit dem Zusatzlabor gehört dir nicht.'];
        yield 'Labor noch im Bau' => ['unfinished', 'wartet: Auf dem Planeten %s fehlt ein fertiges Forschungslabor als Zusatzlabor.'];
    }

    #[DataProvider('unusableBoosters')]
    public function test_a_waiting_queue_entry_names_the_unusable_additional_lab(string $case, string $expected): void
    {
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->addLab($this->home());
        $booster = $this->addPlanetInNewSystem(1002, $this->player());
        // Ein fertiges Labor beim Fremden: nur der Besitz fehlt.
        $this->addLab($this->planet($booster), $case === 'unfinished' ? '+1 day' : null);
        if ($case === 'lost') {
            $stranger = new Player(PlayerId::generate());
            $this->em()->persist($stranger);
            $stranger->claimPlanet($this->planet($booster));
        }
        $this->em()->persist(new QueuedResearch(
            ResearchId::generate(),
            $this->player(),
            'basic_mining',
            1,
            new DateTimeImmutable(self::NOW),
            (string) $this->home()->getId(),
            [$booster],
        ));
        $this->em()->flush();
        $this->em()->clear();

        $crawler = $this->get('/research');

        $expected = sprintf($expected, ObjectLabel::planet($this->planet($booster)));
        self::assertSame($expected, $crawler->filter('[data-queue-entry="basic_mining"] [data-blocker]')->text());
        $this->scan($crawler);
    }

    private function scan(Crawler $crawler): void
    {
        foreach (self::REASONS as $selector) {
            foreach ($crawler->filter($selector)->each(static fn (Crawler $n): string => $n->text()) as $text) {
                $this->assertReadable($text);
                $this->scanned[$selector] = ($this->scanned[$selector] ?? 0) + 1;
            }
        }
    }

    /** Keine UUID, kein Enum-Wert oder -Name, kein Forschungs-Slug. */
    private function assertReadable(string $text): void
    {
        $names = [];
        foreach ([...BuildingType::cases(), ...ResourceType::cases(), ...ShipType::cases(), ...PropulsionType::cases(), ...PlanetType::cases(), ...PlanetSize::cases()] as $case) {
            array_push($names, $case->value, $case->name);
        }
        foreach (self::getContainer()->get(ResearchTree::class)->all() as $node) {
            $names[] = $node->slug;
        }

        self::assertDoesNotMatchRegularExpression('/[0-9a-f]{8}-[0-9a-f]{4}-/i', $text, $text);
        self::assertDoesNotMatchRegularExpression('/\b[A-Za-z]+_\w+|\b(?:' . implode('|', $names) . ')\b/', $text, $text);
    }

    private function get(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /** @param array<string, string> $data */
    private function rejected(string $url, array $data, string $expected): void
    {
        $this->client->request('POST', $url, $data);
        self::assertResponseStatusCodeSame(303, $url);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString($expected, $crawler->filter('[data-flash="error"]')->text(), $url);
        $this->scan($crawler);
    }

    private function addPlanetInNewSystem(int $x, ?Player $owner = null): string
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        $system->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em()->persist($system);
        $this->em()->persist($planet);
        $this->em()->flush();
        $this->explore($this->player(), $system);

        return (string) $planet->getId();
    }

    private function addShip(ShipType $type): string
    {
        $ship = new Ship(ShipId::generate(), $type, 50, cargoVolumeCapacity: 300);
        $ship->setPlanet($this->home());
        if ($type === ShipType::COLONY_SHIP) {
            $this->home()->getPopulation()->assign(50);
        }
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    private function addLab(Planet $planet, ?string $finishedIn = null): void
    {
        $lab = new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 1);
        if ($finishedIn !== null) {
            $lab->setFinishedAt((new DateTimeImmutable(self::NOW))->modify($finishedIn));
        }
        $planet->addBuilding($lab);
        $this->em()->persist($lab);
        $this->em()->flush();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }

    private function bus(): CommandBusInterface
    {
        return self::getContainer()->get(CommandBusInterface::class);
    }

    private function player(): Player
    {
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);

        return $player;
    }

    private function home(): Planet
    {
        return $this->player()->getPlanets()->first();
    }

    private function planet(string $id): Planet
    {
        return $this->em()->find(Planet::class, new PlanetId($id));
    }
}
