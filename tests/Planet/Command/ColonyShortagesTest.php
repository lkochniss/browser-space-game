<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\GalaxyOverviewService;
use App\GameState\Service\RefusalText;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\ColonyWorld;
use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-384: Die Ablehnung nennt alles, was fehlt, und prüft die Mengen, die die Galaxie vorher zeigt.
 */
final class ColonyShortagesTest extends IntegrationTestCase
{
    use ColonyWorld;

    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    public function test_every_missing_good_is_named_with_demand_and_stock(): void
    {
        $target = $this->freePlanet($this->home, PlanetType::VOLCANIC);
        $ship = $this->colonyShip($this->home);
        $this->setStocks($this->home, ['water' => 10, 'food' => 20, 'oxygen' => 5000, 'iron_ore' => 900, 'coal' => 3]);

        $refusal = $this->refusalOf($ship, $target);

        self::assertInstanceOf(InsufficientColonyProvisionsException::class, $refusal);
        self::assertEqualsCanonicalizing(
            [[ResourceType::WATER, 2496, 10], [ResourceType::FOOD, 2304, 20], [ResourceType::COAL, 25, 3]],
            $refusal->shortages,
        );
        $text = self::getContainer()->get(RefusalText::class)->for($refusal);
        foreach (['Wasser 2496 nötig, 10 vorhanden', 'Nahrung 2304 nötig, 20 vorhanden', 'Kohle 25 nötig, 3 vorhanden'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringNotContainsString('Eisenerz', $text);
        self::assertStringNotContainsString('Sauerstoff 1920', $text);
    }

    public function test_two_missing_goods_above_the_storage_come_with_the_storage_hint(): void
    {
        $target = $this->freePlanet($this->home, PlanetType::DESERT);
        $ship = $this->colonyShip($this->home);
        $this->setStocks($this->home, ['water' => 100, 'food' => 200, 'oxygen' => 5000, 'iron_ore' => 900, 'coal' => 90]);

        $text = self::getContainer()->get(RefusalText::class)->for($this->refusalOf($ship, $target));

        self::assertStringContainsString('Wasser 2880 nötig, 100 vorhanden', $text);
        self::assertStringContainsString('Nahrung 2880 nötig, 200 vorhanden', $text);
        self::assertMatchesRegularExpression('/Lager ist zu klein: [^.]*Wasser, nötig sind 2880/', $text);
        self::assertMatchesRegularExpression('/Lager ist zu klein: [^.]*Nahrung, nötig sind 2880/', $text);
    }

    public function test_only_the_tank_is_short_when_the_provisions_are_aboard(): void
    {
        $target = $this->freePlanet($this->home, PlanetType::TERRAN);
        $ship = $this->colonyShip($this->home, fuelled: false);
        foreach (self::TERRAN_DEMAND as $resource => $amount) {
            self::getContainer()->get(StockLedger::class)->grantColonySupplies($ship, ResourceType::from($resource), $amount);
        }
        $this->setStocks($this->home, ['water' => 0, 'food' => 0, 'oxygen' => 0, 'iron_ore' => 0, 'coal' => 0]);

        $refusal = $this->refusalOf($ship, $target);

        self::assertInstanceOf(InsufficientShipSuppliesException::class, $refusal);
        self::assertArrayHasKey('water', $refusal->missing);
        self::assertArrayNotHasKey('iron_ore', $refusal->missing);
    }

    /** @return iterable<string, array{PlanetType|null, array<string, int>}> NULL: Ruine */
    public static function targets(): iterable
    {
        yield 'terran' => [PlanetType::TERRAN, self::TERRAN_DEMAND];
        yield 'desert' => [PlanetType::DESERT, self::DESERT_DEMAND];
        yield 'ruin' => [null, self::TERRAN_DEMAND];
    }

    /**
     * Bei vollem Tank ist die gezeigte Menge genau die geprüfte: eins weniger lehnt ab, genau so viel startet.
     *
     * @param array<string, int> $expected
     */
    #[DataProvider('targets')]
    public function test_the_shown_amounts_are_the_checked_amounts(?PlanetType $type, array $expected): void
    {
        $target = $type === null ? $this->ruin($this->home) : $this->freePlanet($this->home, $type);
        $shown = [];
        foreach (self::getContainer()->get(GalaxyOverviewService::class)->colonyDemand($this->player, $target) as $item) {
            $shown[$item->resource] = $item->required;
        }
        $byLabel = [];
        foreach ($expected as $resource => $amount) {
            $byLabel[ResourceType::from($resource)->getLabel()] = $amount;
        }
        self::assertEquals($byLabel, $shown);

        $ship = $this->colonyShip($this->home);
        $this->setStocks($this->home, array_map(static fn (int $amount): int => $amount - 1, $expected));
        $refusal = $this->refusalOf($ship, $target);
        self::assertInstanceOf(InsufficientColonyProvisionsException::class, $refusal);
        $checked = [];
        foreach ($refusal->shortages as [$resource, $required]) {
            $checked[$resource->getLabel()] = $required;
        }
        self::assertEquals($byLabel, $checked);

        $this->home = $this->fresh($this->home);
        $this->setStocks($this->home, $expected);
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        foreach (array_keys($expected) as $resource) {
            self::assertSame(0, $this->fresh($this->home)->getResourceAmount(ResourceType::from($resource)), $resource);
        }
    }

    private function refusalOf(Ship $ship, Planet $target): DomainException
    {
        try {
            self::getContainer()->get(CommandBusInterface::class)
                ->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        } catch (DomainException $e) {
            return $e;
        }
        self::fail('Keine Ablehnung');
    }
}
