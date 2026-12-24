<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Smoke-Test Status und Tick Forward. Der Command wird mit kernelEnv "demo"
 * gebaut, läuft aber auf der In-Memory-DB und loggt in ein Temp-Verzeichnis.
 */
final class InteractiveDemoCommandTest extends IntegrationTestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/demo-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_status_and_tick_forward_run_through_the_menu(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $logger = new DemoActionLogger($this->tmpDir);

        $tester = new CommandTester($this->buildCommand($logger));
        $tester->setInputs(['Status', 'Tick Forward (advance time)', '+15min', 'Quit']);
        $exit = $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $exit);
        self::assertStringContainsString('Resuming with existing player', $output);
        self::assertStringContainsString(sprintf('Status — Player %s — Clock: 2030-01-01 12:00:00', $player->getId()), $output);
        self::assertStringContainsString('Planets: 1/5', $output);
        self::assertStringContainsString('Pop: 50/225 (assigned 0)', $output);
        self::assertStringContainsString('iron_ore=3000', $output);
        self::assertStringContainsString('hq L1 (ready)', $output);
        self::assertStringContainsString('Build-Queue: 0/3', $output);
        self::assertStringContainsString('Building-Slots: 5/18', $output);
        self::assertStringContainsString('Power: 75/5 (ratio 1.00)', $output);
        self::assertStringContainsString('Tick advanced by 900s — Clock: 2030-01-01 12:15:00', $output);
        self::assertStringContainsString('Fleets arrived: 0', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringNotContainsString('Log-write failed', $output);
        self::assertEquals(new DateTimeImmutable('2030-01-01 12:15:00'), $clock->now());

        $entries = $logger->readLast(10);
        self::assertSame(['Status', 'Tick Forward (advance time)'], array_column($entries, 'action'));
        self::assertSame([true, true], array_column($entries, 'success'));
        self::assertSame(900, $entries[1]['params']['advance_seconds']);
    }

    private function buildCommand(DemoActionLogger $logger): InteractiveDemoCommand
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => $logger,
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }

        return new InteractiveDemoCommand(...$args);
    }
}
