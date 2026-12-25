<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use DomainException;

/**
 * T-257: Ein Depot braucht bei Bau und Ausbau eine Lagerart, andere Gebäude haben keine.
 */
class InvalidStorageKindException extends DomainException
{
    /** @param bool $missing TRUE: die Lagerart fehlt, FALSE: das Gebäude hat keine */
    private function __construct(string $message, public readonly BuildingType $type, public readonly bool $missing)
    {
        parent::__construct($message);
    }

    public static function missing(BuildingType $type): self
    {
        return new self(sprintf('%s braucht eine Lagerart, die vergrößert wird.', $type->value), $type, true);
    }

    public static function notSupported(BuildingType $type): self
    {
        return new self(sprintf('%s hat keine wählbare Lagerart.', $type->value), $type, false);
    }
}
