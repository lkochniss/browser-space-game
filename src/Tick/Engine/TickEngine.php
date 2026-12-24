<?php

declare(strict_types=1);

namespace App\Tick\Engine;

use App\GameState\Model\GameState;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

class TickEngine
{
    /**
     * @param iterable<TickProcessorInterface> $processors
     */
    public function __construct(
        private iterable $processors,
        private EntityManagerInterface $em,
        private int $intervalSeconds = 900,
    ) {
    }

    /**
     * Ein einzelner Tick zur Zeit der Uhr in eigener Transaktion, ohne Nummer (Tests, Simulation).
     * Das Spiel tickt über WorldTickService.
     */
    public function run(GameState $gameState): void
    {
        $now = $gameState->getClock()->now();

        $this->em->wrapInTransaction(function () use ($gameState, $now): void {
            $this->process($gameState->getPlayer(), $now);
            $this->em->flush();
        });
    }

    /**
     * Alle Processors für alle Planeten des Spielers. Transaktion und Flush macht der Aufrufer.
     */
    public function process(Player $player, DateTimeImmutable $now): void
    {
        $planets = $player->getPlanets()->toArray();
        // Feste Reihenfolge: Planeten beeinflussen sich über gebundene Bevölkerung und den Zufall.
        usort($planets, static fn (Planet $a, Planet $b): int => (string) $a->getId() <=> (string) $b->getId());
        foreach ($planets as $planet) {
            foreach ($this->processors as $processor) {
                $processor->process($planet, $now);
            }
        }
    }

    public function getIntervalSeconds(): int
    {
        return $this->intervalSeconds;
    }
}
