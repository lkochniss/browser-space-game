<?php

declare(strict_types=1);

namespace App\Probe\Command;

use App\Common\Interface\CommandInterface;
use App\Player\ValueObject\PlayerId;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\SolarSystem\ValueObject\SolarSystemId;

/**
 * T-363: Schickt eine fertige Systemsonde in ein entdecktes, noch nicht erkundetes System.
 *
 * @implements CommandInterface<Probe>
 */
class LaunchProbeCommand implements CommandInterface
{
    public function __construct(
        public PlayerId $playerId,
        public ProbeId $probeId,
        public SolarSystemId $systemId,
    ) {
    }
}
