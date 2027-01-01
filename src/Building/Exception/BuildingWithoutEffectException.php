<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use DomainException;

/**
 * T-362: Ein Gebäude, das hier nichts bewirken würde, wird weder gebaut noch ausgebaut. Vorhandene bleiben stehen und lassen
 * sich abreißen.
 */
final class BuildingWithoutEffectException extends DomainException
{
    public function __construct(public readonly BuildingType $type, public readonly bool $noDeposit)
    {
        parent::__construct(sprintf(
            $noDeposit ? 'Building "%s" needs a deposit on the planet.' : 'Building "%s" has no effect yet.',
            $type->value,
        ));
    }

    /** `null`, wenn das Gebäude auf diesem Planeten etwas bewirkt. Ein erschöpftes Vorkommen zählt nicht. */
    public static function find(Planet $planet, BuildingType $type): ?self
    {
        if (!$type->hasEffect()) {
            return new self($type, false);
        }
        $resource = match ($type) {
            BuildingType::PLASTIC_RESIN_MINE => ResourceType::PLASTIC_RESIN,
            BuildingType::TRITIUM_MINE => ResourceType::TRITIUM_ORE,
            default => null,
        };
        if ($resource === null) {
            return null;
        }
        foreach ($planet->getResourceDeposits() as $deposit) {
            if ($deposit->getResourceType() === $resource && $deposit->getAmount() > 0) {
                return null;
            }
        }

        return new self($type, true);
    }
}
