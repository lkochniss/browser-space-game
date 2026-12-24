<?php

declare(strict_types=1);

namespace App\Common\Exception;

use DomainException;

final class InvalidTimeAdvanceException extends DomainException
{
    public static function notPositive(int $seconds): self
    {
        return new self(sprintf('Vorspulen braucht mindestens 1 Sekunde, angegeben: %d.', $seconds));
    }

    public static function tooLong(int $seconds, int $maxSeconds): self
    {
        return new self(sprintf(
            'Vorspulen geht um höchstens %d Tage auf einmal (%d Sekunden), angegeben: %d.',
            intdiv($maxSeconds, 86_400),
            $maxSeconds,
            $seconds,
        ));
    }

    public static function tooFar(int $seconds): self
    {
        return new self(sprintf('Vorspulen um %d Sekunden geht nicht: zu weit in der Zukunft.', $seconds));
    }
}
