<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Gemeinsames für Konsolentests. Achtung: Eine Eingabe, die eine Auswahl nicht annimmt, läuft endlos.
 */
abstract class ConsoleTestCase extends IntegrationTestCase
{
    protected string $tmpDir;
    protected AdjustableClock $clock;
    protected Player $player;
    protected Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/console-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    protected function building(Planet $planet, BuildingType $type, int $level = 1, string $finishedAt = '2000-01-01'): Building
    {
        $building = new Building(BuildingId::generate(), $type, $level);
        $building->setFinishedAt(new DateTimeImmutable($finishedAt));
        $planet->addBuilding($building);
        $this->em->persist($building);

        return $building;
    }

    /**
     * @param list<string> $inputs
     *
     * @return string Ausgabe mit Zeilenumbrüchen
     */
    protected function play(array $inputs): string
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $args[$parameter->getName()] = match ($parameter->getName()) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));

        return $tester->getDisplay();
    }

    /** @return list<array<string, mixed>> */
    protected function logEntries(int $count): array
    {
        return (new DemoActionLogger($this->tmpDir))->readLast($count);
    }

    /** @return array<string, list<string>> der ganze gespeicherte Stand */
    protected function databaseDump(): array
    {
        $connection = $this->em->getConnection();
        $dump = [];
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $rows = array_map(serialize(...), $connection->fetchAllAssociative('SELECT * FROM ' . $table));
            sort($rows);
            $dump[$table] = $rows;
        }

        return $dump;
    }
}
