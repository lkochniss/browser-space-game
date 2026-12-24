<?php

declare(strict_types=1);

namespace App\Tests\Simulation\Scenario;

use App\Common\Interface\CommandBusInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Simulation\Scenario\PlayerStartUpScenario;
use App\Tick\Processor\ConstructionCompletionProcessor;
use App\Tick\Processor\PopulationConsumptionProcessor;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class PlayerStartUpScenarioTest extends TestCase
{
    /** T-209: Der erste Tick liegt ein Intervall nach dem Start, nicht auf dem Start. */
    public function test_time_moves_before_each_tick(): void
    {
        $player = new Player(PlayerId::generate());
        $player->claimPlanet(Planet::generatePlanet(PlanetId::generate()));
        $bus = $this->createMock(CommandBusInterface::class);
        $bus->method('dispatch')->willReturn($player);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $run): mixed => $run($em));
        $times = [];
        $construction = $this->createMock(ConstructionCompletionProcessor::class);
        $construction->method('process')->willReturnCallback(
            static function (Planet $planet, ?DateTimeImmutable $now) use (&$times): void {
                $times[] = $now?->getTimestamp();
            },
        );
        $scenario = new PlayerStartUpScenario(
            $bus,
            $construction,
            $this->createMock(ResourceProductionProcessor::class),
            $this->createMock(RefinementProductionProcessor::class),
            $this->createMock(PopulationConsumptionProcessor::class),
            $em,
        );

        $earliest = time();
        ob_start();
        try {
            $scenario->run();
        } finally {
            ob_end_clean();
        }
        $latest = time();

        self::assertCount(2, $times);
        self::assertGreaterThanOrEqual($earliest + 900, $times[0]);
        self::assertLessThanOrEqual($latest + 900, $times[0]);
        self::assertSame($times[0] + 900, $times[1]);
    }
}
