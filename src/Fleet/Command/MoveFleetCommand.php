<?php

declare(strict_types=1);

namespace App\Fleet\Command;

use App\Common\Interface\CommandInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Planet\ValueObject\PlanetId;
use App\SolarSystem\ValueObject\SolarSystemId;

/**
 * @implements CommandInterface<Fleet>
 */
class MoveFleetCommand implements CommandInterface
{
    /**
     * @param PlanetId|SolarSystemId $targetId T-333: ein System steht für seinen Rand
     * @param bool $fullTank T-306: ganz volltanken, für weitere Ziele ohne eigenen Planeten dazwischen
     * @param list<PlanetId>|null $stops T-332: gewählte Zwischenstopps in Flugrichtung, leer für den direkten Flug. NULL: die schnellste Route,
     *                                   an jedem Stopp neu gesucht
     */
    public function __construct(
        public FleetId $fleetId,
        public PlanetId|SolarSystemId $targetId,
        public bool $fullTank = false,
        public ?array $stops = null,
    ) {
    }
}
