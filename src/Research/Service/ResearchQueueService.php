<?php

declare(strict_types=1);

namespace App\Research\Service;

use App\Common\Interface\ClockInterface;
use App\Planet\ValueObject\PlanetId;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Exception\MaxLevelReachedException;
use App\Research\Exception\ResearchNodeNotFoundException;
use App\Research\Exception\ResearchNotQueuedException;
use App\Research\Exception\ResearchQueueFullException;
use App\Research\Model\ActiveResearch;
use App\Research\Model\QueuedResearch;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\QueuedResearchRepository;
use App\Research\ValueObject\ResearchId;
use App\Research\ValueObject\ResearchQueueItem;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-303: Forschungs-Warteschlange. Vormerken und Entfernen kosten nichts, bezahlt wird beim Start.
 *
 * Es startet immer der erste Eintrag. Kann er nicht (Bestand, Voraussetzung, Labor), wartet er und mit ihm der
 * Rest. Neu versucht wird es nach jedem Tick (`WorldTickService`) und nach dem Vormerken oder Entfernen.
 */
readonly class ResearchQueueService
{
    /** Plätze neben der laufenden Forschung. */
    public const PLACES = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $playerRepository,
        private QueuedResearchRepository $queue,
        private ActiveResearchRepository $activeResearch,
        private StartResearchCommandService $starter,
        private ResearchTree $tree,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Voraussetzungen und Bestand dürfen noch fehlen. Läuft nichts, startet der erste Eintrag gleich.
     *
     * @param list<PlanetId> $boosterLabPlanetIds
     *
     * @return ActiveResearch|null die dadurch gestartete Forschung
     */
    public function enqueue(
        PlayerId $playerId,
        string $nodeSlug,
        ?PlanetId $primaryLabPlanetId = null,
        array $boosterLabPlanetIds = [],
    ): ?ActiveResearch {
        $player = $this->player($playerId);
        $entries = $this->queue->findByPlayer($player);
        if (count($entries) >= self::PLACES) {
            throw new ResearchQueueFullException(self::PLACES);
        }
        $node = $this->tree->get($nodeSlug);
        if (!$node->allowsLevel($this->nextLevel($player, $nodeSlug))) {
            throw new MaxLevelReachedException($nodeSlug, (int) $node->maxLevel);
        }
        $this->starter->assertLabSelection($player, $primaryLabPlanetId, $boosterLabPlanetIds);

        $now = $this->clock->now();
        $last = end($entries);
        $this->em->persist(new QueuedResearch(
            ResearchId::generate(),
            $player,
            $nodeSlug,
            $last === false ? 1 : $last->getPosition() + 1,
            $now,
            $primaryLabPlanetId === null ? null : (string) $primaryLabPlanetId,
            array_map(strval(...), $boosterLabPlanetIds),
        ));
        $this->em->flush();

        return $this->startNext($player, $now, $now);
    }

    public function remove(PlayerId $playerId, ResearchId $entryId): void
    {
        $player = $this->player($playerId);
        $entry = $this->queue->find($entryId);
        if ($entry === null || !$entry->getPlayer()->getId()->equals($playerId)) {
            throw new ResearchNotQueuedException($entryId);
        }
        $this->em->remove($entry);
        $this->em->flush();

        $now = $this->clock->now();
        $this->startNext($player, $now, $now);
    }

    /**
     * Startet den ersten Eintrag zur Zeit $at, aber nie vor seiner Vormerkung: sonst brächte Vormerken nach einer
     * langen Pause die Zeit davor geschenkt.
     *
     * @param DateTimeImmutable $latest bis hierhin ist die Spielzeit gerade verarbeitet
     */
    public function startNext(Player $player, DateTimeImmutable $at, DateTimeImmutable $latest): ?ActiveResearch
    {
        foreach ($this->queue->findByPlayer($player) as $entry) {
            $start = max($at, $entry->getQueuedAt());
            if ($start > $latest) {
                return null;
            }
            $selection = [$player, $entry->getNodeSlug(), $entry->getPrimaryPlanetId(), $entry->getBoosterPlanetIds(), $start];
            $blocker = $this->starter->findBlocker(...$selection);
            if ($blocker === null) {
                $this->em->remove($entry);

                // Speichert Start und Entfernen gemeinsam.
                return $this->starter->startFor(...$selection);
            }
            if (!$blocker instanceof MaxLevelReachedException && !$blocker instanceof ResearchNodeNotFoundException) {
                return null;
            }
            // Wird nie mehr möglich und würde die Schlange für immer sperren.
            $this->em->remove($entry);
            $this->em->flush();
        }

        return null;
    }

    /** Stufe, die eine weitere Vormerkung dieser Forschung hätte. */
    public function nextLevel(Player $player, string $nodeSlug): int
    {
        $pending = count(array_filter(
            $this->queue->findByPlayer($player),
            static fn (QueuedResearch $entry): bool => $entry->getNodeSlug() === $nodeSlug,
        ));

        return $this->reachedLevel($player, $nodeSlug) + $pending + 1;
    }

    /** @return list<ResearchQueueItem> */
    public function list(Player $player): array
    {
        $idle = $this->activeResearch->findActiveForPlayer($player) === null;
        $levels = [];
        $items = [];
        foreach ($this->queue->findByPlayer($player) as $entry) {
            $slug = $entry->getNodeSlug();
            $levels[$slug] = ($levels[$slug] ?? $this->reachedLevel($player, $slug)) + 1;
            $blocker = $idle && $items === []
                ? $this->starter->findBlocker($player, $slug, $entry->getPrimaryPlanetId(), $entry->getBoosterPlanetIds(), $this->clock->now())
                : null;
            $items[] = new ResearchQueueItem($entry->getId(), $slug, $levels[$slug], $blocker?->getMessage(), $blocker);
        }

        return $items;
    }

    /** Erforschte Stufe, die laufende Forschung zählt schon mit. */
    private function reachedLevel(Player $player, string $nodeSlug): int
    {
        $active = $this->activeResearch->findActiveForPlayer($player);

        return $active?->getNodeSlug() === $nodeSlug
            ? $active->getTargetLevel()
            : $this->starter->getPlayerResearchLevel($player, $nodeSlug);
    }

    private function player(PlayerId $playerId): Player
    {
        return $this->playerRepository->find($playerId) ?? throw new PlayerNotFoundException($playerId);
    }
}
