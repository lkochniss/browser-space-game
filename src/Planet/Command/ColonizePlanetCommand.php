<?php

declare(strict_types=1);

namespace App\Planet\Command;

use App\Common\Interface\CommandInterface;
use App\Fleet\Model\Fleet;
use App\Planet\ValueObject\PlanetId;
use App\Ship\ValueObject\ShipId;

/**
 * @implements CommandInterface<Fleet>
 */
class ColonizePlanetCommand implements CommandInterface
{
    /**
     * @param list<ShipId>        $escortIds T-328: Transporter, die mitfliegen und an der Kolonie bleiben
     * @param list<PlanetId>|null $stops     T-332: gewählte Zwischenstopps wie in `MoveFleetCommand`
     */
    public function __construct(
        public ShipId $shipId,
        public PlanetId $targetPlanetId,
        public array $escortIds = [],
        public ?array $stops = null,
    ) {
    }
}
