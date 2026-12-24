<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Exception\OutdatedSaveException;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Smoke-Test Status, Tick Forward, Upgrade-Ablehnung und Start mit veraltetem Spielstand. Der Command wird mit kernelEnv "demo"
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
        self::assertStringContainsString('iron_ore=900', $output);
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

    public function test_upgrading_an_unfinished_building_shows_the_rejection(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planetId = $player->getPlanets()->first()->getId();
        $building = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER));
        $label = sprintf('%s L1 (id=%s)', BuildingType::WATER_RECLAIMER->value, $building->getId());
        $finishedAt = $building->getFinishedAt();
        $logger = new DemoActionLogger($this->tmpDir);

        $tester = new CommandTester($this->buildCommand($logger));
        $tester->setInputs(['Upgrade Building', $label, 'Quit']);
        $exit = $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $exit);
        self::assertStringContainsString('[ERROR]', $output);
        self::assertStringContainsString('ist noch im Bau', $output);
        self::assertStringNotContainsString('Upgrade started', $output);
        self::assertSame([false], array_column($logger->readLast(10), 'success'));
        $this->em->clear();
        $reloaded = $this->em->find(Building::class, $building->getId());
        self::assertSame(1, $reloaded->getLevel());
        self::assertEquals($finishedAt, $reloaded->getFinishedAt());
    }

    public function test_the_console_reports_once_what_a_full_storage_lost(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $player->getPlanets()->first();
        $planetId = $planet->getId();
        $building = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER));
        // Randvolles Lager: jede Erstattung verfällt ganz.
        $planet->getResource(ResourceType::WATER)->setAmount(
            $planet->getResource(ResourceType::WATER)->getAmount() + $planet->getStorageVolumeFree(new DateTimeImmutable('2030-01-01 12:00:00')),
        );
        $this->em->flush();
        $label = sprintf('%s Build (id=%s)', BuildingType::WATER_RECLAIMER->value, $building->getId());
        $logger = new DemoActionLogger($this->tmpDir);

        $tester = new CommandTester($this->buildCommand($logger));
        $tester->setInputs(['Cancel Build', $label, 'Status', 'Quit']);
        $exit = $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        $lost = sprintf('50 iron_ore auf Planet %s', $planetId);
        self::assertSame(0, $exit);
        self::assertSame(1, substr_count($output, 'Lager voll, Überschuss verfallen:'));
        self::assertStringContainsString('50 iron_ore auf Planet', $output);
        $entries = $logger->readLast(10);
        self::assertSame([$lost], $entries[0]['params']['storage_overflow']);
        self::assertArrayNotHasKey('storage_overflow', $entries[1]['params']);
    }

    public function test_reset_option_discards_an_outdated_save(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $oldId = (string) $session->getOrCreatePlayer()->getId();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('ALTER TABLE players DROP COLUMN background');

        $tester = new CommandTester($this->buildCommand(new DemoActionLogger($this->tmpDir)));
        $tester->setInputs(['Quit']);
        $exit = $tester->execute(['--reset' => true]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertSame(0, $exit);
        self::assertStringContainsString('Resetting demo state', $output);
        $this->em->clear();
        $player = $session->findPlayer();
        self::assertNotNull($player);
        self::assertNotSame($oldId, (string) $player->getId());
    }

    public function test_an_outdated_save_stops_the_command_without_reset(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $oldId = (string) $session->getOrCreatePlayer()->getId();
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE players DROP COLUMN background');

        $tester = new CommandTester($this->buildCommand(new DemoActionLogger($this->tmpDir)));
        try {
            $tester->execute([]);
            self::fail('Der veraltete Spielstand muss gemeldet werden.');
        } catch (OutdatedSaveException $e) {
            self::assertStringContainsString('--reset', $e->getMessage());
        }

        self::assertSame($oldId, $connection->fetchOne('SELECT id FROM players'));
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
