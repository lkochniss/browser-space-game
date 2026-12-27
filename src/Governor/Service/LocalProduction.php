<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Building\Service\ResourceBuildingMap;
use App\Planet\Model\Planet;
use App\Resource\Service\RefinementConfig;
use App\Resource\ValueObject\ResourceType;
use DateTimeImmutable;

/** T-348: Welche Erze und Erzeugnisse auf einem Planeten nachkommen. Alles andere dort ist endlich, auch das Eisenerz aus der Gründung. */
readonly class LocalProduction
{
    public function __construct(private RefinementConfig $refinement, private ResourceBuildingMap $mines)
    {
    }

    /** @return array<string, ResourceType> ResourceType-Wert => Rohstoff, aus fertigen Minen mit Vorkommen und fertigen Raffinerien */
    public function of(Planet $planet, DateTimeImmutable $now): array
    {
        $produced = [];
        foreach ($planet->getBuildings() as $building) {
            if ($building->getEffectiveLevel($now) === 0) {
                continue;
            }
            $recipe = $this->refinement->getRecipeForBuilding($building->getType());
            if ($recipe !== null) {
                $produced[$recipe->output->value] = $recipe->output;
            }
            foreach ($building->getType()->isMine() ? $planet->getResourceDeposits() : [] as $deposit) {
                if ($deposit->getAmount() > 0 && $this->mines->canProduce($building->getType(), $deposit->getResourceType())) {
                    $produced[$deposit->getResourceType()->value] = $deposit->getResourceType();
                }
            }
        }

        return $produced;
    }
}
