<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\ValueObject\BuildingType;

/** T-362 */
final class BuildingEffectConsoleTest extends ConsoleTestCase
{
    public function test_the_build_menu_describes_every_building_and_refuses_those_without_effect(): void
    {
        $output = preg_replace('/\s+/', ' ', $this->play(['Gebäude bauen', 'Tempel', 'Gebäude bauen', 'Tritiummine', 'Beenden']));

        foreach (BuildingType::cases() as $type) {
            self::assertStringContainsString($type->getDescription(), $output, $type->value);
        }
        self::assertStringContainsString('Tempel hat noch keine Wirkung', $output);
        self::assertStringContainsString('Tritiummine geht hier nicht: Auf diesem Planeten gibt es kein Vorkommen.', $output);
        self::assertFalse($this->home->hasBuildingOfType(BuildingType::TEMPLE));
        self::assertFalse($this->home->hasBuildingOfType(BuildingType::TRITIUM_MINE));
    }
}
