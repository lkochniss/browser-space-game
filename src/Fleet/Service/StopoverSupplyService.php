<?php

declare(strict_types=1);

namespace App\Fleet\Service;

use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Ship\Model\Ship;
use DateTimeImmutable;

/**
 * T-379: Was ein Zwischenstopp einer Handelsroute zum Tanken je hergibt: seinen Bestand, und was er selbst herstellt, bis sein Lager
 * voll ist. Verbraucht die Bevölkerung alles, was entsteht, sammelt sich nichts an: dann zählt nur der Bestand.
 */
readonly class StopoverSupplyService
{
    public function __construct(private RenewableProductionConfig $production, private PopulationConsumptionConfig $consumption)
    {
    }

    /** @return array<string, int> ResourceType-Wert => Menge */
    public function available(Planet $planet, DateTimeImmutable $now): array
    {
        $available = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $amount = $planet->getResourceAmount($type);
            $demand = $this->consumption->getDemandPerTick($type, $planet->getType(), $planet->getPopulation()->getTotal());
            if ($this->production->getOutputPerTick($planet, $type, $now) > $demand) {
                // Wie `StorageRoomService`: am Ende eines Ticks liegt höchstens die Lagergröße minus Verbrauch da.
                $amount = max($amount, $planet->getDeliverableQuantity($type, $now) - $demand);
            }
            $available[$type->value] = $amount;
        }

        return $available;
    }
}
