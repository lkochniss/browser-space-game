<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Common\ValueObject\AbstractUuid;
use App\Building\Model\Building;
use App\Crew\Model\Crew;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\Nebula;
use App\POI\Model\PirateNest;
use App\POI\Model\Poi;
use App\POI\Model\SalvageableField;
use App\POI\Model\SpaceStation;
use App\POI\Model\Wormhole;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FlightSegment;
use App\Fleet\ValueObject\FlightSegmentKind;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Probe\Model\Probe;
use App\Ship\Model\Ship;
use App\SolarSystem\Model\SolarSystem;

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

    /** T-333: Ein System steht für seinen Rand. */
    public static function place(Planet|SolarSystem $place): string
    {
        return $place instanceof Planet ? self::planet($place) : sprintf('Rand von %s', $place->getName());
    }

    /** T-333: "nach ..." oder "zum Rand von ..." */
    public static function toPlace(Planet|SolarSystem $place): string
    {
        return ($place instanceof Planet ? 'nach ' : 'zum ') . self::place($place);
    }

    /** T-333: Ein Abschnitt eines Flugs. */
    public static function segment(FlightSegment $segment): string
    {
        $to = $segment->to;
        $system = $to instanceof SolarSystem ? $to->getName() : 'unbekanntem System';

        return match ($segment->kind) {
            FlightSegmentKind::IN_SYSTEM => 'Flug im System',
            FlightSegmentKind::TO_RIM => sprintf('Zum Rand von %s', $system),
            FlightSegmentKind::JUMP => sprintf('Sprung zum Rand von %s', $system),
            FlightSegmentKind::TO_PLANET => sprintf('Vom Rand zu %s', $to instanceof Planet ? self::planet($to) : 'unbekanntem Planeten'),
        };
    }

    public static function planetInSystem(Planet $planet): string
    {
        return sprintf('%s, %s %s', $planet->getType()->getLabel(), $planet->getSize()->getLabel(), self::short($planet->getId()));
    }

    /** T-383: Planet in einer Auswahl der Konsole: Typ, System und die Kennzeichnung gleicher. */
    public static function planetChoice(Planet $planet): string
    {
        return sprintf('%s, %s %s', $planet->getType()->getLabel(), $planet->getSolarSystem()?->getName() ?? 'Unbekanntes System', self::short($planet->getId()));
    }

    /** T-361: Ein Planet ohne Besitzer, bei einer Ruine mit dem, was noch steht. */
    public static function free(Planet $planet): string
    {
        $buildings = $planet->getBuildings()->count();

        return match (true) {
            !$planet->isRuin() => 'frei',
            $buildings === 0 => 'frei, Ruine ohne Gebäude',
            default => sprintf('frei, Ruine mit %d %s', $buildings, $buildings === 1 ? 'Gebäude' : 'Gebäuden'),
        };
    }

    /**
     * T-391: Lagerart wie im Status. Gleicht ein anderes Gebäude des Planeten in Art, Stufe und Lagerart, folgt das Kurzkennzeichen.
     * Steht hinter Name und Stufe, mit führendem Leerzeichen, sonst leer.
     */
    public static function buildingMarks(Building $building): string
    {
        $kinds = static fn (Building $b): string => $b->getStorageKinds() === []
            ? ''
            : sprintf(' [%s]', implode(', ', array_map(static fn (StorageKind $kind): string => $kind->getLabel(), $b->getStorageKinds())));
        $own = $kinds($building);
        foreach ($building->getPlanet()?->getBuildings() ?? [] as $other) {
            if (!$other->getId()->equals($building->getId())
                && $other->getType() === $building->getType()
                && $other->getLevel() === $building->getLevel()
                && $kinds($other) === $own
            ) {
                return $own . ' ' . self::short($building->getId());
            }
        }

        return $own;
    }

    /** T-391: "Depot Stufe 1 [Schüttgut] #ABCD". */
    public static function building(Building $building): string
    {
        return sprintf('%s Stufe %d%s', $building->getType()->getLabel(), $building->getLevel(), self::buildingMarks($building));
    }

    /** T-391 */
    public static function poi(Poi $poi): string
    {
        $kind = match (true) {
            $poi instanceof AsteroidField => 'Asteroidenfeld',
            $poi instanceof DebrisField => 'Trümmerfeld',
            $poi instanceof Nebula => 'Nebel',
            $poi instanceof Wormhole => 'Wurmloch',
            $poi instanceof SpaceStation => 'Raumstation',
            $poi instanceof PirateNest => 'Piratennest',
            default => 'Objekt',
        };

        return sprintf('%s %s', $kind, self::short($poi->getId()));
    }

    /** T-396: "300 Eisenbarren, 100 Stahl", leer "nichts". */
    public static function contents(SalvageableField $field): string
    {
        $parts = [];
        foreach ($field->getContents() as $value => $amount) {
            $parts[] = sprintf('%d %s', $amount, ResourceType::from($value)->getLabel());
        }

        return $parts === [] ? 'nichts' : implode(', ', $parts);
    }

    public static function player(Player $player): string
    {
        return sprintf('Spieler %s', self::short($player->getId()));
    }

    public static function ship(Ship $ship): string
    {
        return sprintf('%s %s', self::shipType($ship), self::short($ship->getId()));
    }

    /** T-343: Typ ohne Kennung. */
    public static function shipType(Ship $ship): string
    {
        return $ship->getShipClass()?->getLabel() ?? $ship->getType()->getLabel();
    }

    public static function fleet(Fleet $fleet): string
    {
        return sprintf('Flotte %s', self::short($fleet->getId()));
    }

    public static function crew(Crew $crew): string
    {
        return sprintf('%s %s', $crew->getType()->getLabel(), self::short($crew->getId()));
    }

    public static function probe(Probe $probe): string
    {
        return sprintf('%s %s', $probe->getType()->getLabel(), self::short($probe->getId()));
    }

    private static function short(AbstractUuid $id): string
    {
        return '#' . strtoupper(substr((string) $id, 0, 4));
    }
}
