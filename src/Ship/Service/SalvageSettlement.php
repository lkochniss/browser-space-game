<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Ship\Model\Ship;
use App\Tick\Service\WorldTickStore;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-342: Rechnet laufende Bergungen außerhalb des Ticks ab und speichert, bevor eine Aktion sie beendet oder ersetzt.
 */
readonly class SalvageSettlement
{
    public function __construct(
        private EntityManagerInterface $em,
        private PoiRepository $poiRepository,
        private SalvageProcessor $processor,
        private WorldTickStore $store,
    ) {
    }

    /**
     * Die Schiffe bergen danach weiter, außer eine Grenze des Ticks oder `$stop` beendet die Arbeit.
     *
     * @param iterable<Ship> $ships
     */
    public function settle(iterable $ships, \DateTimeImmutable $now, bool $stop = false): void
    {
        $salvaging = [];
        foreach ($ships as $ship) {
            if ($ship->isSalvaging()) {
                $salvaging[] = $ship;
            }
        }
        if ($salvaging === []) {
            return;
        }

        $this->em->wrapInTransaction(function () use ($salvaging, $now, $stop): void {
            // Dieselbe Sperre wie der Tick. Erst danach neu laden, sonst würde auf alten Beständen gerechnet.
            $this->store->lock();
            // Was der Aufrufer schon geändert hat (die Handelsroute lädt vor dem Abflug), ginge beim Neuladen verloren.
            $this->em->flush();
            // Alles laden, bevor gerechnet wird: zwei Schiffe können am selben Feld arbeiten.
            foreach ($salvaging as $ship) {
                $this->em->refresh($ship);
                if (!$ship->isSalvaging()) {
                    continue;
                }
                $field = $this->poiRepository->find(new PoiId((string) $ship->getSalvageTargetPoiId()));
                if ($field !== null) {
                    $this->em->refresh($field);
                }
            }

            foreach ($salvaging as $ship) {
                if (!$ship->isSalvaging()) {
                    continue;
                }
                $this->processor->settle($ship, $now);
                if ($stop) {
                    $ship->stopSalvage();
                }
            }
        });
    }
}
