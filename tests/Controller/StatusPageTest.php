<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use App\GameState\ValueObject\PlayerStatus;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-045: Statusseite. Die angezeigten Werte sind die des Status-Services.
 */
final class StatusPageTest extends WebTestCase
{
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
                'queue-used' => $planet->buildQueueUsed,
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
