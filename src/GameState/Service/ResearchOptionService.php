<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\ResearchOption;
use App\GameState\ValueObject\ResearchOverview;
use App\GameState\ValueObject\ResearchPlan;
use App\Player\Model\Player;
use App\Research\Exception\MaxLevelReachedException;
use App\Research\Exception\ResearchLabMissingException;
use App\Research\Exception\ResearchQueueFullException;
use App\Research\Model\ResearchNode;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchQueueService;
use App\Research\Service\ResearchTree;
use App\Research\Service\StartResearchCommandService;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;

/**
 * T-314: Kosten, Dauer, Zustand und Sperrgrund je Forschung. Alle Werte und Regeln kommen aus den
 * Forschungs-Services, hier wird nur zusammengestellt. Nur lesend.
 *
 * Gerechnet wird mit dem stärksten Labor ohne Booster, der Vorgabe der Commands ohne Laborauswahl.
 */
readonly class ResearchOptionService
{
    public function __construct(
        private ResearchTree $tree,
        private ResearchDurationConfig $durationConfig,
        private StartResearchCommandService $starter,
        private ResearchQueueService $queueService,
        private ActiveResearchRepository $activeResearch,
        private StorageShortfallService $shortfalls,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    public function forPlayer(Player $player): ResearchOverview
    {
        $now = $this->clock->now();
        $active = $this->activeResearch->findActiveForPlayer($player);
        $items = $this->queueService->list($player);
        $labs = $this->starter->listReadyLabs($player, $now);
        $labLevel = $labs === [] ? 1 : max(array_column($labs, 'labLevel'));

        $queueBlocker = match (true) {
            $labs === [] => $this->refusals->for(new ResearchLabMissingException()),
            count($items) >= ResearchQueueService::PLACES => $this->refusals->for(new ResearchQueueFullException(ResearchQueueService::PLACES)),
            default => null,
        };

        $options = [];
        foreach ($this->tree->all() as $node) {
            $level = $this->starter->getPlayerResearchLevel($player, $node->slug);
            $nextQueued = $this->queueService->nextLevel($player, $node->slug);
            $running = $active?->getNodeSlug() === $node->slug ? $active : null;

            $start = $node->allowsLevel($level + 1) ? $this->plan($player, $node, $level + 1, $labLevel, $now) : null;
            $queue = $node->allowsLevel($nextQueued) ? $this->plan($player, $node, $nextQueued, $labLevel, $now) : null;

            $blocker = $start === null
                ? new MaxLevelReachedException($node->slug, (int) $node->maxLevel)
                : $this->starter->findBlocker($player, $node->slug, null, [], $now);

            $queuedLevels = [];
            foreach ($items as $item) {
                if ($item->nodeSlug === $node->slug) {
                    $queuedLevels[] = $item->targetLevel;
                }
            }

            $options[] = new ResearchOption(
                $node->slug,
                $node->name,
                $node->description,
                $level,
                $start,
                $queue,
                $blocker === null ? null : $this->refusals->for($blocker),
                $queue === null ? null : $queueBlocker,
                $running?->getTargetLevel(),
                $running === null ? null : DurationLabel::fromSeconds(max(0, $running->getFinishedAt()->getTimestamp() - $now->getTimestamp())),
                $queuedLevels,
            );
        }

        return new ResearchOverview(
            $options,
            array_map(fn ($item): array => [
                'item' => $item,
                'name' => $this->tree->get($item->nodeSlug)->name,
                'blocker' => $item->cause === null ? null : $this->refusals->for($item->cause),
            ], $items),
            ResearchQueueService::PLACES,
        );
    }

    /**
     * Hinweise, wenn die Kosten an der Lagergrenze scheitern. Bei Forschungen zählen alle Planeten.
     *
     * @param array<string, int> $cost
     *
     * @return list<string>
     */
    public function storageHints(Player $player, array $cost, DateTimeImmutable $now): array
    {
        return array_map(
            static fn ($shortfall): string => $shortfall->hint($shortfall->resource->getLabel()),
            $this->shortfalls->find($player->getPlanets(), $cost, $now, onlyMissing: true),
        );
    }

    /**
     * Kosten der nächsten sofort startbaren Stufe, `[]` auf der höchsten Stufe.
     *
     * @return array<string, int>
     */
    public function startCost(Player $player, string $slug): array
    {
        $node = $this->tree->get($slug);
        $level = $this->starter->getPlayerResearchLevel($player, $slug) + 1;
        $labs = $this->starter->listReadyLabs($player, $this->clock->now());

        return $node->allowsLevel($level)
            ? $this->durationConfig->resourceCost($node, $level, $labs === [] ? 1 : max(array_column($labs, 'labLevel')))
            : [];
    }

    private function plan(Player $player, ResearchNode $node, int $level, int $labLevel, DateTimeImmutable $now): ResearchPlan
    {
        $cost = $this->durationConfig->resourceCost($node, $level, $labLevel);
        $resources = [];
        foreach ($cost as $value => $amount) {
            $resources[] = ['resource' => ResourceType::from($value), 'amount' => $amount];
        }

        return new ResearchPlan(
            $level,
            $resources,
            $this->durationConfig->durationSeconds($node, $level, (float) $labLevel),
            $this->storageHints($player, $cost, $now),
        );
    }
}
