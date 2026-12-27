<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-341: Eine Ware einer Route in einer Richtung mit den Beständen von jetzt. */
final readonly class TradeGoodView
{
    /**
     * @param string $resource  Anzeigename
     * @param int    $stockFrom Bestand, wo sie geladen wird
     * @param int    $stockTo   Bestand, wo sie abgeladen wird
     */
    public function __construct(
        public string $resource,
        public int $target,
        public int $reserve,
        public int $stockFrom,
        public int $stockTo,
    ) {
    }
}
