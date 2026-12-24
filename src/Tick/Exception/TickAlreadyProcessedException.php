<?php

declare(strict_types=1);

namespace App\Tick\Exception;

use DomainException;

/**
 * T-209: Konsole und Web spulen gleichzeitig vor. Der Verlierer hält veraltete Objekte und bricht ab.
 */
final class TickAlreadyProcessedException extends DomainException
{
    public function __construct(public readonly int $tick)
    {
        parent::__construct(sprintf(
            'Tick %d wurde gerade an anderer Stelle verarbeitet. Bitte noch einmal vorspulen.',
            $tick,
        ));
    }
}
