<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Common\ValueObject\Rounding;
use App\Planet\Model\Planet;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteGoodBlocker;
use App\Trade\ValueObject\RouteLoad;
use DateTimeImmutable;

/**
 * T-341: Was eine Handelsroute lädt und ob sich die Fahrt lohnt. Nur lesend.
 *
 * Je Ware höchstens Zielmenge minus Bestand am Ziel, nur was dort ins Lager passt, und nur, was an der Quelle über dem
 * Mindestbestand liegt. Eine Einzelfahrt liefert ihre feste Menge, egal was am Ziel liegt.
 */
readonly class TradeRouteLoadPlanner
{
    /** So viele Ticks soll ein Versorger reichen: darunter gilt er am Ziel als knapp, und so viel bleibt als Vorgabe an der Quelle. */
    public const SUPPLY_TICKS = 96;

    /** Ab diesem Anteil des Laderaums lohnt sich eine Fahrt. */
    private const MIN_LOAD = 0.1;

    public function __construct(private PopulationConsumptionConfig $consumption)
    {
    }

    /** Bedarf der Einwohner für SUPPLY_TICKS. Sauerstoff verbrauchen sie nicht. */
    public function supplyNeed(Planet $planet, ResourceType $type): int
    {
        return self::SUPPLY_TICKS * $this->consumption->getDemandPerTick($type, $planet->getType(), $planet->getPopulation()->getTotal());
    }

    /**
     * Startet die Route jetzt? Ja, wenn sich die Fahrt in einer der beiden Richtungen lohnt: sonst bliebe die Rückfracht liegen,
     * sobald das Ziel versorgt ist.
     */
    public function isWorthTheTrip(TradeRoute $route, RouteLoad $outbound, DateTimeImmutable $now): bool
    {
        return $outbound->isWorthTheTrip() || $this->plan($route, false, $now)->isWorthTheTrip();
    }

    /** Ein Versorger der Hinfracht ist am Ziel knapp, und an der Quelle liegt etwas davon. */
    public function isTargetShort(TradeRoute $route): bool
    {
        foreach ($route->getOutboundGoods() as $good) {
            if ($this->isShort($route->getTargetPlanet(), $good->resource)
                && $route->getSourcePlanet()->getResourceAmount($good->resource) > $good->reserve
                && $route->getBoundShip()->getCargo()->getResource($good->resource) === 0
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool               $outbound Hinfracht, sonst Rückfracht
     * @param array<string, int> $forTank  ResourceType-Wert => Menge, die der Tank noch vom Startplaneten braucht. Er geht vor
     */
    public function plan(TradeRoute $route, bool $outbound, DateTimeImmutable $now, array $forTank = []): RouteLoad
    {
        [$from, $to] = $outbound
            ? [$route->getSourcePlanet(), $route->getTargetPlanet()]
            : [$route->getTargetPlanet(), $route->getSourcePlanet()];
        $goods = $outbound ? $route->getOutboundGoods() : $route->getReturnGoods();
        $landing = $to->getCargoLanding($now);
        $cargo = $route->getBoundShip()->getCargo();

        $amounts = $blockers = $room = [];
        $goal = 0.0;
        foreach (self::suppliesFirst($goods) as $good) {
            $type = $good->resource;
            $volume = ResourceVolumeConfig::getMultiForResource($type);
            if (!$landing->accepts($type)) {
                $blockers[$type->value] = RouteGoodBlocker::NEEDS_SPACEPORT;
                continue;
            }
            $goal += ($route->isSingleTrip() ? $good->target : $landing->wholeLots($good->target)) * $volume;
            $wanted = $route->isSingleTrip() ? $good->target : $good->target - $to->getResourceAmount($type);
            if ($wanted <= 0) {
                $blockers[$type->value] = RouteGoodBlocker::TARGET_FILLED;
                continue;
            }
            if (!$route->isSingleTrip()) {
                // Waren derselben Lagerart teilen sich den Platz.
                $kind = $type->getStorageKind();
                $room[$kind->value] ??= (float) $to->getStorageVolumeFree($kind, $now);
                $fits = (int) Rounding::floor($room[$kind->value] / $volume);
                $wanted = $landing->landed($type, $wanted) <= $fits ? $wanted : $landing->cargoFor($fits);
                if ($wanted <= 0) {
                    $blockers[$type->value] = RouteGoodBlocker::TARGET_STORAGE_FULL;
                    continue;
                }
            }
            $spare = max(0, $from->getResourceAmount($type) - (int) $good->reserve - ($forTank[$type->value] ?? 0));
            $amount = min($wanted, $cargo->getResource($type) + $spare);
            if ($amount <= 0) {
                $blockers[$type->value] = RouteGoodBlocker::SOURCE_EMPTY;
                continue;
            }
            // Ohne Raumhafen zerfiele ein angebrochenes Los beim Eintritt.
            $amount = $route->isSingleTrip() ? $amount : $landing->wholeLots($amount);
            if ($amount > 0) {
                $amounts[$type->value] = $amount;
                if (!$route->isSingleTrip()) {
                    $room[$type->getStorageKind()->value] -= $landing->landed($type, $amount) * $volume;
                }
            }
        }

        $hold = $this->hold($route, $goods);
        $amounts = self::fit($amounts, $hold);
        if (!$route->isSingleTrip()) {
            $amounts = array_filter(array_map($landing->wholeLots(...), $amounts));
        }

        $isUrgent = false;
        foreach ($amounts as $value => $amount) {
            $isUrgent = $isUrgent || $this->isShort($to, ResourceType::from($value));
        }

        return new RouteLoad(
            $amounts,
            $blockers,
            self::volumeOf($amounts),
            // Eine Zielmenge unter der Grenze würde sonst nie geliefert.
            $route->isSingleTrip() ? 0.0 : min(self::MIN_LOAD * $route->getBoundShip()->getCargoVolumeCapacity(), $goal),
            $isUrgent,
            $hold,
        );
    }

    private function isShort(Planet $planet, ResourceType $type): bool
    {
        return $planet->getResourceAmount($type) < $this->supplyNeed($planet, $type);
    }

    /**
     * Laderaum ohne fremde Fracht und Passagiere. Fracht dieser Richtung zählt als frei, sie steckt schon in den Mengen.
     *
     * @param list<RouteGood> $goods
     */
    private function hold(TradeRoute $route, array $goods): float
    {
        $ship = $route->getBoundShip();
        $hold = (float) ($ship->getCargoVolumeCapacity() - $ship->getCargoVolumeUsed());
        foreach ($goods as $good) {
            $hold += $ship->getCargo()->getResource($good->resource) * ResourceVolumeConfig::getMultiForResource($good->resource);
        }

        return max(0.0, min($hold, (float) $ship->getCargoVolumeCapacity()));
    }

    /**
     * Versorger vor, dann Listenreihenfolge. Passen nicht einmal die Versorger, teilen sie sich den Raum im Verhältnis ihrer
     * Mengen: sonst verhungert eine Kolonie, während das Schiff nur Wasser fährt.
     *
     * @param array<string, int> $amounts Versorger zuerst
     *
     * @return array<string, int>
     */
    private static function fit(array $amounts, float $hold): array
    {
        $supplies = array_filter($amounts, static fn (string $value): bool => self::isSupply(ResourceType::from($value)), ARRAY_FILTER_USE_KEY);
        $needed = self::volumeOf($supplies);
        $loaded = $needed <= $hold ? $supplies : array_map(static fn (int $amount): int => (int) Rounding::floor($amount * $hold / $needed), $supplies);
        foreach ($amounts as $value => $amount) {
            $volume = ResourceVolumeConfig::getMultiForResource(ResourceType::from($value));
            $free = max(0.0, $hold - self::volumeOf($loaded));
            $already = $loaded[$value] ?? 0;
            $loaded[$value] = $already + min($amount - $already, (int) Rounding::floor($free / $volume));
        }

        return array_filter($loaded);
    }

    /** @param array<string, int> $amounts */
    private static function volumeOf(array $amounts): float
    {
        $volume = 0.0;
        foreach ($amounts as $value => $amount) {
            $volume += $amount * ResourceVolumeConfig::getMultiForResource(ResourceType::from($value));
        }

        return $volume;
    }

    /**
     * @param list<RouteGood> $goods
     *
     * @return list<RouteGood>
     */
    private static function suppliesFirst(array $goods): array
    {
        return [
            ...array_filter($goods, static fn (RouteGood $good): bool => self::isSupply($good->resource)),
            ...array_filter($goods, static fn (RouteGood $good): bool => !self::isSupply($good->resource)),
        ];
    }

    private static function isSupply(ResourceType $type): bool
    {
        return $type->getCategory() === ResourceCategory::RENEWABLE;
    }
}
