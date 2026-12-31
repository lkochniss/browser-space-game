<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\ActiveResearch;
use App\Research\Model\PlayerResearch;
use App\Research\Model\QueuedResearch;
use App\Research\Service\ResearchTree;
use App\Research\ValueObject\ResearchId;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-314: Forschungsseite mit Warteschlange.
 */
final class ResearchPageTest extends WebTestCase
{
    private const NOW = '2030-01-01 12:00:00';

    use CountdownAssertion;

    private KernelBrowser $client;
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));
        $this->tmpDir = sys_get_temp_dir() . '/research-page-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    // --- AC1 ---------------------------------------------------------------

    public function test_names_levels_costs_and_durations_of_every_research_equal_the_console(): void
    {
        // Laborstufe 2: die Dauer weicht von Stufe 1 ab (basic_mining 204 s statt 240 s).
        $this->addLab(2);
        $this->research('basic_mining', 1);
        $this->research('mining_efficiency', 1);
        $console = $this->consoleChoices('Forschung', 'basic_mining');

        $crawler = $this->page();

        $tree = self::getContainer()->get(ResearchTree::class);
        self::assertCount(count($tree->all()), $crawler->filter('[data-research]'));
        self::assertCount(count($tree->all()), $console);
        foreach ($tree->all() as $node) {
            $row = $this->row($crawler, $node->slug);
            self::assertSame($node->name, $row->filter('[data-name]')->text(), $node->slug);
            $choice = $console[$node->slug];
            if ($choice === null) {
                self::assertSame('1', $row->filter('[data-level]')->text(), $node->slug);
                self::assertCount(0, $row->filter('[data-cost]'), $node->slug);
                self::assertSame('Höchste Stufe erreicht.', $row->filter('[data-blocker]')->text(), $node->slug);
                continue;
            }
            self::assertSame((string) ($choice['level'] - 1), $row->filter('[data-level]')->text(), $node->slug);
            $this->assertPlanEqualsConsole($row, $choice, $node->slug);
        }

        // Feste Werte, damit nicht beide Seiten gemeinsam falsch sein können.
        $row = $this->row($crawler, 'mining_efficiency');
        self::assertSame('Stufe 2: 160 Eisenerz, 80 Kohle', $row->filter('[data-cost="2"]')->text());
        self::assertSame('13 min 34 s', $row->filter('[data-duration="2"]')->text());
        $row = $this->row($crawler, 'metallurgy');
        self::assertSame('Stufe 1: 200 Eisenerz, 100 Kohle', $row->filter('[data-cost="1"]')->text());
        self::assertSame('6 min 47 s', $row->filter('[data-duration="1"]')->text());
        // T-339
        self::assertSame('Stufe 1: 500 Eisenbarren, 150 Uranerz, 50 Titanbarren', $this->row($crawler, 'ftl_warp')->filter('[data-cost="1"]')->text());
        self::assertSame('Stufe 1: 300 Uranerz, 200 Titanbarren', $this->row($crawler, 'ftl_jumpdrive')->filter('[data-cost="1"]')->text());
    }

    public function test_idle_states_are_available_locked_and_max_with_reason_as_text(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);

        $crawler = $this->page();

        $row = $this->row($crawler, 'mining_efficiency');
        self::assertSame('available', $row->attr('data-state'));
        self::assertSame('Möglich', $row->filter('[data-available]')->text());
        self::assertCount(0, $row->filter('[data-blocker]'));
        self::assertNull($row->filter('[data-start] button')->attr('disabled'));

        $row = $this->row($crawler, 'astronomy');
        self::assertSame('locked', $row->attr('data-state'));
        self::assertSame(
            'Gesperrt: Astronomie braucht zuerst das Gebäude Hauptquartier auf Stufe 2.',
            $row->filter('[data-blocker]')->text(),
        );
        self::assertNotNull($row->filter('[data-start] button')->attr('disabled'));
        self::assertNull($row->filter('[data-enqueue] button')->attr('disabled'));

        $row = $this->row($crawler, 'basic_mining');
        self::assertSame('max', $row->attr('data-state'));
        self::assertCount(0, $row->filter('form'));
    }

    public function test_running_shows_the_remaining_time_and_queued_entries_show_their_level(): void
    {
        $this->addLab(2);
        $this->research('basic_mining', 1);
        $this->research('mining_efficiency', 1);
        $this->running('mining_efficiency', 2, 814);
        $this->queued('mining_efficiency', 1);
        $this->queued('metallurgy', 2);
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(100);
        $console = $this->consoleChoices('Forschung vormerken', 'basic_mining', $output);

        $crawler = $this->page();

        // 814 s Laufzeit, 100 s vergangen. Die Konsole nennt dieselben Sekunden.
        self::assertStringContainsString('(in 714 s)', $output);
        $row = $this->row($crawler, 'mining_efficiency');
        self::assertSame('running', $row->attr('data-state'));
        self::assertStringContainsString('Läuft: Stufe 2', $row->filter('[data-running]')->text());
        self::assertCountdown($row, 714, '11 min 54 s');
        self::assertCount(1, $crawler->filter('[data-remaining]'));
        self::assertSame('Vorgemerkt: Stufe 3', $row->filter('[data-queued]')->text());
        self::assertCount(0, $row->filter('[data-start]'));
        // Laufend (L2) und eine Vormerkung (L3): angeboten wird Stufe 4, wie in der Konsole.
        self::assertSame(4, $console['mining_efficiency']['level']);
        $this->assertPlanEqualsConsole($row, $console['mining_efficiency'], 'mining_efficiency');
        self::assertCount(1, $row->filter('[data-cost]'));

        $row = $this->row($crawler, 'metallurgy');
        self::assertSame('queued', $row->attr('data-state'));
        self::assertSame('Vorgemerkt: Stufe 1', $row->filter('[data-queued]')->text());
        self::assertSame('max', $this->row($crawler, 'basic_mining')->attr('data-state'));
        self::assertSame('locked', $this->row($crawler, 'astronomy')->attr('data-state'));

        $entries = $crawler->filter('[data-queue-entry]');
        self::assertSame(['mining_efficiency', 'metallurgy'], $entries->each(static fn (Crawler $e): ?string => $e->attr('data-queue-entry')));
        self::assertSame('3', $entries->eq(0)->filter('[data-level]')->text());
        self::assertSame('1', $entries->eq(1)->filter('[data-level]')->text());
        self::assertSame('2', $crawler->filter('[data-queue-used]')->text());
        self::assertSame('3', $crawler->filter('[data-queue-cap]')->text());
    }

    public function test_a_waiting_queue_entry_names_its_reason(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);
        $this->setResource(ResourceType::COAL, 0);
        $this->queued('mining_efficiency', 1);

        $blocker = $this->page()->filter('[data-queue-entry="mining_efficiency"] [data-blocker]')->text();

        self::assertStringStartsWith('wartet: Zu wenig Kohle für die Forschung: 50 nötig, 0 vorhanden', $blocker);
    }

    public function test_without_a_lab_every_research_is_locked_and_cannot_be_queued(): void
    {
        $crawler = $this->page();

        $row = $this->row($crawler, 'basic_mining');
        self::assertSame('locked', $row->attr('data-state'));
        self::assertStringContainsString('Forschungslabor', $row->filter('[data-blocker]')->text());
        self::assertStringContainsString('Forschungslabor', $row->filter('[data-queue-blocker]')->text());
        self::assertNotNull($row->filter('[data-enqueue] button')->attr('disabled'));
    }

    // --- AC2 ---------------------------------------------------------------

    public function test_start_runs_the_research_and_pays_its_cost(): void
    {
        $this->addLab(2);
        $iron = $this->amount(ResourceType::IRON_ORE);

        $this->client->submit($this->row($this->page(), 'basic_mining')->filter('[data-start]')->form());

        self::assertResponseRedirects('/research', 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Erfolg: Forschung gestartet: Grundlagen-Bergbau.', $crawler->filter('[data-flash="success"]')->text());
        $state = $this->snapshot();
        self::assertSame([['node_slug' => 'basic_mining', 'target_level' => 1, 'finished_at' => '2030-01-01 12:03:24']], $state['active']);
        self::assertSame($iron - 100, $this->amount(ResourceType::IRON_ORE));
        self::assertSame([], $state['queue']);
    }

    public function test_queue_while_busy_adds_an_entry_without_paying(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);
        $this->running('metallurgy', 1, 480);
        $before = $this->snapshot();

        $this->client->submit($this->row($this->page(), 'mining_efficiency')->filter('[data-enqueue]')->form());

        self::assertResponseRedirects('/research', 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Erfolg: Forschung vorgemerkt: Fördertechnik.', $crawler->filter('[data-flash="success"]')->text());
        $after = $this->snapshot();
        self::assertSame(['mining_efficiency'], array_column($after['queue'], 'node_slug'));
        self::assertSame($before['active'], $after['active']);
        self::assertSame($before['resources'], $after['resources']);
    }

    public function test_queue_while_idle_starts_the_research_at_once(): void
    {
        $this->addLab(1);
        $iron = $this->amount(ResourceType::IRON_ORE);

        $this->client->submit($this->row($this->page(), 'basic_mining')->filter('[data-enqueue]')->form());

        $crawler = $this->client->followRedirect();
        self::assertSame('Erfolg: Forschung gestartet: Grundlagen-Bergbau.', $crawler->filter('[data-flash="success"]')->text());
        $state = $this->snapshot();
        self::assertSame(['basic_mining'], array_column($state['active'], 'node_slug'));
        self::assertSame([], $state['queue']);
        self::assertSame($iron - 100, $this->amount(ResourceType::IRON_ORE));
    }

    public function test_remove_takes_out_exactly_the_chosen_entry(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);
        $this->running('metallurgy', 1, 480);
        $this->queued('mining_efficiency', 1);
        $this->queued('astronomy', 2);
        $this->queued('recycling', 3);
        $before = $this->snapshot();

        // Der mittlere Eintrag: weder "den ersten" noch "den letzten entfernen" besteht das.
        $this->client->submit($this->page()->filter('[data-queue-entry="astronomy"] [data-remove]')->form());

        self::assertResponseRedirects('/research', 303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Erfolg: Vormerkung entfernt.', $crawler->filter('[data-flash="success"]')->text());
        $after = $this->snapshot();
        self::assertSame(['mining_efficiency', 'recycling'], array_column($after['queue'], 'node_slug'));
        self::assertSame($before['active'], $after['active']);
        self::assertSame($before['resources'], $after['resources']);
    }

    // --- AC3 ---------------------------------------------------------------

    public function test_too_few_resources_shows_message_and_changes_nothing(): void
    {
        $this->addLab(1);
        $this->setResource(ResourceType::IRON_ORE, 99);

        $this->assertRejected(
            '/research/start',
            'basic_mining',
            'Zu wenig Eisenerz für die Forschung: 100 nötig, 99 vorhanden',
        );
    }

    public function test_cost_above_the_storage_limit_adds_the_hint_to_the_message(): void
    {
        $this->addLab(1);
        $this->setResource(ResourceType::IRON_ORE, 0);
        BulkShares::set($this->home(), [ResourceType::IRON_ORE->value => 0]);
        $this->em()->flush();

        $this->assertRejected('/research/start', 'basic_mining', 'Lagerplatz fehlt: Eisenerz');
    }

    public function test_locked_research_shows_message_and_changes_nothing(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);

        $this->assertRejected('/research/start', 'astronomy', 'braucht zuerst das Gebäude Hauptquartier auf Stufe 2');
    }

    public function test_start_while_another_research_runs_is_rejected(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);
        $this->running('metallurgy', 1, 480);

        $this->assertRejected('/research/start', 'mining_efficiency', 'Es läuft schon die Forschung Metallurgie');
    }

    /** @return iterable<string, array{string}> */
    public static function maxActions(): iterable
    {
        yield 'start' => ['/research/start'];
        yield 'queue' => ['/research/queue'];
    }

    #[DataProvider('maxActions')]
    public function test_max_level_is_rejected(string $url): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);

        $this->assertRejected($url, 'basic_mining', 'schon auf der höchsten Stufe 1');
    }

    public function test_queue_without_a_lab_is_rejected(): void
    {
        $this->assertRejected('/research/queue', 'basic_mining', 'fehlt ein fertiges Forschungslabor');
    }

    public function test_full_queue_is_rejected_and_the_buttons_are_disabled(): void
    {
        $this->addLab(1);
        $this->running('basic_mining', 1, 240);
        $this->queued('metallurgy', 1);
        $this->queued('astronomy', 2);
        $this->queued('recycling', 3);

        self::assertNotNull($this->row($this->page(), 'shipbuilding')->filter('[data-enqueue] button')->attr('disabled'));
        $this->assertRejected('/research/queue', 'shipbuilding', 'Warteschlange ist voll (3 Plätze)');
    }

    public function test_entry_of_another_player_cannot_be_removed(): void
    {
        $this->addLab(1);
        $demoId = (string) $this->player()->getId();
        $other = new Player(PlayerId::generate());
        $entry = new QueuedResearch(ResearchId::generate(), $other, 'metallurgy', 1, new DateTimeImmutable(self::NOW));
        $this->em()->persist($other);
        $this->em()->persist($entry);
        $this->em()->flush();
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', sprintf('/research/queue/%s/remove', $entry->getId()), ['_token' => $token]);

        self::assertResponseRedirects('/research', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('nicht in deiner Warteschlange', $crawler->filter('[data-flash="error"]')->text());
        self::assertSame($before, $this->snapshot());
        self::assertCount(1, $before['queue']);
        self::assertSame($demoId, (string) $this->player()->getId());
    }

    #[DataProvider('maxActions')]
    public function test_unknown_research_is_a_bad_request_and_changes_nothing(string $url): void
    {
        $this->addLab(1);
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', $url, ['_token' => $token, 'node' => 'gibt_es_nicht']);

        self::assertResponseStatusCodeSame(400);
        self::assertSame($before, $this->snapshot());
    }

    /** @return iterable<string, array{string}> */
    public static function actions(): iterable
    {
        yield 'start' => ['start'];
        yield 'queue' => ['queue'];
        yield 'remove' => ['remove'];
    }

    #[DataProvider('actions')]
    public function test_missing_or_wrong_csrf_token_is_forbidden_and_changes_nothing(string $action): void
    {
        // Jede Aktion wäre mit gültigem Token erfolgreich und würde den Zustand ändern.
        $this->addLab(1);
        $url = '/research/' . $action;
        if ($action === 'remove') {
            $this->running('metallurgy', 1, 480);
            $url = sprintf('/research/queue/%s/remove', $this->queued('astronomy', 1));
        }
        $this->token();
        $before = $this->snapshot();

        foreach ([[], ['_token' => 'falsch']] as $token) {
            $this->client->request('POST', $url, $token + ['node' => 'basic_mining']);
            self::assertResponseStatusCodeSame(403);
        }

        self::assertSame($before, $this->snapshot());
    }

    // --- AC4 ---------------------------------------------------------------

    public function test_navigation_leads_from_status_to_research_and_back(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertSame(['Status', 'Forschung', 'Schiffe', 'Galaxie', 'Handel', 'Kader', 'Sternentor'], $crawler->filter('[data-nav] a')->each(static fn (Crawler $a): string => $a->text()));
        self::assertSame('Status', $crawler->filter('[data-nav] a[aria-current="page"]')->text());

        $crawler = $this->client->click($crawler->filter('[data-nav]')->selectLink('Forschung')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('/research', $this->client->getRequest()->getPathInfo());
        self::assertSame('Forschung', $crawler->filter('[data-nav] a[aria-current="page"]')->text());

        $this->client->click($crawler->filter('[data-nav]')->selectLink('Status')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('/', $this->client->getRequest()->getPathInfo());
    }

    public function test_every_table_of_the_research_page_scrolls_in_its_own_box(): void
    {
        $crawler = $this->page();

        self::assertGreaterThan(0, $crawler->filter('table')->count());
        self::assertCount($crawler->filter('table')->count(), $crawler->filter('div.overflow-x-auto > table'));
    }

    // --- T-323: Karten unter 640 px -----------------------------------------

    public function test_narrow_screens_turn_the_table_into_one_bordered_card_per_research(): void
    {
        $crawler = $this->page();

        $table = $crawler->filter('[data-research]')->first()->closest('table');
        self::assertNotNull($table);
        self::assertContains('max-sm:block', $this->classes($table));
        self::assertContains('max-sm:block', $this->classes($table->filter('caption')));
        self::assertContains('max-sm:hidden', $this->classes($table->filter('thead')));
        self::assertContains('max-sm:block', $this->classes($table->filter('tbody')));

        $rows = $crawler->filter('tr[data-research]');
        self::assertCount(count(self::getContainer()->get(ResearchTree::class)->all()), $rows);
        $rows->each(function (Crawler $row): void {
            $slug = (string) $row->attr('data-research');
            foreach (['max-sm:block', 'max-sm:border', 'max-sm:border-line', 'max-sm:p-3'] as $class) {
                self::assertContains($class, $this->classes($row), $slug);
            }
            // Jede Zelle untereinander, sonst bleibt die Karte breiter als der Schirm.
            self::assertCount(5, $row->children(), $slug);
            $row->children()->each(fn (Crawler $cell) => self::assertContains('max-sm:block', $this->classes($cell), $slug));
        });
    }

    public function test_every_value_on_a_card_carries_its_column_name(): void
    {
        $this->addLab(1);

        $cells = $this->row($this->page(), 'metallurgy')->children();

        self::assertNotNull($cells->eq(1)->attr('data-level'));
        self::assertContains("max-sm:before:content-['Stufe:_']", $this->classes($cells->eq(1)));
        // Die Beschriftung muss an der Zelle mit dem passenden Wert hängen.
        self::assertCount(1, $cells->eq(2)->filter('[data-cost]'));
        self::assertContains("max-sm:before:content-['Kosten']", $this->classes($cells->eq(2)));
        self::assertCount(1, $cells->eq(3)->filter('[data-duration]'));
        self::assertContains("max-sm:before:content-['Dauer']", $this->classes($cells->eq(3)));
    }

    public function test_the_card_hides_cost_and_duration_only_when_there_is_no_plan(): void
    {
        $this->addLab(2);
        // Höchste Stufe ohne Angebot.
        $this->research('basic_mining', 1);
        // Laufend mit weiterer Stufe: das Angebot zum Vormerken bleibt sichtbar.
        $this->research('mining_efficiency', 1);
        $this->running('mining_efficiency', 2, 814);

        $crawler = $this->page();

        $this->assertCostAndDurationHidden(true, $this->row($crawler, 'basic_mining'));
        $this->assertCostAndDurationHidden(false, $this->row($crawler, 'mining_efficiency'));
        // Möglich und gesperrt: beide haben ein Angebot.
        $this->assertCostAndDurationHidden(false, $this->row($crawler, 'metallurgy'));
        $this->assertCostAndDurationHidden(false, $this->row($crawler, 'astronomy'));
    }

    public function test_the_card_hides_cost_and_duration_while_the_last_level_runs(): void
    {
        $this->addLab(1);
        // Nicht "max": wer nur nach dem Zustand ausblendet, lässt hier leere Beschriftungen stehen.
        $this->running('basic_mining', 1, 240);

        $row = $this->row($this->page(), 'basic_mining');

        self::assertSame('running', $row->attr('data-state'));
        $this->assertCostAndDurationHidden(true, $row);
    }

    public function test_the_card_layout_applies_below_640_px_only(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);

        $crawler = $this->page();

        $elements = $crawler->filter('table, table caption, table thead, table tbody, table tr, table th, table td');
        self::assertGreaterThan(0, $elements->count());
        $elements->each(function (Crawler $element): void {
            // Ohne Präfix würde die Klasse auch die Tabelle ab 640 px verändern.
            self::assertSame([], array_values(array_intersect(
                ['block', 'hidden', 'flex', 'grid', 'border', 'border-0', 'p-0', 'p-3', 'px-0', 'py-1'],
                $this->classes($element),
            )), $element->nodeName());
        });
    }

    public function test_lock_reasons_and_queue_stay_visible_on_narrow_screens(): void
    {
        $this->addLab(1);
        $this->research('basic_mining', 1);
        $this->running('metallurgy', 1, 480);
        $this->queued('mining_efficiency', 1);
        $this->setResource(ResourceType::COAL, 0);

        $crawler = $this->page();

        foreach ([
            '[data-research="astronomy"] [data-queue-blocker], [data-research="astronomy"] [data-blocker]',
            '[data-research="metallurgy"] [data-running]',
            '[data-research="mining_efficiency"] [data-queued]',
            '[data-research="basic_mining"] [data-blocker]',
            '[data-queue-entry="mining_efficiency"] [data-name]',
        ] as $selector) {
            $this->assertNotHidden($crawler, $selector);
        }

        // Den Wartegrund nennt die Warteschlange nur, wenn nichts läuft.
        $this->em()->getConnection()->executeStatement('DELETE FROM active_research');
        $this->em()->clear();
        $this->assertNotHidden($this->page(), '[data-queue-entry="mining_efficiency"] [data-blocker]');
    }

    // --- Helfer ------------------------------------------------------------

    /** @return list<string> */
    private function classes(Crawler $element): array
    {
        self::assertGreaterThan(0, $element->count());

        return preg_split('/\s+/', (string) $element->attr('class'), -1, PREG_SPLIT_NO_EMPTY);
    }

    private function assertNotHidden(Crawler $crawler, string $selector): void
    {
        $element = $crawler->filter($selector);
        self::assertGreaterThan(0, $element->count(), $selector);
        for ($node = $element->getNode(0); $node instanceof \DOMElement; $node = $node->parentNode) {
            $classes = explode(' ', $node->getAttribute('class'));
            self::assertNotContains('hidden', $classes, $selector);
            self::assertNotContains('max-sm:hidden', $classes, $selector);
        }
    }

    private function assertCostAndDurationHidden(bool $hidden, Crawler $row): void
    {
        $slug = (string) $row->attr('data-research');
        foreach ([2 => '[data-cost]', 3 => '[data-duration]'] as $index => $value) {
            $cell = $row->children()->eq($index);
            self::assertSame($hidden, $cell->filter($value)->count() === 0, $slug);
            self::assertSame($hidden, in_array('max-sm:hidden', $this->classes($cell), true), $slug);
        }
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/research');
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function row(Crawler $crawler, string $slug): Crawler
    {
        $row = $crawler->filter(sprintf('[data-research="%s"]', $slug));
        self::assertCount(1, $row, $slug);

        return $row;
    }

    /** @param array{level: int, costs: string, minutes: int} $choice */
    private function assertPlanEqualsConsole(Crawler $row, array $choice, string $slug): void
    {
        $level = $choice['level'];
        // T-343: Die Konsole nennt die Rohstoffe wie die Seite.
        self::assertSame(
            sprintf('Stufe %d: %s', $level, $choice['costs']),
            $row->filter(sprintf('[data-cost="%d"]', $level))->text(),
            $slug,
        );

        // Die Konsole rundet auf Minuten.
        $label = $row->filter(sprintf('[data-duration="%d"]', $level))->text();
        self::assertMatchesRegularExpression('/^(\d+ h ?)?(\d+ min ?)?(\d+ s)?$/', $label, $slug);
        $seconds = 0;
        foreach (['h' => 3600, 'min' => 60, 's' => 1] as $unit => $factor) {
            if (preg_match('/(\d+) ' . $unit . '\b/', $label, $match) === 1) {
                $seconds += (int) $match[1] * $factor;
            }
        }
        self::assertSame($choice['minutes'], (int) round($seconds / 60), $slug);
    }

    /**
     * Spielt die Konsole bis zur Forschungswahl. Gewählt wird eine abgelehnte Forschung, damit sich nichts ändert.
     *
     * @return array<string, array{level: int, costs: string, minutes: int}|null> `null` auf der höchsten Stufe
     */
    private function consoleChoices(string $menu, string $rejected, ?string &$output = null): array
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $before = $this->snapshot();
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs([$menu, (string) $this->home()->getId(), $this->nodeName($rejected), 'Beenden']);
        self::assertSame(0, $tester->execute([]));
        $output = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
        self::assertSame($before, $this->snapshot());

        $choices = [];
        foreach (self::getContainer()->get(ResearchTree::class)->all() as $node) {
            $pattern = '/\[\d+ *\] ' . preg_quote($node->name, '/') . ' (?:Stufe (\d+) \(([^)]*), (\d+) min\)|\[höchste Stufe \d+\])/u';
            if (preg_match($pattern, $output, $match) === 1) {
                $choices[$node->slug] = isset($match[1])
                    ? ['level' => (int) $match[1], 'costs' => $match[2], 'minutes' => (int) $match[3]]
                    : null;
            }
        }

        return $choices;
    }

    private function nodeName(string $slug): string
    {
        return self::getContainer()->get(ResearchTree::class)->get($slug)->name;
    }

    private function assertRejected(string $url, string $node, string $message): void
    {
        $token = $this->token();
        $before = $this->snapshot();

        $this->client->request('POST', $url, ['_token' => $token, 'node' => $node]);

        self::assertResponseRedirects('/research', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString($message, $crawler->filter('[data-flash="error"]')->text());
        self::assertCount(0, $crawler->filter('[data-flash="success"]'));
        self::assertSame($before, $this->snapshot());
    }

    /** Aus einem gerenderten Formular. Ohne Labor hat die Seite trotzdem Formulare. */
    private function token(): string
    {
        return (string) $this->page()->filter('input[name="_token"]')->first()->attr('value');
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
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

    private function addLab(int $level): void
    {
        $lab = new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, $level);
        $this->home()->addBuilding($lab);
        $this->em()->persist($lab);
        $this->em()->flush();
    }

    private function research(string $slug, int $level): void
    {
        $this->em()->persist(PlayerResearch::generate($this->player(), $slug, $level));
        $this->em()->flush();
    }

    private function running(string $slug, int $level, int $seconds): void
    {
        $now = new DateTimeImmutable(self::NOW);
        $this->em()->persist(ActiveResearch::generate(
            $this->player(),
            $slug,
            $level,
            $now,
            $now->modify(sprintf('+%d seconds', $seconds)),
        ));
        $this->em()->flush();
    }

    private function queued(string $slug, int $position): ResearchId
    {
        $id = ResearchId::generate();
        $this->em()->persist(new QueuedResearch($id, $this->player(), $slug, $position, new DateTimeImmutable(self::NOW)));
        $this->em()->flush();

        return $id;
    }

    private function setResource(ResourceType $type, int $amount): void
    {
        $this->home()->getResource($type)->setAmount($amount);
        $this->em()->flush();
    }

    private function amount(ResourceType $type): int
    {
        $this->em()->clear();

        return $this->home()->getResourceAmount($type);
    }

    /** @return array<string, mixed> */
    private function snapshot(): array
    {
        $this->em()->clear();
        $resources = [];
        foreach ($this->player()->getPlanets() as $planet) {
            foreach ($planet->getResources() as $resource) {
                $resources[$planet->getId() . ' ' . $resource->getType()->value] = $resource->getAmount();
            }
        }
        ksort($resources);
        $db = $this->em()->getConnection();

        return [
            'resources' => $resources,
            'active' => $db->fetchAllAssociative('SELECT node_slug, target_level, finished_at FROM active_research'),
            'queue' => $db->fetchAllAssociative('SELECT node_slug, position FROM research_queue ORDER BY position'),
            'levels' => $db->fetchAllAssociative('SELECT node_slug, level FROM player_research ORDER BY node_slug'),
        ];
    }
}
