<?php

declare(strict_types=1);

namespace App\Research\Model\Prerequisite;

use App\Building\ValueObject\BuildingType;
use App\Player\Model\Player;
use DateTimeImmutable;

/**
 * T-170: Player muss Building X mit wirksamer Stufe >= $level besitzen.
 *
 * "Currently-has"-Semantik (T-170 Decision, geändert durch T-214):
 *  - Während Neubau-Phase: nicht erfüllt
 *  - Während Upgrade-Phase: die alte Stufe zählt
 *  - Building zerstört (Foundation hat keinen Demolish, also irrelevant): nicht erfüllt
 */
final readonly class BuildingLevelPrerequisite implements ResearchPrerequisite
{
    public function __construct(
        public BuildingType $buildingType,
        public int $level,
    ) {
    }

    public function isMetBy(Player $player, DateTimeImmutable $now, PlayerResearchLookup $lookup): bool
    {
        foreach ($player->getPlanets() as $planet) {
            foreach ($planet->getBuildings() as $b) {
                if ($b->getType() !== $this->buildingType) {
                    continue;
                }
                if ($b->getEffectiveLevel($now) >= $this->level) {
                    return true;
                }
            }
        }

        return false;
    }

    public function describe(): string
    {
        return sprintf('Building %s L%d', $this->buildingType->value, $this->level);
    }
}
