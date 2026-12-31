<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\ValueObject\Drive;
use App\Fleet\ValueObject\Drives;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\ValueObject\PropulsionType;
use App\Stargate\Service\StargateBonuses;

/**
 * T-295: Alle Schiffe nutzen die besten erforschten Antriebe ihres Spielers, auch schon gebaute.
 */
readonly class DriveService
{
    /** T-297: Forschungen ohne Stufengrenze, siehe `ResearchTree`. */
    public const SYSTEM_EFFICIENCY = 'propulsion_efficiency';
    public const INTERSTELLAR_EFFICIENCY = 'ftl_efficiency';

    public function __construct(
        private PlayerResearchRepository $research,
        private StargateBonuses $stargate,
    ) {
    }

    public function drivesOf(Player $player): Drives
    {
        $levels = [];
        foreach ($this->research->findByPlayer($player) as $research) {
            $levels[$research->getNodeSlug()] = $research->getLevel();
        }

        $system = PropulsionType::HYDROGEN;
        $interstellar = null;
        foreach (PropulsionType::cases() as $type) {
            $slug = $type->getRequiredResearchSlug();
            if ($slug === null || ($levels[$slug] ?? 0) < 1) {
                continue;
            }
            if ($type->isFtl()) {
                $interstellar = $type;
            } else {
                $system = $type;
            }
        }

        return new Drives(
            new Drive($system, $levels[self::SYSTEM_EFFICIENCY] ?? 0),
            $interstellar === null ? null : new Drive($interstellar, $levels[self::INTERSTELLAR_EFFICIENCY] ?? 0),
            $this->stargate->flightTimePercent($player),
        );
    }
}
