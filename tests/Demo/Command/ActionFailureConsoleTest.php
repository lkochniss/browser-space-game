<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Tests\Integration\IntegrationTestCase;
use Closure;
use DateTimeImmutable;
use DomainException;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;
use TypeError;

/**
 * T-242: Eine gescheiterte Menü-Aktion hinterlässt nichts, unerwartete Fehler nennen Klasse und Stelle.
 */
final class ActionFailureConsoleTest extends IntegrationTestCase
{
    private string $tmpDir;
    private string $planetId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/action-failure-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->planetId = (string) $player->getPlanets()->first()->getId();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_a_partial_change_of_a_failed_action_is_not_saved_by_the_next_flush(): void
    {
        $before = $this->limit();

        $output = $this->play(function (): void {
            $this->changeLimit();
            throw new DomainException('halb fertig');
        }, flushAfterwards: true);

        self::assertStringContainsString('Bau gestartet', $output);
        self::assertSame($before, $this->limit());
    }

    public function test_after_a_rolled_back_transaction_the_menu_keeps_working_on_the_old_state(): void
    {
        $before = $this->limit();

        $output = $this->play(function (): void {
            $this->em->wrapInTransaction(function (): void {
                $this->changeLimit();
                throw new DomainException('Rollback');
            });
        }, flushAfterwards: true);

        self::assertStringContainsString('Bau gestartet', $output);
        self::assertSame($before, $this->limit());
    }

    public function test_an_unexpected_error_shows_class_and_location(): void
    {
        $line = 0;

        $output = $this->play(function () use (&$line): void {
            $line = __LINE__ + 1;
            throw new TypeError('kaputt');
        });

        $origin = sprintf('TypeError in tests/Demo/Command/ActionFailureConsoleTest.php:%d', $line);
        self::assertStringContainsString($origin, $output);
        $log = str_replace('\/', '/', (string) file_get_contents($this->tmpDir . '/var/demo-log.jsonl'));
        self::assertStringContainsString($origin, $log);
    }

    public function test_a_domain_rejection_without_a_text_hides_its_message(): void
    {
        $output = $this->play(static function (): void {
            throw new DomainException('Nicht erlaubt');
        });

        self::assertStringContainsString('Fehler: Das geht gerade nicht.', $output);
        self::assertStringNotContainsString('DomainException', $output);
    }

    private function planet(): Planet
    {
        foreach (self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets() as $planet) {
            if ((string) $planet->getId() === $this->planetId) {
                return $planet;
            }
        }
        self::fail('planet missing');
    }

    private function changeLimit(): void
    {
        BulkShares::set($this->planet(), [ResourceType::IRON_ORE->value => 7]);
    }

    /** Liest frisch aus der Datenbank. */
    private function limit(): int
    {
        $this->em->clear();

        return $this->planet()->getStorageLimitPercent(ResourceType::IRON_ORE);
    }

    /**
     * Die erste Bauaktion läuft in $failure, die zweite ist echt und speichert.
     */
    private function play(Closure $failure, bool $flushAfterwards = false): string
    {
        $bus = new class (self::getContainer()->get(CommandBusInterface::class), $failure) implements CommandBusInterface {
            private bool $failed = false;

            public function __construct(private CommandBusInterface $real, private Closure $failure)
            {
            }

            public function dispatch(CommandInterface $command): mixed
            {
                if ($this->failed) {
                    return $this->real->dispatch($command);
                }
                $this->failed = true;

                return ($this->failure)();
            }
        };
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                'bus' => $bus,
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $inputs = ['Gebäude bauen', 'Eisenmine'];
        if ($flushAfterwards) {
            array_push($inputs, 'Gebäude bauen', 'Eisenmine');
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs([...$inputs, 'Beenden']);
        self::assertSame(0, $tester->execute([]));

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
