<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

/**
 * T-295: Die beiden Antriebe, die alle Schiffe eines Spielers haben.
 */
final readonly class Drives
{
    /** @param Drive|null $interstellar NULL ohne Forschung `ftl_hyperdrive` */
    public function __construct(
        public Drive $system,
        public ?Drive $interstellar,
    ) {
    }
}
