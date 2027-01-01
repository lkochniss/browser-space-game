<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Service\BuildQueueCapCalculator;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\PlayerResearchRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BuildQueueCapCalculatorTest extends TestCase
{
    /** @return iterable<string, array{array<string, int>, int, int}> */
    public static function levels(): iterable
    {
        yield 'no research' => [[], 1, 2];
        yield 'logistics gives nothing' => [['logistics_1' => 3], 1, 2];
        yield 'build planning 1' => [['build_planning' => 1], 1, 3];
        yield 'build planning 2' => [['build_planning' => 2], 1, 4];
        yield 'build planning 3' => [['build_planning' => 3], 1, 5];
        yield 'parallel construction' => [['build_planning' => 3, 'parallel_construction' => 1], 2, 4];
    }

    /** @param array<string, int> $research */
    #[DataProvider('levels')]
    public function test_places_come_from_their_own_research(array $research, int $running, int $waiting): void
    {
        $calc = $this->makeCalc($research);

        self::assertSame($running, $calc->running($this->makePlayer()));
        self::assertSame($waiting, $calc->waiting($this->makePlayer()));
    }

    public function test_without_player_the_base_applies(): void
    {
        $calc = $this->makeCalc([]);

        self::assertSame([1, 2], [$calc->running(null), $calc->waiting(null)]);
    }

    private function makePlayer(): Player
    {
        return new Player(PlayerId::generate());
    }

    /**
     * @param array<string, int> $researchLevels
     */
    private function makeCalc(array $researchLevels): BuildQueueCapCalculator
    {
        $repo = $this->createMock(PlayerResearchRepository::class);
        $repo->method('findOneByPlayerAndSlug')
            ->willReturnCallback(function ($player, $slug) use ($researchLevels) {
                if (!isset($researchLevels[$slug])) {
                    return null;
                }
                $entry = $this->createMock(PlayerResearch::class);
                $entry->method('getLevel')->willReturn($researchLevels[$slug]);

                return $entry;
            });

        return new BuildQueueCapCalculator($repo);
    }
}
