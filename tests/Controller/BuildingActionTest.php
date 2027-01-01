<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-200: Bauen, Ausbauen und Abbrechen auf der Statusseite.
 */
final class BuildingActionTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    public function test_every_building_type_shows_cost_duration_and_block_reason(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(count(BuildingType::cases()), $crawler->filter('[data-option]'));
        foreach (BuildingType::cases() as $type) {
            $option = $crawler->filter(sprintf('[data-option="%s"]', $type->value));
            self::assertStringContainsString('Bevölkerung', $option->filter('[data-cost]')->text(), $type->value);
            self::assertNotSame('', $option->filter('[data-duration]')->text(), $type->value);
            self::assertSame(
                $option->filter('[data-blocker]')->count(),
                $option->filter('button[disabled]')->count(),
                $type->value,
            );
        }
        self::assertStringContainsString('50 Eisenerz, 5 Bevölkerung', $crawler->filter('[data-option="iron_mine"] [data-cost]')->text());
        self::assertStringContainsString('nur einmal', $crawler->filter('[data-option="hq"] [data-blocker]')->text());
        self::assertGreaterThan(0, $crawler->filter('[data-option="depot"] select[name="storage_kind"]')->count());
    }

    /** T-362 */
    public function test_every_option_is_described_and_those_without_effect_are_disabled(): void
    {
        $crawler = $this->client->request('GET', '/');

        foreach (BuildingType::cases() as $type) {
            self::assertSame($type->getDescription(), $crawler->filter(sprintf('[data-option="%s"] [data-description]', $type->value))->text(), $type->value);
        }
        foreach (['temple' => 'keine Wirkung', 'plastic_resin_mine' => 'kein Vorkommen', 'tritium_mine' => 'kein Vorkommen'] as $type => $reason) {
            self::assertStringContainsString($reason, $crawler->filter(sprintf('[data-option="%s"] [data-blocker]', $type))->text());
            self::assertCount(1, $crawler->filter(sprintf('[data-option="%s"] button[disabled]', $type)));
        }
    }

    /** T-339 */
    public function test_the_planetary_shield_shows_its_shield_module_price(): void
    {
        $cost = $this->client->request('GET', '/')->filter('[data-option="planetary_shield"] [data-cost]')->text();

        self::assertStringContainsString('Kosten: 800 Stahl, 100 Chip, 50 Verbundstoff, 20 Schildmodul, 40 Bevölkerung.', $cost);
    }

    public function test_build_upgrade_and_cancel_change_the_game_state(): void
    {
        $crawler = $this->client->request('GET', '/');

        $this->client->submit($crawler->filter('[data-option="water_reclaimer"] form')->form());
        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        $building = $this->find(BuildingType::WATER_RECLAIMER);
        self::assertNotNull($building);
        self::assertSame(1, $building->getLevel());

        $this->client->submit($crawler->filter(sprintf('[data-building="%s"] [data-cancel]', $building->getId()))->form());
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        self::assertNull($this->find(BuildingType::WATER_RECLAIMER));

        $this->client->submit($crawler->filter('[data-option="water_reclaimer"] form')->form());
        $this->client->followRedirect();
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(86400);
        $id = (string) $this->find(BuildingType::WATER_RECLAIMER)?->getId();
        $crawler = $this->client->request('GET', '/');

        $this->client->submit($crawler->filter(sprintf('[data-building="%s"] [data-upgrade] form', $id))->form());
        $crawler = $this->client->followRedirect();
        self::assertSame(2, $this->find(BuildingType::WATER_RECLAIMER)?->getLevel());

        $this->client->submit($crawler->filter(sprintf('[data-building="%s"] [data-cancel]', $id))->form());
        $this->client->followRedirect();
        self::assertSame(1, $this->find(BuildingType::WATER_RECLAIMER)?->getLevel());
    }

    /** T-331: Höhere Stufen hätten keine Wirkung. */
    public function test_a_spaceport_has_no_upgrade_button_and_a_post_is_refused(): void
    {
        $token = $this->token();
        $planet = $this->planet();
        $spaceport = \App\Building\Model\Building::createNewBuilding(BuildingType::SPACEPORT);
        $planet->addBuilding($spaceport);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(2000);
        $planet->ensureResource(ResourceType::COAL)->setAmount(400);
        $this->flush();
        $id = (string) $spaceport->getId();

        $crawler = $this->client->request('GET', '/');
        self::assertCount(1, $crawler->filter(sprintf('[data-building="%s"]', $id)));
        self::assertCount(0, $crawler->filter(sprintf('[data-building="%s"] [data-upgrade]', $id)));

        $before = $this->snapshot();
        $this->post(sprintf('%s/%s/upgrade', $this->buildUrl(), $id), ['_token' => $token]);
        self::assertResponseRedirects('/', 303);
        self::assertStringContainsString(
            'Raumhafen ist schon auf der höchsten Stufe 1.',
            $this->client->followRedirect()->filter('[data-flash="error"]')->text(),
        );
        self::assertSame($before, $this->snapshot());
    }

    /** T-331 */
    public function test_a_colony_builds_a_spaceport_for_the_exact_cost_and_refuses_a_second(): void
    {
        $token = $this->token();
        $colony = \App\Planet\Model\Planet::generatePlanet(PlanetId::generate());
        $this->planet()->getSolarSystem()->addPlanet($colony);
        self::getContainer()->get(DemoSession::class)->findPlayer()->claimPlanet($colony);
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(1200);
        $colony->ensureResource(ResourceType::COAL)->setAmount(300);
        $colony->getPopulation()->grow(30);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($colony);
        $em->flush();
        $id = $colony->getId();
        $free = $colony->getPopulation()->getFree();
        $slots = $colony->getBuildingSlotsUsed();
        $state = static function () use ($em, $id): array {
            $em->clear();
            $colony = $em->find(Planet::class, $id);

            return [
                $colony->getResourceAmount(ResourceType::IRON_ORE),
                $colony->getResourceAmount(ResourceType::COAL),
                $colony->getPopulation()->getFree(),
                $colony->getBuildingSlotsUsed(),
            ];
        };

        $this->post(sprintf('/planets/%s/buildings', $id), ['_token' => $token, 'type' => 'spaceport']);
        self::assertCount(1, $this->client->followRedirect()->filter('[data-flash="success"]'));
        $after = [700, 200, $free - 10, $slots + 2];
        self::assertSame($after, $state());

        $this->post(sprintf('/planets/%s/buildings', $id), ['_token' => $token, 'type' => 'spaceport']);
        self::assertStringContainsString(
            'Raumhafen gibt es auf jedem Planeten nur einmal.',
            $this->client->followRedirect()->filter('[data-flash="error"]')->text(),
        );
        self::assertSame($after, $state());
    }

    /** T-340 */
    public function test_a_colony_becomes_an_industrial_world_and_then_offers_no_mine(): void
    {
        $token = $this->token();
        $colony = \App\Planet\Model\Planet::generatePlanet(PlanetId::generate());
        $this->planet()->getSolarSystem()->addPlanet($colony);
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        $player->claimPlanet($colony);
        $colony->ensureResource(ResourceType::IRON_BAR)->setAmount(500);
        $colony->ensureResource(ResourceType::SILICON)->setAmount(200);
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(200);
        $colony->getPopulation()->grow(50);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($colony);
        $em->persist(\App\Research\Model\PlayerResearch::generate($player, 'metallurgy'));
        $em->flush();
        $id = $colony->getId();
        $url = sprintf('/planets/%s/buildings', $id);
        $blocker = fn (string $type): string => $this->client->request('GET', '/')
            ->filter(sprintf('#build-%s [data-option="%s"] [data-blocker]', $id, $type))->text('');

        self::assertStringContainsString('braucht einen fertigen Raumhafen', $blocker('industrial_complex'));

        $em->find(Planet::class, $id)->addBuilding(\App\Building\Model\Building::createNewBuilding(BuildingType::SPACEPORT));
        $em->flush();
        self::assertSame('', $blocker('industrial_complex'));
        $this->post($url, ['_token' => $token, 'type' => 'industrial_complex']);
        self::assertCount(1, $this->client->followRedirect()->filter('[data-flash="success"]'));

        self::assertStringContainsString('gibt es keine Minen', $blocker('iron_mine'));
        $this->post($url, ['_token' => $token, 'type' => 'iron_mine']);
        self::assertStringContainsString('Eisenmine geht hier nicht', $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        self::assertStringContainsString(
            'solange auf dem Planeten ein Industriekomplex steht',
            $this->client->request('GET', '/')->filter('[data-demolish] [data-blocker]')->reduce(
                static fn (Crawler $c): bool => str_contains($c->text(), 'Raumhafen lässt'),
            )->text(''),
        );
    }

    /** T-331 */
    public function test_the_home_planet_offers_no_spaceport_and_a_post_is_refused(): void
    {
        $token = $this->token();
        $this->planet()->ensureResource(ResourceType::IRON_ORE)->setAmount(1200);
        $this->planet()->ensureResource(ResourceType::COAL)->setAmount(300);
        $this->flush();

        $option = $this->client->request('GET', '/')->filter('[data-option="spaceport"]');
        self::assertStringContainsString('schon einen Raumhafen', $option->filter('[data-blocker]')->text());
        self::assertCount(1, $option->filter('button[disabled]'));

        $this->assertRejected($token, BuildingType::SPACEPORT, 'Dein Heimatplanet hat schon einen Raumhafen');
    }

    public function test_too_few_resources_shows_message_and_changes_nothing(): void
    {
        $token = $this->token();
        $this->planet()->getResource(ResourceType::IRON_ORE)->setAmount(1);
        $this->flush();

        $this->assertRejected($token, BuildingType::IRON_MINE, 'Zu wenig Eisenerz: 50 nötig, 1 vorhanden.');
    }

    public function test_full_queue_shows_message_and_changes_nothing(): void
    {
        $token = $this->token();
        $cap = $this->client->getCrawler()->filter('[data-queue-cap]')->text();
        for ($i = 0; $i < 1 + (int) $cap; ++$i) {
            $this->post($this->buildUrl(), ['_token' => $token, 'type' => BuildingType::IRON_MINE->value]);
        }
        $this->client->request('GET', '/');

        $this->assertRejected($token, BuildingType::IRON_MINE, 'Bauschlange voll');
    }

    public function test_locked_building_shows_message_and_changes_nothing(): void
    {
        $token = $this->token();
        $blocked = $this->client->getCrawler()->filter('[data-option]')->reduce(
            static fn (Crawler $option): bool => str_contains($option->filter('[data-blocker]')->text(''), 'braucht die Forschung'),
        );
        self::assertGreaterThan(0, $blocked->count());

        $this->assertRejected($token, BuildingType::from((string) $blocked->first()->attr('data-option')), 'braucht die Forschung');
    }

    public function test_storage_limit_hint_is_shown_at_the_option_and_after_a_rejection(): void
    {
        $token = $this->token();
        $this->planet()->getResource(ResourceType::IRON_ORE)->setAmount(0);
        BulkShares::set($this->planet(), [ResourceType::IRON_ORE->value => 0]);
        $this->flush();

        $crawler = $this->client->request('GET', '/');
        self::assertStringContainsString('Lagerplatz fehlt: Eisenerz', $crawler->filter('[data-option="iron_mine"] [data-storage-hint]')->text());

        $this->assertRejected($token, BuildingType::IRON_MINE, 'Lagerplatz fehlt: Eisenerz');
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        yield 'build' => [''];
        yield 'upgrade' => ['/00000000-0000-4000-8000-000000000001/upgrade'];
        yield 'cancel' => ['/00000000-0000-4000-8000-000000000001/cancel'];
    }

    #[DataProvider('actions')]
    public function test_missing_or_wrong_csrf_token_is_rejected(string $suffix): void
    {
        $this->token();
        $before = $this->snapshot();

        foreach ([[], ['_token' => 'falsch']] as $token) {
            $this->post($this->buildUrl() . $suffix, $token + ['type' => 'iron_mine']);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame($before, $this->snapshot());
    }

    #[DataProvider('actions')]
    public function test_foreign_planet_is_rejected(string $suffix): void
    {
        $token = $this->token();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $foreign = new Planet(PlanetId::generate(), null, PlanetType::DESERT, PlanetSize::TINY);
        $em->persist($foreign);
        $em->flush();

        $this->post(sprintf('/planets/%s/buildings%s', $foreign->getId(), $suffix), ['_token' => $token, 'type' => 'iron_mine']);

        self::assertResponseStatusCodeSame(404);
    }

    private function assertRejected(string $token, BuildingType $type, string $message): void
    {
        $before = $this->snapshot();

        $this->post($this->buildUrl(), ['_token' => $token, 'type' => $type->value]);

        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString($message, $crawler->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->snapshot());
    }

    /** @param array<string, string> $data */
    private function post(string $url, array $data): void
    {
        $this->client->request('POST', $url, $data);
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/');

        return (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
    }

    private function buildUrl(): string
    {
        return sprintf('/planets/%s/buildings', $this->planet()->getId());
    }

    private function planet(): Planet
    {
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);

        return $player->getPlanets()->first();
    }

    private function flush(): void
    {
        self::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    private function find(BuildingType $type): ?\App\Building\Model\Building
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        foreach ($this->planet()->getBuildings() as $building) {
            if ($building->getType() === $type) {
                return $building;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $planet = $this->planet();
        $state = ['population' => $planet->getPopulation()->getFree()];
        foreach ($planet->getResources() as $resource) {
            $state[$resource->getType()->value] = $resource->getAmount();
        }
        foreach ($planet->getBuildings() as $building) {
            $state[(string) $building->getId()] = $building->getLevel();
        }
        ksort($state);

        return $state;
    }
}
