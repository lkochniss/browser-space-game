<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Building\TwoCrews;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use App\GameState\ValueObject\PlayerStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-045: Statusseite. Die angezeigten Werte sind die des Status-Services.
 */
final class StatusPageTest extends WebTestCase
{
    use CountdownAssertion;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
    }

    public function test_page_shows_the_numbers_of_the_status_service(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(123);
        $newBuild = $this->building($planet, BuildingType::AGRI_DOME, 1, '2999-05-01 10:00:00');
        $upgrade = $this->building($planet, BuildingType::WATER_RECLAIMER, 2, '2999-05-02 10:00:00');
        $done = $this->building($planet, BuildingType::HUB, 3, '2000-01-01 00:00:00');
        $razed = $this->building($planet, BuildingType::COAL_MINE, 1, '2000-01-01 00:00:00');
        foreach ($planet->getBuildings() as $building) {
            if ((string) $building->getId() === $razed) {
                $building->startDemolition(new \DateTimeImmutable('2999-05-03 10:00:00 UTC'));
            }
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $status = $this->currentStatus();

        $this->assertPageMatches($crawler, $status);
        $view = $status->planets[0];
        $section = $crawler->filter(sprintf('[data-planet="%s"]', $view->id));
        self::assertSame('123', $section->filter('[data-resource="iron_ore"] [data-amount]')->text());
        self::assertSame('Eisenerz', $section->filter('[data-resource="iron_ore"] th')->text());
        self::assertSame(
            'Neubau fertig am 01.05.2999 12:00:00 CEST',
            $section->filter(sprintf('[data-building="%s"] [data-state]', $newBuild))->text(),
        );
        self::assertSame(
            'Ausbau fertig am 02.05.2999 12:00:00 CEST',
            $section->filter(sprintf('[data-building="%s"] [data-state]', $upgrade))->text(),
        );
        self::assertSame('fertig', $section->filter(sprintf('[data-building="%s"] [data-state]', $done))->text());
        self::assertSame(
            'Abriss bis 03.05.2999 12:00:00 CEST',
            $section->filter(sprintf('[data-building="%s"] [data-state]', $razed))->text(),
        );
        foreach ($view->storageLimits as $limit) {
            $cell = $section->filter(sprintf('[data-resource="%s"] [data-limit]', $limit->resource->value));
            if ($cell->count() > 0) {
                self::assertSame((string) $limit->limit, $cell->text(), $limit->resource->value);
            }
        }
        self::assertCount(1, $section->filter('[data-resource="iron_ore"] [data-limit]'));
        self::assertSame('3', $section->filter(sprintf('[data-building="%s"] [data-level]', $done))->text());
    }

    public function test_every_remaining_time_carries_the_seconds_of_the_server(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new \DateTimeImmutable('2030-01-01 12:00:00 UTC'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        // Jede Stelle hat einen eigenen Wert, eine vertauschte Quelle fällt auf.
        $newBuild = $this->building($planet, BuildingType::AGRI_DOME, 1, '2030-01-01 13:02:05');
        $upgrade = $this->building($planet, BuildingType::WATER_RECLAIMER, 2, '2030-01-01 12:00:59');
        $done = $this->building($planet, BuildingType::HUB, 3, '2029-01-01 00:00:00');
        // Bauende und Abrissende verschieden: beim Abriss zählt das Abrissende.
        $razed = $this->building($planet, BuildingType::COAL_MINE, 1, '2030-01-01 12:01:40');
        foreach ($planet->getBuildings() as $building) {
            if ((string) $building->getId() === $razed) {
                $building->startDemolition(new \DateTimeImmutable('2030-01-01 13:30:00 UTC'));
            }
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $crawler = $this->client->request('GET', '/');

        $row = static fn (string $id): Crawler => $crawler->filter(sprintf('[data-building="%s"]', $id));
        self::assertCountdown($row($newBuild), 3725, '1 h 2 min 5 s');
        self::assertCountdown($row($upgrade), 59, '59 s');
        self::assertCountdown($row($razed), 5400, '1 h 30 min');
        self::assertCount(0, $row($done)->filter('[data-remaining]'));
    }

    public function test_the_depot_row_carries_the_seconds_of_the_server(): void
    {
        $this->buildDepot($this->client->request('GET', '/'), StorageKind::WATER_TANK);
        $id = $this->depotIds()[0];
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(10);

        $crawler = $this->client->request('GET', '/');

        self::assertCountdown($this->job($crawler, StorageKind::WATER_TANK, $id), 20, '20 s');
        self::assertCountdown($crawler->filter(sprintf('[data-building="%s"]', $id)), 20, '20 s');
    }

    public function test_page_shows_every_planet_below_each_other(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $second = new Planet(\App\Planet\ValueObject\PlanetId::generate(), null, PlanetType::DESERT, PlanetSize::TINY);
        $player->claimPlanet($second);
        $em->persist($second);
        $em->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('[data-planet]'));
        $this->assertPageMatches($crawler, $this->currentStatus());
    }

    /** T-319: Heimat und Kolonie sind gleich groß und haben beide HQ L3. */
    public function test_slot_limit_of_home_and_colony_includes_hq_and_home_bonus(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $home = $player->getPlanets()->first();
        self::assertSame(PlanetSize::MEDIUM, $home->getSize());
        $homeId = (string) $home->getId();
        $colony = new Planet(\App\Planet\ValueObject\PlanetId::generate(), null, PlanetType::TERRAN, PlanetSize::MEDIUM);
        $player->claimPlanet($colony);
        $this->building($colony, BuildingType::HQ, 3, '2000-01-01 00:00:00');
        $em->persist($colony);
        $em->flush();
        $colonyId = (string) $colony->getId();
        $cap = fn (Crawler $page, string $id): string => $page
            ->filter(sprintf('[data-planet="%s"] [data-slots-cap]', $id))->text();

        $before = $this->client->request('GET', '/');
        self::assertSame('22', $cap($before, $homeId));
        self::assertSame('20', $cap($before, $colonyId));

        foreach ($this->currentStatus()->planets as $view) {
            self::assertSame($view->id === $homeId ? 22 : 20, $view->buildingSlotCap);
        }
        foreach ($em->getRepository(Building::class)->findBy(['type' => BuildingType::HQ]) as $hq) {
            $hq->setLevel(3);
        }
        $em->flush();
        $em->clear();

        self::assertSame('24', $cap($this->client->request('GET', '/'), $homeId));
    }

    public function test_page_without_a_game_shows_the_status_of_the_new_demo_player(): void
    {
        self::assertFalse(self::getContainer()->get(DemoSession::class)->findPlayer() !== null);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());
        self::assertGreaterThan(0, $crawler->filter('[data-building]')->count());
        $this->assertPageMatches($crawler, $this->currentStatus());
    }

    public function test_every_enum_case_has_a_label(): void
    {
        foreach ([...ResourceType::cases(), ...BuildingType::cases(), ...PlanetType::cases(), ...PlanetSize::cases()] as $case) {
            self::assertNotSame('', $case->getLabel());
        }
    }

    public function test_new_depot_is_shown_in_its_storage_row_and_can_be_cancelled(): void
    {
        $before = $this->client->request('GET', '/');
        $otherRows = $this->storageRows($before, StorageKind::WATER_TANK);

        $crawler = $this->buildDepot($before, StorageKind::WATER_TANK);
        $id = $this->depotIds()[0];

        $this->assertDepotJobs($crawler, StorageKind::WATER_TANK, [$id => [$this->capacity(StorageKind::WATER_TANK, 1), '30 s']]);
        self::assertStringContainsString('Ausbau läuft', $this->job($crawler, StorageKind::WATER_TANK, $id)->text());
        self::assertSame(
            (string) $this->capacity(StorageKind::WATER_TANK, 0),
            $crawler->filter('[data-storage="water_tank"] [data-capacity]')->text(),
        );
        self::assertSame($otherRows, $this->storageRows($crawler, StorageKind::WATER_TANK));

        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(10);
        $crawler = $this->client->request('GET', '/');
        $this->assertDepotJobs($crawler, StorageKind::WATER_TANK, [$id => [$this->capacity(StorageKind::WATER_TANK, 1), '20 s']]);

        $crawler = $this->cancelInStorageRow($crawler, StorageKind::WATER_TANK, $id);

        self::assertCount(0, $crawler->filter('[data-depot-job]'));
        self::assertSame([], $this->depotIds());
        self::assertSame($otherRows, $this->storageRows($crawler, StorageKind::WATER_TANK));
    }

    public function test_depot_upgrade_is_shown_at_the_new_kind_and_cancel_keeps_the_earlier_stage(): void
    {
        $this->buildDepot($this->client->request('GET', '/'), StorageKind::WATER_TANK);
        $id = $this->depotIds()[0];
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(86400);
        $before = $this->client->request('GET', '/');
        self::assertCount(0, $before->filter('[data-depot-job]'), 'finished depot');
        $otherRows = $this->storageRows($before, StorageKind::BULK);

        $form = $before->filter(sprintf('[data-building="%s"] [data-upgrade] form', $id))->form(['storage_kind' => 'bulk']);
        $this->client->submit($form);
        $crawler = $this->client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-depot-job]'));
        $job = $this->job($crawler, StorageKind::BULK, $id);
        self::assertStringContainsString('Ausbau läuft', $job->text());
        self::assertSame((string) $this->capacity(StorageKind::BULK, 1), $job->filter('[data-capacity-after]')->text());
        self::assertNotSame('', $job->filter('[data-remaining]')->text());
        self::assertSame($otherRows, $this->storageRows($crawler, StorageKind::BULK));

        $crawler = $this->cancelInStorageRow($crawler, StorageKind::BULK, $id);

        self::assertCount(0, $crawler->filter('[data-depot-job]'));
        self::assertSame([$id], $this->depotIds());
        self::assertSame(
            (string) $this->capacity(StorageKind::WATER_TANK, 1),
            $crawler->filter('[data-storage="water_tank"] [data-capacity]')->text(),
        );
        self::assertSame(
            (string) $this->capacity(StorageKind::BULK, 0),
            $crawler->filter('[data-storage="bulk"] [data-capacity]')->text(),
        );
    }

    public function test_every_running_depot_job_appears_at_its_storage_kind(): void
    {
        $this->client->request('GET', '/');
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);
        $planet = $player->getPlanets()->first();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(1000);
        $planet->getResource(ResourceType::COAL)->setAmount(1000);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $clock = self::getContainer()->get(AdjustableClock::class);

        TwoCrews::give(self::getContainer()->get(EntityManagerInterface::class), $player);
        $crawler = $this->buildDepot($this->client->request('GET', '/'), StorageKind::BULK);
        $first = $this->depotIds()[0];
        $clock->advanceSeconds(5);
        $crawler = $this->buildDepot($crawler, StorageKind::WATER_TANK);
        $water = array_values(array_diff($this->depotIds(), [$first]))[0];
        $clock->advanceSeconds(5);
        // T-365: Ein dritter laufender Bau kommt nur noch aus alten Spielständen.
        $third = Building::createNewBuilding(BuildingType::DEPOT, StorageKind::BULK);
        $third->setFinishedAt($clock->now()->modify('+30 seconds'));
        self::getContainer()->get(DemoSession::class)->findPlayer()->getPlanets()->first()->addBuilding($third, $clock->now());
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $crawler = $this->client->request('GET', '/');
        $second = array_values(array_diff($this->depotIds(), [$first, $water]))[0];

        self::assertCount(3, $crawler->filter('[data-depot-job]'));
        $this->assertDepotJobs($crawler, StorageKind::BULK, [
            $first => [$this->capacity(StorageKind::BULK, 1), '20 s'],
            $second => [$this->capacity(StorageKind::BULK, 2), '30 s'],
        ]);
        $this->assertDepotJobs($crawler, StorageKind::WATER_TANK, [
            $water => [$this->capacity(StorageKind::WATER_TANK, 1), '25 s'],
        ]);

        $crawler = $this->cancelInStorageRow($crawler, StorageKind::BULK, $first);

        self::assertCount(2, $crawler->filter('[data-depot-job]'));
        $this->assertDepotJobs($crawler, StorageKind::BULK, [$second => [$this->capacity(StorageKind::BULK, 1), '30 s']]);
        $this->assertDepotJobs($crawler, StorageKind::WATER_TANK, [
            $water => [$this->capacity(StorageKind::WATER_TANK, 1), '25 s'],
        ]);
    }

    public function test_finished_and_demolishing_depots_show_no_job(): void
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $this->building($planet, BuildingType::DEPOT, 1, '2000-01-01 00:00:00');
        // Fertigstellung in der Zukunft, damit allein der Abriss den Hinweis unterdrückt.
        $razed = $this->building($planet, BuildingType::DEPOT, 1, '2999-05-01 10:00:00');
        foreach ($planet->getBuildings() as $building) {
            if ((string) $building->getId() === $razed) {
                $building->startDemolition(new \DateTimeImmutable('2999-05-03 10:00:00 UTC'));
            }
        }
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('[data-building] [data-name]')->reduce(
            static fn (Crawler $name): bool => $name->text() === BuildingType::DEPOT->getLabel(),
        ));
        self::assertCount(0, $crawler->filter('[data-depot-job]'));
    }

    private function buildDepot(Crawler $crawler, StorageKind $kind): Crawler
    {
        $this->client->submit($crawler->filter('[data-option="depot"] form')->form(['storage_kind' => $kind->value]));
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('[data-flash="success"]'), $crawler->filter('[data-flash]')->text(''));

        return $crawler;
    }

    private function cancelInStorageRow(Crawler $crawler, StorageKind $kind, string $id): Crawler
    {
        $form = $this->job($crawler, $kind, $id)->filter('[data-cancel]');
        self::assertSame('Abbrechen', trim($form->filter('button')->text()));
        // Gleiche Aktion wie in der Gebäudetabelle: dieselbe Route für dieses Gebäude.
        self::assertStringEndsWith(sprintf('/buildings/%s/cancel', $id), (string) $form->attr('action'));
        $inBuildingTable = $crawler->filter(sprintf('[data-building="%s"] form[data-cancel]', $id));
        if ($inBuildingTable->count() > 0) {
            self::assertSame($inBuildingTable->attr('action'), $form->attr('action'));
        }
        $this->client->submit($form->form());
        self::assertResponseRedirects('/', 303);
        $crawler = $this->client->followRedirect();
        self::assertCount(1, $crawler->filter('[data-flash="success"]'));

        return $crawler;
    }

    private function job(Crawler $crawler, StorageKind $kind, string $id): Crawler
    {
        $job = $crawler->filter(sprintf('[data-storage="%s"] [data-depot-job="%s"]', $kind->value, $id));
        self::assertCount(1, $job, $kind->value);

        return $job;
    }

    /** @param array<string, array{int, string}> $expected Auftrag => [Platz danach, Restzeit] */
    private function assertDepotJobs(Crawler $crawler, StorageKind $kind, array $expected): void
    {
        $actual = [];
        $crawler->filter(sprintf('[data-storage="%s"] [data-depot-job]', $kind->value))->each(
            static function (Crawler $job) use (&$actual): void {
                $actual[(string) $job->attr('data-depot-job')] = [
                    (int) $job->filter('[data-capacity-after]')->text(),
                    $job->filter('[data-remaining]')->text(),
                ];
            },
        );
        self::assertSame($expected, $actual, $kind->value);
    }

    /** @return array<string, string> Zeilen aller anderen Lagerarten als HTML, ohne den Bestand (Baukosten ändern ihn) */
    private function storageRows(Crawler $crawler, StorageKind $without): array
    {
        $rows = [];
        foreach (StorageKind::cases() as $kind) {
            if ($kind !== $without) {
                $html = $crawler->filter(sprintf('[data-storage="%s"]', $kind->value))->outerHtml();
                $rows[$kind->value] = (string) preg_replace('~<td data-used>\d+</td>~', '', $html);
            }
        }

        return $rows;
    }

    /** Grundlager plus Beitrag der anderen Gebäude (z. B. Hub), plus die Depot-Stufen. */
    private function capacity(StorageKind $kind, int $depotLevels): int
    {
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);
        $volume = $kind->getBaseVolume();
        foreach ($player->getPlanets()->first()->getBuildings() as $building) {
            if ($building->getType() !== BuildingType::DEPOT) {
                $volume += $building->getBuiltStorageVolume($kind);
            }
        }

        return $volume + $depotLevels * BuildingType::DEPOT_VOLUME_PER_LEVEL;
    }

    /** @return list<string> */
    private function depotIds(): array
    {
        $ids = [];
        foreach ($this->currentStatus()->planets[0]->buildings as $building) {
            if ($building->type === BuildingType::DEPOT) {
                $ids[] = (string) $building->id;
            }
        }

        return $ids;
    }

    private function building(Planet $planet, BuildingType $type, int $level, string $finishedAt): string
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt(new \DateTimeImmutable($finishedAt . ' UTC'));
        $planet->addBuilding($building, new \DateTimeImmutable('2000-01-01 00:00:00'));

        return (string) $building->getId();
    }

    private function currentStatus(): PlayerStatus
    {
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $player = self::getContainer()->get(DemoSession::class)->findPlayer();
        self::assertNotNull($player);

        return self::getContainer()->get(PlayerStatusService::class)->getStatus($player->getId());
    }

    private function assertPageMatches(Crawler $crawler, PlayerStatus $status): void
    {
        self::assertSame((string) $status->planetsUsed, $crawler->filter('[data-planets-used]')->text());
        self::assertSame((string) $status->planetCap, $crawler->filter('[data-planet-cap]')->text());

        foreach ($status->planets as $planet) {
            $section = $crawler->filter(sprintf('[data-planet="%s"]', $planet->id));
            self::assertCount(1, $section);

            foreach ([
                'population-total' => $planet->populationTotal,
                'population-cap' => $planet->populationCap,
                'population-assigned' => $planet->populationAssigned,
                'power-produced' => $planet->powerProduced,
                'power-consumed' => $planet->powerConsumed,
                'running-used' => $planet->buildsRunning,
                'running-cap' => $planet->buildsRunningCap,
                'queue-used' => count($planet->buildQueue),
                'queue-cap' => $planet->buildQueueCap,
                'slots-used' => $planet->buildingSlotsUsed,
                'slots-cap' => $planet->buildingSlotCap,
            ] as $name => $value) {
                self::assertSame((string) $value, $section->filter("[data-$name]")->text(), $name);
            }

            foreach ($planet->resources as $type => $amount) {
                self::assertSame((string) $amount, $section->filter("[data-resource=\"$type\"] [data-amount]")->text(), $type);
            }
            foreach ($planet->storages as $storage) {
                $row = $section->filter(sprintf('[data-storage="%s"]', $storage->kind->value));
                self::assertSame((string) $storage->used, $row->filter('[data-used]')->text());
                self::assertSame((string) $storage->capacity, $row->filter('[data-capacity]')->text());
            }
            self::assertCount(count($planet->buildings), $section->filter('[data-building]'));
            foreach ($planet->buildings as $building) {
                $row = $section->filter(sprintf('[data-building="%s"]', $building->id));
                self::assertSame($building->type->getLabel(), $row->filter('[data-name]')->text());
                self::assertSame((string) $building->level, $row->filter('[data-level]')->text());
            }
        }
    }
}
