<?php

declare(strict_types=1);

namespace App\Fleet\ValueObject;

use App\Planet\Model\Planet;

/**
 * T-332: Was die ganze Flotte an einem Zwischenstopp tankt, mit dem heutigen Bestand dort gerechnet.
 */
final readonly class StopRefuel
{
    /**
     * @param array<string, int> $amounts ResourceType-Wert => Menge, für alle Tankvorräte, auch 0
     * @param int                $left    was vom knappsten Tankvorrat am Planeten bleibt, negativ: so viel fehlt für die nächste Etappe
     */
    public function __construct(
        public Planet $planet,
        public array $amounts,
        public int $left,
    ) {
    }

    /** Die Flotte müsste dort heute auf Nachschub warten. */
    public function isShort(): bool
    {
        return $this->left < 0;
    }
}
