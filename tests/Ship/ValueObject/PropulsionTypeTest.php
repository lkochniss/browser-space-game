<?php

declare(strict_types=1);

namespace App\Tests\Ship\ValueObject;

use App\Ship\ValueObject\PropulsionType;
use PHPUnit\Framework\TestCase;

final class PropulsionTypeTest extends TestCase
{
    public function test_values_of_all_drives(): void
    {
        $values = [];
        foreach (PropulsionType::cases() as $type) {
            $values[$type->value] = [$type->getSpeedMultiplier(), $type->getMaxSystemRange(), $type->getRequiredResearchSlug()];
            self::assertSame($type->getMaxSystemRange() > 0, $type->isFtl());
        }

        self::assertSame([
            'hydrogen' => [1.0, 0, null],
            'ion' => [1.2, 0, 'propulsion_ion'],
            'fusion' => [1.4, 0, 'propulsion_fusion'],
            'antimatter' => [1.6, 0, 'propulsion_antimatter'],
            'hyperdrive' => [1.0, 2, 'ftl_hyperdrive'],
            'warp' => [1.3, 4, 'ftl_warp'],
            'jumpdrive' => [1.6, 10, 'ftl_jumpdrive'],
        ], $values);
    }
}
