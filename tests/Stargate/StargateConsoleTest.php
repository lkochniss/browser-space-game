<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/** T-279: Das Sternentor in der Konsole. */
final class StargateConsoleTest extends IntegrationTestCase
{
    use StargateWorld;

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/stargate-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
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

    public function test_the_console_shows_all_stages_and_refuses_to_start_with_one_planet(): void
    {
        $output = $this->play(['Sternentor', 'Beenden']);

        foreach (['Stufe 1: Fundament', 'Stahl: 0 von 1000 geliefert', 'Stufe 2: Rahmen', '0 von 200 geliefert', 'Stufe 3: Energiekern', '0 von 150 geliefert', 'Gesperrt', 'braucht mindestens 2 eigene Planeten, du hast 1', 'Du kannst einen Planeten mehr besitzen.', 'Alle Transporter fassen 25 % mehr', 'dauern 20 % kürzer'] as $text) {
            self::assertStringContainsString($text, $output);
        }
        self::assertStringNotContainsString('Stufe 1 beginnen', $output);
        self::assertNull($this->gate());
    }

    public function test_the_console_starts_pauses_and_resumes_a_stage(): void
    {
        $this->secondPlanet();

        $output = $this->play(['Sternentor', 'Stufe 1 beginnen', 'Beenden']);
        self::assertStringContainsString('Bereit zum Beginnen', $output);
        self::assertStringContainsString('Stufe 1 begonnen.', $output);
        self::assertSame(1, $this->gate()->getRunningStage());

        $this->grant($this->home, ResourceType::STEEL, 300);
        $this->tick();
        $output = $this->play(['Sternentor', 'Pausieren', 'Beenden']);
        self::assertStringContainsString('Stahl: 300 von 1000 geliefert', $output);
        self::assertStringContainsString('Sternentor pausiert.', $output);
        self::assertTrue($this->gate()->isPaused());

        $output = $this->play(['Sternentor', 'Fortsetzen', 'Beenden']);
        self::assertStringContainsString('Pausiert', $output);
        self::assertStringContainsString('Sternentor fortgesetzt.', $output);
        self::assertFalse($this->gate()->isPaused());
        self::assertSame(300, $this->gate()->getDelivered(ResourceType::STEEL));
    }

    private function play(array $inputs): string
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
        // Die Konsole verwirft alles Geladene (T-044).
        $this->player = $this->fresh($this->player);
        $this->home = $this->fresh($this->home);

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
