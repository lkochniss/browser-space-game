<?php

declare(strict_types=1);

namespace App\Tests\Common\ValueObject;

use App\Common\ValueObject\Rounding;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** T-325: Nur Gleitkommareste gelten als ganze Zahl, echte Bruchteile werden weiter gerundet. */
final class RoundingTest extends TestCase
{
    /** @return iterable<string, array{float, float}> */
    public static function ceilCases(): iterable
    {
        yield 'Rest über der ganzen Zahl' => [15.000000000000002, 15.0];
        yield 'Rest knapp innerhalb der Toleranz' => [15.0000000005, 15.0];
        yield 'knapp außerhalb der Toleranz' => [15.000000002, 16.0];
        yield 'echter Bruchteil' => [15.001, 16.0];
        yield 'halbe' => [15.5, 16.0];
        yield 'Rest bei großem Wert' => [2427715584.0000005, 2427715584.0];
        yield 'echter Bruchteil bei großem Wert' => [2427715584.001, 2427715585.0];
    }

    /** @return iterable<string, array{float, float}> */
    public static function floorCases(): iterable
    {
        yield 'Rest unter der ganzen Zahl' => [28.999999999999996, 29.0];
        yield 'Rest knapp innerhalb der Toleranz' => [28.9999999995, 29.0];
        yield 'knapp außerhalb der Toleranz' => [28.999999998, 28.0];
        yield 'echter Bruchteil' => [28.999, 28.0];
        yield 'halbe' => [28.5, 28.0];
        yield 'Rest bei großem Wert' => [2427715583.9999995, 2427715584.0];
        yield 'echter Bruchteil bei großem Wert' => [2427715583.999, 2427715583.0];
    }

    #[DataProvider('ceilCases')]
    public function testCeil(float $value, float $expected): void
    {
        self::assertSame($expected, Rounding::ceil($value));
    }

    #[DataProvider('floorCases')]
    public function testFloor(float $value, float $expected): void
    {
        self::assertSame($expected, Rounding::floor($value));
    }
}
