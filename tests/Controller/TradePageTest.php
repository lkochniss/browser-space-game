<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-341: Seite Handel. */
final class TradePageTest extends WebTestCase
{
    use KeepsEmptyColonies;
    use CountdownAssertion;

    private KernelBrowser $client;
    private string $homeId;
    private string $colonyId;
    private string $shipId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::keepEmptyColonies();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        foreach ([...Ship::TANK_RESOURCES, ResourceType::IRON_BAR] as $type) {
            $home->ensureResource($type)->setAmount(500);
        }
        $this->homeId = (string) $home->getId();
        $this->colonyId = $this->addPlanet($player);
        $this->em()->find(Planet::class, new PlanetId($this->colonyId))->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        $this->shipId = $this->addShip($home);
    }

    // --- AC1 ---------------------------------------------------------------

    public function test_the_form_creates_a_route_with_targets_and_reserves(): void
    {
        $crawler = $this->submit([
            'outbound[0][resource]' => 'iron_bar', 'outbound[0][target]' => '100', 'outbound[0][reserve]' => '40',
            'outbound[1][resource]' => 'water', 'outbound[1][target]' => '300',
            'return[0][resource]' => 'coal', 'return[0][target]' => '20', 'return[0][reserve]' => '7',
        ]);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        [$route] = $this->routes();
        self::assertSame([$this->homeId, $this->colonyId, $this->shipId], [(string) $route->getSourcePlanet()->getId(), (string) $route->getTargetPlanet()->getId(), (string) $route->getBoundShip()->getId()]);
        self::assertEquals(new RouteGood(ResourceType::IRON_BAR, 100, 40), $route->getOutboundGoods()[0]);
        self::assertGreaterThan(0, $route->getOutboundGoods()[1]->reserve, 'Vorgabe für Wasser');
        self::assertEquals([new RouteGood(ResourceType::COAL, 20, 7)], $route->getReturnGoods());
        $row = $crawler->filter('[data-route] [data-goods="outbound"] tbody tr')->first();
        self::assertSame(['Eisenbarren', '100', '40', '500'], array_map(static fn (string $key): string => $row->filter("[data-$key]")->text(), ['resource', 'goal', 'reserve', 'stock-from']));
        // Das Schiff ist vergeben.
        self::assertCount(1, $crawler->filter('[data-no-ships]'));
    }

    /** @return iterable<string, array{array<string, string>, string}> */
    public static function rejections(): iterable
    {
        yield 'nichts gewählt' => [[], 'mindestens eine Ware'];
        yield 'Menge ohne Ware' => [['outbound[1][target]' => '5'], 'zu jeder Menge eine Ware'];
        yield 'Zielmenge leer' => [['outbound[0][resource]' => 'coal'], 'Kohle: Die Zielmenge'];
        yield 'Zielmenge keine Zahl' => [['outbound[0][resource]' => 'coal', 'outbound[0][target]' => 'viel'], 'Kohle: Die Zielmenge'];
        yield 'Zielmenge 0' => [['outbound[0][resource]' => 'coal', 'outbound[0][target]' => '0'], 'Kohle: Die Zielmenge'];
        yield 'Mindestbestand negativ' => [['outbound[0][resource]' => 'coal', 'outbound[0][target]' => '5', 'outbound[0][reserve]' => '-3'], 'Kohle: Der Mindestbestand'];
        yield 'doppelt' => [['outbound[0][resource]' => 'coal', 'outbound[0][target]' => '5', 'outbound[2][resource]' => 'coal', 'outbound[2][target]' => '6'], 'doppelt'];
    }

    /** @param array<string, string> $fields */
    #[DataProvider('rejections')]
    public function test_a_rejected_form_names_the_reason_and_keeps_the_input(array $fields, string $reason): void
    {
        $crawler = $this->submit($fields);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($reason, $crawler->filter('[data-rejection]')->text());
        self::assertSame([], $this->routes());
        $values = $crawler->filter('[data-route-form]')->form()->getValues();
        foreach ($fields as $name => $value) {
            self::assertSame($value, $values[$name]);
        }
        // Sein Neuladen schickte das Formular noch einmal ab.
        self::assertCount(0, $crawler->filter('[data-controller~="countdown"]'));
    }

    public function test_foreign_and_unknown_ids_are_not_found(): void
    {
        $stranger = new Player(PlayerId::generate());
        $this->em()->persist($stranger);
        $foreign = $this->addPlanet($stranger);
        $foreignShip = $this->addShip($this->em()->find(Planet::class, new PlanetId($foreign)));
        $token = $this->token();
        $valid = ['_token' => $token, 'source' => $this->homeId, 'target' => $this->colonyId, 'ship' => $this->shipId, 'outbound' => [['resource' => 'coal', 'target' => '5']]];
        foreach ([['target' => $foreign], ['source' => $foreign], ['ship' => $foreignShip], ['ship' => 'x'], ['target' => 'x']] as $change) {
            $this->client->request('POST', '/trade', [...$valid, ...$change]);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertSame([], $this->routes());

        // Eine Quelle, die nicht dir gehört, zeigt deine eigene.
        $crawler = $this->client->request('GET', '/trade?source=' . $foreign);
        self::assertSame($this->homeId, $crawler->filter('[data-route-form] input[name="source"]')->attr('value'));
        self::assertStringNotContainsString($foreign, $crawler->html());
    }

    /** T-350 */
    public function test_a_blocked_route_links_to_jettisoning(): void
    {
        $ship = $this->em()->find(Ship::class, new ShipId($this->shipId));
        $ship->loadResourceCargo(ResourceType::WATER, 190);
        $this->em()->flush();
        $this->addRoute();
        $this->markDeparted();

        $link = $this->client->request('GET', '/trade')->filter('[data-jettison-link]');

        self::assertSame('/fleets#jettison-' . $this->shipId, $link->attr('href'));
        self::assertCount(1, $this->client->request('GET', '/fleets')->filter('#jettison-' . $this->shipId));
    }

    public function test_every_action_needs_the_token(): void
    {
        $id = $this->addRoute();
        foreach (['/trade', "/trade/$id/pause", "/trade/$id/resume", "/trade/$id/cancel"] as $path) {
            $this->client->request('POST', $path);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame(TradeRouteStatus::ACTIVE, $this->routes()[0]->getStatus());
    }

    public function test_a_single_planet_offers_no_form_but_the_way_to_a_colony(): void
    {
        $this->em()->find(Planet::class, new PlanetId($this->colonyId))->setPlayer(null);
        $this->em()->flush();
        $this->em()->clear();

        $crawler = $this->client->request('GET', '/trade');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-no-targets]'));
        self::assertCount(0, $crawler->filter('[data-route-form]'));
        self::assertSame('Handel', $crawler->filter('[data-nav] a[aria-current="page"]')->text());
    }

    /** T-359: Das Formular nennt die gedeckelte Vorgabe (Bedarf für 1 Tag: 2.880, halbes Grundlager: 1.050). */
    public function test_the_form_names_the_capped_default_reserves(): void
    {
        $home = $this->em()->find(Planet::class, new PlanetId($this->homeId));
        $home->getPopulation()->setCap(1000);
        $home->getPopulation()->grow(300 - $home->getPopulation()->getTotal());
        $this->em()->flush();
        self::assertSame(300, $home->getPopulation()->getTotal());

        $defaults = $this->client->request('GET', '/trade')->filter('[data-default-reserves]')->text();
        $amounts = [];
        foreach (explode(', ', $defaults) as $entry) {
            [$amount, $name] = explode(' ', $entry, 2);
            $amounts[$name] = (int) $amount;
        }

        self::assertSame(
            [1050, 1050, 0],
            [$amounts[ResourceType::WATER->getLabel()], $amounts[ResourceType::FOOD->getLabel()], $amounts[ResourceType::IRON_BAR->getLabel()] ?? 0],
        );
    }

    // --- AC4 ---------------------------------------------------------------

    public function test_a_waiting_route_names_leg_and_reason(): void
    {
        $this->addRoute(new RouteGood(ResourceType::IRON_BAR, 100, 495));
        $this->markDeparted();

        $route = $this->client->request('GET', '/trade')->filter('[data-route]');

        self::assertSame(['waiting', 'Wartet', 'Am Start'], [$route->attr('data-state'), $route->filter('[data-state-label]')->text(), $route->filter('[data-leg]')->text()]);
        self::assertStringContainsString('ab 20 m³ oder einen Tag nach dem letzten Abflug', $route->filter('[data-reason]')->text());
    }

    public function test_a_flying_route_counts_down_and_has_no_reason(): void
    {
        $this->addRoute();
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player()->getId(), 900);

        $route = $this->client->request('GET', '/trade')->filter('[data-route]');

        self::assertSame(['running', 'Hinfahrt'], [$route->attr('data-state'), $route->filter('[data-leg]')->text()]);
        self::assertCount(1, $route->filter('[data-remaining]'));
        self::assertCount(0, $route->filter('[data-reason]'));
    }

    public function test_pause_resume_and_cancel_work(): void
    {
        $this->addRoute();
        $crawler = $this->client->request('GET', '/trade');

        $crawler = $this->press($crawler, 'pause');
        self::assertSame(TradeRouteStatus::PAUSED, $this->routes()[0]->getStatus());
        self::assertSame(['paused', 'Du hast die Route pausiert.'], [$crawler->filter('[data-route]')->attr('data-state'), $crawler->filter('[data-reason]')->text()]);

        $crawler = $this->press($crawler, 'resume');
        self::assertSame(TradeRouteStatus::ACTIVE, $this->routes()[0]->getStatus());

        $crawler = $this->press($crawler, 'cancel');
        self::assertSame(TradeRouteStatus::CANCELLED, $this->routes()[0]->getStatus());
        self::assertCount(0, $crawler->filter('[data-route]'));
        self::assertStringContainsString('ist wieder frei', $crawler->filter('[data-flash="success"]')->text());
        self::assertCount(1, $crawler->filter(sprintf('select[name="ship"] option[value="%s"]', $this->shipId)));
    }

    public function test_cancelling_in_flight_keeps_the_fleet_and_says_so(): void
    {
        $this->addRoute();
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player()->getId(), 900);

        $crawler = $this->press($this->client->request('GET', '/trade'), 'cancel');

        self::assertStringContainsString('bis du sie auf einem deiner Planeten auflöst', $crawler->filter('[data-flash="success"]')->text());
        self::assertNotNull($this->routes()[0]->getBoundShip()->getFleet());
    }

    public function test_a_foreign_route_cannot_be_changed(): void
    {
        $id = $this->addRoute();
        $token = $this->token();
        $stranger = new Player(PlayerId::generate());
        $this->em()->persist($stranger);
        $this->em()->flush();
        $this->em()->getConnection()->executeStatement('UPDATE trade_routes SET owner_id = (SELECT id FROM players WHERE id != :own)', ['own' => $this->em()->getConnection()->fetchOne('SELECT owner_id FROM trade_routes')]);
        $this->em()->clear();

        foreach (['pause', 'resume', 'cancel'] as $action) {
            $this->client->request('POST', "/trade/$id/$action", ['_token' => $token]);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertCount(0, $this->client->request('GET', '/trade')->filter('[data-route]'));
        self::assertSame(TradeRouteStatus::ACTIVE, $this->routes()[0]->getStatus());
    }

    // -----------------------------------------------------------------------

    /** @param array<string, string> $fields */
    private function submit(array $fields): Crawler
    {
        $form = $this->client->request('GET', '/trade')->filter('[data-route-form]')->form(['ship' => $this->shipId, 'target' => $this->colonyId, ...$fields]);
        $crawler = $this->client->submit($form);

        return $this->client->getResponse()->isRedirect() ? $this->client->followRedirect() : $crawler;
    }

    private function press(Crawler $crawler, string $action): Crawler
    {
        $this->client->submit($crawler->filter("[data-$action]")->form());
        self::assertResponseRedirects('/trade', 303);

        return $this->client->followRedirect();
    }

    private function token(): string
    {
        return $this->client->request('GET', '/trade')->filter('input[name="_token"]')->attr('value');
    }

    private function addRoute(?RouteGood $good = null): string
    {
        return (string) self::getContainer()->get(CommandBusInterface::class)->dispatch(new CreateFixedRouteCommand(
            $this->player()->getId(), new ShipId($this->shipId), new PlanetId($this->homeId), new PlanetId($this->colonyId), [$good ?? new RouteGood(ResourceType::IRON_BAR, 100, 0)],
        ))->getId();
    }

    /** T-353: Der nächste Tagesflug ist erst in 96 Ticks fällig. */
    private function markDeparted(): void
    {
        $now = self::getContainer()->get(ClockInterface::class)->now()->format('Y-m-d H:i:s');
        $this->em()->getConnection()->executeStatement('UPDATE trade_routes SET last_departure_at = ?', [$now]);
        $this->em()->clear();
    }

    private function addPlanet(Player $owner): string
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $owner->claimPlanet($planet);
        $this->em()->find(Planet::class, new PlanetId($this->homeId))->getSolarSystem()->addPlanet($planet);
        $this->em()->persist($planet);
        $this->em()->flush();

        return (string) $planet->getId();
    }

    private function addShip(Planet $planet): string
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($planet);
        $this->em()->persist($ship);
        $this->em()->flush();

        return (string) $ship->getId();
    }

    /** @return list<TradeRoute> */
    private function routes(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(TradeRoute::class)->findAll();
    }

    private function player(): Player
    {
        return self::getContainer()->get(DemoSession::class)->findPlayer();
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
