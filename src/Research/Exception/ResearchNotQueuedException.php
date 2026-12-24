<?php

declare(strict_types=1);

namespace App\Research\Exception;

use App\Research\ValueObject\ResearchId;
use DomainException;

final class ResearchNotQueuedException extends DomainException
{
    public function __construct(ResearchId $id)
    {
        parent::__construct(sprintf('Die Forschung %s steht nicht in deiner Warteschlange.', $id));
    }
}
