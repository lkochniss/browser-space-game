<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Service\OuterClusterService;
use App\SolarSystem\ValueObject\ClusterKind;
use App\Tests\Integration\ExploresSystems;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/** T-370: Die Konsole kennzeichnet Außensysteme. */
final class OuterClusterConsoleTest extends IntegrationTestCase
{
    use ExploresSystems;
    use StargateWorld;

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/outer-cmd-' . bin2hex(random_bytes(6));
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

    public function test_the_galaxy_marks_outer_systems_before_and_after_exploration(): void
    {
        $unknown = count($this->em->getRepository(SolarSystem::class)->findAll()) - 1;
        $outer = self::getContainer()->get(OuterClusterService::class)->open($this->player, $this->home->getSolarSystem(), 3);
        [$explored, $unexplored] = [$outer[0], $outer[1]];
        $exploredId = (string) $explored->getId();
        $this->explore($this->player, $explored);

        $output = $this->play(['Galaxie', 'Beenden']);

        self::assertStringContainsString($unknown . ' unbekannte System(e)', $output);
        self::assertMatchesRegularExpression('/\[' . $exploredId . '\] — Außencluster, 1 Schritt von der Heimat/u', $output);
        self::assertStringContainsString($unexplored->getName() . ' — Außencluster, 1 Schritt von der Heimat Nicht erkundet', $output);
        self::assertSame(3, substr_count($output, 'Außencluster, '), 'nur die drei Außensysteme');
    }

    public function test_the_galaxy_shows_nothing_of_a_strangers_cluster(): void
    {
        $unknown = count($this->em->getRepository(SolarSystem::class)->findAll()) - 1;
        self::getContainer()->get(\App\Common\Interface\CommandBusInterface::class)->dispatch(
            new \App\Planet\Command\ClaimStartPlanetCommand($id = \App\Player\ValueObject\PlayerId::generate(), \App\Planet\ValueObject\PlanetId::generate()),
        );
        $stranger = $this->em->find(\App\Player\Model\Player::class, $id);
        $outer = self::getContainer()->get(OuterClusterService::class)->open($stranger, $stranger->getPlanets()->first()->getSolarSystem(), 3);
        self::assertSame(ClusterKind::OUTER, $outer[0]->getCluster());

        $output = $this->play(['Galaxie', 'Beenden']);

        self::assertStringContainsString(($unknown + 5) . ' unbekannte System(e)', $output);
        self::assertStringNotContainsString('Außencluster', $output);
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

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
