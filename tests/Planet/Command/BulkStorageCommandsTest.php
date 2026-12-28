<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\DiscardStockCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Exception\InvalidBulkSharesException;
use App\Planet\Exception\InvalidDiscardAmountException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Exception\InsufficientStockException;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-357: Schüttgutlager aufteilen und Bestand abwerfen. */
final class BulkStorageCommandsTest extends IntegrationTestCase
{
    private PlayerId $playerId;
    private PlanetId $planetId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->playerId, $this->planetId] = [PlayerId::generate(), PlanetId::generate()];
        $this->dispatch(new ClaimStartPlanetCommand($this->playerId, $this->planetId));
    }

    public function test_all_shares_change_in_one_step_and_left_out_resources_get_nothing(): void
    {
        $this->dispatch(new SetBulkSharesCommand($this->playerId, $this->planetId, ['iron_ore' => 70, 'coal' => 30]));

        self::assertSame(['iron_ore' => 70, 'coal' => 30], array_filter($this->planet()->getBulkShares()));
        self::assertSame(600, $this->planet()->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{array<string, int>}> */
    public static function invalidShares(): iterable
    {
        yield '99' => [['iron_ore' => 99]];
        yield '101' => [['iron_ore' => 51, 'coal' => 50]];
        yield 'negativ' => [['iron_ore' => 101, 'coal' => -1]];
        yield 'über 100' => [['iron_ore' => 101]];
        yield 'kein Schüttgut' => [['iron_ore' => 50, 'water' => 50]];
        yield 'unbekannt' => [['iron_ore' => 50, 'gold' => 50]];
        yield 'leer' => [[]];
    }

    /** @param array<string, int> $shares */
    #[DataProvider('invalidShares')]
    public function test_invalid_shares_are_refused_and_change_nothing(array $shares): void
    {
        $this->assertRefused(InvalidBulkSharesException::class, new SetBulkSharesCommand($this->playerId, $this->planetId, $shares));
    }

    public function test_foreign_planets_are_refused(): void
    {
        $stranger = PlayerId::generate();
        $this->dispatch(new ClaimStartPlanetCommand($stranger, PlanetId::generate()));

        $this->assertRefused(PlanetNotFoundException::class, new SetBulkSharesCommand($stranger, $this->planetId, ['iron_ore' => 100]));
        $this->assertRefused(PlanetNotFoundException::class, new DiscardStockCommand($stranger, $this->planetId, ResourceType::IRON_ORE, 1));
    }

    public function test_discarding_takes_exactly_the_amount_in_any_storage_and_gives_nothing_back(): void
    {
        $before = $this->stocks();

        $this->dispatch(new DiscardStockCommand($this->playerId, $this->planetId, ResourceType::IRON_ORE, 600));
        $this->dispatch(new DiscardStockCommand($this->playerId, $this->planetId, ResourceType::WATER, 50));

        self::assertSame([...$before, 'iron_ore' => 0, 'water' => 1900], $this->stocks());
    }

    public function test_invalid_amounts_are_refused_and_change_nothing(): void
    {
        foreach ([0 => InvalidDiscardAmountException::class, -5 => InvalidDiscardAmountException::class, 601 => InsufficientStockException::class] as $amount => $exception) {
            $this->assertRefused($exception, new DiscardStockCommand($this->playerId, $this->planetId, ResourceType::IRON_ORE, $amount));
        }
    }

    /**
     * @param class-string<DomainException> $exception
     * @param CommandInterface<mixed> $command
     */
    private function assertRefused(string $exception, CommandInterface $command): void
    {
        $before = [$this->planet()->getBulkShares(), $this->stocks()];
        try {
            $this->dispatch($command);
            self::fail('Die Aktion muss abgelehnt werden');
        } catch (DomainException $e) {
            self::assertInstanceOf($exception, $e);
        }
        self::assertSame($before, [$this->planet()->getBulkShares(), $this->stocks()]);
    }

    /** @param CommandInterface<mixed> $command */
    private function dispatch(CommandInterface $command): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function planet(): Planet
    {
        $this->em->clear();

        return $this->em->find(Planet::class, $this->planetId) ?? self::fail('Planet fehlt');
    }

    /** @return array<string, int> */
    private function stocks(): array
    {
        $stocks = [];
        foreach ($this->planet()->getResources() as $stock) {
            $stocks[$stock->getType()->value] = $stock->getAmount();
        }
        ksort($stocks);

        return $stocks;
    }
}
