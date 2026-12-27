<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\StorageTooSmall;
use DomainException;

/**
 * T-317: An einem Zwischenstopp liegt nicht genug zum Tanken, und eine andere versorgte Route gibt es nicht.
 */
final class StopoverSuppliesMissingException extends DomainException
{
    /**
     * @param array<string, int>    $missing  ResourceType-Wert => fehlende Menge
     * @param list<StorageTooSmall> $tooSmall T-337: Rohstoffe, deren Menge an diesem Stopp nie zugleich liegt
     */
    public function __construct(
        public readonly Planet $planet,
        public readonly array $missing,
        public readonly array $tooSmall = [],
    ) {
        $parts = [];
        foreach ($missing as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, $resource);
        }
        parent::__construct(sprintf(
            'The stopover at planet %s (%s) cannot refuel the ship: missing %s. Bring supplies there first, no other route has enough',
            $planet->getId(),
            $planet->getSolarSystem()?->getName() ?? 'unknown system',
            implode(', ', $parts),
        ) . StorageTooSmall::describe($tooSmall));
    }
}
