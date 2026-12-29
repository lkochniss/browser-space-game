<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

use App\Common\ValueObject\Rounding;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;

/** T-358: Vorrat für die Flüge einer Handelsroute, je ResourceType-Wert. Er geht der Ware vor. */
final readonly class RouteSupplies
{
    /**
     * @param array<string, int> $fromPlanet was Tank und Laderaum noch vom Startplaneten brauchen
     * @param array<string, int> $aboard     was beim Abflug als Vorrat im Laderaum liegt und keine Ware ist
     */
    public function __construct(public array $fromPlanet = [], public array $aboard = [])
    {
    }

    /**
     * m³, die dieser Vorrat im Laderaum belegt. Geladen wird je Rohstoff in ganzen m³, und ein Rest kann schon an Bord sein: darum
     * aufgerundet und 1 m³ Luft, sonst fehlte dem Rückflug am Ende eine Einheit.
     *
     * @param array<string, int> $amounts ResourceType-Wert => Menge
     */
    public static function volumeOf(array $amounts): float
    {
        $volume = 0.0;
        foreach ($amounts as $value => $amount) {
            $volume += $amount > 0 ? Rounding::ceil($amount * ResourceVolumeConfig::getMultiForResource(ResourceType::from($value))) + 1 : 0;
        }

        return $volume;
    }
}
