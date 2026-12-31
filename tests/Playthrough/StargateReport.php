<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

/** T-371: The game day on which each stage of the Stargate was finished, as Markdown. */
final readonly class StargateReport
{
    private const TICKS_PER_DAY = 96;
    private const STAGES = ['stage1', 'stage2', 'stage3', 'stage4'];

    /** Days on which stage 4 is to be finished. */
    private const FIRST_DAY = 12;
    private const LAST_DAY = 16;

    /** @param list<array<string, mixed>> $games */
    public function __construct(private array $games)
    {
    }

    public function text(): string
    {
        $goals = ['hyperdrive', 'resin', 'tritium', ...self::STAGES];
        $lines = [
            "## Szenario T: Sternentor bis Stufe 4\n",
            "Spieltag seit Spielstart (96 Ticks je Tag).\n",
            '| Galaxie | Hyperantrieb | Kunstharz-Kolonie | Tritium-Kolonie | Stufe 1 | Stufe 2 | Stufe 3 | Stufe 4 | Kolonien | Gewartet (Ticks) |',
            '|---|---|---|---|---|---|---|---|---|---|',
        ];
        $onTime = 0;
        foreach ($this->games as $game) {
            $cells = array_map(fn (string $goal): string => $this->day($game['milestones'][$goal] ?? null), $goals);
            $final = ($game['milestones']['stage4'] ?? PHP_INT_MAX) / self::TICKS_PER_DAY;
            $onTime += $final >= self::FIRST_DAY && $final <= self::LAST_DAY ? 1 : 0;
            $colonies = array_map(static fn (array $colony): string => $colony['goal'] . ' ' . $colony['type'], array_slice($game['colonies'], 1));
            $lines[] = sprintf('| %d | %s | %s | %s |', $game['seed'], implode(' | ', $cells), implode(', ', $colonies) ?: '–', $this->waits($game));
        }
        $medians = array_map(function (string $goal): string {
            $ticks = array_map(static fn (array $game): int => $game['milestones'][$goal] ?? PHP_INT_MAX, $this->games);
            sort($ticks);
            $middle = $ticks[intdiv(count($ticks), 2)];
            $below = $ticks[intdiv(count($ticks) - 1, 2)];

            return $this->day($middle === PHP_INT_MAX ? null : intdiv($middle + $below, 2));
        }, $goals);
        $lines[] = sprintf('| Median | %s | | |', implode(' | ', $medians));

        return implode("\n", $lines) . sprintf("\n\nStufe 4 zwischen Tag %d und %d: %d von %d Galaxien.\n", self::FIRST_DAY, self::LAST_DAY, $onTime, count($this->games));
    }

    private function day(?int $tick): string
    {
        return $tick === null ? 'nie' : number_format($tick / self::TICKS_PER_DAY, 1, ',', '');
    }

    /** @param array<string, mixed> $game */
    private function waits(array $game): string
    {
        $texts = [];
        foreach (self::STAGES as $goal) {
            $reason = array_key_first($game['waits'][$goal] ?? []);
            if ($reason !== null) {
                $texts[] = sprintf('%s: %s %d', $goal, $reason, $game['waits'][$goal][$reason]);
            }
        }

        return implode('; ', $texts) ?: '–';
    }
}
