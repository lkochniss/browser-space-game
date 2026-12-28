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

    /** T-349: Eine Tagesmenge hat Zeit. Mit volleren Schiffen kostet sie den Startplaneten weniger Vorrat für die Flüge. */
    private const MIN_DAILY_LOAD = 0.5;

    /** T-349: Ab dieser Stunde des Spieltags (UTC) genügt `MIN_LOAD`: was bis dahin nicht zusammenkam, wird heute nicht mehr viel mehr. */
    private const DAILY_LAST_HOURS = 18;

    /** T-349: So oft soll eine Fahrt mit Tagesmenge bringen, was sie selbst vom Vorrat der Quelle verbraucht. */
    private const DAILY_PER_TANK = 5;

    public function __construct(private PopulationConsumptionConfig $consumption)
    {
    }

    /** Bedarf der Einwohner für SUPPLY_TICKS. Sauerstoff verbrauchen sie nur ohne Atemluft (T-338). */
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

    /**
     * Ein Versorger der Hinfracht ist am Ziel knapp, und die nächste Fahrt brächte etwas davon. Belegt Fracht, die auch an der Quelle
     * nicht von Bord kann, den Laderaum, brächte sie nichts: dann lohnt der Heimweg nicht.
     */
    public function isTargetShort(TradeRoute $route, DateTimeImmutable $now): bool
    {
        $cargo = $route->getBoundShip()->getCargo();
        foreach (array_keys($this->plan($route, true, $now)->amounts) as $value) {
            $type = ResourceType::from($value);
            if ($cargo->getResource($type) === 0 && self::isSupply($type) && $this->isShort($route->getTargetPlanet(), $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool               $outbound Hinfracht, sonst Rückfracht
     * @param array<string, int> $forTank  ResourceType-Wert => Menge, die der Tank noch vom Startplaneten braucht. Er geht vor
     * @param bool               $canUnload FALSE: was an der Quelle von Bord kann, ist schon abgeladen, der Rest bleibt
     */
    public function plan(TradeRoute $route, bool $outbound, DateTimeImmutable $now, array $forTank = [], bool $canUnload = true): RouteLoad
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
            // T-349: Was heute noch ankommen darf, samt dem, was beim Eintritt verloren geht.
            $ordered = $route->isDaily() ? $landing->cargoFor(max(0, $good->target - $route->getLandedToday($now))) : $good->target;
            $goal += ($route->isSingleTrip() ? $ordered : $landing->wholeLots($ordered)) * $volume;
            $wanted = $route->isSingleTrip() || $route->isDaily() ? $ordered : $ordered - $to->getResourceAmount($type);
            if ($wanted <= 0) {
                $blockers[$type->value] = $route->isDaily() ? RouteGoodBlocker::DAY_DONE : RouteGoodBlocker::TARGET_FILLED;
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
            if (!$route->isSingleTrip() && $landing->wholeLots($wanted) === 0) {
                $blockers[$type->value] = RouteGoodBlocker::LESS_THAN_A_LOT;
                continue;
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
            } else {
                $blockers[$type->value] = RouteGoodBlocker::LESS_THAN_A_LOT;
            }
        }

        $staying = $this->staying($route, $outbound, $now, $canUnload);
        // Was an Bord bleibt und hier nicht gebraucht wird, belegt den Laderaum.
        $stuck = [];
        foreach ($staying as $value => $amount) {
            $stuck[$value] = max(0, $amount - ($amounts[$value] ?? 0));
        }
        $stuck = array_filter($stuck);
        $free = max(0.0, $this->hold($route));
        $hold = max(0.0, $free - self::volumeOf($stuck));
        $amounts = self::fit($amounts, $free, $staying);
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
            match (true) {
                $route->isSingleTrip() => 0.0,
                $route->isDaily() => min($this->dailyMinimum($route, $now, $forTank, $isUrgent), $goal),
                default => min(self::MIN_LOAD * $route->getBoundShip()->getCargoVolumeCapacity(), $goal),
            },
            // T-349: Bei einer Tagesmenge senkt der Mangel die Grenze, hebt sie aber nicht auf.
            $isUrgent && !$route->isDaily(),
            $hold,
            $stuck,
            $isUrgent && $route->isDaily(),
        );
    }

    /**
     * T-349: Startgrenze einer Route mit Tagesmenge in m³: die Hälfte dessen, was überhaupt zusammenkommen kann. Gemessen nur am Laderaum
     * führe ein großes Schiff nie, wenn das Lager der Quelle über dem Mindestbestand weniger fasst.
     *
     * Ist die Ware am Ziel knapp, genügen 10 % des Laderaums, aber nie jede Menge: ist sie auch Vorrat der Schiffe, fräßen Fahrten mit wenigen
     * Einheiten den Überschuss auf, und das Ziel bliebe für immer knapp.
     *
     * @param array<string, int> $forTank
     */
    private function dailyMinimum(TradeRoute $route, DateTimeImmutable $now, array $forTank, bool $isUrgent): float
    {
        $good = $route->getOutboundGoods()[0];
        $type = $good->resource;
        $volume = ResourceVolumeConfig::getMultiForResource($type);
        [$source, $target] = [$route->getSourcePlanet(), $route->getTargetPlanet()];
        $landing = $target->getCargoLanding($now);

        // So viel liegt an der Quelle höchstens: weiter füllt die Produktion das Lager nicht.
        $stock = $source->getResourceAmount($type);
        $most = max($stock, min($source->getStorageLimitQuantity($type, $now), $stock + $source->maxAddableQuantity($type, PHP_INT_MAX, $now)));
        $most = max(0, $most - (int) $good->reserve - ($forTank[$type->value] ?? 0)) + $route->getBoundShip()->getCargo()->getResource($type);
        $most = min((float) $route->getBoundShip()->getCargoVolumeCapacity(), $most * $volume);

        // Verbrauch schafft am Ziel wieder Platz. Für jede kleine Lücke zu starten kostete mehr Vorrat, als es bringt.
        $least = self::MIN_LOAD * min($most, $landing->cargoFor($target->getStorageCapacityQuantity($type, $now)) * $volume);
        $room = $landing->cargoFor($target->maxAddableQuantity($type, PHP_INT_MAX, $now)) * $volume;

        $minimum = $now->getTimestamp() % 86_400 >= self::DAILY_LAST_HOURS * 3600 ? $least : max($least, self::MIN_DAILY_LOAD * min($most, $room));
        if ($isUrgent) {
            $minimum = min($minimum, self::MIN_LOAD * $route->getBoundShip()->getCargoVolumeCapacity());
        }

        // Auch das nur, soweit es zusammenkommen kann: sonst führe sie nie.
        return max($minimum, min($most, self::DAILY_PER_TANK * max([0, ...array_values($forTank)]) * $volume));
    }

    private function isShort(Planet $planet, ResourceType $type): bool
    {
        return $planet->getResourceAmount($type) < $this->supplyNeed($planet, $type);
    }

    /** Laderaum ohne Passagiere und Fracht, die nicht zur Route gehört. */
    private function hold(TradeRoute $route): float
    {
        $ship = $route->getBoundShip();
        $hold = (float) ($ship->getCargoVolumeCapacity() - $ship->getCargoVolumeUsed());
        foreach (self::cargoOf($route) as $value => $amount) {
            $hold += $amount * ResourceVolumeConfig::getMultiForResource(ResourceType::from($value));
        }

        return min($hold, (float) $ship->getCargoVolumeCapacity());
    }

    /**
     * Fracht der Route, die beim Abflug noch an Bord ist, auch wenn sie nicht gebraucht wird. An der Quelle lädt die Route ab, was dort
     * Platz findet, am Ziel vor der Rückfahrt nichts mehr.
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    private function staying(TradeRoute $route, bool $outbound, DateTimeImmutable $now, bool $canUnload): array
    {
        $cargo = self::cargoOf($route);
        if (!$outbound || !$canUnload || $route->isSingleTrip()) {
            return $cargo;
        }
        $source = $route->getSourcePlanet();
        foreach ($cargo as $value => $amount) {
            $cargo[$value] = $amount - $source->getRouteUnloadQuantity(ResourceType::from($value), $amount, $now);
        }

        return array_filter($cargo);
    }

    /** @return array<string, int> ResourceType-Wert => Menge an Bord, von allen Waren der Route */
    private static function cargoOf(TradeRoute $route): array
    {
        $cargo = [];
        foreach ([...$route->getOutboundGoods(), ...$route->getReturnGoods()] as $good) {
            $cargo[$good->resource->value] = $route->getBoundShip()->getCargo()->getResource($good->resource);
        }

        return array_filter($cargo);
    }

    /**
     * Verteilt den Laderaum. Was an Bord bleibt, hat seinen Platz sicher, der Rest geht an die übrigen Waren (`share()`).
     *
     * @param array<string, int> $amounts gewünschte Mengen, Versorger zuerst
     * @param array<string, int> $staying was in jedem Fall an Bord bleibt
     *
     * @return array<string, int>
     */
    private static function fit(array $amounts, float $hold, array $staying): array
    {
        $kept = [];
        do {
            $shared = self::share(array_diff_key($amounts, $kept), max(0.0, $hold - self::volumeOf($kept)));
            $below = array_filter($staying, static fn (int $amount, string $value): bool => !isset($kept[$value]) && $amount > ($shared[$value] ?? 0), ARRAY_FILTER_USE_BOTH);
            $kept += $below;
        } while ($below !== []);
        foreach ($kept as $value => $amount) {
            $shared[$value] = min($amount, $amounts[$value] ?? 0);
        }

        return array_filter($shared);
    }

    /**
     * Versorger vor, dann Listenreihenfolge. Passen nicht einmal die Versorger, teilen sie sich den Raum im Verhältnis ihrer
     * Mengen: sonst verhungert eine Kolonie, während das Schiff nur Wasser fährt.
     *
     * @param array<string, int> $amounts Versorger zuerst
     *
     * @return array<string, int>
     */
    private static function share(array $amounts, float $hold): array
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
