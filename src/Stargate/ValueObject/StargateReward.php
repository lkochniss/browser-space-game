<?php

declare(strict_types=1);

namespace App\Stargate\ValueObject;

/** T-279: Was eine fertige Stufe bringt. Die Höhe steht an der Stufe, die Wirkung rechnet `StargateBonuses`. */
enum StargateReward: string
{
    case PLANET_SLOTS = 'planet_slots';
    case CARGO_VOLUME = 'cargo_volume';
    case FLIGHT_TIME = 'flight_time';

    public function describe(int $amount): string
    {
        return match ($this) {
            self::PLANET_SLOTS => $amount === 1 ? 'Du kannst einen Planeten mehr besitzen.' : sprintf('Du kannst %d Planeten mehr besitzen.', $amount),
            self::CARGO_VOLUME => sprintf('Alle Transporter fassen %d %% mehr, auch schon gebaute.', $amount),
            self::FLIGHT_TIME => sprintf('Flüge deiner Schiffe dauern %d %% kürzer. Was schon fliegt, behält seine Ankunft.', $amount),
        };
    }
}
