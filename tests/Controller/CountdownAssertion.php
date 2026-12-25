<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\DomCrawler\Crawler;

/**
 * T-326: Eine Restzeit im HTML: Sekunden des Servers für den Countdown, lesbarer Text ohne JavaScript.
 */
trait CountdownAssertion
{
    private static function assertCountdown(Crawler $scope, int $seconds, string $text): void
    {
        $remaining = $scope->filter('[data-remaining]');
        self::assertCount(1, $remaining);
        self::assertSame('countdown', $remaining->attr('data-controller'));
        self::assertSame((string) $seconds, $remaining->attr('data-countdown-seconds-value'));
        self::assertSame($text, $remaining->text());
    }
}
