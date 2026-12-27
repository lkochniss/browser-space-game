<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-349: Warum sich eine Aufgabe nicht anlegen oder ändern lässt. */
enum GovernorTaskRefusal: string
{
    case SAME_PLANET = 'same_planet';
    case INVALID_AMOUNT = 'invalid_amount';
    /** Trümmer kommen aus der Bergung, kein Planet erzeugt sie. */
    case NOT_PRODUCIBLE = 'not_producible';
}
