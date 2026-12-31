<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Building\ValueObject\BuildingType;
use App\Resource\ValueObject\ResourceType;

/** T-386: Heimat mit Stahlwerk und Stufe 1 in Arbeit. */
trait ForecastWorld
{
    use StargateWorld;

    private function startStageOne(bool $steelworks): void
    {
        $this->secondPlanet();
        $this->home->getPopulation()->grow(150);
        if ($steelworks) {
            $this->built($this->home, BuildingType::HUB, 5);
            $this->built($this->home, BuildingType::STEEL_SMELTER, 2);
        }
        // Lagerhaus leer: sonst pausiert die Produktion, sobald der Stahlvorrat dazukommt.
        foreach (ResourceType::cases() as $type) {
            $this->home->ensureResource($type)->setAmount(0);
        }
        foreach (['water' => 2000, 'food' => 2000, 'oxygen' => 1000, 'iron_bar' => 300, 'coal' => 200, 'steel' => 0] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
        $this->start(1);
    }

    private function setSteel(int $amount): void
    {
        $this->home->ensureResource(ResourceType::STEEL)->setAmount($amount);
        $this->em->flush();
    }
}
