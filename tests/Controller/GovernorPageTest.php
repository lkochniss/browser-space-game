<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewStatus;
use App\Demo\Service\DemoSession;
use App\Governor\Model\GovernorPost;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Governor\GovernedColonies;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\CreateTradeRouteCommandService;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use App\Governor\Service\GovernorExportPlanner;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-348: Seite Kader und der Gouverneur auf der Karte eines Planeten. */
final class GovernorPageTest extends WebTestCase
{
    use GovernedColonies;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    // --- Ausbilden -----------------------------------------------------------

    public function test_training_names_what_is_missing(): void
    {
        $crawler = $this->client->request('GET', '/crew');

        self::assertResponseIsSuccessful();
        self::assertSame('Kader', $crawler->filter('[data-nav] [aria-current]')->text());
        self::assertCount(1, $crawler->filter('[data-no-crew]'));
        self::assertStringContainsString('Akademie', $crawler->filter('[data-blocker]')->text());
        self::assertCount(1, $crawler->filter('[data-train-governor] button[disabled]'));

        $this->built($this->people(), BuildingType::ACADEMY);
        self::assertStringContainsString('Offiziersquartier', $this->client->request('GET', '/crew')->filter('[data-blocker]')->text());
        // Auch ohne Knopf sagt die Aktion, woran es liegt.
        self::assertStringContainsString('Offiziersquartier', $this->post('/crew/governors')->filter('[data-flash="error"]')->text());
    }

    public function test_a_governor_is_trained_and_free_afterwards(): void
    {
        $this->built($this->people(), BuildingType::ACADEMY);
        $this->built($this->home, BuildingType::OFFICER_QUARTERS);
        $crawler = $this->client->request('GET', '/crew');
        self::assertSame('1 h', $crawler->filter('[data-duration]')->text());

        $this->client->submit($crawler->filter('[data-train-governor] form')->form());
        self::assertResponseRedirects('/crew', 303);
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        self::assertSame(['1', '5'], [$crawler->filter('[data-crew-used]')->text(), $crawler->filter('[data-crew-cap]')->text()]);
        self::assertSame('In Ausbildung', $crawler->filter('[data-crew] [data-status]')->text());
        self::assertCount(1, $crawler->filter('[data-crew] [data-remaining]'));

        $this->advance(3600);
        self::assertSame('Frei', $this->client->request('GET', '/crew')->filter('[data-crew] [data-status]')->text());
    }

    // --- Einsetzen und abberufen ---------------------------------------------

    public function test_assign_and_recall_on_the_planet_card(): void
    {
        $colony = $this->colony($this->player);
        self::assertStringContainsString('Kein Gouverneur frei', $this->card($colony)->text());
        $governor = $this->governor($this->player);

        $this->client->submit($this->card($colony)->filter('[data-assign]')->form());
        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        self::assertCount(1, $this->posts());
        self::assertStringStartsWith('Gouverneur #', $this->card($colony)->filter('[data-name]')->text());
        self::assertCount(1, $this->card($colony)->filter('[data-no-report]'));
        $place = $this->client->request('GET', '/crew')->filter('[data-crew] a[data-place]');
        self::assertSame('/#governor-' . $colony->getId(), $place->attr('href'));

        $this->client->submit($this->card($colony)->filter('[data-recall]')->form());
        $this->client->followRedirect();
        self::assertSame([], $this->posts());
        self::assertSame(CrewStatus::IDLE, $this->em->find(Crew::class, $governor->getId())->getStatus());
        self::assertCount(1, $this->card($colony)->filter('[data-assign]'));
    }

    public function test_the_home_planet_has_no_governor(): void
    {
        $governor = $this->governor($this->player);
        self::assertCount(0, $this->client->request('GET', '/')->filter('[data-governor]'));

        $crawler = $this->post('/planets/' . $this->home->getId() . '/governor', ['governor' => (string) $governor->getId()]);

        self::assertStringContainsString('Heimat', $crawler->filter('[data-flash="error"]')->text());
        self::assertSame([], $this->posts());
    }

    public function test_foreign_and_unknown_ids_are_not_found_and_the_token_is_required(): void
    {
        $colony = $this->colony($this->player);
        $other = new Player(PlayerId::generate());
        $this->em->persist($other);
        $foreign = $this->governor($other);
        $mine = $this->governor($this->player);
        $this->token();

        foreach ([[$colony->getId(), $foreign->getId()], [$colony->getId(), 'quatsch'], [PlanetId::generate(), $mine->getId()]] as [$planet, $governor]) {
            $this->client->request('POST', "/planets/$planet/governor", ['_token' => $this->token(), 'governor' => (string) $governor]);
            self::assertResponseStatusCodeSame(404);
        }
        $this->client->request('POST', "/planets/{$colony->getId()}/governor/recall", ['_token' => $this->token()]);
        self::assertResponseStatusCodeSame(404);
        foreach (['/crew/governors', "/planets/{$colony->getId()}/governor", "/planets/{$colony->getId()}/governor/recall"] as $url) {
            $this->client->request('POST', $url, ['governor' => (string) $mine->getId()]);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame([], $this->posts());
    }

    // --- Bericht -------------------------------------------------------------

    public function test_the_card_shows_what_he_did_and_what_blocks_him(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 260, 'food' => 2000, 'water' => 0]);
        $this->built($colony, BuildingType::HUB);
        $this->govern($colony);

