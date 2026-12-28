<?php

declare(strict_types=1);

namespace App\Research\Service;

use App\Common\Interface\ClockInterface;
use App\Player\Model\Player;
use App\Research\Model\ActiveResearch;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\PlayerResearchRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-025 Wallclock-Resolver für Forschungs-Completion.
 *
 * Wird vom Demo-CLI / T-044 Tick-Scheduler nach `tickEngine.run` aufgerufen
 * (analog FleetArrivalService + TelescopeDiscoveryService).
 *
 * Pro fertiger ActiveResearch (`finished_at <= now`):
 *  - Upsert PlayerResearch.level für (player, nodeSlug)
 *  - Lösche ActiveResearch
 *
 * T-303: Danach startet der nächste Eintrag der Warteschlange, zur Zeit der Fertigstellung.
 *
 * Returns Anzahl resolved.
 */
readonly class ResearchCompletionService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ActiveResearchRepository $activeRepository,
        private PlayerResearchRepository $playerRepository,
        private ClockInterface $clock,
        private ResearchQueueService $queue,
    ) {
    }

    /**
     * @param DateTimeImmutable|null $now    Stichzeit, ohne Angabe die Spielzeit
     * @param DateTimeImmutable|null $latest T-346: bis hierhin wird gerade gebucht, ohne Angabe die Stichzeit. So startet auch ein Eintrag,
     *                                       der erst nach der Fertigstellung vorgemerkt wurde
     */
    public function runTickForPlayer(Player $player, ?DateTimeImmutable $now = null, ?DateTimeImmutable $latest = null): int
    {
        $now ??= $this->clock->now();
        $completed = 0;
        $active = $this->activeRepository->findActiveForPlayer($player);
        while ($active !== null && $active->isFinished($now)) {
            $this->complete($player, $active);
            ++$completed;
            $active = $this->queue->startNext($player, $active->getFinishedAt(), $latest ?? $now);
        }

        return $completed;
    }

    private function complete(Player $player, ActiveResearch $active): void
    {
        $existing = $this->playerRepository->findOneByPlayerAndSlug($player, $active->getNodeSlug());
        if ($existing === null) {
            $entry = PlayerResearch::generate($player, $active->getNodeSlug(), $active->getTargetLevel());
            $this->em->persist($entry);
        } else {
            $existing->incrementLevel();
        }

        $this->em->remove($active);
        $this->em->flush();
    }
}
