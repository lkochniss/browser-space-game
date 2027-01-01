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
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/** T-392: Schiffsreparatur in der Konsole. */
final class ShipRepairConsoleTest extends IntegrationTestCase
{
    public function test_the_console_shows_the_hull_and_repairs(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::SHIPYARD, 1));
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(100);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0, 200);
        $ship->setPlanet($home);
        $ship->setBattleCurrentHp(50);
        $this->em->persist($ship);
        $this->em->flush();
        $shipId = $ship->getId();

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
        // Das einzige beschädigte Schiff ist Nummer 1.
        $tester->setInputs(['Status', 'Schiff reparieren', '1', 'Status', 'Beenden']);
        $tester->execute([]);
        $output = preg_replace('/\s+/', ' ', $tester->getDisplay());

        self::assertStringContainsString('[Hülle 50/100]', $output);
        self::assertStringContainsString('Reparatur gestartet', $output);
        self::assertStringContainsString('[Hülle 50/100, in Reparatur noch ', $output);
        $this->em->clear();
        self::assertNotNull($this->em->find(Ship::class, $shipId)->getRepairFinishedAt());
    }
}
