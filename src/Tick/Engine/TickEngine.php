<?php

declare(strict_types=1);

namespace App\Tick\Engine;

use App\GameState\Model\GameState;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Tick\Interface\TickProcessorInterface;
use App\Tick\ValueObject\TickLength;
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
        private int $intervalSeconds = TickLength::SECONDS,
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
     *
     * Ein Processor läuft für alle Planeten, dann der nächste. So hängt das Ergebnis nicht davon ab,
     * welcher Planet zuerst dran ist, auch wenn ein Processor auf einen anderen Planeten wirkt.
     */
    public function process(Player $player, DateTimeImmutable $now): void
    {
        $this->processPlanets($player->getPlanets()->toArray(), $now);
    }

    /**
     * T-310: Dieselbe Rechnung für diese Planeten, in der Vorschau sind es Kopien.
     *
     * @param array<Planet> $planets
     */
    public function processPlanets(array $planets, DateTimeImmutable $now, ?string $without = null): void
    {
        foreach ($this->processors as $processor) {
            if ($processor::class === $without) {
                continue;
            }
            foreach ($planets as $planet) {
                $processor->process($planet, $now);
            }
        }
    }

    public function getIntervalSeconds(): int
    {
        return $this->intervalSeconds;
    }
}
