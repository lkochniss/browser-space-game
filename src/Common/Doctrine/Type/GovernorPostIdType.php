<?php

declare(strict_types=1);

namespace App\Common\Doctrine\Type;

use App\Governor\ValueObject\GovernorPostId;

final class GovernorPostIdType extends AbstractUuidType
{
    public const NAME = 'governor_post_id';

    public function getName(): string
    {
        return self::NAME;
    }

    protected function getValueObjectClass(): string
    {
        return GovernorPostId::class;
    }
}
