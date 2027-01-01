<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

/** The results of several games as Markdown tables, ready for a page in docs/development/playthroughs/. */
final readonly class Report
{
    private const HOPS = ['S3', 'S4'];

    /** @param list<array<string, mixed>> $games */
    public function __construct(private array $games)
    {
    }

    public function text(): string
    {
        $text = '';
        foreach ($this->byScenario() as $scenario => $games) {
            $text .= sprintf("## Szenario %s: %s\n\n%s\n", $scenario, Scenario::from($scenario)->label(), $this->games($games));
        }

        return $text . $this->medians() . $this->reach() . $this->military();
    }

    /** @param list<array<string, mixed>> $games */
    private function games(array $games): string
    {
        $lines = [
            '| Galaxie | Start (S1) | S3 | S4 | Ticks bis S3 / S4 | Ab Spielstart S1 / S3 / S4 | Vorrat je Rohstoff | Aktionen Schiffe / alle | Wege der Kolonieschiffe | Gewartet (Ticks) |',
            '|---|---|---|---|---|---|---|---|---|---|',
        ];
        foreach ($games as $game) {
            $types = array_column($game['colonies'], 'type', 'goal');
            $ways = [];
            foreach ($game['flights'] as $flight) {
                $ways[] = sprintf('%s (%d)', $flight['way'], $flight['ticks']);
            }
            $lines[] = sprintf(
                '| %d | %s, Tick %s | %s | %s | %s / %s | %s / %s / %s | %d | %d / %d | %s | %s |',
                $game['seed'],
                $types['S1'] ?? '–',
                $game['milestones']['S1'] ?? '–',
                $types['S3'] ?? '–',
                $types['S4'] ?? '–',
                $this->duration($game, 'S3') ?? 'nie',
                $this->duration($game, 'S4') ?? 'nie',
                $game['milestones']['S1'] ?? 'nie',
                $game['milestones']['S3'] ?? 'nie',
                $game['milestones']['S4'] ?? 'nie',
                array_sum(array_column($game['flights'], 'supplies')),
                $game['actions']['hopping'],
                $game['actions']['all'],
                implode('; ', $ways) ?: '–',
                $this->hungOn($game),
            );
        }

        return implode("\n", $lines) . "\n";
    }

    /** @param array<string, mixed> $game */
    private function hungOn(array $game): string
    {
        $texts = [];
        foreach (self::HOPS as $goal) {
            $reasons = [];
            foreach (array_slice($game['waits'][$goal] ?? [], 0, 2) as $reason => $ticks) {
                $reasons[] = sprintf('%s %d', $reason, $ticks);
            }
            if (isset($game['notes'][$goal])) {
                $reasons[] = $game['notes'][$goal];
            }
            if ($reasons !== []) {
                $texts[] = $goal . ': ' . implode(', ', $reasons);
            }
        }

        return implode('; ', $texts) ?: '–';
    }

    private function medians(): string
    {
        $scenarios = $this->byScenario();
        // Medians are only comparable over the galaxies in which every scenario arrived.
        $common = [];
        foreach (['S1', ...self::HOPS] as $goal) {
            $arrived = array_map(static fn (array $games): array => array_column(array_filter($games, static fn (array $game): bool => isset($game['milestones'][$goal])), 'seed'), array_values($scenarios));
            $common[$goal] = array_intersect(...$arrived, ...[$arrived[0] ?? []]);
        }
        $lines = [
            "## Vergleich\n",
            sprintf('Mittlere Werte (Median), S1 über Galaxie %s, S3 über Galaxie %s, S4 über Galaxie %s. Versionen werden über die Werte ab Spielstart verglichen.', implode(', ', $common['S1']) ?: '–', implode(', ', $common['S3']) ?: '–', implode(', ', $common['S4']) ?: '–') . "\n",
            '| Szenario | S3 erreicht | S4 erreicht | Ticks bis S3 | Ticks bis S4 | Ab Spielstart S1 / S3 / S4 | Flug nach S3 / S4 (Ticks) | Vorrat je Rohstoff | Aktionen Schiffe / alle |',
            '|---|---|---|---|---|---|---|---|---|',
        ];
        foreach ($scenarios as $scenario => $games) {
            $of = fn (string $goal): array => array_values(array_filter($games, static fn (array $game): bool => in_array($game['seed'], $common[$goal], true)));
            $median = static fn (array $values): string => $values === [] ? '–' : (string) self::median($values);
            $reached = fn (string $goal): int => count(array_filter($games, fn (array $game): bool => $this->duration($game, $goal) !== null));
            $flight = static fn (string $goal): array => array_map(static fn (array $game): int => array_column($game['flights'], 'ticks', 'goal')[$goal], $of($goal));
            $sinceStart = static fn (string $goal): string => $median(array_map(static fn (array $game): int => $game['milestones'][$goal], $of($goal)));
            $lines[] = sprintf(
                '| %s | %d von %d | %d von %d | %s | %s | %s / %s / %s | %s / %s | %s | %s / %s |',
                $scenario,
                $reached('S3'),
                count($games),
                $reached('S4'),
                count($games),
                $median(array_map(fn (array $game): int => (int) $this->duration($game, 'S3'), $of('S3'))),
                $median(array_map(fn (array $game): int => (int) $this->duration($game, 'S4'), $of('S4'))),
                $sinceStart('S1'),
                $sinceStart('S3'),
                $sinceStart('S4'),
                $median($flight('S3')),
                $median($flight('S4')),
                $median(array_map(static fn (array $game): int => array_sum(array_column($game['flights'], 'supplies')), $of('S4'))),
                $median(array_map(static fn (array $game): int => $game['actions']['hopping'], $of('S4'))),
                $median(array_map(static fn (array $game): int => $game['actions']['all'], $of('S4'))),
            );
        }

        return implode("\n", $lines) . "\n";
    }

    /** Scenario B asks at the same moment for both, so stock and research are the same. */
    private function reach(): string
    {
        $columns = ['allein direkt', 'begleitet direkt', 'allein mit Stopps', 'begleitet mit Stopps'];
        $lines = [
            "\n## Erreichbar in Szenario B, wenn das Kolonieschiff startet (Flug in Ticks)\n",
            '| Galaxie | Start nach | ' . implode(' | ', $columns) . ' |',
            '|---|---|' . str_repeat('---|', count($columns)),
        ];
        foreach ($this->games as $game) {
            foreach ($game['reach'] as $goal => $reach) {
                $cells = [];
                foreach ($columns as $column) {
                    $systems = $reach['ways'][$column] ?? [];
                    $cells[] = implode(', ', array_map(static fn (string $system, int $ticks): string => "$system ($ticks)", array_keys($systems), $systems)) ?: '–';
                }
                $lines[] = sprintf('| %d | %s, Tick %d | %s |', $game['seed'], $goal, $reach['tick'], implode(' | ', $cells));
            }
        }

        return count($lines) === 3 ? '' : implode("\n", $lines) . "\n";
    }

    private function military(): string
    {
        $games = array_filter($this->games, static fn (array $game): bool => isset($game['military']));
        if ($games === []) {
            return '';
        }
        $sum = static function (array $amounts): string {
            ksort($amounts);

            return implode(', ', array_map(static fn (string $r, int $a): string => "$a $r", array_keys($amounts), $amounts)) ?: '–';
        };
        $lines = [
            "\n## Militär\n",
            '| Szenario | Galaxie | Werft / Captain / Fregatte (Tick) | Erster Sieg (Tick) | Kämpfe (Siege) bis S4 | Kämpfe (Siege) gesamt | Hülle nach Kampf | Reparaturen | Verluste | Beute entladen | Kosten Gebäude/Schiffe | Kosten Reparaturen |',
            '|---|---|---|---|---|---|---|---|---|---|---|---|',
        ];
        foreach ($games as $game) {
            $military = $game['military'];
            $count = static fn (int $until): string => sprintf(
                '%d (%d)',
                count(array_filter($military['battles'], static fn (array $b): bool => $b['tick'] <= $until)),
                count(array_filter($military['battles'], static fn (array $b): bool => $b['tick'] <= $until && $b['won'])),
            );
            $lines[] = sprintf(
                '| %s | %d | %s / %s / %s | %s | %s | %s | %s | %d | %d Schiffe | %s | %s | %s |',
                $game['scenario'],
                $game['seed'],
                $game['milestones']['shipyard'] ?? 'nie',
                $game['milestones']['captain'] ?? 'nie',
                $game['milestones']['frigate'] ?? 'nie',
                $game['milestones']['battle'] ?? 'nie',
                $count($game['milestones']['S4'] ?? $game['ticks']),
                $count($game['ticks']),
                implode(', ', array_unique(array_column($military['battles'], 'hull'))) ?: '–',
                $military['repairs'],
                $military['lost'],
                $sum($military['loot']),
                $sum($military['costs']),
                $sum($military['repairCosts']),
            );
        }

        return implode("\n", $lines) . "\n";
    }

    /** @param array<string, mixed> $game */
    private function duration(array $game, string $goal): ?int
    {
        return isset($game['milestones'][$goal]) ? $game['milestones'][$goal] - $game['milestones']['S1'] : null;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function byScenario(): array
    {
        $groups = [];
        foreach ($this->games as $game) {
            $groups[$game['scenario']][] = $game;
        }

        return $groups;
    }

    /** @param non-empty-list<int> $values */
    private static function median(array $values): int
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : intdiv($values[$middle - 1] + $values[$middle], 2);
    }
}
