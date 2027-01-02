<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Common\ValueObject\Rounding;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Service\FlightPlanner;
use App\POI\Model\AsteroidField;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\Service\FieldRespawnService;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Repository\SalvagingShipRepository;
use App\Tick\Service\WorldTickStore;
use App\Tick\ValueObject\TickLength;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-016 Tick-Service. Globaler Service (kein TickProcessorInterface, da nicht
 * Planet-zentriert). T-044 Tick-Scheduler ruft `runTick()` via Cron.
 *
 * Pro aktivem Salvage-Schiff:
 * - Berechne `delta = now - salvageLastTickAt` (in Minuten)
 * - `extractable = floor(delta × ratePerMinute)`, das Tempo kommt vom Feld (T-406)
 * - Limitiere durch verfügbares Field-Amount + Schiff-Cargo-Free
 * - StockLedger::salvage (Field → Schiff)
 * - Update salvageLastTickAt = now
 * - T-405: eine Mengengrenze deckelt `extractable`, eine Zeitgrenze die Stichzeit; ist sie erreicht, endet die Bergung
 * - T-287: je Tick 1 Wasser, Nahrung und Sauerstoff aus dem Tank, er begrenzt auch die Zeit
 * - Stop-Conditions: Field empty ODER Cargo voll ODER Tank leer bzw. nur noch der Heimweg übrig → ship.stopSalvage()
 * - Field-Cleanup: wenn das Feld leer ist → em->remove(field), ein Asteroidenfeld wird zum Neuentstehen vorgemerkt (T-406)
 */
