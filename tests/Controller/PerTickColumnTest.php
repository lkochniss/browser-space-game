<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Tick\Service\TimeAdvanceService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * T-310: Spalte "je Tick" auf der Statusseite.
 */
final class PerTickColumnTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
    }

    public function test_the_column_shows_what_the_executed_tick_adds_to_the_stock_column(): void
    {
        $planet = $this->planet();
        foreach ([
            [BuildingType::HUB, 10],
            [BuildingType::IRON_MINE, 3],
            [BuildingType::COAL_MINE, 1],
            [BuildingType::IRON_SMELTER, 1],
            [BuildingType::WATER_RECLAIMER, 2],
            [BuildingType::ALUMINUM_REFINERY, 1],
        ] as [$type, $level]) {
            $this->addBuilding($planet, $type, $level);
        }
        $planet->ensureResource(ResourceType::ALUMINUM_ORE)->setAmount(100);
        $playerId = $this->save();

        $crawler = $this->client->request('GET', '/');
        self::assertSelectorTextContains('[data-planet] table thead', 'je Tick');
        $before = $this->column('[data-amount]');
        $perTick = $this->column('[data-per-tick]');

        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, 900);
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->client->request('GET', '/');
        $after = $this->column('[data-amount]');

        // Neues Produkt ohne Bestandszeile steht schon vorher in der Tabelle.
        self::assertSame('0', $before['aluminum_bar']);
        self::assertStringStartsWith('+', $perTick['aluminum_bar']);
        self::assertStringStartsWith('+', $perTick['iron_bar']);
        self::assertStringStartsWith('-', $perTick['food']);
        foreach ($after as $type => $amount) {
            self::assertSame((int) $amount - (int) ($before[$type] ?? 0), (int) $perTick[$type], $type);
        }
        self::assertSame(array_keys($after), array_keys($perTick));
    }

    public function test_reasons_and_consumption_are_written_as_text(): void
    {
        $planet = $this->planet();
        $this->addBuilding($planet, BuildingType::HUB, 10);
        $this->addBuilding($planet, BuildingType::ATMOSPHERIC_PROCESSOR, 1);
        $this->addBuilding($planet, BuildingType::IRON_MINE, 1);
        $planet->setStorageLimitPercent(ResourceType::OXYGEN, 0);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);
        // Schüttgutlager bis zum Rand: Eisenerz liegt unter seiner Grenze und hat doch keinen Platz.
        $coal = $planet->ensureResource(ResourceType::COAL);
        $now = self::getContainer()->get(AdjustableClock::class)->now();
        $coal->setAmount($coal->getAmount() + $planet->physicalRoom(ResourceType::COAL, $now));
        $this->save();

        $crawler = $this->client->request('GET', '/');

        $oxygen = '[data-resource="oxygen"] ';
        self::assertSelectorTextSame($oxygen . '[data-per-tick]', '0');
        self::assertSelectorTextSame($oxygen . '[data-pause="limit_reached"]', 'Grenze erreicht');
        self::assertCount(0, $crawler->filter($oxygen . '[data-consumption]'));

        $iron = '[data-resource="iron_ore"] ';
        self::assertSelectorTextSame($iron . '[data-per-tick]', '0');
        self::assertSelectorTextSame($iron . '[data-pause="storage_full"]', 'Lager voll');

        $food = '[data-resource="food"] ';
        self::assertStringStartsWith('-', $crawler->filter($food . '[data-per-tick]')->text());
        self::assertSelectorTextSame($food . '[data-consumption]', 'Verbrauch');
        self::assertCount(0, $crawler->filter($food . '[data-pause]'));
    }

    public function test_loading_the_page_twice_changes_no_stock(): void
    {
        $planet = $this->planet();
        $this->addBuilding($planet, BuildingType::IRON_MINE, 3);
        $this->save();

        $this->client->request('GET', '/');
        $first = [$this->column('[data-amount]'), $this->column('[data-per-tick]')];
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->client->request('GET', '/');

        self::assertSame($first, [$this->column('[data-amount]'), $this->column('[data-per-tick]')]);
        self::assertNotSame('0', $first[1]['iron_ore']);
    }

    /** T-271: Der Prozentwert steht nur bei Mangel da, und die Vorschau rechnet mit ihm. */
    public function test_a_labour_shortage_shows_the_percentage_and_halves_the_preview(): void
    {
        $planet = $this->planet();
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->addBuilding($planet, BuildingType::HUB, 10);
        $this->save();
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('[data-workforce-low]'));

        // Bedarf: Eisenmine 5, Kohlemine 95. Die geschenkten Startgebäude zählen nicht. Da sind die 50 vom Start.
        $this->addBuilding($this->planet(), BuildingType::IRON_MINE, 1);
        $this->addBuilding($this->planet(), BuildingType::COAL_MINE, 19);
        $playerId = $this->save();
        $this->client->request('GET', '/');
        self::assertSelectorTextSame(
            '[data-workforce-low]',
            'Arbeitermangel: Förderung und Verarbeitung bei 50 % (50 von 100 Arbeitern)',
        );
        self::assertSame('+45', $this->column('[data-per-tick]')['iron_ore']);

        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, 900);
        self::assertSame(45, $this->planet()->getResourceAmount(ResourceType::IRON_ORE));
    }

    private function planet(): Planet
    {
        return self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
    }

    private function addBuilding(Planet $planet, BuildingType $type, int $level): void
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt(new \DateTimeImmutable('2000-01-01'));
        $planet->addBuilding($building, self::getContainer()->get(AdjustableClock::class)->now());
    }

    private function save(): \App\Player\ValueObject\PlayerId
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        $em->clear();

        return self::getContainer()->get(DemoSession::class)->findPlayer()->getId();
    }

    /** @return array<string, string> Rohstoff => Zelltext */
    private function column(string $selector): array
    {
        $cells = [];
        foreach ($this->client->getCrawler()->filter('[data-resource]') as $row) {
            $crawler = new \Symfony\Component\DomCrawler\Crawler($row);
            $cells[$crawler->attr('data-resource')] = $crawler->filter($selector)->text();
        }

        return $cells;
    }
}
