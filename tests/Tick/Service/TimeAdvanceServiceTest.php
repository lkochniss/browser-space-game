<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\Interface\AdvanceableClockInterface;
use App\Common\Service\AdjustableClock;
use App\Crew\Service\CrewTrainingCompletionService;
use App\Discovery\Service\TelescopeDiscoveryService;
use App\Fleet\Service\FleetArrivalService;
use App\GameState\Model\GameState;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Service\ResearchCompletionService;
use App\Ship\Service\SalvageProcessor;
use App\Tick\Engine\TickEngine;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimeAdvanceServiceTest extends TestCase
{
    public function test_advance_runs_tick_engine_and_global_services_in_order_and_returns_their_counters(): void
    {
        $start = new DateTimeImmutable('2030-01-01 00:00:00');
        $later = $start->modify('+3600 seconds');
        $clock = new AdjustableClock($start);
        $player = new Player(PlayerId::generate());
        $calls = [];

        $players = $this->createMock(PlayerRepository::class);
        $players->method('find')->willReturn($player);

        $engine = $this->createMock(TickEngine::class);
        $engine->expects(self::once())->method('run')->willReturnCallback(
            function (GameState $state) use (&$calls, $player, $later): void {
                self::assertSame($player, $state->getPlayer());
                // Die Uhr ist schon vorgespult, wenn der Tick läuft.
                self::assertEquals($later, $state->getClock()->now());
                $calls[] = 'tick';
            },
        );

        // Lauter verschiedene Werte: vertauschte Zähler fallen auf.
        $step = function (string $class, string $method, string $name, int $count, ?Player $expected = null) use (&$calls): object {
            $mock = $this->createMock($class);
            $mock->expects(self::once())->method($method)->willReturnCallback(
                function (mixed ...$args) use (&$calls, $name, $count, $expected): int {
                    if ($expected !== null) {
                        self::assertSame($expected, $args[0]);
                    }
                    $calls[] = $name;

                    return $count;
                },
            );

            return $mock;
        };

        $service = new TimeAdvanceService(
            $clock,
            $players,
            $engine,
            $step(FleetArrivalService::class, 'resolveArrivedFleets', 'fleets', 1),
            $step(SalvageProcessor::class, 'runTick', 'salvage', 2),
            $step(TelescopeDiscoveryService::class, 'runTickForPlayer', 'telescope', 3, $player),
            $step(ResearchCompletionService::class, 'runTickForPlayer', 'research', 4, $player),
            $step(CrewTrainingCompletionService::class, 'runTick', 'crew', 5),
        );

        $result = $service->advance($player->getId(), 3600);

        self::assertSame(['tick', 'fleets', 'salvage', 'telescope', 'research', 'crew'], $calls);
        self::assertEquals($later, $result->now);
        self::assertSame(1, $result->fleetsArrived);
        self::assertSame(2, $result->salvagesProcessed);
        self::assertSame(3, $result->systemsDiscovered);
        self::assertSame(4, $result->researchCompleted);
        self::assertSame(5, $result->crewTrained);
    }

    public function test_advance_for_unknown_player_throws_before_the_clock_moves(): void
    {
        $start = new DateTimeImmutable('2030-01-01 00:00:00');
        $clock = new AdjustableClock($start);
        $players = $this->createMock(PlayerRepository::class);
        $players->method('find')->willReturn(null);
        $engine = $this->createMock(TickEngine::class);
        $engine->expects(self::never())->method('run');
        $never = function (string $class): object {
            $mock = $this->createMock($class);
            $mock->expects(self::never())->method(self::anything());

            return $mock;
        };

        $service = new TimeAdvanceService(
            $clock,
            $players,
            $engine,
            $never(FleetArrivalService::class),
            $never(SalvageProcessor::class),
            $never(TelescopeDiscoveryService::class),
            $never(ResearchCompletionService::class),
            $never(CrewTrainingCompletionService::class),
        );

        try {
            $service->advance(PlayerId::generate(), 3600);
            self::fail('PlayerNotFoundException expected');
        } catch (PlayerNotFoundException) {
            self::assertEquals($start, $clock->now());
        }
    }

    #[DataProvider('nonPositiveSeconds')]
    public function test_non_positive_advance_is_rejected_without_a_tick(int $seconds): void
    {
        $start = new DateTimeImmutable('2030-01-01 00:00:00');
        $clock = $this->createMock(AdvanceableClockInterface::class);
        $clock->method('now')->willReturn($start);
        $clock->expects(self::never())->method('advanceSeconds');
        $players = $this->createMock(PlayerRepository::class);
        // Der Spieler existiert: nur die Sekunden sind der Ablehnungsgrund.
        $players->method('find')->willReturn(new Player(PlayerId::generate()));
        $never = function (string $class): object {
            $mock = $this->createMock($class);
            $mock->expects(self::never())->method(self::anything());

            return $mock;
        };

        $service = new TimeAdvanceService(
            $clock,
            $players,
            $never(TickEngine::class),
            $never(FleetArrivalService::class),
            $never(SalvageProcessor::class),
            $never(TelescopeDiscoveryService::class),
            $never(ResearchCompletionService::class),
            $never(CrewTrainingCompletionService::class),
        );

        $this->expectException(InvalidTimeAdvanceException::class);
        $service->advance(PlayerId::generate(), $seconds);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function nonPositiveSeconds(): iterable
    {
        yield 'zero' => [0];
        yield 'minus one' => [-1];
        yield 'minus one hour' => [-3600];
    }
}
