<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Repository\SalvagingShipRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-016 Tick-Service. Globaler Service (kein TickProcessorInterface, da nicht
 * Planet-zentriert). T-044 Tick-Scheduler ruft `runTick()` via Cron.
 *
 * Pro aktivem Salvage-Schiff:
 * - Berechne `delta = now - salvageLastTickAt` (in Minuten)
 * - `extractable = floor(delta × ratePerMinute)`
 * - Limitiere durch verfügbares Field-Amount + Schiff-Cargo-Free
 * - StockLedger::salvage (Field → Schiff)
 * - Update salvageLastTickAt = now
 * - Stop-Conditions: Field empty ODER Cargo voll → ship.stopSalvage()
 * - Field-Cleanup: wenn AsteroidField.isEmpty() → em->remove(field)
 */
readonly class SalvageProcessor
{
    public function __construct(
        private EntityManagerInterface $em,
        private SalvagingShipRepository $salvagingRepo,
        private PoiRepository $poiRepository,
        private ClockInterface $clock,
        private StockLedger $stock,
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

    private function processShip(Ship $ship, \DateTimeImmutable $now): bool
    {
        $targetIdStr = $ship->getSalvageTargetPoiId();
        $resource = $ship->getSalvageResourceType();
        $lastTick = $ship->getSalvageLastTickAt();

        if ($targetIdStr === null || $resource === null || $lastTick === null) {
            $ship->stopSalvage();

            return false;
        }

        $field = $this->poiRepository->find(new PoiId($targetIdStr));
        if (!$field instanceof SalvageableField) {
            // Field weg (gelöscht / falscher Type) — Salvage stoppen.
            $ship->stopSalvage();

            return false;
        }

        $deltaSeconds = max(0, $now->getTimestamp() - $lastTick->getTimestamp());
        if ($deltaSeconds === 0) {
            return false;
        }

        $deltaMinutes = $deltaSeconds / 60.0;
        $rate = $ship->getType()->getSalvageRatePerMinute();
        $extractable = (int) floor($deltaMinutes * $rate);

        if ($extractable <= 0) {
            // Noch kein voller Unit-Tick erreicht — überspring, kein lastTick-Update.
            return false;
        }

        $available = $field->getAmount($resource);
        $maxByVolume = $ship->maxAddableResource($resource, $extractable);
        $taken = min($extractable, $available, $maxByVolume);

        if ($taken > 0) {
            $this->stock->salvage($field, $ship, $resource, $taken);
        }

        $ship->updateSalvageTick($now);

        // Stop-Conditions
        $newFieldAmount = $field->getAmount($resource);
        if ($newFieldAmount === 0 || $ship->maxAddableResource($resource, 1) === 0) {
            $ship->stopSalvage();
        }

        // Field-Cleanup
        if ($field->isEmpty()) {
            $this->em->remove($field);
        }

        return true;
    }
}
