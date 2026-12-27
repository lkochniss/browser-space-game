<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\PlanetStorageFullException;
use App\Ship\Model\Ship;

/**
 * PO-Entscheidung T-327: Im Web verfällt beim Entladen nichts. Die Menge, die passt, ist Fracht:
 * ohne Raumhafen kommt davon weniger an (T-331). Command und Konsole prüfen das nicht.
 */
readonly class UnloadStorageCheck
{
    public function __construct(private ClockInterface $clock)
    {
    }

    /**
     * Fehlt Fracht oder ein nötiger Raumhafen oder liegt das Schiff an keinem Planeten, lehnt das Command selbst ab.
     *
     * @throws PlanetStorageFullException
     */
    public function assertFits(Ship $ship, ResourceType $resource, int $amount): void
    {
        $planet = $ship->getPlanet();
        $now = $this->clock->now();
        if ($planet === null
            || $ship->getCargo()->getResource($resource) < $amount
            || !$planet->getCargoLanding($now)->accepts($resource)
        ) {
            return;
        }
        $fits = $planet->getUnloadableQuantity($resource, $amount, $now);
        if ($fits < $amount) {
            throw new PlanetStorageFullException($resource, $amount, $fits);
        }
    }
}
