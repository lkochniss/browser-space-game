<?php

declare(strict_types=1);

namespace App\Tests\Research\Service;

use App\Building\Service\BuildingUnlockConfig;
use App\Building\ValueObject\BuildingType;
use App\Research\Service\ResearchTree;
use PHPUnit\Framework\TestCase;

/**
 * T-280: Forschungsbeschreibungen sind für Spieler geschrieben.
 */
final class ResearchDescriptionTest extends TestCase
{
    /** Englische Begriffe, die nicht wörtlich aus den Enum-Werten folgen. */
    private const ENGLISH_WORDS = ['Mines', 'Mine', 'Storage', 'Smelter', 'Shipyard', 'Telescope', 'Probe', 'Lab', 'Building', 'Travel', 'Slots?', 'Foundation', 'Endgame', 'Tree'];

    public function test_no_description_names_a_building_in_english_or_a_ticket(): void
    {
        $english = self::ENGLISH_WORDS;
        foreach (BuildingType::cases() as $type) {
            // 'probe_lab' trifft auch "Probe-Lab" und "Probe Lab". 'hub', 'hq' und 'depot' sind auch deutsch.
            if (!in_array($type, [BuildingType::HUB, BuildingType::HQ, BuildingType::DEPOT], true)) {
                $english[] = str_replace('_', '[ _-]?', $type->value);
            }
        }
        $pattern = '/\b(' . implode('|', $english) . ')\b|\bT-\d+/iu';

        $found = [];
        foreach ((new ResearchTree())->all() as $slug => $node) {
            if (preg_match($pattern, $node->description, $match) === 1) {
                $found[] = sprintf('%s: "%s" in "%s"', $node->slug, $match[0], $node->description);
            }
        }

        self::assertSame([], $found);
    }

    public function test_each_description_names_exactly_the_buildings_its_research_unlocks(): void
    {
        $config = new BuildingUnlockConfig();
        $unlocked = [];
        foreach (BuildingType::cases() as $type) {
            $required = $config->requiredResearch($type);
            if ($required !== null) {
                $unlocked[$required['slug']][] = $type->getLabel();
            }
        }
        self::assertNotEmpty($unlocked);

        $tree = new ResearchTree();
        foreach ($tree->all() as $node) {
            $named = [];
            foreach (BuildingType::cases() as $type) {
                if (preg_match('/(?<![\p{L}-])' . preg_quote($type->getLabel(), '/') . '(?![\p{L}-])/u', $node->description) === 1) {
                    $named[] = $type->getLabel();
                }
            }

            self::assertEqualsCanonicalizing($unlocked[$node->slug] ?? [], $named, $node->slug . ': ' . $node->description);
        }
        foreach (array_keys($unlocked) as $slug) {
            self::assertTrue($tree->has($slug), $slug);
        }
    }
}
