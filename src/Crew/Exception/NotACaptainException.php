<?php

declare(strict_types=1);

namespace App\Crew\Exception;

use App\Crew\Model\Crew;
use DomainException;

/** T-348: Schiffe und Boost sind für Captains, Gouverneure haben eigene Aktionen. */
class NotACaptainException extends DomainException
{
    public function __construct(Crew $crew)
    {
        parent::__construct(sprintf('Crew "%s" is a %s, not a captain', $crew->getId(), $crew->getType()->value));
    }
}
