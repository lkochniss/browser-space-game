<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Common\ValueObject\Rounding;
use App\GameState\Service\SupplyForecastService;
use App\Governor\Model\GovernorPost;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorExport;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorPlan;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RefinementConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\ShipTankService;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\CreateTradeRouteCommandService;
use App\Trade\Service\RoundTripPlanner;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use DateTimeImmutable;
use DomainException;
use Ramsey\Uuid\Uuid;

/**
 * T-348: Wohin ein Gouverneur seinen Überschuss schickt. Nur lesend. Überschuss ist nur, was hier nachkommt: das Eisenerz aus der
 * Gründung ist auf vielen Kolonien das einzige und gehört den nächsten Versorgern.
 *
 * Eine Route entsteht nur zu einem eigenen Planeten, dem die Ware fehlt und den noch keine andere Route damit beliefert, und nur mit
 * einem freien Transporter, der schon hier liegt.
 */
readonly class GovernorExportPlanner
{
    /** Überschuss ist, was so viel Prozent der Lagergrenze erreicht. */
    private const SURPLUS_PERCENT = 90;

    /**
     * So viel Prozent der Lagergrenze behält der eigene Planet, und bis dahin füllt die Route das Ziel auf. Bis zum Rand gefüllt führe das
     * Schiff jeden Tag wegen einer Handvoll Waren und verbrauchte dabei den Vorrat für den Flug.
     */
    private const RESERVE_PERCENT = 75;

    /** Mehr als den Bedarf dieser Spieltage bekommt das Ziel an Versorgern nicht. */
    private const SUPPLY_DAYS = 2;

    public function __construct(
        private ShipRepository $ships,
        private TradeRouteRepository $routes,
        private SupplyForecastService $forecast,
        private PopulationConsumptionConfig $consumption,
        private RenewableProductionConfig $renewables,
        private RefinementConfig $refinement,
        private MiningResearch $research,
        private LocalProduction $local,
        private RoundTripPlanner $roundTrips,
        private ShipTankService $tanks,
    ) {
    }

    /**
     * Die Route eines Gouverneurs hat eine feste ID. Beendet der Spieler sie, legt er sie mit diesem Schiff nicht wieder an.
     */
    public static function routeId(GovernorPost $post, Ship $ship, Planet $target): TradeRouteId
    {
        return new TradeRouteId(Uuid::uuid5((string) $post->getId(), sprintf('route:%s:%s', $ship->getId(), $target->getId())));
    }

    /**
     * @param array<string, GovernorPlan> $plans Planeten-ID => was dem Gouverneur dort zum Bauen fehlt
     *
     * @return GovernorExport|GovernorBlocker|null NULL: kein Überschuss, oder niemand braucht ihn
     */
    public function find(GovernorPost $post, array $plans, DateTimeImmutable $now): GovernorExport|GovernorBlocker|null
    {
        $planet = $post->getPlanet();
        $player = $post->getGovernor()->getOwner();
        $surplus = $this->surplus($planet, $plans[(string) $planet->getId()]->missing ?? [], $post->getTask()?->resource, $now);
        if ($surplus === []) {
            return null;
        }
        $offers = $this->offers($planet, $player->getPlanets(), $surplus, $plans, $this->routes->findOpenByPlayer($player), $now);
        if ($offers === []) {
            return null;
        }

        $unreachable = null;
        $free = $this->freeTransporters($planet, $now);
        foreach ($offers as [$target, $goods]) {
            foreach ($free as $ship) {
                if ($this->routes->find(self::routeId($post, $ship, $target)) !== null) {
                    continue;
                }
                try {
                    $this->assertCanDepart($ship, $planet, $target, $player, $goods, $now);
                } catch (DomainException $e) {
                    $unreachable ??= new GovernorBlocker(GovernorNeed::EXPORT, GovernorBlockerReason::REFUSED, resource: $goods[0]->resource, cause: $e);
                    continue;
                }

                return new GovernorExport($ship, $target, $goods);
            }
        }

        return $unreachable ?? new GovernorBlocker(GovernorNeed::EXPORT, GovernorBlockerReason::NO_TRANSPORTER, resource: $offers[0][1][0]->resource);
    }

    /**
     * @param array<string, int> $missing was der Gouverneur selbst zum Bauen spart
     * @param ResourceType|null  $ordered T-349: gehört ganz seiner Aufgabe
     *
     * @return array<string, int> ResourceType-Wert => Mindestbestand, der hier bleibt
     */
    private function surplus(Planet $planet, array $missing, ?ResourceType $ordered, DateTimeImmutable $now): array
    {
        $surplus = [];
        $local = $this->local->of($planet, $now);
        foreach ($planet->getResources() as $stock) {
            $resource = $stock->getType();
            if ($stock->getAmount() <= 0 || $resource === $ordered || isset($missing[$resource->value])) {
                continue;
            }
            $limit = $planet->getStorageLimitQuantity($resource, $now);
            if ($limit === 0 || $stock->getAmount() * 100 < $limit * self::SURPLUS_PERCENT) {
                continue;
            }
            if ($resource->getCategory() !== ResourceCategory::RENEWABLE && !isset($local[$resource->value])) {
                continue;
            }
            $reserve = self::goalOf($planet, $resource, $now);
            if ($resource->getCategory() === ResourceCategory::RENEWABLE) {
                $demand = $this->demandAtCap($planet, $resource);
                if ($this->renewables->getOutputPerTick($planet, $resource, $now) <= $demand) {
                    continue;
                }
                $reserve = max($reserve, $demand * SupplyForecastService::WARNING_TICKS);
            }
            if ($stock->getAmount() > $reserve) {
                $surplus[$resource->value] = $reserve;
            }
        }
        ksort($surplus);

        return $surplus;
    }

    /**
     * @param iterable<Planet>            $planets
     * @param array<string, int>          $surplus
     * @param array<string, GovernorPlan> $plans
     * @param list<TradeRoute>            $routes
     *
     * @return list<array{Planet, non-empty-list<RouteGood>}> der dringendste Planet zuerst
     */
    private function offers(Planet $source, iterable $planets, array $surplus, array $plans, array $routes, DateTimeImmutable $now): array
    {
        $offers = [];
        foreach ($planets as $target) {
            if ($target === $source) {
                continue;
            }
            $goods = [];
            $urgency = PHP_INT_MAX;
            foreach ($this->shortages($target, $surplus, $plans[(string) $target->getId()] ?? null, $now) as $value => [$ticks, $goal]) {
                $resource = ResourceType::from($value);
                if ($goal > 0 && $target->getCargoLanding($now)->accepts($resource) && !self::isServed($routes, $target, $resource)) {
                    $goods[] = new RouteGood($resource, $goal, $surplus[$value]);
                    $urgency = min($urgency, $ticks);
                }
            }
            if ($goods !== []) {
                $offers[] = [$urgency, (string) $target->getId(), $target, array_slice($goods, 0, CreateTradeRouteCommandService::MAX_GOODS)];
            }
        }
        usort($offers, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $offer): array => [$offer[2], $offer[3]], $offers);
    }

    /**
     * @param array<string, int> $surplus nur danach wird gefragt
     * @param GovernorPlan|null  $plan    des Gouverneurs dort, NULL ohne einen
     *
     * @return array<string, array{int, int}> ResourceType-Wert => Ticks bis zum Mangel, Zielmenge. Versorger zuerst
     */
    private function shortages(Planet $planet, array $surplus, ?GovernorPlan $plan, DateTimeImmutable $now): array
    {
        // Ein Gouverneur behebt den Mangel selbst, solange ihn nichts aufhält. Eine Route für die Bauzeit bliebe für immer.
        $needsHelp = $plan === null || $plan->isSurvivalBlocked();
        $short = [];
        foreach ($needsHelp && $planet->getPopulation()->getTotal() > 0 ? $this->consumption->getSupplies($planet->getType()) : [] as $supply) {
            $ticks = isset($surplus[$supply->value]) ? $this->forecast->ticksLeft($planet, $supply, $now) : null;
            if ($ticks !== null) {
                $days = self::SUPPLY_DAYS * SupplyForecastService::WARNING_TICKS * $this->demandAtCap($planet, $supply);
                $short[$supply->value] = [$ticks, min($days, self::goalOf($planet, $supply, $now))];
            }
        }
        asort($short);

        $needed = [];
        foreach ($planet->getBuildings() as $building) {
            $recipe = $this->refinement->getRecipeForBuilding($building->getType());
            foreach ($recipe?->iterateInputs() ?? [] as [$input, $amount]) {
                if (isset($surplus[$input->value])) {
                    $needed[$input->value] = ($needed[$input->value] ?? 0) + $amount * $recipe->outputAmount * $building->getEffectiveLevel($now);
                }
            }
        }
        if ($needed !== []) {
            // Forschung und Industriekomplex erhöhen den Durchsatz, der Einsatz wächst mit (T-302, T-340).
            $throughput = $this->research->multiplierOf($planet->getPlayer()) * $planet->getIndustryMultiplier($now);
            $needed = array_map(static fn (int $perTick): int => (int) Rounding::ceil($perTick * $throughput * SupplyForecastService::WARNING_TICKS), $needed);
        }
        // Worauf er spart, während es hier nachkommt, braucht keine Lieferung.
        foreach (array_diff_key($plan->missing ?? [], $this->local->of($planet, $now)) as $value => $amount) {
            $needed[$value] = max($needed[$value] ?? 0, $amount);
        }
        foreach (array_intersect_key($needed, $surplus) as $value => $amount) {
            $resource = ResourceType::from($value);
            $stock = $planet->getResourceAmount($resource);
            if ($stock < $amount) {
                $goal = min(max($plan?->missing[$value] ?? 0, self::goalOf($planet, $resource, $now)), $planet->getDeliverableQuantity($resource, $now));
                // Mehr als die Zielmenge käme nie an, dann ist auch kein Mangel zu beheben.
                if ($stock < $goal) {
                    $short[$value] = [$needsHelp && isset($plan?->missing[$value]) ? 0 : SupplyForecastService::WARNING_TICKS, $goal];
                }
            }
        }

        return $short;
    }

    private static function goalOf(Planet $planet, ResourceType $resource, DateTimeImmutable $now): int
    {
        return intdiv($planet->getStorageLimitQuantity($resource, $now) * self::RESERVE_PERCENT, 100);
    }

    /** @param list<TradeRoute> $routes auch pausierte: der Spieler hat sie angehalten */
    private static function isServed(array $routes, Planet $target, ResourceType $resource): bool
    {
        foreach ($routes as $route) {
            [$there, $back] = [$route->getTargetPlanet() === $target, $route->getSourcePlanet() === $target];
            foreach ([...($there ? $route->getOutboundGoods() : []), ...($back ? $route->getReturnGoods() : [])] as $good) {
                if ($good->resource === $resource) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * T-349: öffentlich für `GovernorTaskPlanner`.
     *
     * @param array<string, int> $allowed ResourceType-Wert => Menge, die ein Schiff schon an Bord haben darf
     *
     * @return list<Ship> leere, fertige Transporter ohne Flotte und Route, in fester Reihenfolge
     */
    public function freeTransporters(Planet $planet, DateTimeImmutable $now, array $allowed = []): array
    {
        $free = array_filter(
            $this->ships->findByPlanet($planet),
            fn (Ship $ship): bool => $ship->isTransport() && $ship->isReady($now) && $ship->getFleet() === null && !$ship->isSalvaging() && !$ship->isUnderRepair($now)
                && $ship->getCargo()->getPopCount() === 0
                && array_filter($ship->getCargo()->getResources(), static fn (int $amount, string $value): bool => $amount > ($allowed[$value] ?? 0), ARRAY_FILTER_USE_BOTH) === []
                && ($ship->getOwner() ?? $planet->getPlayer()) === $planet->getPlayer()
                && $this->routes->findByShip($ship) === null,
        );
        usort($free, static fn (Ship $a, Ship $b): int => strcmp((string) $a->getId(), (string) $b->getId()));

        return $free;
    }

    /**
     * Käme das Schiff nie los, bände eine Route es umsonst. T-358: Der Vorrat für den Rückflug zählt mit.
     *
     * @param list<RouteGood> $goods
     *
     * @throws DomainException Reichweite, Antrieb oder Vorrat fehlen
     */
    private function assertCanDepart(Ship $ship, Planet $from, Planet $to, Player $player, array $goods, DateTimeImmutable $now): void
    {
        $trip = $this->roundTrips->plan([$ship], $from, $to, $player, $goods, $now);
        $this->tanks->assertRoundTripStocked($from, $player, [$ship], $trip->route, $trip->supplyCargo);
    }

    private function demandAtCap(Planet $planet, ResourceType $supply): int
    {
        return $this->consumption->getDemandPerTick($supply, $planet->getType(), $planet->getPopulation()->getCap());
    }
}