readonly class SalvageProcessor
{
    public function __construct(
        private EntityManagerInterface $em,
        private SalvagingShipRepository $salvagingRepo,
        private PoiRepository $poiRepository,
        private ClockInterface $clock,
        private StockLedger $stock,
        private FlightPlanner $planner,
        private WorldTickStore $ticks,
        private FieldRespawnService $respawns,
    ) {
    }

    /** @param \DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit */
    public function runTick(?\DateTimeImmutable $now = null): int
    {
        $now ??= $this->clock->now();
        $processed = 0;

        $ships = $this->salvagingRepo->findActiveSalvagers();
        foreach ($ships as $ship) {
            if ($this->processShip($ship, $now)) {
                $processed++;
            }
        }

        if ($ships !== []) {
            $this->em->flush();
        }

        return $processed;
    }

    /**
     * T-281: Rechnet ein Schiff bis zu dieser Spielzeit ab, ohne zu speichern. Überfällige Welt-Ticks werden
     * einzeln nachgerechnet, damit Stoppen nie weniger Vorrat kostet als der Lauf der Ticks.
     */
    public function settle(Ship $ship, \DateTimeImmutable $now): void
    {
        $this->settleShip($ship, $now);
    }

    /**
     * T-342: Die Schiffe, wie sie nach `settle()` wären, ohne etwas zu ändern. Bergende Schiffe sind Kopien, die anderen die Originale.
     *
     * @param iterable<Ship> $ships
     *
     * @return list<Ship>
     */
    public function settledCopies(iterable $ships, \DateTimeImmutable $now): array
    {
        // Gemeinsam für alle Schiffe: zwei können am selben Feld arbeiten.
        $fields = new \ArrayObject();
        $settled = [];
        foreach ($ships as $ship) {
            if ($ship->isSalvaging()) {
                $ship = $ship->detachedCopy();
                $this->settleShip($ship, $now, $fields);
            }
            $settled[] = $ship;
        }

        return $settled;
    }

    /** @param \ArrayObject<string, SalvageableField|null>|null $copies Felder einer Vorschau, NULL: wirklich buchen */
    private function settleShip(Ship $ship, \DateTimeImmutable $now, ?\ArrayObject $copies = null): void
    {
        $world = $this->ticks->find();
        $lastTick = $ship->getSalvageLastTickAt();
        if ($world !== null && $lastTick !== null) {
            $tick = $world->lastDueTick($lastTick->getTimestamp(), TickLength::SECONDS) + 1;
            $lastDue = $world->lastDueTick($now->getTimestamp(), TickLength::SECONDS);
            for (; $tick <= $lastDue && $ship->isSalvaging(); ++$tick) {
                $this->processShip($ship, $world->timeOf($tick, TickLength::SECONDS, $now), $copies);
            }
        }

        if ($ship->isSalvaging()) {
            $this->processShip($ship, $now, $copies);
        }
    }

    /** @param \ArrayObject<string, SalvageableField|null>|null $copies */
    private function fieldOf(string $poiId, ?\ArrayObject $copies): ?SalvageableField
    {
        if ($copies?->offsetExists($poiId) === true) {
            return $copies[$poiId];
        }
        $field = $this->poiRepository->find(new PoiId($poiId));
        if (!$field instanceof SalvageableField) {
            return null;
        }

        return $copies === null ? $field : $copies[$poiId] = clone $field;
    }

    /** @param \ArrayObject<string, SalvageableField|null>|null $copies */
    private function processShip(Ship $ship, \DateTimeImmutable $now, ?\ArrayObject $copies = null): bool
    {
        $targetIdStr = $ship->getSalvageTargetPoiId();
        $resource = $ship->getSalvageResourceType();
        $lastTick = $ship->getSalvageLastTickAt();

        if ($targetIdStr === null || $resource === null || $lastTick === null) {
            $ship->stopSalvage();

            return false;
        }

        $field = $this->fieldOf($targetIdStr, $copies);
        if ($field === null) {
            // Field weg (gelöscht / falscher Type) — Salvage stoppen.
            $ship->stopSalvage();

            return false;
        }

        // Kein Vorrat zum Arbeiten oder im Flug (Spielstände von vor T-287): die Arbeit endet, das Schiff bleibt.
        $workTicks = $this->workTicks($ship);
        if ($workTicks === 0 || !$ship->isDocked()) {
            $ship->stopSalvage();

            return false;
        }

        // T-405: Nach der Zeitgrenze zählt keine Zeit mehr, auch bei einem langen Sprung.
        $until = $ship->getSalvageUntil();
        $expired = $until !== null && $now >= $until;
        if ($expired) {
            $now = $until;
        }

        $deltaSeconds = min(
            max(0, $now->getTimestamp() - $lastTick->getTimestamp()),
            $workTicks * TickLength::SECONDS,
        );
        if ($deltaSeconds === 0) {
            if ($expired) {
                $ship->stopSalvage();
            }

            return false;
        }

        $deltaMinutes = $deltaSeconds / 60.0;
        $rate = $field->getSalvageRatePerMinute();
        $extractable = (int) Rounding::floor($deltaMinutes * $rate);

        if ($extractable <= 0) {
            // Noch kein voller Unit-Tick erreicht — überspring, kein lastTick-Update.
            if ($expired) {
                $ship->stopSalvage();
            }

            return false;
        }

        $available = $field->getAmount($resource);
        $maxByVolume = $ship->maxAddableResource($resource, $extractable);
        $taken = min($extractable, $available, $maxByVolume, $ship->getSalvageAmountLeft() ?? $extractable);

        if ($taken > 0) {
            $this->stock->salvage($field, $ship, $resource, $taken);
            $ship->useSalvageAmount($taken);
        }

        $this->stock->drainTank($ship, TickLength::ticksFor($deltaSeconds));
        $ship->updateSalvageTick($now);

        // Stop-Conditions
        $newFieldAmount = $field->getAmount($resource);
        if ($expired || $ship->getSalvageAmountLeft() === 0 || $newFieldAmount === 0 || $ship->maxAddableResource($resource, 1) === 0 || $this->workTicks($ship) === 0) {
            $ship->stopSalvage();
        }

        // Field-Cleanup
        if ($field->isEmpty()) {
            if ($copies === null) {
                if ($field instanceof AsteroidField) {
                    $this->respawns->schedule($field, $now);
                }
                $this->em->remove($field);
            } else {
                $copies[$targetIdStr] = null;
            }
        }

        return true;
    }

    /** T-287: Ticks, die der Tank über den Heimweg hinaus hergibt. */
    private function workTicks(Ship $ship): int
    {
        try {
            return max(0, $ship->getTankTicks() - $this->planner->reserveOf($ship));
        } catch (InterSystemTravelLockedException) {
            return 0;
        }
    }
}
