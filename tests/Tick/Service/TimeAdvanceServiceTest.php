<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\Service\AdjustableClock;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Tick\Service\TimeAdvanceService;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use App\Tick\ValueObject\TimeAdvanceResult;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeAdvanceServiceTest extends TestCase
{
    private const START = '2030-01-01 00:00:00';

    public function test_advance_starts_the_ticks_before_the_clock_moves_and_processes_up_to_the_new_time(): void
    {
        $clock = new AdjustableClock(new DateTimeImmutable(self::START));
        $player = new Player(PlayerId::generate());
        $calls = [];

        $store = $this->createMock(WorldTickStore::class);
        $store->expects(self::once())->method('start')->willReturnCallback(
            static function (DateTimeImmutable $now) use (&$calls): void {
                $calls[] = 'start ' . $now->format('H:i');
            },
        );
        $expected = new TimeAdvanceResult($clock->now(), 1, 2, 3, 4, 5, 6, 7);
        $ticks = $this->createMock(WorldTickService::class);
        $ticks->expects(self::once())->method('advanceTo')->willReturnCallback(
            static function (DateTimeImmutable $now, PlayerId $id) use (&$calls, $player, $expected): TimeAdvanceResult {
                self::assertSame($player->getId(), $id);
                $calls[] = 'advanceTo ' . $now->format('H:i');

                return $expected;
            },
        );

        $service = new TimeAdvanceService($clock, $this->players($player), $store, $ticks);

        self::assertSame($expected, $service->advance($player->getId(), 3600));
        self::assertSame(['start 00:00', 'advanceTo 01:00'], $calls);
    }

    public function test_advance_for_unknown_player_changes_nothing(): void
    {
        $this->expectException(PlayerNotFoundException::class);
        $this->rejectedAdvance(null, 3600);
    }

    #[DataProvider('rejectedSeconds')]
    public function test_rejected_seconds_change_nothing(int $seconds): void
    {
        $this->expectException(InvalidTimeAdvanceException::class);
        // Der Spieler existiert: nur die Sekunden sind der Ablehnungsgrund.
        $this->rejectedAdvance(new Player(PlayerId::generate()), $seconds);
    }

    /** @return iterable<string, array{int}> */
    public static function rejectedSeconds(): iterable
    {
        yield 'zero' => [0];
        yield 'minus one' => [-1];
        yield 'minus one hour' => [-3600];
        yield 'one second over seven days' => [604_801];
        yield 'maximum' => [PHP_INT_MAX];
    }

    private function rejectedAdvance(?Player $player, int $seconds): void
    {
        $clock = new AdjustableClock(new DateTimeImmutable(self::START));
        $store = $this->createMock(WorldTickStore::class);
        $store->expects(self::never())->method(self::anything());
        $ticks = $this->createMock(WorldTickService::class);
        $ticks->expects(self::never())->method(self::anything());

        try {
            (new TimeAdvanceService($clock, $this->players($player), $store, $ticks))->advance(PlayerId::generate(), $seconds);
        } finally {
            self::assertEquals(new DateTimeImmutable(self::START), $clock->now());
        }
    }

    private function players(?Player $player): PlayerRepository
    {
        $players = $this->createMock(PlayerRepository::class);
        $players->method('find')->willReturn($player);

        return $players;
    }
}
