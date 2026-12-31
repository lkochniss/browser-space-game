<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Common\ValueObject\Rounding;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\CargoLanding;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteGoodBlocker;
use App\Trade\ValueObject\RouteLoad;
use App\Trade\ValueObject\RouteSupplies;
use DateTimeImmutable;

/**
 * T-341: Was eine Handelsroute lädt und ob sich die Fahrt lohnt. Nur lesend.
 *
 * Je Ware höchstens Zielmenge minus Bestand am Ziel, nur was dort ins Lager passt, und nur, was an der Quelle über dem
 * Mindestbestand liegt. Eine Einzelfahrt liefert ihre feste Menge, egal was am Ziel liegt.
 */
readonly class TradeRouteLoadPlanner
{
    /** So viele Ticks soll ein Versorger reichen: darunter gilt er am Ziel als knapp, und so viel bleibt als Vorgabe an der Quelle (`defaultReserve()`). */
    public const SUPPLY_TICKS = 96;

    /** T-353: Ab diesem Anteil des Laderaums startet eine Route sofort, darunter nur einmal am Tag. */
    public const MIN_LOAD = 0.1;

    public function __construct(private PopulationConsumptionConfig $consumption)
    {
    }

    /** Bedarf der Einwohner für SUPPLY_TICKS. Sauerstoff verbrauchen sie nur ohne Atemluft (T-338). */
    public function supplyNeed(Planet $planet, ResourceType $type): int
    {
        return self::SUPPLY_TICKS * $this->consumption->getDemandPerTick($type, $planet->getType(), $planet->getPopulation()->getTotal());
    }

    /** T-359: Vorgabe des Mindestbestands, höchstens die halbe Lagergrenze der Quelle, sonst führe die Route nie. */
    public function defaultReserve(Planet $from, ResourceType $type, DateTimeImmutable $now): int
    {
        return min($this->supplyNeed($from, $type), intdiv($from->getStorageLimitQuantity($type, $now), 2));
    }

    /**
     * T-353: Startet die Route jetzt? Eine Regel für alle: ab 10 % Laderaum, spätestens einmal am Tag mit dem, was da ist, in einer der
     * beiden Richtungen. Zählte nur die Hinfracht, bliebe die Rückfracht liegen, sobald das Ziel versorgt ist.
     */
    public function isWorthTheTrip(TradeRoute $route, RouteLoad $outbound, DateTimeImmutable $now): bool
    {
        $isDue = $route->isDailyTripDue($now);

        return $outbound->isWorthTheTrip($isDue) || $this->plan($route, false, $now, new RouteSupplies(aboard: $outbound->supplies))->isWorthTheTrip($isDue);
    }

    /**
     * Ein Versorger der Hinfracht ist am Ziel knapp, und die nächste Fahrt brächte etwas davon. Belegt Fracht, die auch an der Quelle
     * nicht von Bord kann, den Laderaum, brächte sie nichts: dann lohnt der Heimweg nicht.
     *
     * @param array<string, int> $supplies T-358: ResourceType-Wert => Vorrat für den Rückflug im Laderaum
     */
    public function isTargetShort(TradeRoute $route, DateTimeImmutable $now, array $supplies = []): bool
    {
        $cargo = self::cargoOf($route, $supplies);
        foreach (array_keys($this->plan($route, true, $now, new RouteSupplies(aboard: $supplies))->amounts) as $value) {
            $type = ResourceType::from($value);
            if (!isset($cargo[$value]) && self::isSupply($type) && $this->isShort($route->getTargetPlanet(), $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool               $outbound Hinfracht, sonst Rückfracht
     * @param RouteSupplies|null $supplies Vorrat für die Flüge in Tank und Laderaum. Er geht vor
     * @param bool               $canUnload FALSE: was an der Quelle von Bord kann, ist schon abgeladen, der Rest bleibt
     */
    public function plan(TradeRoute $route, bool $outbound, DateTimeImmutable $now, ?RouteSupplies $supplies = null, bool $canUnload = true): RouteLoad
    {
        $supplies ??= new RouteSupplies();
        [$from, $to] = $outbound
            ? [$route->getSourcePlanet(), $route->getTargetPlanet()]
            : [$route->getTargetPlanet(), $route->getSourcePlanet()];
        $goods = $outbound ? $route->getOutboundGoods() : $route->getReturnGoods();
        $landing = $to->getCargoLanding($now);
        $cargo = self::cargoOf($route, $supplies->aboard);

        $amounts = $blockers = $room = [];
        foreach (self::suppliesFirst($goods) as $good) {
            $type = $good->resource;
            $volume = ResourceVolumeConfig::getMultiForResource($type);
            if (!$landing->accepts($type)) {
                $blockers[$type->value] = RouteGoodBlocker::NEEDS_SPACEPORT;
                continue;
            }
            // T-349: Was heute noch ankommen darf, samt dem, was beim Eintritt verloren geht.
            $ordered = $route->isDaily() ? $landing->cargoFor(max(0, $good->target - $route->getLandedToday($now))) : $good->target;
            $wanted = $route->isSingleTrip() || $route->isDaily() ? $ordered : $ordered - $to->getResourceAmount($type);
            if ($wanted <= 0) {
                $blockers[$type->value] = $route->isDaily() ? RouteGoodBlocker::DAY_DONE : RouteGoodBlocker::TARGET_FILLED;
                continue;
            }
            if (!$route->isSingleTrip()) {
                // Waren derselben Lagerart teilen sich den Platz.
                $kind = $type->getStorageKind();
                $room[$kind->value] ??= (float) $to->getStorageVolumeFree($kind, $now);
                $fits = min((int) Rounding::floor($room[$kind->value] / $volume), $to->maxAddableQuantity($type, PHP_INT_MAX, $now));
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
            $spare = max(0, $from->getResourceAmount($type) - (int) $good->reserve - ($supplies->fromPlanet[$type->value] ?? 0));
            $amount = min($wanted, ($cargo[$type->value] ?? 0) + $spare);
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

        $staying = $this->staying($route, $outbound, $now, $canUnload, $supplies->aboard);
        // Was an Bord bleibt und hier nicht gebraucht wird, belegt den Laderaum.
        $stuck = [];
        foreach ($staying as $value => $amount) {
            $stuck[$value] = max(0, $amount - ($amounts[$value] ?? 0));
        }
        $stuck = array_filter($stuck);
        $room = $this->hold($route, $supplies->aboard);
        $free = max(0.0, $room);
        $hold = max(0.0, $free - self::volumeOf($stuck));
        $wanted = $amounts;
        $amounts = self::fit($wanted, $free, $staying);
        if (!$route->isSingleTrip()) {
            $amounts = array_filter(array_map($landing->wholeLots(...), $amounts));
            // T-353: Teilen sich mehrere Waren einen kleinen Rest, bleibt je Ware weniger als ein Los: dann fährt eine allein.
            $amounts = $amounts !== [] ? $amounts : self::firstWholeLot($landing, $wanted, $free, $staying);
        }
        if ($route->isDaily() && $outbound && $amounts !== []) {
            $amounts = $this->withDeliverableRest($route, $landing, $amounts, $now);
        }

        return new RouteLoad(
            $amounts,
            $blockers,
            self::volumeOf($amounts),
            $route->isSingleTrip() ? 0.0 : self::MIN_LOAD * $route->getBoundShip()->getCargoVolumeCapacity(),
            $hold,
            $stuck,
            $supplies->aboard,
            $route->getBoundShip()->getCargoVolumeCapacity() - RouteSupplies::volumeOf($supplies->aboard) - $hold,
            array_filter($supplies->aboard) === [] || self::volumeOf($staying) <= $room + 1e-6,
        );
    }

    /**
     * T-349: Bliebe von der Tagesmenge ein Rest unter der Startgrenze, käme er an diesem Tag nie an. Dann nimmt diese Fahrt etwas weniger
     * mit, soweit beide danach noch lohnen. Ob sie startet, ändert das nicht.
     *
     * @param array<string, int> $amounts genau die eine Ware
     *
     * @return array<string, int>
     */
    private function withDeliverableRest(TradeRoute $route, CargoLanding $landing, array $amounts, DateTimeImmutable $now): array
    {
        $good = $route->getOutboundGoods()[0];
        $amount = $amounts[$good->resource->value];
        $least = (int) Rounding::ceil(self::MIN_LOAD * $route->getBoundShip()->getCargoVolumeCapacity() / ResourceVolumeConfig::getMultiForResource($good->resource));
        $least = $landing->wholeLots($least + $landing->smallestLot() - 1);
        $ordered = $landing->wholeLots($landing->cargoFor(max(0, $good->target - $route->getLandedToday($now))));
        $rest = $ordered - $amount;

        return $rest > 0 && $rest < $least && $ordered - $least >= $least ? [$good->resource->value => $ordered - $least] : $amounts;
    }

    private function isShort(Planet $planet, ResourceType $type): bool
    {
        return $planet->getResourceAmount($type) < $this->supplyNeed($planet, $type);
    }

    /**
     * Laderaum ohne Passagiere, Vorrat für die Flüge und Fracht, die nicht zur Route gehört.
     *
     * @param array<string, int> $supplies was als Vorrat an Bord sein soll. Was davon schon da ist, zählt nicht doppelt
     */
    private function hold(TradeRoute $route, array $supplies): float
    {
        $ship = $route->getBoundShip();
        $hold = (float) ($ship->getCargoVolumeCapacity() - $ship->getCargoVolumeUsed()) + self::volumeOf(self::cargoOf($route, $supplies));
        foreach ($supplies as $value => $amount) {
            $hold += self::volumeOf([$value => min($amount, $ship->getCargo()->getResource(ResourceType::from($value)))]);
        }

        return min($hold, (float) $ship->getCargoVolumeCapacity()) - RouteSupplies::volumeOf($supplies);
    }

    /**
     * Fracht der Route, die beim Abflug noch an Bord ist, auch wenn sie nicht gebraucht wird. An der Quelle lädt die Route ab, was dort
     * Platz findet, am Ziel vor der Rückfahrt nichts mehr.
     *
     * @param array<string, int> $supplies
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    private function staying(TradeRoute $route, bool $outbound, DateTimeImmutable $now, bool $canUnload, array $supplies): array
    {
        $cargo = self::cargoOf($route, $supplies);
        if (!$outbound || !$canUnload || $route->isSingleTrip()) {
            return $cargo;
        }
        $source = $route->getSourcePlanet();
        foreach ($cargo as $value => $amount) {
            $cargo[$value] = $amount - $source->getRouteUnloadQuantity(ResourceType::from($value), $amount, $now);
        }

        return array_filter($cargo);
    }

    /**
     * @param array<string, int> $supplies T-358: Vorrat für die Flüge, er ist keine Ware
     *
     * @return array<string, int> ResourceType-Wert => Menge an Bord, von allen Waren der Route
     */
    private static function cargoOf(TradeRoute $route, array $supplies): array
    {
        $cargo = [];
        foreach ([...$route->getOutboundGoods(), ...$route->getReturnGoods()] as $good) {
            $cargo[$good->resource->value] = max(0, $route->getBoundShip()->getCargo()->getResource($good->resource) - ($supplies[$good->resource->value] ?? 0));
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
     * @param array<string, int> $wanted  Versorger zuerst
     * @param array<string, int> $staying was in jedem Fall an Bord bleibt
     *
     * @return array<string, int> die erste Ware, von der ein ganzes Los in den Laderaum passt
     */
    private static function firstWholeLot(CargoLanding $landing, array $wanted, float $hold, array $staying): array
    {
        $free = max(0.0, $hold - self::volumeOf($staying));
        foreach ($wanted as $value => $amount) {
            $fits = (int) Rounding::floor($free / ResourceVolumeConfig::getMultiForResource(ResourceType::from($value)));
            $lots = $landing->wholeLots(min($amount, ($staying[$value] ?? 0) + $fits));
            if ($lots > 0) {
                return [$value => $lots];
            }
        }

        return [];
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
