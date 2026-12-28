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
use App\Planet\ValueObject\PlanetId;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\ActiveResearchRepository;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-356: Die in der Konsole gewählten Hilfslabore gehen in die Forschung ein.
 */
final class HelperLabSelectionTest extends IntegrationTestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/lab-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    /** @return iterable<string, array{list<string>, bool}> */
    public static function selections(): iterable
    {
        yield 'gewählt' => [['{helper}'], true];
        yield 'leer' => [[''], false];
        yield 'ungültig, dann gewählt' => [['quatsch', '{helper}'], true];
    }

    /** @param list<string> $answers */
    #[DataProvider('selections')]
    public function test_the_chosen_helper_lab_is_applied(array $answers, bool $boosted): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $second = Planet::generatePlanet(PlanetId::generate());
        $home->getSolarSystem()->addPlanet($second);
        $player->claimPlanet($second);
        $this->em->persist($second);
        foreach ([$home, $second] as $planet) {
            $lab = new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 1);
            $lab->setFinishedAt($clock->now());
            $planet->addBuilding($lab, $clock->now());
        }
        foreach (ResourceType::cases() as $type) {
            $home->ensureResource($type)->setAmount(700);
        }
        $this->em->persist(PlayerResearch::generate($player, 'basic_mining', 1));
        $this->em->flush();

        $helper = (string) $second->getId();
        $output = $this->play([
            'Forschung', (string) $home->getId(),
            ...array_map(static fn (string $a): string => strtr($a, ['{helper}' => $helper]), $answers),
            'Fördertechnik', 'Beenden',
        ]);

        self::assertStringContainsString(sprintf('+ %d Hilfslabore', $boosted ? 1 : 0), $output);
        self::assertStringContainsString('Forschung gestartet: Fördertechnik', $output);
        $active = self::getContainer()->get(ActiveResearchRepository::class)->findActiveForPlayer($player);
        self::assertSame($boosted ? [$helper] : [], $active?->getBoosterPlanetIds());
    }

    /** @param list<string> $inputs */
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
