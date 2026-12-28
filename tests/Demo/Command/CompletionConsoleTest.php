<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\CompletionFixture;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\WorldTickService;
use Closure;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/** T-313: Die Konsole verbucht fällige Abschlüsse beim Start und vor jedem Menüpunkt, ohne Tick. */
final class CompletionConsoleTest extends IntegrationTestCase
{
    use CompletionFixture;

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/completion-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        $this->startGame();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_demolition_becoming_due_between_two_actions_is_executed(): void
    {
        $building = $this->startDemolitionOfNew(BuildingType::WATER_RECLAIMER);
        $iron = $this->storedAmounts()['iron_ore'];
        $assigned = $this->home()->getPopulation()->getAssigned();
        $ticks = $this->dump()['world_ticks'];
        $due = $building->getDemolishAt();

        [$first, $second] = $this->twoStatusViews(fn () => $this->advanceTo($due->modify('+1 second')));

        self::assertStringContainsString('Wasseraufbereitung Stufe 1 (Abriss läuft)', $first);
        self::assertStringContainsString("Eisenerz=$iron", $first);
        self::assertStringContainsString("(gebunden $assigned)", $first);
        self::assertStringNotContainsString('Wasseraufbereitung', $second);
        self::assertStringContainsString('Eisenerz=' . ($iron + 50), $second);
        self::assertStringContainsString('(gebunden ' . ($assigned - 5) . ')', $second);
        self::assertSame($iron + 50, $this->storedAmounts()['iron_ore']);
        self::assertSame($ticks, $this->dump()['world_ticks']);
    }

    public function test_population_cap_of_a_hub_finished_between_two_actions_applies(): void
    {
        $this->addUnfinished(BuildingType::HUB, 60);
        $cap = $this->home()->getPopulation()->getCap();

        [$first, $second] = $this->twoStatusViews(fn () => $this->clock()->advanceSeconds(60));

        self::assertMatchesRegularExpression("~Bevölkerung: \d+/$cap ~", $first);
        self::assertMatchesRegularExpression('~Bevölkerung: \d+/' . ($cap + 100) . ' ~', $second);
        $this->entities()->clear();
        self::assertSame($cap + 100, $this->home()->getPopulation()->getCap());
    }

    public function test_demolition_due_before_the_start_is_executed_and_the_depot_loss_shown_once(): void
    {
        $depot = $this->startDemolitionOfNew(BuildingType::DEPOT, StorageKind::BULK);
        $due = $depot->getDemolishAt();
        $this->home()->getResource(ResourceType::IRON_ORE)->setAmount(12000);
        $this->entities()->flush();
        $this->advanceTo($due->modify('+1 second'));
        $this->entities()->clear();

        $output = $this->play(['Status', 'Status', 'Beenden']);

        self::assertSame(1, substr_count($output, 'Lager voll, Überschuss verfallen'), $output);
        self::assertStringNotContainsString('Depot Stufe 1', $output);
        $this->entities()->clear();
        self::assertNull($this->entities()->find(Building::class, $depot->getId()));
    }

    public function test_depot_loss_between_two_actions_is_shown_exactly_once(): void
    {
        $depot = $this->startDemolitionOfNew(BuildingType::DEPOT, StorageKind::BULK);
        $due = $depot->getDemolishAt();
        $this->home()->getResource(ResourceType::IRON_ORE)->setAmount(12000);
        $this->entities()->flush();

        [$first, $second] = $this->twoStatusViews(fn () => $this->advanceTo($due->modify('+1 second')), $output);

        self::assertStringContainsString('Depot Stufe 1', $first);
        self::assertStringNotContainsString('Depot Stufe 1', $second);
        self::assertSame(1, substr_count($output, 'Lager voll, Überschuss verfallen'), $output);
    }

    /** T-044 */
    public function test_a_tick_of_the_background_run_between_two_actions_is_shown(): void
    {
        [$first, $second] = $this->twoStatusViews(function (): void {
            $this->clock()->advanceSeconds(900);
            self::getContainer()->get(WorldTickService::class)->advanceTo($this->clock()->now());
            // Wie nach einem Tick in einem anderen Prozess: die Konsole hat noch den alten Stand geladen.
            $this->entities()->clear();
        });

        self::assertStringContainsString('Eisenerz=600', $first);
        self::assertStringContainsString('Eisenerz=675', $second);
    }

