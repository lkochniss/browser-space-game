<?php

declare(strict_types=1);

namespace App\Research\Exception;

use DomainException;

final class ResearchQueueFullException extends DomainException
{
    public function __construct(public readonly int $places)
    {
        parent::__construct(sprintf('Die Forschungs-Warteschlange ist voll (%d Plätze).', $places));
    }
}
