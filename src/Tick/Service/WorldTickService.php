<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Common\Service\Randomizer;
use App\Crew\Service\CrewTrainingCompletionService;
use App\Discovery\Service\TelescopeDiscoveryService;
use App\Fleet\Service\FleetArrivalService;
use App\Governor\Service\GovernorStewardService;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Service\ResearchCompletionService;
use App\Research\Service\ResearchQueueService;
use App\Ship\Service\SalvageProcessor;
use App\Tick\Engine\TickEngine;
use App\Tick\Processor\ConstructionCompletionProcessor;
use App\Tick\ValueObject\TimeAdvanceResult;
use App\Tick\ValueObject\WorldTickState;
use App\Trade\Service\TradeRouteProcessor;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-209: Verarbeitet jeden fälligen Welt-Tick genau einmal, chronologisch und für alle Spieler.
 *
 * Aufträge in Echtzeit (Flug, Forschung, Training, Bauabschluss) wirken zu ihrer Fälligkeit: sie laufen vor dem
 * ersten Tick, der nicht früher liegt, und nach dem letzten Tick bis zur Zielzeit. Bergung, Handelsrouten (T-290) und
 * Teleskop hängen am Tick. Nur so ist ein langer Sprung gleich vielen kurzen.
 */
readonly class WorldTickService
{
    /** So viele Ticks verarbeitet ein Aufruf höchstens (8 Spieltage), der Rest bleibt fällig. */
    public const MAX_TICKS_PER_CALL = 768;

    public function __construct(
        private EntityManagerInterface $em,
        private WorldTickStore $store,
        private PlayerRepository $playerRepository,
        private TickEngine $tickEngine,
        private FleetArrivalService $fleetArrival,
        private SalvageProcessor $salvageProcessor,
        private TelescopeDiscoveryService $telescopeDiscovery,
        private ResearchCompletionService $researchCompletion,
        private CrewTrainingCompletionService $crewTrainingCompletion,
        private Randomizer $randomizer,
        private ResearchQueueService $researchQueue,
        private ConstructionCompletionProcessor $constructionCompletion,
        private TradeRouteProcessor $tradeRoutes,
        private GovernorStewardService $governors,
    ) {
    }

    /**
     * Holt alle Ticks bis zu dieser Spielzeit nach. Jeder Tick hat eine eigene Transaktion: bricht
     * einer ab, bleiben die vorigen gespeichert, und der nächste Aufruf macht bei ihm weiter.
     *
     * Vorher geladene Entities sind danach nicht mehr verwaltet, Ungespeichertes geht verloren.
     *
     * Läuft gleichzeitig ein anderer Prozess, teilen sich beide die Ticks: was er schon belegt hat, wird
     * übersprungen (T-044).
     *
     * @param PlayerId|null $reportFor nur für diesen Spieler zählen Entdeckungen und Forschungen im Ergebnis, sonst für alle
     */
    public function advanceTo(
        DateTimeImmutable $now,
        ?PlayerId $reportFor = null,
        int $maxTicks = self::MAX_TICKS_PER_CALL,
    ): TimeAdvanceResult {
        $this->store->start($now);
        $interval = $this->tickEngine->getIntervalSeconds();
        $counts = ['fleets' => 0, 'salvages' => 0, 'systems' => 0, 'research' => 0, 'crew' => 0];
        $processed = 0;

        // Vor jedem Tick neu lesen: der nächste offene Tick kann schon ein späterer sein.
        while (($pending = $this->pendingTicks($state = $this->store->get(), $now, $interval)) > 0 && $processed < $maxTicks) {
            $tick = $state->lastTick + 1;
            $claimed = $this->em->wrapInTransaction(function () use ($tick, $state, $interval, $now, $reportFor, &$counts): bool {
                if (!$this->store->claim($tick)) {
                    $this->em->clear();

                    return false;
                }
                $this->runTick($tick, $state, $state->timeOf($tick, $interval, $now), $this->reloadPlayers(), $reportFor, $counts);

                return true;
            });
            $processed += $claimed ? 1 : 0;
        }

        if ($pending === 0) {
            $this->em->wrapInTransaction(function () use ($now, $reportFor, &$counts): void {
                $this->store->lock();
                $players = $this->reloadPlayers();
                $this->completeOrders($now, $players, $reportFor, $counts);
                // T-313: Auch ohne Tick verbuchen, was bis jetzt fällig ist.
                $this->completeConstruction($now, $players);
            });
        }

        return new TimeAdvanceResult(
            now: $now,
            fleetsArrived: $counts['fleets'],
            salvagesProcessed: $counts['salvages'],
            systemsDiscovered: $counts['systems'],
            researchCompleted: $counts['research'],
            crewTrained: $counts['crew'],
            ticksProcessed: $processed,
            ticksPending: $pending,
        );
    }

    private function pendingTicks(WorldTickState $state, DateTimeImmutable $now, int $interval): int
    {
        return max(0, $state->lastDueTick($now->getTimestamp(), $interval) - $state->lastTick);
    }

    /**
     * Verwirft alles Geladene. Erst nach claim() oder lock() aufrufen: vorher könnte ein anderer
     * Prozess noch buchen, und dieser Tick schriebe veraltete Bestände zurück.
     *
     * @return list<Player>
     */
    private function reloadPlayers(): array
    {
        $this->em->clear();

        return $this->playerRepository->findBy([], ['id' => 'ASC']);
    }

    /**
     * @param list<Player>       $players
     * @param array<string, int> $counts
     */
    private function runTick(
        int $tick,
        WorldTickState $state,
        DateTimeImmutable $at,
        array $players,
        ?PlayerId $reportFor,
        array &$counts,
    ): void {
        $this->randomizer->useSeed($state->seedFor($tick));
        try {
            $this->completeOrders($at, $players, $reportFor, $counts);
            $counts['salvages'] += $this->salvageProcessor->runTick($at);
            // T-290: Wie nach einem kurzen Sprung: Abriss, Erstattung und Lagerverlust sind gebucht, bevor eine Route lädt oder entlädt.
            $this->completeConstruction($at, $players);
            // T-290: Vor Produktion und Verbrauch: was ankommt, zählt schon in diesem Tick.
            $this->tradeRoutes->runTick($at);
            foreach ($players as $player) {
                $this->tickEngine->process($player, $at);
                $discovered = $this->telescopeDiscovery->runTickForPlayer($player, $at);
                $counts['systems'] += $reportFor === null || $player->getId()->equals($reportFor) ? $discovered : 0;
                // T-303: Der Tick kann gebracht haben, worauf ein vorgemerkter Eintrag wartet.
                $this->researchQueue->startNext($player, $at, $at);
                // T-348: Zuletzt, wie ein Spieler, der nach dem Tick auf seine Kolonien schaut.
                $this->governors->runTickForPlayer($player, $at);
            }
        } finally {
            $this->randomizer->useSeed(null);
        }
    }

    /**
     * Idempotent: Die TickEngine rechnet den Bauabschluss danach noch einmal und findet nichts mehr.
     *
     * @param list<Player> $players
     */
    private function completeConstruction(DateTimeImmutable $at, array $players): void
    {
        foreach ($players as $player) {
            foreach ($player->getPlanets() as $planet) {
                $this->constructionCompletion->process($planet, $at);
            }
        }
    }

    /**
     * @param list<Player>       $players
     * @param array<string, int> $counts
     */
    private function completeOrders(DateTimeImmutable $at, array $players, ?PlayerId $reportFor, array &$counts): void
    {
        $counts['fleets'] += $this->fleetArrival->resolveArrivedFleets($at);
        foreach ($players as $player) {
            $researched = $this->researchCompletion->runTickForPlayer($player, $at);
            $counts['research'] += $reportFor === null || $player->getId()->equals($reportFor) ? $researched : 0;
        }
        $counts['crew'] += $this->crewTrainingCompletion->runTick($at);
    }
}