    /** T-044: Sonst überschriebe die Aktion einen Tick, der während der Eingabe lief. */
    public function test_an_action_runs_under_the_world_lock_and_loads_everything_again(): void
    {
        $this->entities()->clear();
        $connection = $this->entities()->getConnection();
        // Unter der Sperre ist nichts von vor der Eingabe mehr geladen.
        $bus = new class (self::getContainer()->get(CommandBusInterface::class), function () use ($connection): void {
            self::assertTrue($connection->isTransactionActive());
            self::assertSame(0, $this->entities()->getUnitOfWork()->size());
        }) implements CommandBusInterface {
            public function __construct(private CommandBusInterface $inner, private Closure $before)
            {
            }

            public function dispatch(CommandInterface $command): mixed
            {
                ($this->before)();

                return $this->inner->dispatch($command);
            }
        };

        $output = $this->play(['Gebäude bauen', 'Wasseraufbereitung', 'Beenden'], bus: $bus);

        self::assertStringContainsString('Bau gestartet: Wasseraufbereitung', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertFalse($connection->isTransactionActive());
    }

    public function test_depot_loss_is_shown_when_it_becomes_due_at_the_prompt_of_a_refused_action(): void
    {
        $depot = $this->startDemolitionOfNew(BuildingType::DEPOT, StorageKind::BULK);
        $due = $depot->getDemolishAt();
        $this->home()->getResource(ResourceType::IRON_ORE)->setAmount(12000);
        $this->entities()->flush();
        $this->entities()->clear();
        $index = null;
        foreach ($this->home()->getBuildings()->toArray() as $key => $building) {
            $index = $building->getId()->equals($depot->getId()) ? (string) $key : $index;
        }
        self::assertNotNull($index);
        // Die Zeit vergeht zwischen der Auswahl im Menü und der Ausführung.
        $bus = new class (self::getContainer()->get(CommandBusInterface::class), fn () => $this->advanceTo($due->modify('+1 second'))) implements CommandBusInterface {
            public function __construct(private CommandBusInterface $inner, private Closure $before)
            {
            }

            public function dispatch(CommandInterface $command): mixed
            {
                ($this->before)();

                return $this->inner->dispatch($command);
            }
        };

        $output = $this->play(['Gebäude abreißen', $index, 'Status', 'Beenden'], bus: $bus);

        self::assertStringContainsString('Fehler:', $output);
        self::assertSame(1, substr_count($output, 'Lager voll, Überschuss verfallen'), $output);
        $this->entities()->clear();
        self::assertNull($this->entities()->find(Building::class, $depot->getId()));
    }

    /**
     * Zweimal "Status", dazwischen vergeht Zeit (beim Loggen der ersten Aktion).
     *
     * @return array{string, string} Ausgabe der ersten und der zweiten Anzeige
     */
    private function twoStatusViews(Closure $between, ?string &$output = null): array
    {
        $this->entities()->clear();
        $output = $this->play(['Status', 'Status', 'Beenden'], $between);
        $views = explode('Status — Spieler', $output);
        self::assertCount(3, $views, $output);

        return [$views[1], $views[2]];
    }

    /** @param list<string> $inputs */
    private function play(array $inputs, ?Closure $afterFirstAction = null, ?CommandBusInterface $bus = null): string
    {
        $logger = new class ($this->tmpDir, $afterFirstAction) extends DemoActionLogger {
            public function __construct(string $dir, private ?Closure $afterFirstAction)
            {
                parent::__construct($dir);
            }

            public function log(string $action, array $params, array $snapshot, bool $success = true, ?string $error = null): void
            {
                parent::log($action, $params, $snapshot, $success, $error);
                if ($this->afterFirstAction !== null) {
                    ($this->afterFirstAction)();
                    $this->afterFirstAction = null;
                }
            }
        };
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => $logger,
                'bus' => $bus ?? self::getContainer()->get(CommandBusInterface::class),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
