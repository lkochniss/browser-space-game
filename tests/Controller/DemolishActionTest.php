<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\CompletionFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-336: Abreißen und Lagergrenzen im Web. */
final class DemolishActionTest extends WebTestCase
{
    use CompletionFixture;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->startGame();
    }

    /** @return iterable<string, array{BuildingType}> */
    public static function demolishableTypes(): iterable
    {
        foreach (BuildingType::cases() as $type) {
            if ($type !== BuildingType::HQ) {
                yield $type->value => [$type];
            }
        }
    }

    #[DataProvider('demolishableTypes')]
    public function test_every_demolishable_building_is_demolished_in_the_web_for_half_the_paid_cost(BuildingType $type): void
    {
        $building = $this->addReady($type, $type === BuildingType::DEPOT ? StorageKind::BULK : null);
        $cost = (new BuildingCostConfig())->getCost($type);
        $expected = [];
        foreach ($cost->iterateResources() as [$resource, $amount]) {
            $this->home()->ensureResource($resource)->setAmount(0);
            $expected[$resource->value] = intdiv($amount, 2);
        }
        $this->home()->getPopulation()->grow(100);
        $this->home()->getPopulation()->assign(100);
        $this->entities()->flush();
        $id = (string) $building->getId();

        $page = $this->load();
        $details = $page->filter(sprintf('[data-building="%s"] [data-demolish]', $id));
        self::assertCount(1, $details);
        foreach ($cost->iterateResources() as [$resource]) {
            self::assertStringContainsString(
                sprintf('%d %s', $expected[$resource->value], $resource->getLabel()),
                $details->filter('[data-refund]')->text(),
            );
        }
        self::assertStringContainsString($cost->populationCost . ' Bevölkerung', $details->filter('[data-refund]')->text());
        self::assertCount(0, $details->filter('[data-blocker]'));
        self::assertStringContainsString($type->getLabel() . ' wirklich abreißen', $details->filter('button')->text());

        $page = $this->submit($details->filter('form'));
        self::assertCount(1, $page->filter('[data-flash="success"]'));
        self::assertTrue($this->reload($id)?->isBeingDemolished());

        $this->clock()->advanceSeconds(30 * 86400);
        $this->load();

        self::assertNull($this->reload($id));
        $stored = $this->storedAmounts();
        foreach ($expected as $resource => $amount) {
            self::assertSame($amount, $stored[$resource], $resource);
        }
        self::assertSame(100 - $cost->populationCost, $this->home()->getPopulation()->getAssigned());
    }

    /** Stufe 3 mit 2 bezahlten Stufen: nur die Kosten der Stufen 2 und 3 zählen, nicht alle und nicht nur die letzte. */
    public function test_refund_shown_and_credited_covers_exactly_the_paid_levels(): void
    {
        $depot = Building::createNewBuilding(BuildingType::DEPOT, StorageKind::BULK);
        $depot->raiseLevel(StorageKind::BULK);
        $depot->raiseLevel(StorageKind::BULK);
        $depot->recordPaidLevel();
        $depot->recordPaidLevel();
        $depot->setFinishedAt($this->clock()->now());
        $this->home()->addBuilding($depot, $this->clock()->now());
        $this->home()->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->home()->ensureResource(ResourceType::COAL)->setAmount(0);
        $this->home()->getPopulation()->assign(30);
        $this->entities()->persist($depot);
        $this->entities()->flush();
        $id = (string) $depot->getId();

        $details = $this->load()->filter(sprintf('[data-building="%s"] [data-demolish]', $id));
        // Stufen 2 und 3: (150 + 225) / 2 Eisen, (75 + 113) / 2 Kohle, 5 + 5 Bevölkerung.
        self::assertStringContainsString('187 Eisenerz, 94 Kohle, 10 Bevölkerung', $details->filter('[data-refund]')->text());
        self::assertSame('Schüttgutlager verliert 3000 m³.', $details->filter('[data-lost-storage]')->text());
        self::assertNotSame('', $details->filter('[data-duration]')->text());

        $this->submit($details->filter('form'));
        $this->clock()->advanceSeconds(30 * 86400);
        $this->load();

        self::assertSame(187, $this->storedAmounts()['iron_ore']);
        self::assertSame(94, $this->storedAmounts()['coal']);
        self::assertSame(20, $this->home()->getPopulation()->getAssigned());
    }

    /** @return iterable<string, array{BuildingType, string}> Am Start gibt es je genau ein solches Gebäude. */
    public static function keptBuildings(): iterable
    {
        yield 'HQ' => [BuildingType::HQ, 'Hauptquartier lässt sich nicht abreißen'];
        yield 'letzter Hub' => [BuildingType::HUB, 'mindestens ein wirkendes Gebäude'];
        yield 'letzte Eisenmine' => [BuildingType::IRON_MINE, 'Es ist die letzte wirkende'];
    }

    #[DataProvider('keptBuildings')]
    public function test_building_that_must_stay_is_locked_and_a_post_changes_nothing(BuildingType $type, string $message): void
    {
        $id = (string) $this->first($type)->getId();

        $details = $this->load()->filter(sprintf('[data-building="%s"] [data-demolish]', $id));
        self::assertStringContainsString($message, $details->filter('[data-blocker]')->text());
        self::assertCount(1, $details->filter('button[disabled]'));

        $this->assertDemolishRefused($id, $message);
    }

    public function test_full_queue_locks_demolition(): void
    {
        $ids = [];
        for ($i = 0; $i < 4; ++$i) {
            $ids[] = (string) $this->addReady(BuildingType::WATER_RECLAIMER)->getId();
        }
        $page = $this->load();
        self::assertSame('1', $page->filter('[data-running-cap]')->text());
        self::assertSame('2', $page->filter('[data-queue-cap]')->text());
        foreach (array_slice($ids, 0, 3) as $id) {
            $page = $this->submit($page->filter(sprintf('[data-building="%s"] [data-demolish] form', $id)));
            self::assertCount(1, $page->filter('[data-flash="success"]'));
        }

        $details = $page->filter(sprintf('[data-building="%s"] [data-demolish]', $ids[3]));
        self::assertStringContainsString('Bauschlange voll', $details->filter('[data-blocker]')->text());
        self::assertCount(1, $details->filter('button[disabled]'));
        // Laufende Abrisse bieten keinen zweiten an.
        self::assertCount(0, $page->filter(sprintf('[data-building="%s"] [data-demolish]', $ids[0])));

        $this->assertDemolishRefused($ids[3], 'Bauschlange voll');
        $this->assertDemolishRefused($ids[0], 'wird gerade abgerissen');
    }

    public function test_building_under_construction_offers_no_demolition(): void
    {
        $id = (string) $this->addUnfinished(BuildingType::WATER_RECLAIMER, 3600)->getId();

        $page = $this->load();
        self::assertCount(1, $page->filter(sprintf('[data-building="%s"]', $id)));
        self::assertCount(0, $page->filter(sprintf('[data-building="%s"] [data-demolish]', $id)));

        $this->assertDemolishRefused($id, 'noch im Bau');
    }

    public function test_unknown_building_is_refused(): void
    {
        $this->assertDemolishRefused('00000000-0000-4000-8000-000000000001', 'gibt es auf dem Planeten nicht');
    }

    /**
     * HQ 3, alle Bauplätze belegt (Hubs, Eisenmine, eine Kohlemine), fast das ganze Schüttgutlager für Kupfer verteilt, kein Depot,
     * keine Werft, kein Eisen und keine Kohle. Ab dem ersten
     * Seitenaufruf läuft alles nur über Formulare der Seite, Produktion nur über "Zeit vorspulen".
     */
    public function test_stuck_home_reaches_a_depot_and_hq_4_with_web_actions_only(): void
    {
        $this->makeStuck();
        $page = $this->load();
        self::assertSame('24', $page->filter('[data-slots-used]')->text());
        self::assertSame('24', $page->filter('[data-slots-cap]')->text());
        self::assertSame(
            $page->filter('[data-build] [data-option]')->count(),
            $page->filter('[data-build] [data-option] button[disabled]')->count(),
            'Aus diesem Stand lässt sich nichts bauen.',
        );
        $hq = sprintf('[data-building="%s"]', $this->first(BuildingType::HQ)->getId());
        self::assertCount(1, $page->filter($hq . ' [data-upgrade] button[disabled]'));

        // Zwei Hubs weichen: 2 Plätze für das Depot.
        $hubs = array_slice($this->all(BuildingType::HUB), 0, 2);
        $hubIds = array_map(static fn (Building $hub): string => (string) $hub->getId(), $hubs);
        foreach ($hubIds as $id) {
            $page = $this->submit($page->filter(sprintf('[data-building="%s"] [data-demolish] form', $id)));
            self::assertCount(1, $page->filter('[data-flash="success"]'));
        }

        $page = $this->waitFor($page, '[data-option="depot"] button:not([disabled])');
        $page = $this->submit($page->filter('[data-option="depot"] form'), ['storage_kind' => StorageKind::BULK->value]);
        self::assertCount(1, $page->filter('[data-flash="success"]'));
        $page = $this->waitFor($page, sprintf('[data-building="%s"] [data-upgrade]', $this->first(BuildingType::HQ)->getId()));

        // Eisen und Kohle für HQ 4 liegen auch mit Depot über den schlecht gewählten Anteilen, die Seite erlaubt das Umverteilen.
        $hints = implode(' ', $page->filter($hq . ' [data-upgrade] [data-storage-hint]')->each(static fn (Crawler $n): string => $n->text()));
        self::assertStringContainsString('Lagerplatz fehlt: Eisenerz', $hints);
        self::assertStringContainsString('Lagerplatz fehlt: Kohle', $hints);
        $page = $this->split($page, ['iron_ore' => 60, 'coal' => 40]);
        self::assertCount(0, $page->filter($hq . ' [data-upgrade] [data-storage-hint]'));

        $page = $this->waitFor($page, $hq . ' [data-upgrade] button:not([disabled])');
        $page = $this->submit($page->filter($hq . ' [data-upgrade] form'));
        self::assertCount(1, $page->filter('[data-flash="success"]'));
        $page = $this->waitFor($page, $hq . ' [data-upgrade] summary', static fn (Crawler $p): bool => $p->filter($hq . ' [data-state]')->text() === 'fertig');

        self::assertSame('4', $page->filter($hq . ' [data-level]')->text());
        self::assertNotNull($this->first(BuildingType::DEPOT));
    }

    public function test_cost_above_the_limit_names_limit_and_remedy_and_the_form_solves_it(): void
    {
        $this->makeStuck();
        $now = $this->clock()->now();
        $costs = ['iron_ore' => ['Eisenerz', 675], 'coal' => ['Kohle', 338]];
        $hq = sprintf('[data-building="%s"] [data-upgrade]', $this->first(BuildingType::HQ)->getId());
        $hints = [];
        $limits = [];
        foreach ($costs as $value => [$label, $required]) {
            $limits[$value] = $this->home()->getStorageLimitQuantity(ResourceType::from($value), $now);
            self::assertLessThan($required, $limits[$value], $label);
            $hints[] = sprintf('Lagerplatz fehlt: %s kostet %d, die Grenze ist %d. Anteile neu verteilen (Schüttgut aufteilen), bei vollem Lager auch Bestand abwerfen.', $label, $required, $limits[$value]);
        }
        $texts = static fn (Crawler $page): array => $page->filter($hq . ' [data-storage-hint]')->each(static fn (Crawler $n): string => $n->text());

        $page = $this->load();
        self::assertSame($hints, $texts($page));
        self::assertCount(0, $page->filter('[data-limits] option[value="iron_ore"]'));

        $page = $this->split($page, ['iron_ore' => 60, 'coal' => 40]);

        self::assertSame([], $texts($page));
        $this->entities()->clear();
        self::assertSame(60, $this->home()->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertSame(40, $this->home()->getStorageLimitPercent(ResourceType::COAL));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidPercents(): iterable
    {
        yield '101' => ['101'];
        yield 'leer' => [''];
        yield 'negativ' => ['-1'];
        yield 'Komma' => ['50.5'];
        yield 'Text' => ['abc'];
        yield 'sehr groß' => ['99999999999999999999'];
    }

    #[DataProvider('invalidPercents')]
    public function test_invalid_percent_is_refused_and_changes_nothing(string $percent): void
    {
        $token = $this->token();
        $before = $this->dump();

        $this->client->request('POST', $this->url('/storage-limits'), ['_token' => $token, 'resource' => 'iron_bar', 'percent' => $percent]);

        self::assertResponseRedirects('/', 303);
        self::assertStringContainsString('zwischen 0 und 100 %', $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->dump());
    }

    public function test_limit_accepts_both_bounds(): void
    {
        $token = $this->token();
        foreach ([0, 100] as $percent) {
            $this->client->request('POST', $this->url('/storage-limits'), ['_token' => $token, 'resource' => 'iron_bar', 'percent' => (string) $percent]);
            self::assertCount(1, $this->client->followRedirect()->filter('[data-flash="success"]'));
            $this->entities()->clear();
            self::assertSame($percent, $this->home()->getStorageLimitPercent(ResourceType::IRON_BAR));
        }
    }

    /** T-357: Erst die Rückfrage, dann das Abwerfen. */
    public function test_discarding_asks_first_and_then_takes_the_stock(): void
    {
        $amount = $this->home()->getResourceAmount(ResourceType::IRON_ORE);
        $before = $this->dump();
        $this->client->submit($this->load()->filter('[data-discard] form')->form(), ['resource' => 'iron_ore', 'amount' => '100']);
        self::assertResponseIsSuccessful();
        $page = $this->client->getCrawler();
        self::assertStringContainsString('100 Eisenerz', $page->filter('[data-question]')->text());
        self::assertSame($before, $this->dump());

        $page = $this->submit($page->filter('form[data-confirm]'));

        self::assertCount(1, $page->filter('[data-flash="success"]'));
        $this->entities()->clear();
        self::assertSame($amount - 100, $this->home()->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** T-357: Ein Feld je Schüttgut-Stoff, dazu die Summe. */
    public function test_the_split_form_has_every_bulk_resource_and_the_sum(): void
    {
        $form = $this->load()->filter('[data-shares] form');

        self::assertSame(
            array_map(static fn (ResourceType $type): string => sprintf('shares[%s]', $type->value), StorageKind::BULK->getResources()),
            $form->filter('input[type="number"]')->extract(['name']),
        );
        self::assertSame('100', $form->filter('[data-share-sum]')->text());
    }

    /** T-357 */
    public function test_a_wrong_sum_is_refused_and_changes_nothing(): void
    {
        $token = $this->token();
        $before = $this->dump();

        $this->client->request('POST', $this->url('/bulk-shares'), ['_token' => $token, 'shares' => ['iron_ore' => '60', 'coal' => '39']]);

        self::assertResponseRedirects('/', 303);
        self::assertStringContainsString('zusammen 99 %', $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->dump());
    }

    public function test_unknown_resource_is_a_bad_request(): void
    {
        $token = $this->token();
        $before = $this->dump();

        foreach (['gold', ''] as $resource) {
            $this->client->request('POST', $this->url('/storage-limits'), ['_token' => $token, 'resource' => $resource, 'percent' => '50']);
            self::assertResponseStatusCodeSame(400);
        }
        self::assertSame($before, $this->dump());
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        yield 'abreißen' => ['demolish'];
        yield 'Lagergrenze' => ['limit'];
    }

    #[DataProvider('actions')]
    public function test_missing_or_wrong_csrf_token_is_rejected(string $action): void
    {
        // Ein abreißbares Gebäude, damit die Aktion sonst gelingen würde.
        $suffix = $this->suffix($action, (string) $this->addReady(BuildingType::WATER_RECLAIMER)->getId());
        $this->token();
        $before = $this->dump();

        foreach ([[], ['_token' => 'falsch']] as $token) {
            $this->client->request('POST', $this->url($suffix), $token + ['resource' => 'coal', 'percent' => '50']);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame($before, $this->dump());
    }

    #[DataProvider('actions')]
    public function test_foreign_planet_is_rejected(string $action): void
    {
        $token = $this->token();
        $foreign = new Planet(PlanetId::generate(), null, PlanetType::DESERT, PlanetSize::TINY);
        $building = Building::createNewBuilding(BuildingType::WATER_RECLAIMER);
        $building->setFinishedAt($this->clock()->now());
        $foreign->addBuilding($building, $this->clock()->now());
        $this->entities()->persist($foreign);
        $this->entities()->persist($building);
        $this->entities()->flush();
        $before = $this->dump();

        $this->client->request(
            'POST',
            sprintf('/planets/%s%s', $foreign->getId(), $this->suffix($action, (string) $building->getId())),
            ['_token' => $token, 'resource' => 'coal', 'percent' => '50'],
        );

        self::assertResponseStatusCodeSame(404);
        self::assertSame($before, $this->dump());
    }

    private function suffix(string $action, string $buildingId): string
    {
        return $action === 'demolish' ? sprintf('/buildings/%s/demolish', $buildingId) : '/storage-limits';
    }

    private function makeStuck(): void
    {
        $now = $this->clock()->now();
        $hq = $this->first(BuildingType::HQ);
        $hq->setLevel(3);
        $this->addReady(BuildingType::COAL_MINE);
        $planet = $this->home();
        while ($planet->getBuildingSlotsUsed() < $planet->getEffectiveBuildingSlotCap($now)) {
            $hub = Building::createNewBuilding(BuildingType::HUB);
            $hub->recordPaidLevel();
            $hub->setFinishedAt($now);
            $planet->addBuilding($hub, $now);
            $this->entities()->persist($hub);
        }
        $planet->recalculatePopulationCap($now);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $planet->ensureResource(ResourceType::COAL)->setAmount(0);
        // T-364: Mit der Startaufteilung passt HQ 4 ins Lager, hier hat der Spieler sich verteilt.
        $planet->setBulkShares(['iron_ore' => 2, 'coal' => 1, 'copper_ore' => 97]);
        $this->entities()->flush();

        self::assertSame([], $this->all(BuildingType::DEPOT));
        self::assertSame([], $this->all(BuildingType::SHIPYARD));
    }

    /**
     * Spult über den Knopf "+1 h" vor, bis `$selector` auf der Seite steht.
     *
     * @param (\Closure(Crawler): bool)|null $also
     */
    private function waitFor(Crawler $page, string $selector, ?\Closure $also = null): Crawler
    {
        for ($i = 0; $i < 48; ++$i) {
            if ($page->filter($selector)->count() > 0 && ($also === null || $also($page))) {
                return $page;
            }
            $this->client->submit($page->filter('[data-time-advance] button[value="1h"]')->form());
            $page = $this->client->followRedirect();
        }
        self::fail(sprintf('Nach 48 h Spielzeit fehlt %s.', $selector));
    }

    private function addReady(BuildingType $type, ?StorageKind $kind = null): Building
    {
        $building = Building::createNewBuilding($type, $kind);
        $building->recordPaidLevel();
        $building->setFinishedAt($this->clock()->now());
        $this->home()->addBuilding($building, $this->clock()->now());
        $this->entities()->persist($building);
        $this->entities()->flush();

        return $building;
    }

    /** @return list<Building> */
    private function all(BuildingType $type): array
    {
        return array_values(array_filter(
            $this->home()->getBuildings()->toArray(),
            static fn (Building $building): bool => $building->getType() === $type,
        ));
    }

    private function first(BuildingType $type): Building
    {
        $buildings = $this->all($type);
        self::assertNotEmpty($buildings, $type->value);

        return $buildings[0];
    }

    private function reload(string $id): ?Building
    {
        $this->entities()->clear();
        foreach ($this->home()->getBuildings() as $building) {
            if ((string) $building->getId() === $id) {
                return $building;
            }
        }

        return null;
    }

    private function load(): Crawler
    {
        $page = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return $page;
    }

    /** @param array<string, string> $values */
    private function submit(Crawler $form, array $values = []): Crawler
    {
        $this->client->submit($form->form(), $values);
        self::assertResponseRedirects('/', 303);

        return $this->client->followRedirect();
    }

    /** @param array<string, int> $shares der Rest bekommt 0 % */
    private function split(Crawler $page, array $shares): Crawler
    {
        $values = [];
        foreach (StorageKind::BULK->getResources() as $type) {
            $values[sprintf('shares[%s]', $type->value)] = (string) ($shares[$type->value] ?? 0);
        }
        $page = $this->submit($page->filter('[data-shares] form'), $values);
        self::assertCount(1, $page->filter('[data-flash="success"]'));

        return $page;
    }

    private function token(): string
    {
        return (string) $this->load()->filter('input[name="_token"]')->first()->attr('value');
    }

    private function url(string $suffix): string
    {
        return sprintf('/planets/%s%s', $this->home()->getId(), $suffix);
    }

    private function assertDemolishRefused(string $buildingId, string $message): void
    {
        $token = $this->token();
        $before = $this->dump();

        $this->client->request('POST', $this->url(sprintf('/buildings/%s/demolish', $buildingId)), ['_token' => $token]);

        self::assertResponseRedirects('/', 303);
        self::assertStringContainsString($message, $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->dump());
    }
}
