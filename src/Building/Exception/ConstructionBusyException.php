<?php

declare(strict_types=1);

namespace App\Building\Exception;

use DomainException;

/** T-365: Ein sofortiger Start geht nicht: kein Bau frei, oder es warten schon Aufträge. Trifft nur den Gouverneur, er reiht nie ein. */
class ConstructionBusyException extends DomainException
{
    public function __construct()
    {
        parent::__construct('No construction can start right now: all crews are busy or orders are waiting.');
    }
}
