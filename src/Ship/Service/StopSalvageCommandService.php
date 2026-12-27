<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;

/**
 * T-016 Salvage manuell stoppen. Idempotent — ohne aktive Salvage no-op.
 *
 * T-281: Vorher wird bis zur Spielzeit abgerechnet, mit denselben Grenzen wie im Tick.
 */
readonly class StopSalvageCommandService
{
    public function __construct(
        private ShipRepository $shipRepository,
        private SalvageSettlement $settlement,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ShipId $shipId): Ship
    {
        $ship = $this->shipRepository->find($shipId);
        if ($ship === null) {
            throw new ShipNotFoundException($shipId);
        }

        $this->settlement->settle([$ship], $this->clock->now(), stop: true);

        return $ship;
    }
}
