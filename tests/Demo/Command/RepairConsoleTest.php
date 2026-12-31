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
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/** T-361: Zustand und Reparatur in der Konsole. */
final class RepairConsoleTest extends IntegrationTestCase
{
    public function test_the_console_shows_the_condition_and_repairs(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $smelter = new Building(BuildingId::generate(), BuildingType::IRON_SMELTER, 1);
        $smelter->decay(60);
        $home->addBuilding($smelter);
        $home->ensureResource(ResourceType::IRON_ORE)->setAmount(1000);
        $home->ensureResource(ResourceType::COAL)->setAmount(1000);
        $this->em->flush();
        [$homeId, $smelterId] = [$home->getId(), $smelter->getId()];
        $label = sprintf('%s Stufe 1, Zustand 40 %% — 120 Eisenerz, 60 Kohle (id=%s)', BuildingType::IRON_SMELTER->getLabel(), $smelterId);

        $args = [];
        $tmp = sys_get_temp_dir() . '/repair-console-' . bin2hex(random_bytes(4));
        mkdir($tmp);
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $args[$parameter->getName()] = match ($parameter->getName()) {
                'kernelEnv' => 'demo',
                'projectDir' => $tmp,
                'logger' => new DemoActionLogger($tmp),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs(['Status', 'Gebäude reparieren', $label, 'Beenden']);
        $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertStringContainsString('[Zustand 40 %]', $output);
        self::assertStringContainsString('Repariert: ' . BuildingType::IRON_SMELTER->getLabel(), $output);
        $this->em->clear();
        self::assertSame(100, $this->em->find(Building::class, $smelterId)->getCondition());
        self::assertSame(880, $this->em->find(Planet::class, $homeId)->getResourceAmount(ResourceType::IRON_ORE));
    }
}
