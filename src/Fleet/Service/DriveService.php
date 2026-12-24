<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Fleet\ValueObject\Drive;
use App\Fleet\ValueObject\Drives;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\ValueObject\PropulsionType;

/**
 * T-295: Alle Schiffe nutzen die besten erforschten Antriebe ihres Spielers, auch schon gebaute.
 */
readonly class DriveService
{
    /** Forschungen mit `Drive::MAX_EFFICIENCY` Stufen, siehe `ResearchTree`. */
    public const SYSTEM_EFFICIENCY = 'propulsion_efficiency';
    public const INTERSTELLAR_EFFICIENCY = 'ftl_efficiency';

    public function __construct(private PlayerResearchRepository $research)
    {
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

        $efficiency = static fn (string $slug): int => min(Drive::MAX_EFFICIENCY, $levels[$slug] ?? 0);

        return new Drives(
            new Drive($system, $efficiency(self::SYSTEM_EFFICIENCY)),
            $interstellar === null ? null : new Drive($interstellar, $efficiency(self::INTERSTELLAR_EFFICIENCY)),
        );
    }
}
