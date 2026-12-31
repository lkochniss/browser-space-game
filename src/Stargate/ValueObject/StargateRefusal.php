<?php

declare(strict_types=1);

namespace App\Stargate\ValueObject;

/** T-279: Warum eine Aktion am Sternentor nicht geht. */
enum StargateRefusal: string
{
    case UNKNOWN_STAGE = 'unknown_stage';
    case ALREADY_DONE = 'already_done';
    case ALREADY_STARTED = 'already_started';
    case PREVIOUS_STAGE_OPEN = 'previous_stage_open';
    case NOT_ENOUGH_PLANETS = 'not_enough_planets';
    case NOTHING_STARTED = 'nothing_started';
}
