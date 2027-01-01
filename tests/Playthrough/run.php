<?php

declare(strict_types=1);

/**
 * Plays the hopping scenarios A, B and C (see Scenario.php) by script, each in the galaxies 1 to 8, and prints the
 * results as Markdown. Not part of the test suite, see docs/development/HANDBOOK.md.
 *
 *   php tests/Playthrough/run.php [--scenario=A|B|C|P|Q|T[,...]] [--seed=N] [--ticks=N] [--visit=N] [--jobs=8]
 *
 * Scenario T builds the Stargate instead (T-371) and only plays if asked for: a visit every 32 ticks (8 hours) for up to
 * 30 days. A, B and C are visited every tick, for up to 1000 ticks.
 *
 * P and Q fight the pirate nest at home (see PiratePlayer) and play all the ticks, to see the nest come back. Compare
 * them with A: --scenario=A,P,Q
 *
 * --seed plays one galaxy only. Every game also leaves a full report (events, stocks, refusals) in var/playthrough/.
 */

use App\Tests\Playthrough\Game;
use App\Tests\Playthrough\HoppingPlayer;
use App\Tests\Playthrough\Journal;
use App\Tests\Playthrough\PiratePlayer;
use App\Tests\Playthrough\PlaythroughKernel;
use App\Tests\Playthrough\Report;
use App\Tests\Playthrough\Scenario;
use App\Tests\Playthrough\StargatePlayer;
use App\Tests\Playthrough\StargateReport;

require __DIR__ . '/bootstrap.php';

const GALAXIES = [1, 2, 3, 4, 5, 6, 7, 8];

$options = getopt('', ['scenario:', 'seed:', 'ticks:', 'visit:', 'jobs:', 'one']);
$scenarios = isset($options['scenario']) ? array_map(Scenario::tryFrom(...), explode(',', $options['scenario'])) : Scenario::hopping();
if (in_array(null, $scenarios, true)) {
    fwrite(STDERR, "Unknown scenario, use A, B, C, P, Q or T, several separated by commas.\n");
    exit(1);
}
$isStargate = $scenarios === [Scenario::STARGATE];
$ticks = (int) ($options['ticks'] ?? ($isStargate ? 2880 : 1000));
$visit = max(1, (int) ($options['visit'] ?? ($isStargate ? 32 : 1)));
$seeds = isset($options['seed']) ? [(int) $options['seed']] : GALAXIES;

// Internal: one game in its own process, prints its report as JSON.
if (isset($options['one'])) {
    $game = new Game($seeds[0]);
    $journal = new Journal($game, $scenarios[0]);
    $fights = $scenarios[0]->fightsPirates();
    $player = match (true) {
        $isStargate => new StargatePlayer($game, $journal, $scenarios[0]),
        $fights => new PiratePlayer($game, $journal, $scenarios[0]),
        default => new HoppingPlayer($game, $journal, $scenarios[0]),
    };
    while (($fights || $journal->phase() !== null) && $game->tick() < $ticks) {
        $reason = $player->visit();
        for ($i = 0; $i < $visit && ($fights || $journal->phase() !== null) && $game->tick() < $ticks; ++$i) {
            $game->advance($game->secondsToNextTick());
            $journal->waited($reason);
            $journal->afterTick();
        }
    }
    echo json_encode(['scenario' => $scenarios[0]->value, 'seed' => $seeds[0]] + $journal->report() + ($player instanceof PiratePlayer ? ['military' => $player->military()] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit(0);
}

// Builds the cache once, the games share it.
(new PlaythroughKernel('test', false))->boot();

$waiting = [];
foreach ($scenarios as $scenario) {
    foreach ($seeds as $seed) {
        $waiting[$scenario->value . $seed] = ['--scenario=' . $scenario->value, '--seed=' . $seed, '--ticks=' . $ticks, '--visit=' . $visit, '--one'];
    }
}
$names = array_keys($waiting);
$folder = dirname(__DIR__, 2) . '/var/playthrough';
if (!is_dir($folder)) {
    mkdir($folder, 0777, true);
}
$running = [];
$failed = false;
while ($waiting !== [] || $running !== []) {
    while ($waiting !== [] && count($running) < max(1, (int) ($options['jobs'] ?? 8))) {
        $name = array_key_first($waiting);
        $command = [PHP_BINARY, __FILE__, ...$waiting[$name]];
        unset($waiting[$name]);
        $running[$name] = proc_open($command, [1 => ['file', "$folder/$name.json", 'w'], 2 => STDERR], $pipes);
    }
    foreach ($running as $name => $process) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            if ($status['exitcode'] !== 0) {
                fwrite(STDERR, "Game $name failed, see $folder/$name.json\n");
                $failed = true;
            }
            unset($running[$name]);
        }
    }
    usleep(100_000);
}
if ($failed) {
    exit(1);
}

$games = array_map(
    static fn (string $name): array => json_decode((string) file_get_contents("$folder/$name.json"), true, flags: JSON_THROW_ON_ERROR),
    $names,
);
echo $isStargate ? (new StargateReport($games))->text() : (new Report($games))->text();
