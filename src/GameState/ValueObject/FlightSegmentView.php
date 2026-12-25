<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Fleet\ValueObject\FlightSegment;

/**
 * T-333: Ein Abschnitt in der Flugvorschau.
 */
final readonly class FlightSegmentView
{
    /** @param int $supplies Verbrauch je Schiff und je Wasser, Nahrung und Sauerstoff */
    public function __construct(
        public string $label,
        public string $durationLabel,
        public int $supplies,
    ) {
    }

    /** @param bool $known FALSE: der Name des Systems darf nicht dastehen */
    public static function of(FlightSegment $segment, bool $known = true): self
    {
        return new self($known ? ObjectLabel::segment($segment) : 'Sprung zum Rand eines unentdeckten Systems', DurationLabel::fromSeconds($segment->seconds), $segment->supplies());
    }
}
