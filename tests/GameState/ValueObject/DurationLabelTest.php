<?php

declare(strict_types=1);

namespace App\Tests\GameState\ValueObject;

use App\GameState\ValueObject\DurationLabel;
use PHPUnit\Framework\TestCase;

/**
 * T-326: Die Fälle in `tests/js/duration-cases.json` gelten für Server und Countdown (`node --test`).
 */
final class DurationLabelTest extends TestCase
{
    public function test_labels_equal_the_cases_shared_with_the_countdown(): void
    {
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../js/duration-cases.json'), true, 512, \JSON_THROW_ON_ERROR);
        self::assertNotEmpty($cases);

        foreach ($cases as [$seconds, $label]) {
            self::assertSame($label, DurationLabel::fromSeconds($seconds), (string) $seconds);
        }
    }
}
