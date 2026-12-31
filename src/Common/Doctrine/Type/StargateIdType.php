<?php

declare(strict_types=1);

namespace App\Common\Doctrine\Type;

use App\Stargate\ValueObject\StargateId;

final class StargateIdType extends AbstractUuidType
{
    public const NAME = 'stargate_id';

    public function getName(): string
    {
        return self::NAME;
    }

    protected function getValueObjectClass(): string
    {
        return StargateId::class;
    }
}