        $this->advance(900);

        $card = $this->card($colony);
        self::assertStringContainsString('Wasseraufbereitung Stufe 1', $card->filter('[data-running]')->text());
        self::assertStringContainsString('Versorgung: Wasseraufbereitung Stufe 1 begonnen.', $card->filter('[data-deed]')->text());
        self::assertMatchesRegularExpression('/^\d\d\.01\.2030 \d\d:\d\d /', $card->filter('[data-deed]')->text());
        self::assertCount(0, $card->filter('[data-blocker]'));

        $this->em->find(Planet::class, $colony->getId())->getResource(ResourceType::IRON_ORE)->setAmount(80);
        $this->em->flush();
        $this->advance(900);

        $card = $this->card($colony);
        self::assertCount(0, $card->filter('[data-running]'));
        self::assertStringContainsString('Eisenerz: 80 von', $card->filter('[data-blocker]')->first()->text());
        self::assertLessThanOrEqual(4, $card->filter('[data-blocker]')->count());
    }

    public function test_a_colony_without_the_coal_for_its_first_hub_says_so(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 300, 'coal' => 24, 'food' => 2000, 'water' => 2000]);
        $this->govern($colony);

        self::assertStringContainsString('Strom: Hub Stufe 1 wartet auf Kohle: 24 von 25.', $this->card($colony)->filter('[data-blocker]')->first()->text());
    }

    public function test_the_trade_page_can_pause_what_the_governor_paused_and_he_does_not_resume_it(): void
    {
        $colony = $this->colony($this->player, stock: ['water' => 2000, 'food' => 2000]);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($colony);
        $this->em->persist($ship);
        $post = $this->govern($colony);
        // Die ID macht sie zu seiner Route, nur solche setzt er fort.
        $route = self::getContainer()->get(CreateTradeRouteCommandService::class)->createFixed(
            $this->player->getId(), $ship->getId(), $colony->getId(), $this->home->getId(), [new RouteGood(ResourceType::WATER, 100)], [],
            routeId: GovernorExportPlanner::routeId($post, $ship, $this->home),
        );
        $route->pause(TradeRoutePauseReason::GOVERNOR);
        $this->em->flush();

        $this->client->submit($this->client->request('GET', '/trade')->filter('[data-pause]')->form());

        self::assertCount(0, $this->client->request('GET', '/trade')->filter('[data-pause]'));
        // Am Start ist nichts knapp: eine eigene Pause setzte der Gouverneur jetzt fort.
        $this->advance(900);
        $route = $this->em->find(TradeRoute::class, $route->getId());
        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLAYER], [$route->getStatus(), $route->getPauseReason()]);
    }

    // --- Aufgabe (T-349) -----------------------------------------------------

    public function test_a_task_is_given_changed_and_deleted_on_the_card(): void
    {
        $colony = $this->colony($this->player, stock: ['iron_ore' => 300, 'coal' => 25, 'water' => 2000, 'food' => 2000]);
        $this->govern($colony);
        $form = $this->card($colony)->filter('[data-task-form]')->form(['resource' => 'iron_ore', 'target' => (string) $this->home->getId(), 'per_day' => '120']);
        self::assertCount(0, $this->card($colony)->filter('[data-task]'));

        $this->client->submit($form);
        self::assertResponseRedirects('/', 303);
        self::assertStringContainsString('je Tag 120 Eisenerz', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        $card = $this->card($colony);
        self::assertSame(['120', 'Eisenerz', '0', '0'], array_map(static fn (string $of): string => $card->filter("[data-task] [data-$of]")->text(), ['per-day', 'resource', 'today', 'yesterday']));
        self::assertStringContainsString('kein leerer Transporter', $card->filter('[data-task-reason]')->first()->text());

        $form = $card->filter('[data-task-form]')->form();
        self::assertSame(['iron_ore', (string) $this->home->getId(), '120'], [$form['resource']->getValue(), $form['target']->getValue(), $form['per_day']->getValue()]);
        $this->client->submit($form, ['per_day' => '80']);
        self::assertSame('80', $this->card($colony)->filter('[data-task] [data-per-day]')->text());

        $this->client->submit($this->card($colony)->filter('[data-task-delete]')->form());
        self::assertStringContainsString('Aufgabe gelöscht', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        self::assertCount(0, $this->card($colony)->filter('[data-task], [data-task-delete]'));
        self::assertNull($this->posts()[0]->getTask());
    }

    /** @return iterable<string, array{string, string}> */
    public static function badAmounts(): iterable
    {
        yield 'leer' => ['', 'ganze Zahl von 4 bis 1000000'];
        yield 'keine Zahl' => ['viel', 'ganze Zahl von 4 bis 1000000'];
        yield 'Bruch' => ['12.5', 'ganze Zahl von 4 bis 1000000'];
        yield 'negativ' => ['-10', 'ganze Zahl von 4 bis 1000000'];
        yield 'zu groß für eine Ganzzahl' => ['99999999999999999999', 'ganze Zahl von 4 bis 1000000'];
    }

    #[DataProvider('badAmounts')]
    public function test_a_wrong_amount_is_refused_with_a_text(string $amount, string $text): void
    {
        $colony = $this->colony($this->player);
        $this->govern($colony);

        $crawler = $this->post("/planets/{$colony->getId()}/governor/task", ['resource' => 'iron_ore', 'target' => (string) $this->home->getId(), 'per_day' => $amount]);

        self::assertStringContainsString($text, $crawler->filter('[data-flash="error"]')->text());
        self::assertNull($this->posts()[0]->getTask());
    }

    public function test_tasks_check_ids_resource_and_token(): void
    {
        $colony = $this->colony($this->player);
        $alone = $this->colony($this->player);
        $this->govern($colony);
        $good = ['resource' => 'iron_ore', 'target' => (string) $this->home->getId(), 'per_day' => '100'];
        $token = $this->token();
        foreach ([
            [$colony->getId(), ['target' => (string) PlanetId::generate()], 404],
            [$colony->getId(), ['target' => 'quatsch'], 404],
            [$alone->getId(), [], 404],
            [PlanetId::generate(), [], 404],
            [$colony->getId(), ['resource' => 'gold'], 400],
            [$colony->getId(), ['_token' => 'falsch'], 403],
        ] as [$planet, $fields, $status]) {
            $this->client->request('POST', "/planets/$planet/governor/task", [...$good, '_token' => $token, ...$fields]);
            self::assertResponseStatusCodeSame($status);
        }
        $this->client->request('POST', "/planets/{$alone->getId()}/governor/task/delete", ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', "/planets/{$colony->getId()}/governor/task/delete");
        self::assertResponseStatusCodeSame(403);
        self::assertNull($this->posts()[0]->getTask());
    }

    public function test_the_trade_page_names_the_daily_amount_and_can_pause_what_the_governor_paused(): void
    {
        $colony = $this->colony($this->player, PlanetType::VOLCANIC, stock: ['iron_ore' => 600, 'water' => 2000, 'food' => 2000, 'oxygen' => 3000]);
        $this->built($colony, BuildingType::HUB);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($colony);
        $this->em->persist($ship);
        $this->govern($colony);
        $this->post("/planets/{$colony->getId()}/governor/task", ['resource' => 'iron_ore', 'target' => (string) $this->home->getId(), 'per_day' => '100']);
        $this->advance(900);
        $page = $this->client->request('GET', '/trade');
        self::assertStringContainsString('Menge je Tag', $page->filter('main')->text());
        self::assertStringNotContainsString('Zielmenge erreicht', $page->filter('main')->text());

        $route = $this->em->getRepository(TradeRoute::class)->findAll()[0];
        $route->pause(TradeRoutePauseReason::GOVERNOR);
        $this->em->flush();
        $this->client->submit($this->client->request('GET', '/trade')->filter('[data-pause]')->form());

        self::assertSame(TradeRoutePauseReason::PLAYER, $this->em->find(TradeRoute::class, $route->getId())->getPauseReason());
        self::assertCount(0, $this->client->request('GET', '/trade')->filter('[data-pause]'));
    }

    private function people(): Planet
    {
        $this->home->getPopulation()->setCap(1000);
        $this->home->getPopulation()->grow(500);

        return $this->home;
    }

    private function card(Planet $planet): Crawler
    {
        return $this->client->request('GET', '/')->filter(sprintf('[data-planet="%s"] [data-governor]', $planet->getId()));
    }

    private function token(): string
    {
        return (string) $this->client->request('GET', '/crew')->filter('input[name="_token"]')->attr('value');
    }

    /** @param array<string, string> $fields */
    private function post(string $url, array $fields = []): Crawler
    {
        $this->client->request('POST', $url, ['_token' => $this->token(), ...$fields]);
        self::assertResponseStatusCodeSame(303);

        return $this->client->followRedirect();
    }

    /** @return list<GovernorPost> */
    private function posts(): array
    {
        return $this->em->getRepository(GovernorPost::class)->findAll();
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), $seconds);
    }
}
