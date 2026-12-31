<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\GameState\Model\GameState;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Stargate\Command\SetStargatePausedCommand;
use App\Stargate\Command\StartStargateStageCommand;
use App\Stargate\Model\Stargate;
use App\Stargate\Repository\StargateRepository;
use App\Tests\Governor\GovernedColonies;
use App\Tick\Engine\TickEngine;

/**
 * T-279: Spielstand mit Heimat, Kolonie und Sternentor.
 *
 * @property \Doctrine\ORM\EntityManagerInterface $em
 */
trait StargateWorld
{
    use GovernedColonies;

    private const GOODS = [
        1 => ['steel' => 1000],
        2 => ['hull_plate' => 300],
        3 => ['shield_module' => 400],
        4 => ['hull_plate' => 500, 'shield_module' => 400, 'titanium_bar' => 600],
    ];

    private Player $player;
    private Planet $home;

    private function secondPlanet(): Planet
    {
        return $this->colony($this->player, stock: ['water' => 5000, 'food' => 5000, 'oxygen' => 5000]);
    }

    private function start(int $stage): Stargate
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch(new StartStargateStageCommand($this->player->getId(), $stage));
    }

    private function pause(bool $paused = true): Stargate
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch(new SetStargatePausedCommand($this->player->getId(), $paused));
    }

    private function grant(Planet $planet, ResourceType $type, int $amount): void
    {
        self::getContainer()->get(StockLedger::class)->grantStock($planet, $type, $amount);
        $this->em->flush();
    }

    private function tick(): void
    {
        self::getContainer()->get(TickEngine::class)->run(new GameState($this->player, self::getContainer()->get(AdjustableClock::class)));
    }

    private function gate(): ?Stargate
    {
        return self::getContainer()->get(StargateRepository::class)->findByPlayer($this->player);
    }

    /** Beginnt und beliefert alle Stufen bis zu dieser, ab den schon fertigen. Braucht zwei Planeten. */
    private function completeUpTo(int $last): void
    {
        for ($stage = ($this->gate()?->getCompletedStages() ?? 0) + 1; $stage <= $last; ++$stage) {
            $this->start($stage);
            foreach (self::GOODS[$stage] as $good => $amount) {
                $this->grant($this->home, ResourceType::from($good), $amount);
            }
            $this->tick();
        }
        self::assertSame($last, $this->gate()?->getCompletedStages());
    }
}
