<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\GameState\Service\PlayerStatusService;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\CompletionFixture;
use App\Tick\Service\TimeAdvanceService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-313: Fällige Abschlüsse gelten beim Laden der Statusseite, ohne Tick. */
final class CompletionOnLoadTest extends WebTestCase
{
    use CompletionFixture;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->startGame();
    }

    public function test_due_demolition_is_executed_on_loading_the_status_page(): void
    {
        $building = $this->startDemolitionOfNew(BuildingType::WATER_RECLAIMER);
        $this->startTicks();
        $iron = $this->storedAmounts()['iron_ore'];
        $assigned = $this->home()->getPopulation()->getAssigned();
        $ticks = $this->dump()['world_ticks'];
        // Viele Ticks sind fällig, das Laden darf keinen davon ausführen.
        $this->clock()->advanceSeconds(86400);

        $page = $this->load();

        self::assertCount(0, $page->filter(sprintf('[data-building="%s"]', $building->getId())));
        self::assertSame((string) ($iron + 50), $page->filter('[data-resource="iron_ore"] [data-amount]')->text());
        self::assertSame((string) ($assigned - 5), $page->filter('[data-population-assigned]')->text());
        self::assertSame($iron + 50, $this->storedAmounts()['iron_ore']);
        self::assertSame($assigned - 5, $this->home()->getPopulation()->getAssigned());
        self::assertNull($this->entities()->find(Building::class, $building->getId()));
        self::assertSame($ticks, $this->dump()['world_ticks']);
    }

    /** @return iterable<string, array{BuildingType, int}> */
    public static function housing(): iterable
    {
        yield 'hub' => [BuildingType::HUB, 100];
        yield 'hq' => [BuildingType::HQ, 25];
        yield 'hospital' => [BuildingType::HOSPITAL, 20];
    }

    #[DataProvider('housing')]
    public function test_population_cap_of_a_finished_building_applies_on_loading(BuildingType $type, int $bonus): void
    {
        if ($type === BuildingType::HQ) {
            // Das HQ gibt es schon: hier läuft ein Ausbau.
            foreach ($this->home()->getBuildings() as $building) {
                if ($building->getType() === BuildingType::HQ) {
                    $building->raiseLevel();
                    $building->setFinishedAt($this->clock()->now()->modify('+600 seconds'));
                }
            }
            $this->entities()->flush();
        } else {
            $this->addUnfinished($type, 600);
        }
        $cap = $this->home()->getPopulation()->getCap();
        $this->startTicks();
        $ticks = $this->dump()['world_ticks'];
        $this->clock()->advanceSeconds(600);

        $page = $this->load();

        self::assertSame((string) ($cap + $bonus), $page->filter('[data-population-cap]')->text());
        $this->entities()->clear();
        self::assertSame($cap + $bonus, $this->home()->getPopulation()->getCap());
        self::assertSame($ticks, $this->dump()['world_ticks']);
    }

    public function test_loading_repeatedly_and_the_following_tick_book_nothing_twice(): void
    {
        $this->startDemolitionOfNew(BuildingType::WATER_RECLAIMER);
        $this->addUnfinished(BuildingType::HUB, 60);
        $this->startTicks();
        $iron = $this->storedAmounts()['iron_ore'];
        $assigned = $this->home()->getPopulation()->getAssigned();
        $cap = $this->home()->getPopulation()->getCap();
        $this->clock()->advanceSeconds(600);

        $this->load();
        $afterFirst = $this->dump();
        $this->load();
        self::assertSame($afterFirst, $this->dump());
        self::assertSame($iron + 50, $this->storedAmounts()['iron_ore']);
        $preview = $this->previewIron();

        $this->tick();

        self::assertSame($iron + 50 + $preview, $this->storedAmounts()['iron_ore']);
        self::assertSame($assigned - 5, $this->home()->getPopulation()->getAssigned());
        self::assertSame($cap + 100, $this->home()->getPopulation()->getCap());
    }

    public function test_loading_before_anything_is_due_changes_nothing(): void
    {
        $razed = $this->startDemolitionOfNew(BuildingType::WATER_RECLAIMER);
        $due = $razed->getDemolishAt();
        // Laufender Neubau und Ausbau enden gleichzeitig mit dem Abriss, eine Sekunde nach dem Laden.
        $seconds = $due->getTimestamp() - $this->clock()->now()->getTimestamp();
        $this->addUnfinished(BuildingType::HUB, $seconds);
        foreach ($this->home()->getBuildings() as $building) {
            if ($building->getType() === BuildingType::HQ) {
                $building->raiseLevel();
                $building->setFinishedAt($due);
            }
        }
        $this->entities()->flush();
        $this->startTicks();
        $this->advanceTo($due->modify('-1 second'));
        $before = $this->dump();

        $this->load();
        $this->load();

        self::assertSame($before, $this->dump());
    }

    public function test_loading_triggers_neither_production_nor_consumption(): void
    {
        foreach ([BuildingType::IRON_MINE, BuildingType::HUB, BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME] as $type) {
            $this->addUnfinished($type, 1);
        }
        $this->clock()->advanceSeconds(1);
        $this->startDemolitionOfNew(BuildingType::WATER_RECLAIMER);
        $this->startTicks();
        $this->clock()->advanceSeconds(86400);
        $amounts = $this->storedAmounts();
        $total = $this->home()->getPopulation()->getTotal();

        $this->load();

        // Einzige Änderung am Bestand ist die Erstattung.
        $amounts['iron_ore'] += 50;
        self::assertSame($amounts, $this->storedAmounts());
        self::assertSame($total, $this->home()->getPopulation()->getTotal());
        // Ein Tick hätte hier sehr wohl etwas verändert.
        $this->tick();
        self::assertNotSame($amounts, $this->storedAmounts());
    }

    public function test_preview_equals_the_tick_after_a_completing_load(): void
    {
        foreach ([BuildingType::HUB, BuildingType::IRON_MINE, BuildingType::COAL_MINE, BuildingType::WATER_RECLAIMER] as $type) {
            $this->addUnfinished($type, 1);
        }
        $this->clock()->advanceSeconds(1);
        $this->startDemolitionOfNew(BuildingType::WATER_RECLAIMER);
        $this->addUnfinished(BuildingType::HUB, 60);
        $this->startTicks();
        $iron = $this->storedAmounts()['iron_ore'];
        $this->clock()->advanceSeconds(600);

        $this->load();
        self::assertSame($iron + 50, $this->storedAmounts()['iron_ore']);
        $before = $this->storedAmounts();
        $preview = $this->preview();
        $this->tick();

        $real = [];
        foreach ($this->storedAmounts() as $resource => $amount) {
            $real[$resource] = $amount - ($before[$resource] ?? 0);
        }
        self::assertGreaterThan(0, $real['iron_ore']);
        foreach ($preview as $resource => $change) {
            self::assertSame($change, $real[$resource] ?? 0, $resource);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function firstRequest(): iterable
    {
        yield 'load' => ['get'];
        yield 'refused action' => ['refused'];
        yield 'accepted action' => ['accepted'];
    }

    #[DataProvider('firstRequest')]
    public function test_loss_of_a_demolished_depot_is_reported_exactly_once(string $request): void
    {
        $depot = $this->startDemolitionOfNew(BuildingType::DEPOT, StorageKind::BULK);
        $due = $depot->getDemolishAt();
        $this->home()->getResource(ResourceType::IRON_ORE)->setAmount(12000);
        $this->entities()->flush();
        $token = (string) $this->load()->filter('input[name="_token"]')->first()->attr('value');
        $before = $this->storedAmounts();
        $this->advanceTo($due->modify('+1 second'));
        $url = sprintf('/planets/%s/buildings', $this->home()->getId());

        if ($request === 'get') {
            $page = $this->load();
        } else {
            // Abgelehnt: das abgerissene Depot lässt sich nicht mehr abbrechen.
            $this->entities()->clear();
            $request === 'refused'
                ? $this->client->request('POST', sprintf('%s/%s/cancel', $url, $depot->getId()), ['_token' => $token])
                : $this->client->request('POST', $url, ['_token' => $token, 'type' => BuildingType::HUB->value]);
            self::assertResponseRedirects('/', 303);
            $this->entities()->clear();
            $page = $this->client->followRedirect();
            self::assertCount(1, $page->filter(sprintf('[data-flash="%s"]', $request === 'refused' ? 'error' : 'success')));
        }

        $messages = $this->lossMessages($page);
        self::assertNotEmpty($messages);
        self::assertSame(array_unique($messages), $messages);
        // Die Summe der Meldungen ist genau der Verlust, Erstattung (50 Eisen, 25 Kohle) eingerechnet.
        $lost = 0;
        foreach ($messages as $message) {
            self::assertSame(1, preg_match('/verfallen: (\d+) /', $message, $match));
            $lost += (int) $match[1];
        }
        $after = $this->storedAmounts();
        $paid = $request === 'accepted' ? 75 : 0;
        self::assertSame(
            $before['iron_ore'] + $before['coal'] + 75 - $paid - $after['iron_ore'] - $after['coal'],
            $lost,
        );
        self::assertSame([], $this->lossMessages($this->load()));
    }

    /** @return list<string> */
    private function lossMessages(Crawler $page): array
    {
        return array_values(array_filter(
            $page->filter('[data-flash]')->each(static fn (Crawler $flash): string => $flash->text()),
            static fn (string $text): bool => str_contains($text, 'verfallen'),
        ));
    }

    private function load(): Crawler
    {
        // Jeder Aufruf liest den Spielstand frisch, wie im echten Betrieb.
        $this->entities()->clear();
        $page = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function startTicks(): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->home()->getPlayer()->getId(), 1);
        $this->entities()->clear();
    }

    private function tick(): void
    {
        $this->entities()->clear();
        $result = self::getContainer()->get(TimeAdvanceService::class)->advance($this->home()->getPlayer()->getId(), 900);
        self::assertGreaterThan(0, $result->ticksProcessed);
    }

    /** @return array<string, int> */
    private function preview(): array
    {
        $this->entities()->clear();
        $status = self::getContainer()->get(PlayerStatusService::class)->getStatus($this->home()->getPlayer()->getId());
        $changes = [];
        foreach ($status->planets[0]->storageLimits as $limit) {
            $changes[$limit->resource->value] = $limit->changePerTick;
        }

        return $changes;
    }

    private function previewIron(): int
    {
        return $this->preview()['iron_ore'];
    }
}
