<?php

declare(strict_types=1);

namespace App\Stargate\Service;

use App\Common\ValueObject\Rounding;
use App\Player\Model\Player;
use App\Ship\Service\ShipCargoVolumeConfig;
use App\Ship\ValueObject\ShipType;
use App\Stargate\Repository\StargateRepository;
use App\Stargate\ValueObject\StargateReward;

/** T-279: Was die fertigen Stufen des Sternentors einem Spieler bringen. Einzige Stelle, die Belohnungen in Werte umrechnet. */
readonly class StargateBonuses
{
    public function __construct(
        private StargateRepository $stargates,
        private StargateStageConfig $stages,
        private ShipCargoVolumeConfig $cargoVolumes,
    ) {
    }

    public function planetSlots(Player $player): int
    {
        return $this->sumOf($player, StargateReward::PLANET_SLOTS);
    }

    /** Laderaum in m³, ohne Spieler und für andere Schiffe als Transporter der Grundwert. */
    public function cargoVolume(?Player $player, ShipType $type): int
    {
        $base = $this->cargoVolumes->getCargoVolume($type);
        if ($player === null || !$type->isTransport()) {
            return $base;
        }

        return (int) Rounding::floor($base * (100 + $this->sumOf($player, StargateReward::CARGO_VOLUME)) / 100);
    }

    /** So viel Prozent der normalen Zeit dauert ein Flug. */
    public function flightTimePercent(Player $player): int
    {
        return 100 - $this->sumOf($player, StargateReward::FLIGHT_TIME);
    }

    private function sumOf(Player $player, StargateReward $reward): int
    {
        $completed = $this->stargates->findByPlayer($player)?->getCompletedStages() ?? 0;
        $sum = 0;
        foreach ($this->stages->all() as $stage) {
            if ($stage->number <= $completed && $stage->reward === $reward) {
                $sum += $stage->rewardAmount;
            }
        }

        return $sum;
    }
}
