<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-316: Ein Rohstoff, den ein Kolonieschiff für die neue Kolonie mitnimmt.
 */
final readonly class ColonyProvision
{
    /**
     * @param int $required Menge, die beim Start an Bord sein muss
     * @param int $onBoard  davon schon geladen, z. B. nach einem abgebrochenen Flug
     * @param int $inStock  Bestand des Abflugplaneten, aus ihm wird auch getankt
     */
    public function __construct(
        public string $resource,
        public int $required,
        public int $onBoard,
        public int $inStock,
    ) {
    }
}
