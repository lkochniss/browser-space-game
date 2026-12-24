<?php

declare(strict_types=1);

namespace App\Planet\ValueObject;

/**
 * T-294: Was ein Kolonieflug vor dem Start zeigt.
 */
final readonly class ColonyFlightPreview
{
    /**
     * @param int|null    $durationSeconds NULL, wenn es ohne Forschung keinen Weg gibt
     * @param string|null $blocker         warum der Flug nicht starten kann, NULL wenn er kann
     */
    public function __construct(
        public ?int $durationSeconds,
        public ?int $ticks,
        public ?string $blocker,
    ) {
    }
}
