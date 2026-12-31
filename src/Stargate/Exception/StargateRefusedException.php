<?php

declare(strict_types=1);

namespace App\Stargate\Exception;

use App\Stargate\ValueObject\StargateRefusal;
use DomainException;

final class StargateRefusedException extends DomainException
{
    /**
     * @param int|null $stage           die gewünschte Stufe, NULL beim Pausieren und Fortsetzen
     * @param int      $requiredPlanets nur bei NOT_ENOUGH_PLANETS
     * @param int      $planets         nur bei NOT_ENOUGH_PLANETS
     */
    public function __construct(
        public readonly StargateRefusal $refusal,
        public readonly ?int $stage = null,
        public readonly int $requiredPlanets = 0,
        public readonly int $planets = 0,
    ) {
        parent::__construct(sprintf('Stargate refuses (stage %s): %s', $stage ?? '-', $refusal->value));
    }
}
