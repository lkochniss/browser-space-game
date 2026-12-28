<?php

declare(strict_types=1);

namespace App\Tests\Planet;

use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;

/** T-357: Anteil am Schüttgutlager für Tests, in denen nur wenige Stoffe zählen. */
final class BulkShares
{
    /**
     * Den Rest bekommen Trümmer, die in kaum einem Test liegen: alle übrigen Erze haben 0 %.
     *
     * @param array<string, int> $percents ResourceType-Wert => Prozent
     */
    public static function set(Planet $planet, array $percents): void
    {
        $planet->setBulkShares([...$percents, ResourceType::DEBRIS_HIGH->value => 100 - array_sum($percents)]);
    }
}
