<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use PHPUnit\Framework\TestCase;

/**
 * T-381: Kostet ein Schritt mehr Erz, als das ganze Schüttgutlager fasst, stellte das Skript dieselben Anteile immer
 * wieder ein: 400 wirkungslose Aktionen je Tick, ein Spiellauf wurde nicht fertig.
 */
final class ScriptPlayerBulkStoreTest extends TestCase
{
    private Game $game;

    private HoppingPlayer $player;

    protected function setUp(): void
    {
        $this->game = new Game(1);
        $this->player = new class($this->game, new Journal($this->game, Scenario::BY_HAND), Scenario::BY_HAND) extends HoppingPlayer {
            /** @param array<string, int> $cost */
            public function split(Planet $planet, array $cost): ?string
            {
                return $this->splitBulk($planet, $cost);
            }
        };
    }

    protected function tearDown(): void
    {
        mt_srand();
    }

    public function testMoreThanTheBulkStoreHoldsIsNotAMatterOfShares(): void
    {
        $home = $this->game->home();
        $shares = $home->getBulkShares();
        $tooMuch = $home->getStorageCapacityQuantity(ResourceType::IRON_ORE, $this->game->now()) + 1;

        self::assertNull($this->player->split($home, [ResourceType::IRON_ORE->value => $tooMuch]));
        self::assertSame($shares, $this->game->home()->getBulkShares());
    }

    public function testTheWholeBulkStoreCanBeGivenToOneOre(): void
    {
        $full = $this->game->home()->getStorageCapacityQuantity(ResourceType::IRON_ORE, $this->game->now());

        self::assertSame('acted', $this->player->split($this->game->home(), [ResourceType::IRON_ORE->value => $full]));
        self::assertSame($full, $this->game->home()->getStorageLimitQuantity(ResourceType::IRON_ORE, $this->game->now()));
    }
}
