<?php

declare(strict_types=1);

namespace App\Fleet\Exception;

use DomainException;

/**
 * T-332: Die beim Start gewählte Route geht nicht (mehr), z. B. weil ein Stopp verloren ist. Der Spieler wählt neu.
 */
final class RouteUnavailableException extends DomainException
{
    public function __construct()
    {
        parent::__construct('The chosen route is no longer possible, choose again');
    }
}
