<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Common\ValueObject\AbstractUuid;
use App\Fleet\Model\Fleet;
use App\Planet\Model\Planet;
use App\Ship\Model\Ship;

/**
 * T-315: Kurze Anzeigenamen für Planeten, Schiffe und Flotten. Sie haben keine eigenen Namen, die vier Zeichen
 * der ID unterscheiden gleiche.
 */
final class ObjectLabel
{
    public static function planet(Planet $planet): string
    {
        return sprintf('%s, %s', $planet->getSolarSystem()?->getName() ?? 'Unbekanntes System', self::planetInSystem($planet));
    }

    public static function planetInSystem(Planet $planet): string
    {
        return sprintf('%s, %s %s', $planet->getType()->getLabel(), $planet->getSize()->getLabel(), self::short($planet->getId()));
    }

    public static function ship(Ship $ship): string
    {
        $class = $ship->getShipClass();
        $type = $class === null ? $ship->getType()->getLabel() : sprintf('%s Mk %d', ucfirst($class->getFamily()), $class->getTier());

        return sprintf('%s %s', $type, self::short($ship->getId()));
    }

    public static function fleet(Fleet $fleet): string
    {
        return sprintf('Flotte %s', self::short($fleet->getId()));
    }

    private static function short(AbstractUuid $id): string
    {
        return '#' . strtoupper(substr((string) $id, 0, 4));
    }
}
