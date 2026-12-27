<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Tick\Service\WorldTickStore;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-016 Salvage manuell stoppen. Idempotent — ohne aktive Salvage no-op.
 *
 * T-281: Vorher wird bis zur Spielzeit abgerechnet, mit denselben Grenzen wie im Tick.
 */
readonly class StopSalvageCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ShipRepository $shipRepository,
        private PoiRepository $poiRepository,
        private SalvageProcessor $processor,
        private WorldTickStore $store,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ShipId $shipId): Ship
    {
        $ship = $this->shipRepository->find($shipId);
        if ($ship === null) {
            throw new ShipNotFoundException($shipId);
        }

        if ($ship->isSalvaging()) {
            $this->em->wrapInTransaction(function () use ($ship): void {
                // Dieselbe Sperre wie der Tick. Erst danach neu laden, sonst würde auf alten Beständen gerechnet.
                $this->store->lock();
                $this->em->refresh($ship);
                if (!$ship->isSalvaging()) {
                    return;
                }
                $field = $this->poiRepository->find(new PoiId((string) $ship->getSalvageTargetPoiId()));
                if ($field !== null) {
                    $this->em->refresh($field);
                }

                $this->processor->settle($ship, $this->clock->now());
                $ship->stopSalvage();
            });
        }

        return $ship;
    }
}
