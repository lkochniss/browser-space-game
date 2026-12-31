<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-316: Ein Planet auf der Galaxieseite.
 */
final readonly class GalaxyPlanet
{
    /**
     * @param string                 $label Typ, Größe und Kürzel
     * @param 'own'|'free'|'foreign' $owner
     * @param string                 $ownerLabel T-361: eigen, fremd oder frei, bei einer Ruine mit ihren Gebäuden
     * @param list<ColonyProvision>  $provisions T-384: Bedarf einer Kolonie und Bestand der Heimat, nur bei freien Planeten
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $owner,
        public string $ownerLabel,
        public array $provisions = [],
    ) {
    }

    public function isFree(): bool
    {
        return $this->owner === 'free';
    }
}
