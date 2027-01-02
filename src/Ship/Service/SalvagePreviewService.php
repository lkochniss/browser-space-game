<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\ValueObject\Rounding;
use App\GameState\ValueObject\ObjectLabel;
use App\POI\Model\SalvageableField;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\SalvageLimit;
use App\Ship\ValueObject\SalvagePreview;
use DateTimeImmutable;

/**
 * T-405: Rechnet vor dem Start, wie viel Lagerplatz eine Bergung höchstens belegt. Nur lesend. Entladen wird am Heimatplaneten.
 * Der Tank zählt nicht mit.
 */
readonly class SalvagePreviewService
{
    /** Mehr als jedes Lager fasst. */
    private const int UNBOUNDED = 1_000_000_000;

    /** NULL: das Schiff hat keinen Planeten zum Entladen. */
    public function preview(Ship $ship, SalvageableField $field, ResourceType $resource, ?SalvageLimit $limit, DateTimeImmutable $now): ?SalvagePreview
    {
        $planet = $ship->getHomePlanet() ?? $ship->getPlanet();
        if ($planet === null) {
            return null;
        }
        $units = $ship->maxAddableResource($resource, $field->getAmount($resource));
        if ($limit?->amount !== null) {
            $units = min($units, $limit->amount);
        }
        if ($limit?->hours !== null) {
            $units = min($units, $limit->hours * 60 * $ship->getType()->getSalvageRatePerMinute());
        }
        $multi = ResourceVolumeConfig::getMultiForResource($resource);

        return new SalvagePreview(
            $resource,
            ObjectLabel::planet($planet),
            $units,
            $multi,
            (int) Rounding::floor($planet->maxAddableQuantity($resource, self::UNBOUNDED, $now) * $multi),
            $ship->getCargo()->getResource($resource),
            $planet->getUnloadableQuantity($resource, self::UNBOUNDED, $now),
            $planet->getCargoLanding($now)->accepts($resource),
            $ship->getType()->getSalvageRatePerMinute(),
        );
    }
}
