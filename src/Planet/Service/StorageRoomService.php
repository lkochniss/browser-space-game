<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\StorageTooSmall;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\ValueObject\ResourceType;

/**
 * T-337: Ob das Lager eines Planeten eine Menge je beisammen haben kann. Gilt für jede Ablehnung, nach der Spieler oder Flotte auf
 * Vorrat warten: Siedler, Tank und Zwischenstopp. Ändert nichts.
 *
 * Nach der Produktion trinkt und isst die Bevölkerung: am Ende eines Ticks liegt höchstens die Lagergröße minus dieser Verbrauch da.
 */
readonly class StorageRoomService
{
    public function __construct(private PopulationConsumptionConfig $consumption, private ClockInterface $clock)
    {
    }

    /**
     * @param array<string, int> $needed ResourceType-Wert => Menge, die zugleich im Lager liegen muss
     *
     * @return list<StorageTooSmall>
     */
    public function tooSmall(Planet $planet, array $needed): array
    {
        $tooSmall = [];
        foreach ($needed as $resource => $required) {
            $type = ResourceType::from($resource);
            $now = $this->clock->now();
            $storable = $planet->getDeliverableQuantity($type, $now);
            $consumption = $this->consumption->getDemandPerTick($type, $planet->getType(), $planet->getPopulation()->getTotal());
            if ($storable - $consumption < $required) {
                $tooSmall[] = new StorageTooSmall($type, $required, $storable, $consumption, $planet->getStorageCapacityQuantity($type, $now) - $consumption >= $required);
            }
        }

        return $tooSmall;
    }
}
