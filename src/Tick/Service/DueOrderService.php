<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Building\Service\BuildQueueStarter;
use App\Crew\Service\CrewTrainingCompletionService;
use App\Fleet\Service\FleetArrivalService;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Probe\Service\ProbeArrivalService;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Service\ResearchCompletionService;
use App\Tick\Processor\ConstructionCompletionProcessor;
use DateTimeImmutable;

/**
 * T-346: Bucht fällige Aufträge in Echtzeit (Abriss, nächster Bau, Ankunft, Forschung, Training, Sonden) in der Reihenfolge ihrer Fälligkeit, jeden
 * zu seiner Zeit. Sonst sähe ein langer Sprung andere Bestände als viele kurze: ein Flug tankt vor einem späteren Abriss, die nächste
 * Forschung zahlt mit einer früheren Erstattung.
 *
 * Was auf Vorrat wartet, versucht es hier nicht erneut, das macht nur der Tick (`WorldTickService`).
 */
readonly class DueOrderService
{
    public function __construct(
        private FleetArrivalService $fleetArrival,
        private ResearchCompletionService $researchCompletion,
        private CrewTrainingCompletionService $crewTrainingCompletion,
        private ConstructionCompletionProcessor $constructionCompletion,
        private ActiveResearchRepository $activeResearch,
        private ProbeArrivalService $probeArrival,
        private BuildQueueStarter $buildQueue,
    ) {
    }

    /**
     * @param list<Player>       $players
     * @param PlayerId|null      $reportFor nur seine Forschungen zählen, sonst alle
     * @param array<string, int> $counts    Zähler `fleets`, `research`, `crew` und `explored`, werden erhöht
     */
    public function complete(DateTimeImmutable $at, array $players, ?PlayerId $reportFor, array &$counts): void
    {
        $due = null;
        while (($due = $this->nextDue($at, $players, $due)) !== null) {
            // Bei gleicher Fälligkeit zuerst der Bau: Erstattung, Lagerverlust und Einwohnergrenze gelten für alles danach.
            $this->completeConstruction($due, $players);
            $counts['fleets'] += $this->fleetArrival->resolveArrivedFleets($due);
            foreach ($players as $player) {
                $researched = $this->researchCompletion->runTickForPlayer($player, $due, $at);
                $counts['research'] += $reportFor === null || $player->getId()->equals($reportFor) ? $researched : 0;
            }
            $this->startConstruction($due, $players);
        }
        // T-363: Sonden berühren keinen Bestand, ihre Reihenfolge zu den anderen Aufträgen ist egal.
        $counts['explored'] += $this->probeArrival->resolveArrivedProbes($at, $reportFor);
        $counts['crew'] += $this->crewTrainingCompletion->runTick($at);
        // T-313: Die Einwohnergrenze fertiger Gebäude gilt auch ohne anderen fälligen Auftrag.
        $this->completeConstruction($at, $players);
    }

    /**
     * Neu nach jeder Buchung: eine Ankunft startet die nächste Etappe, eine Forschung die nächste.
     *
     * @param list<Player>           $players
     * @param DateTimeImmutable|null $last    bis hierhin ist gebucht: wird durch Forschung ein zweiter Bau frei, beginnt er nicht früher
     */
    private function nextDue(DateTimeImmutable $at, array $players, ?DateTimeImmutable $last): ?DateTimeImmutable
    {
        $times = [$this->fleetArrival->nextArrival($at)];
        foreach ($players as $player) {
            $times[] = $this->activeResearch->findActiveForPlayer($player)?->getFinishedAt();
            foreach ($player->getPlanets() as $planet) {
                $start = $this->buildQueue->nextStart($planet);
                $times[] = $start === null ? null : max($start, $last);
                foreach ($planet->getBuildings() as $building) {
                    $times[] = $building->getDemolishAt();
                }
            }
        }
        $due = array_filter($times, static fn (?DateTimeImmutable $time): bool => $time !== null && $time <= $at);

        return $due === [] ? null : min($due);
    }

    /**
     * T-365: Der nächste wartende Bauauftrag beginnt genau dann, wenn der vorige fertig ist.
     *
     * @param list<Player> $players
     */
    private function startConstruction(DateTimeImmutable $due, array $players): void
    {
        foreach ($players as $player) {
            foreach ($player->getPlanets() as $planet) {
                $start = $this->buildQueue->nextStart($planet);
                if ($start !== null && $start <= $due) {
                    $this->buildQueue->startWaiting($planet, $due);
                }
            }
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
}
