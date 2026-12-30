<?php

declare(strict_types=1);

namespace App\Probe\Exception;

use App\Probe\ValueObject\ProbeId;
use DomainException;

/** Auch für Sonden anderer Spieler. */
final class ProbeNotFoundException extends DomainException
{
    public function __construct(public readonly ProbeId $probeId)
    {
        parent::__construct(sprintf('Probe "%s" not found', $probeId));
    }
}
