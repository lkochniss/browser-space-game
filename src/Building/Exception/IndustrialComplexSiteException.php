<?php

declare(strict_types=1);

namespace App\Building\Exception;

use App\Building\ValueObject\IndustrialComplexRefusal;
use DomainException;

/** T-340: Der Planet erfüllt die Bedingungen für einen Industriekomplex nicht. */
final class IndustrialComplexSiteException extends DomainException
{
    public function __construct(public readonly IndustrialComplexRefusal $refusal)
    {
        parent::__construct(match ($refusal) {
            IndustrialComplexRefusal::HOME_PLANET => 'The home planet cannot become an industrial world.',
            IndustrialComplexRefusal::NEEDS_SPACEPORT => 'An industrial complex needs a finished spaceport on the planet.',
            IndustrialComplexRefusal::HAS_MINES => 'An industrial complex needs a planet without mines.',
        });
    }
}
