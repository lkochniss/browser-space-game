<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;

/** T-370: Ein unbesiedelter Planet mit den Vorkommen seines Typs und seiner Größe. */
readonly class WildPlanetFactory
{
    public function __construct(private StockLedger $stock = new StockLedger())
    {
    }

    public function create(PlanetId $id, PlanetType $type, PlanetSize $size): Planet
    {
        $planet = Planet::generatePlanet($id, $type, $size);
        foreach ($type->generateDeposits($size) as $resource => $amount) {
            if ($amount > 0) {
                $this->stock->createDeposit($planet, ResourceType::from($resource), $amount);
            }
        }

        return $planet;
    }
}
