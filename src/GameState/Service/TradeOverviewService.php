<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\TradeGoodView;
use App\GameState\ValueObject\TradeRouteOptions;
use App\GameState\ValueObject\TradeRouteView;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Repository\ShipRepository;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\CreateTradeRouteCommandService;
use App\Trade\Service\TradeRouteLoadPlanner;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use App\Trade\ValueObject\TradeRouteWaitReason;

/** T-341: Handelsrouten und die Auswahl für neue. Nur lesend. */
readonly class TradeOverviewService
{
    public function __construct(
        private TradeRouteRepository $routes,
        private ShipRepository $ships,
        private TradeRouteProcessor $processor,
        private TradeRouteLoadPlanner $planner,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    /** @return list<TradeRouteView> ohne beendete */
    public function routes(Player $player): array
    {
        return array_map($this->route(...), $this->routes->findOpenByPlayer($player));
    }

    /**
     * @param string $sourceId gewählte Quelle, leer oder kein eigener Planet: der erste mit freiem Transporter, sonst der erste
     */
    public function options(Player $player, string $sourceId = ''): ?TradeRouteOptions
    {
        $planets = [];
        foreach ($player->getPlanets() as $planet) {
            if ($planet->isOwnedBy($player)) {
                $planets[(string) $planet->getId()] = $planet;
            }
        }
        if ($planets === []) {
            return null;
        }
        $ships = $this->freeTransports($player);
        $source = $planets[$sourceId] ?? $planets[array_key_first(array_intersect_key($planets, $ships)) ?? array_key_first($planets)];
        $sourceId = (string) $source->getId();

        $reserves = [];
        foreach (ResourceType::cases() as $type) {
            $reserves[$type->getLabel()] = $this->planner->defaultReserve($source, $type, $this->clock->now());
        }
        $names = array_map(ObjectLabel::planet(...), $planets);

        return new TradeRouteOptions(
            $sourceId,
            $names,
            array_diff_key($names, [$sourceId => true]),
            $ships[$sourceId] ?? [],
            array_map(
                static fn (ResourceType $type): array => ['value' => $type->value, 'label' => $type->getLabel(), 'stock' => $source->getResourceAmount($type)],
                ResourceType::cases(),
            ),
            array_filter($reserves),
            CreateTradeRouteCommandService::MAX_GOODS,
        );
    }

    /** @return array<string, array<string, string>> Planet-ID => Schiff-ID => Name */
    private function freeTransports(Player $player): array
    {
        $free = [];
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            $planet = $ship->getPlanet();
            if ($planet !== null && $ship->isTransport() && $ship->getFleet() === null && $ship->isReady($this->clock->now())) {
                $free[(string) $planet->getId()][(string) $ship->getId()] = sprintf('%s (%d m³)', ObjectLabel::ship($ship), $ship->getCargoVolumeCapacity());
            }
        }

        return $free;
    }

    private function route(TradeRoute $route): TradeRouteView
    {
        $source = $route->getSourcePlanet();
        $target = $route->getTargetPlanet();
        $fleet = $route->getBoundShip()->getFleet();
        $wait = $this->processor->waiting($route);
        $isPaused = $route->getStatus() === TradeRouteStatus::PAUSED;

        return new TradeRouteView(
            (string) $route->getId(),
            ObjectLabel::planet($source),
            ObjectLabel::planet($target),
            ObjectLabel::ship($route->getBoundShip()),
            $fleet === null ? null : (string) $fleet->getId(),
            match (true) {
                $isPaused => 'paused',
                $wait !== null => 'waiting',
                default => 'running',
            },
            match ($route->getCurrentLeg()) {
                TradeRouteLeg::AT_SOURCE => 'Am Start',
                TradeRouteLeg::GOING_TO_TARGET => 'Hinfahrt',
                TradeRouteLeg::AT_TARGET => 'Am Ziel',
                TradeRouteLeg::GOING_TO_SOURCE => 'Rückfahrt',
            },
            match (true) {
                $isPaused => $this->refusals->forPausedRoute($route->getPauseReason()),
                $wait !== null => $this->refusals->forWaitingRoute($wait),
                $route->isEnding() => 'Die Aufgabe des Gouverneurs ist gelöscht. Die Route endet, sobald das Schiff zurück ist.',
                default => null,
            },
            $fleet?->isInTransit() === true ? DurationLabel::secondsUntil($fleet->getArrivedAt(), $this->clock->now()) : null,
            self::goods($route->getOutboundGoods(), $source, $target),
            self::goods($route->getReturnGoods(), $target, $source),
            $route->getTripCounter(),
            $route->isSingleTrip(),
            match ($wait?->reason) {
                TradeRouteWaitReason::HOLD_FULL, TradeRouteWaitReason::UNLOAD_STORAGE_FULL, TradeRouteWaitReason::UNLOAD_NEEDS_SPACEPORT
                    => $route->getBoundShip()->getCargo()->getResources() === [] ? null : (string) $route->getBoundShip()->getId(),
                default => null,
            },
            $route->isDaily(),
            !$isPaused || $route->getPauseReason() === TradeRoutePauseReason::GOVERNOR,
        );
    }

    /**
     * @param list<RouteGood> $goods
     *
     * @return list<TradeGoodView>
     */
    private static function goods(array $goods, Planet $from, Planet $to): array
    {
        return array_map(
            static fn (RouteGood $good): TradeGoodView => new TradeGoodView(
                $good->resource->getLabel(),
                $good->target,
                (int) $good->reserve,
                $from->getResourceAmount($good->resource),
                $to->getResourceAmount($good->resource),
            ),
            $goods,
        );
    }
}
