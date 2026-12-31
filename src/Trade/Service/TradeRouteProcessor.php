<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetRouteService;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteDeparture;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\RouteLoad;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use App\Trade\ValueObject\TradeRouteWait;
use App\Trade\ValueObject\TradeRouteWaitReason;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * T-110 globaler Tick-Service (analog FleetArrivalService), T-290: läuft in jedem Welt-Tick und rechnet mit dessen Zeit.
 *
 * Pro ACTIVE/SINGLE_TRIP-Route:
 *   - AT_SOURCE        → load outbound + dispatch MoveFleet → GOING_TO_TARGET
 *   - GOING_TO_TARGET  → wait for FleetArrival (Fleet=DOCKED at target)
 *                        → AT_TARGET
 *   - AT_TARGET        → unload outbound, +tripCounter (T-290: einmal je Lieferung)
 *                        Single-Trip → CANCEL Route.
 *                        Fixed mit return → load return + Move → GOING_TO_SOURCE (T-341: ohne Rückfracht leer).
 *                        Fixed ohne return → Move empty zurück → GOING_TO_SOURCE.
 *   - GOING_TO_SOURCE  → wait for arrival → unload return → AT_SOURCE → Loop.
 *
 * T-335: Liegt das Schiff bei AT_TARGET nicht am Ziel, wird nichts entladen: im Flug wartet die Route, anderswo pausiert sie.
 *
 * T-312: Nach dem Fortsetzen abseits der Etappe (`isResendingFleet`) wird die Flotte zuerst zu deren Ziel geschickt, sobald
 * sie liegt und der Vorrat reicht. Bis dahin lädt und entlädt die Route nichts und pausiert nicht.
 *
 * T-287: Decken Tank und Bestand den Flug nicht, wartet die Route, ohne zu laden. Ein zu weiter
 * Flug pausiert sie. T-379: Geht es nur über einen Stopp, der den nötigen Vorrat weder hat noch herstellt, wartet sie ebenso.
 *
 * T-358: Den Vorrat für den Rückflug nimmt die Route an der Quelle mit, was nicht in den Tank passt, im Laderaum (`RoundTripPlanner`).
 * Am Ziel tankt sie nichts und lässt diesen Vorrat an Bord. Reicht er nicht, wartet sie, bis der `StrandedFleetService` das Schiff heimholt.
 *
 * T-331: Ohne Raumhafen landen nur Grundstoffe, mit Verlust. Fracht, die das Ziel nicht annimmt, wird nicht geladen:
 * die Route wartet am Start, eine solche Rückfracht bleibt liegen. Fehlt der Raumhafen erst bei der Ankunft,
 * wartet das Schiff dort damit, bis es wieder einen gibt oder der Spieler eingreift.
 *
 * T-290: Ein Fehler hält nur seine Route an (`PAUSED` mit Grund), die übrigen und der Tick laufen weiter.
 *
 * T-341: Was geladen wird und ob sich die Fahrt lohnt, sagt der `TradeRouteLoadPlanner`. Sonst wartet die Route in AT_SOURCE.
 * Ist das Lager am Ziel voll, wartet sie in AT_TARGET mit dem Rest an Bord (T-240). `waiting()` nennt den Grund.
 */
readonly class TradeRouteProcessor
{
    public function __construct(
        private EntityManagerInterface $em,
        private TradeRouteRepository $repo,
        private ClockInterface $clock,
        private StockLedger $stock,
        private LoggerInterface $logger,
        private TradeRouteLoadPlanner $planner,
        private FleetRouteService $fleetRoutes,
        private TradeRouteDepartures $departures,
        private EndTradeRouteService $ending,
    ) {
    }

    /** @param \DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit */
    public function runTick(?\DateTimeImmutable $now = null): int
    {
        $now ??= $this->clock->now();
        $processed = 0;
        $this->departures->startTick();

        foreach ($this->repo->findActive() as $route) {
            if (!$route->getStatus()->isRunning()) {
                continue;
            }
            try {
                // T-110: pro Route Loop bis State stabil. Erlaubt z.B. nach
                // Arrival (GOING_TO_TARGET → AT_TARGET) sofort Unload + Move
                // im selben Tick. Hard-Cap 5 iterations gegen Endlosschleifen.
                for ($i = 0; $i < 5; $i++) {
                    $before = $route->getCurrentLeg();
                    $beforeStatus = $route->getStatus();
                    $this->advance($route, $now);
                    if (!$route->getStatus()->isRunning()) {
                        break;
                    }
                    if ($route->getCurrentLeg() === $before && $route->getStatus() === $beforeStatus) {
                        break;
                    }
                }
                ++$processed;
            } catch (\Throwable $e) {
                // Ein Datenbankfehler schließt den EntityManager: dann lässt sich nichts mehr speichern, der Tick muss zurückrollen.
                if (!$this->em->isOpen()) {
                    throw $e;
                }
                $reason = TradeRoutePauseReason::fromFailure($e);
                if ($reason === TradeRoutePauseReason::ERROR) {
                    $this->logger->error('Trade route {route} paused: {message}', ['route' => (string) $route->getId(), 'message' => $e->getMessage(), 'exception' => $e]);
                }
                $route->pause($reason);
            }
        }

        $this->em->flush();

        return $processed;
    }

    /** T-312: Warum eine fortgesetzte Route ihre Flotte noch nicht losschicken kann. NULL: nichts fehlt. */
    public function waitingCause(TradeRoute $route, ?\DateTimeImmutable $now = null): InsufficientShipSuppliesException|StopoverSuppliesMissingException|null
    {
        $fleet = $route->getBoundShip()->getFleet();
        if (!$route->isResendingFleet() || $fleet === null || $route->isFleetOnCourse($fleet) || !$this->hasNoFlight($fleet)) {
            return null;
        }
        try {
            $this->departures->check($route, $fleet, $route->getLegDestination(), $now ?? $this->clock->now(), self::resendDeparture($route, $fleet));
        } catch (InsufficientShipSuppliesException|StopoverSuppliesMissingException $e) {
            return $e;
        } catch (\DomainException) {
            // Der nächste Tick pausiert die Route mit dem Grund.
        }

        return null;
    }

    /**
     * T-341: Warum eine laufende Route gerade nicht weiterkommt, ohne etwas zu ändern. NULL: sie fliegt oder macht mit dem nächsten
     * Tick weiter.
     *
     * Bedingungen, an denen `advance()` stehen bleibt, stehen nur einmal da: `refusalToLeave()`, `restAtTarget()`, `refused()` und
     * `TradeRouteDepartures`. Eine neue gehört dorthin, sonst steht die Route ohne Grund still.
     *
     * @param \DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit
     */
    public function waiting(TradeRoute $route, ?\DateTimeImmutable $now = null): ?TradeRouteWait
    {
        $ship = $route->getBoundShip();
        $fleet = $ship->getFleet();
        if ($fleet === null || !$route->getStatus()->isRunning()) {
            return null;
        }
        $stopover = $this->fleetRoutes->waitingCause($fleet);
        if ($stopover !== null) {
            return new TradeRouteWait(TradeRouteWaitReason::SUPPLIES, $stopover);
        }
        if ($route->isResendingFleet() && !$route->isFleetOnCourse($fleet)) {
            $cause = $this->waitingCause($route, $now);

            return match (true) {
                $cause !== null => new TradeRouteWait(TradeRouteWaitReason::SUPPLIES, $cause),
                $this->hasNoFlight($fleet) => null,
                default => new TradeRouteWait(TradeRouteWaitReason::FLEET_UNDERWAY),
            };
        }

        $now ??= $this->clock->now();
        $this->departures->startTick();

        return match ($route->getCurrentLeg()) {
            TradeRouteLeg::AT_SOURCE => $this->waitingAtSource($route, $fleet, $now),
            TradeRouteLeg::AT_TARGET => $this->waitingAtTarget($route, $fleet, $now),
            TradeRouteLeg::GOING_TO_TARGET => null,
            TradeRouteLeg::GOING_TO_SOURCE => $this->isAt($fleet, $route->getSourcePlanet())
                ? self::cannotUnload(TradeRouteWaitReason::UNLOAD_NEEDS_SPACEPORT, $this->refused($route->getSourcePlanet(), $ship, $route->getReturnGoods(), $now))
                : null,
        };
    }

    private function waitingAtSource(TradeRoute $route, Fleet $fleet, \DateTimeImmutable $now): ?TradeRouteWait
    {
        if (!$this->isAt($fleet, $route->getSourcePlanet())) {
            // Auf dem verlorenen Planeten selbst pausiert sie mit dem nächsten Tick.
            return $this->hasNoFlight($fleet)
                ? new TradeRouteWait(TradeRouteWaitReason::FLEET_AWAY, planet: $route->getSourcePlanet())
                : new TradeRouteWait(TradeRouteWaitReason::FLEET_UNDERWAY);
        }
        if ($route->isEnding()) {
            return null;
        }
        $target = $route->getTargetPlanet();
        $departure = self::outboundDeparture($route);
        $load = $this->planner->plan($route, true, $now, $this->departures->lastSupplies($fleet, $target, $departure));
        $refusal = $this->refusalToLeave($route, $load, $now);
        if ($refusal !== null) {
            return $refusal;
        }
        try {
            $flight = $this->departures->check($route, $fleet, $target, $now, $departure);
        } catch (InsufficientShipSuppliesException|StopoverSuppliesMissingException $e) {
            return new TradeRouteWait(TradeRouteWaitReason::SUPPLIES, $e);
        } catch (\DomainException) {
            // Der nächste Tick pausiert die Route mit dem Grund.
            return null;
        }

        return $this->refusalToLeave($route, $this->planner->plan($route, true, $now, $this->departures->suppliesFor($flight)), $now);
    }

    /** T-341: Warum sich die Fahrt mit dieser Hinfracht nicht lohnt. NULL: sie lohnt sich. */
    private function refusalToLeave(TradeRoute $route, RouteLoad $load, \DateTimeImmutable $now): ?TradeRouteWait
    {
        if (!$load->suppliesFit) {
            return new TradeRouteWait(TradeRouteWaitReason::HOLD_FULL, load: $load);
        }
        if ($this->planner->isWorthTheTrip($route, $load, $now)) {
            return null;
        }

        return new TradeRouteWait(match (true) {
            // T-358: Nicht, wenn nur der Vorrat für den Rückflug den Platz nimmt.
            $load->hold < $load->minimum && $load->foreign > 1e-6 => TradeRouteWaitReason::HOLD_FULL,
            $load->amounts === [] && $load->blockers !== [] => TradeRouteWaitReason::NOTHING_TO_LOAD,
            default => TradeRouteWaitReason::TOO_LITTLE,
        }, load: $load);
    }

    private function waitingAtTarget(TradeRoute $route, Fleet $fleet, \DateTimeImmutable $now): ?TradeRouteWait
    {
        $target = $route->getTargetPlanet();
        if (!$this->isAt($fleet, $target)) {
            return $this->hasNoFlight($fleet) ? null : new TradeRouteWait(TradeRouteWaitReason::FLEET_UNDERWAY);
        }
        $rest = $this->restAtTarget($route, $now);
        if ($rest !== []) {
            return self::cannotUnload(TradeRouteWaitReason::UNLOAD_NEEDS_SPACEPORT, $this->refused($target, $route->getBoundShip(), $route->getOutboundGoods(), $now, self::returnSupplies($route->getBoundShip())))
                ?? self::cannotUnload(TradeRouteWaitReason::UNLOAD_STORAGE_FULL, $rest);
        }
        try {
            $this->departures->check($route, $fleet, $route->getSourcePlanet(), $now, RouteDeparture::WAY_BACK);
        } catch (InsufficientShipSuppliesException|StopoverSuppliesMissingException $e) {
            return new TradeRouteWait(TradeRouteWaitReason::SUPPLIES, $e);
        } catch (\DomainException) {
            // Der nächste Tick pausiert die Route mit dem Grund.
        }

        return null;
    }

    /**
     * Hinfracht, mit der das Schiff am Ziel liegen bleibt, weil sie jetzt nicht ganz von Bord kann. Leer, wenn die Route weiterfährt:
     * alles geht ab, oder am Ziel wird ein anderer Versorger knapp, dann holt sie ihn mit dem Rest an Bord. T-349: Eine auslaufende Route
     * wartet nie, sie bringt den Rest nach Hause.
     *
     * @return list<ResourceType>
     */
    private function restAtTarget(TradeRoute $route, \DateTimeImmutable $now): array
    {
        if ($route->isEnding()) {
            return [];
        }
        $ship = $route->getBoundShip();
        $target = $route->getTargetPlanet();
        $supplies = self::returnSupplies($ship);
        $rest = array_values(array_filter(
            $this->aboard($ship, $route->getOutboundGoods(), $supplies),
            static function (ResourceType $type) use ($route, $ship, $target, $now, $supplies): bool {
                $aboard = min($route->getDeliverable(), $ship->getCargo()->getResource($type) - ($supplies[$type->value] ?? 0));

                return $target->getRouteUnloadQuantity($type, $aboard, $now) < $aboard;
            },
        ));

        return $rest !== [] && ($route->isSingleTrip() || !$this->planner->isTargetShort($route, $now, $supplies)) ? $rest : [];
    }

    /** @param list<ResourceType> $resources */
    private static function cannotUnload(TradeRouteWaitReason $reason, array $resources): ?TradeRouteWait
    {
        return $resources === [] ? null : new TradeRouteWait($reason, resources: $resources);
    }

    /**
     * T-312
     *
     * @return bool TRUE, solange die Flotte abseits der Etappe ist: dann hat die Route sonst nichts zu tun
     */
    private function resend(TradeRoute $route, Fleet $fleet, \DateTimeImmutable $now): bool
    {
        if ($route->isFleetOnCourse($fleet)) {
            $route->setResendFleet(false);

            return false;
        }
        $destination = $route->getLegDestination();
        $flight = $this->hasNoFlight($fleet) ? $this->departures->prepare($route, $fleet, $destination, $now, self::resendDeparture($route, $fleet)) : null;
        if ($flight !== null) {
            $this->departures->launch($flight);
            $route->setLeg($destination === $route->getSourcePlanet() ? TradeRouteLeg::GOING_TO_SOURCE : TradeRouteLeg::GOING_TO_TARGET);
            $route->setResendFleet(false);
        }

        return true;
    }

    /** T-358: Eine Einzelfahrt bleibt am Ziel. */
    private static function outboundDeparture(TradeRoute $route): RouteDeparture
    {
        return $route->isSingleTrip() ? RouteDeparture::ONE_WAY : RouteDeparture::ROUND_TRIP;
    }

    /** T-358: Auch nachgeschickt nimmt die Route dem Ziel nichts. */
    private static function resendDeparture(TradeRoute $route, Fleet $fleet): RouteDeparture
    {
        return $fleet->getOriginPlanet() === $route->getTargetPlanet() ? RouteDeparture::WAY_BACK : RouteDeparture::ONE_WAY;
    }

    /**
     * T-358: Was am Ziel im Laderaum bleiben muss, weil der Tank den Rückflug nicht deckt.
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    private static function returnSupplies(Ship $ship): array
    {
        $needed = $ship->getFleet()?->getReturnSupplies() ?? 0;
        $supplies = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $supplies[$type->value] = min($ship->getCargo()->getResource($type), max(0, $needed - $ship->getSupply($type)));
        }

        return array_filter($supplies);
    }

    /** T-358: Vorrat, der vom Rückflug übrig ist, kommt zurück ins Lager. Ohne Raumhafen ginge ein Teil verloren, dann bleibt er für die nächste Fahrt. */
    private function unloadLeftSupplies(TradeRoute $route, Ship $ship, \DateTimeImmutable $now): void
    {
        $source = $route->getSourcePlanet();
        if ($route->isSingleTrip() || !$source->getCargoLanding($now)->hasSpaceport) {
            return;
        }
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->unloadInto($source, $ship, $type, $ship->getCargo()->getResource($type), $now);
        }
    }

    private function advance(TradeRoute $route, \DateTimeImmutable $now): void
    {
        $ship = $route->getBoundShip();
        $fleet = $ship->getFleet();
        if ($fleet === null) {
            // Defensiv: Fleet wurde extern entfernt → Route hat keine Ausführung mehr.
            $route->cancel();

            return;
        }

        if ($route->isResendingFleet() && $this->resend($route, $fleet, $now)) {
            return;
        }

        switch ($route->getCurrentLeg()) {
            case TradeRouteLeg::AT_SOURCE:
                if (!$this->isAt($fleet, $route->getSourcePlanet())) {
                    // Anderswo wartet die Route auf ihre Flotte. Auf einem verlorenen Planeten lädt sie nichts.
                    if ($this->hasNoFlight($fleet) && $fleet->getOriginPlanet() === $route->getSourcePlanet()) {
                        $route->pause(TradeRoutePauseReason::PLANET_LOST);
                    }

                    return;
                }
                $this->unloadLeftReturnCargo($route, $ship, $now);
                // Erst die billige Prüfung: geplant wird nur ein Flug, der sich lohnen kann.
                $departure = self::outboundDeparture($route);
                $supplies = $this->departures->lastSupplies($fleet, $route->getTargetPlanet(), $departure);
                $load = $this->planner->plan($route, true, $now, $supplies);
                if ($this->aboard($ship, $route->getOutboundGoods()) !== []) {
                    $this->unloadSurplus($route, $load, $now);
                    // Was jetzt noch an Bord ist, bleibt: nur der übrige Laderaum zählt.
                    $load = $this->planner->plan($route, true, $now, $supplies, canUnload: false);
                }
                if ($route->isEnding()) {
                    $this->ending->end($route);

                    return;
                }
                if ($this->refusalToLeave($route, $load, $now) !== null) {
                    return;
                }
                $flight = $this->departures->prepare($route, $fleet, $route->getTargetPlanet(), $now, $departure);
                if ($flight === null) {
                    return;
                }
                // T-358: Erst jetzt steht fest, wie viel Laderaum der Rückflug braucht.
                $this->unloadSurplus($route, $this->planner->plan($route, true, $now, $this->departures->suppliesFor($flight)), $now);
                $load = $this->planner->plan($route, true, $now, $this->departures->suppliesFor($flight), canUnload: false);
                if ($this->refusalToLeave($route, $load, $now) !== null) {
                    return;
                }
                $this->load($route->getSourcePlanet(), $ship, $load);
                $route->setDeliverable(array_sum($load->amounts));
                $this->departures->launch($flight);
                $route->startOutbound($now);

                return;

            case TradeRouteLeg::GOING_TO_TARGET:
                if ($this->isAt($fleet, $route->getTargetPlanet())) {
                    $route->setLeg(TradeRouteLeg::AT_TARGET);
                } elseif ($this->hasNoFlight($fleet)) {
                    $this->pauseAway($route, $fleet, $route->getTargetPlanet());
                }

                return;

            case TradeRouteLeg::AT_TARGET:
                // T-335: Der Spieler kann die Flotte weggeschickt haben, während die Route hier wartete.
                if (!$this->isAt($fleet, $route->getTargetPlanet())) {
                    if ($this->hasNoFlight($fleet)) {
                        $this->pauseAway($route, $fleet, $route->getTargetPlanet());
                    }

                    return;
                }
                $this->deliver($route, $ship, $now);
                // T-240: Kein Platz oder kein Raumhafen → die Route wartet mit dem Rest an Bord, die Fahrt ist noch nicht vollendet.
                // T-341: Außer am Ziel wird ein anderer Versorger knapp: dann fährt sie mit dem Rest zurück und holt ihn.
                if ($this->restAtTarget($route, $now) !== []) {
                    return;
                }
                $route->recordOutboundDelivery($now);

                if ($route->getStatus() === TradeRouteStatus::SINGLE_TRIP) {
                    $route->cancel();

                    return;
                }

                // T-358: Getankt wird hier nichts, der Vorrat für den Rückflug ist an Bord.
                $flight = $this->departures->prepare($route, $fleet, $route->getSourcePlanet(), $now, RouteDeparture::WAY_BACK);
                if ($flight === null) {
                    return;
                }
                // T-341: Fehlt Rückfracht, fliegt sie ohne: Warten hielte die Versorgung des Ziels auf.
                $this->load(
                    $route->getTargetPlanet(),
                    $ship,
                    $this->planner->plan($route, false, $now, $this->departures->suppliesFor($flight)),
                );
                $this->departures->launch($flight);
                $route->startReturn();

                return;

            case TradeRouteLeg::GOING_TO_SOURCE:
                if ($this->isAt($fleet, $route->getSourcePlanet())) {
                    $this->unloadGoods($route->getSourcePlanet(), $ship, $route->getReturnGoods(), $now);
                    if ($this->refused($route->getSourcePlanet(), $ship, $route->getReturnGoods(), $now) !== []) {
                        return;
                    }
                    $this->unloadLeftSupplies($route, $ship, $now);
                    $route->recordCompletedLeg($now);
                    $route->setLeg(TradeRouteLeg::AT_SOURCE);
                } elseif ($this->hasNoFlight($fleet)) {
                    $this->pauseAway($route, $fleet, $route->getSourcePlanet());
                }

                return;
        }
    }

    /** T-335: Liegt am Planeten, und er gehört dem Spieler: sonst bliebe der Vorrat für den Heimweg dort. */
    private function isAt(Fleet $fleet, Planet $planet): bool
    {
        // T-290: Wer hier nur auf einem anderen Flug zwischenlandet, ist nicht für die Route da.
        return $this->hasNoFlight($fleet) && $fleet->isAtOwnPlanet() && $fleet->getOriginPlanet()?->getId()->equals($planet->getId()) === true;
    }

    /** Die Flotte liegt und hat kein Ziel mehr. T-307: Abgebrochen oder vom verlorenen Zwischenstopp zurückgezogen kommt sie nicht mehr an. */
    private function hasNoFlight(Fleet $fleet): bool
    {
        return $fleet->isDocked() && $fleet->getRouteDestination() === null;
    }

    /** T-290: Die Flotte liegt nicht an diesem Planeten, oder er gehört dem Spieler nicht mehr. */
    private function pauseAway(TradeRoute $route, Fleet $fleet, Planet $expected): void
    {
        $route->pause($fleet->getOriginPlanet() === $expected ? TradeRoutePauseReason::PLANET_LOST : TradeRoutePauseReason::FLEET_ELSEWHERE);
    }

    /** T-290: Füllt bis zur geplanten Menge auf. Was schon an Bord ist, zählt mit: ein liegen gebliebener Rest wächst nicht von Fahrt zu Fahrt. */
    private function load(Planet $planet, Ship $ship, RouteLoad $load): void
    {
        // T-358: Der Vorrat für die Flüge zuerst, dann die Ware dazu.
        foreach ($load->supplies as $value => $amount) {
            $this->loadUpTo($planet, $ship, ResourceType::from($value), $amount);
        }
        foreach ($load->amounts as $value => $amount) {
            $this->loadUpTo($planet, $ship, ResourceType::from($value), $amount + ($load->supplies[$value] ?? 0));
        }
    }

    private function loadUpTo(Planet $planet, Ship $ship, ResourceType $type, int $amount): void
    {
        $missing = $ship->maxAddableResource($type, $amount - $ship->getCargo()->getResource($type));
        if ($missing > 0) {
            $this->stock->loadFromPlanet($planet, $ship, $type, $missing);
        }
    }

    /** T-341: Hinfracht, die mit zurückkam und am Ziel nicht mehr gebraucht wird. Sonst fehlte der Laderaum für das Nötige. */
    private function unloadSurplus(TradeRoute $route, RouteLoad $load, \DateTimeImmutable $now): void
    {
        if ($route->isSingleTrip()) {
            return;
        }
        $ship = $route->getBoundShip();
        foreach ($route->getOutboundGoods() as $good) {
            $value = $good->resource->value;
            $surplus = $ship->getCargo()->getResource($good->resource) - ($load->amounts[$value] ?? 0) - ($load->supplies[$value] ?? 0);
            $this->unloadInto($route->getSourcePlanet(), $ship, $good->resource, $surplus, $now);
        }
    }

    /** T-290: Rückfracht, die beim letzten Mal nicht ins Lager passte. Sonst belegte sie den Laderaum, bis die Hinfracht nicht mehr passt. */
    private function unloadLeftReturnCargo(TradeRoute $route, Ship $ship, \DateTimeImmutable $now): void
    {
        $outbound = array_map(static fn (RouteGood $good): ResourceType => $good->resource, $route->getOutboundGoods());
        $left = array_filter($route->getReturnGoods(), static fn (RouteGood $good): bool => !in_array($good->resource, $outbound, true));
        $this->unloadGoods($route->getSourcePlanet(), $ship, $left, $now);
    }

    /**
     * Lädt die Hinfracht am Ziel ab. T-349: Bei einer Tagesmenge nur, was für diese Fahrt geplant war. Was darüber noch an Bord ist, weil
     * die Quelle es nicht zurücknahm, fliegt wieder mit und zählt bei der nächsten Fahrt.
     */
    private function deliver(TradeRoute $route, Ship $ship, \DateTimeImmutable $now): void
    {
        $kept = self::returnSupplies($ship);
        if (!$route->isDaily()) {
            $this->unloadGoods($route->getTargetPlanet(), $ship, $route->getOutboundGoods(), $now, $kept);

            return;
        }
        $type = $route->getOutboundGoods()[0]->resource;
        $before = $ship->getCargo()->getResource($type);
        $amount = min($route->getDeliverable(), $before - ($kept[$type->value] ?? 0));
        $route->recordLanded($this->unloadInto($route->getTargetPlanet(), $ship, $type, $amount, $now), $now);
        if ($route->getDeliverable() !== PHP_INT_MAX) {
            $route->setDeliverable($route->getDeliverable() - $before + $ship->getCargo()->getResource($type));
        }
    }

    /**
     * @param iterable<RouteGood> $goods
     * @param array<string, int>  $kept  ResourceType-Wert => Menge, die an Bord bleibt
     */
    private function unloadGoods(Planet $planet, Ship $ship, iterable $goods, \DateTimeImmutable $now, array $kept = []): void
    {
        foreach ($goods as $good) {
            $this->unloadInto($planet, $ship, $good->resource, $ship->getCargo()->getResource($good->resource) - ($kept[$good->resource->value] ?? 0), $now);
        }
    }

    /** Entlädt höchstens `$amount`, und nur, was angenommen wird und passt: der Rest bleibt an Bord, statt zu verfallen. */
    private function unloadInto(Planet $planet, Ship $ship, ResourceType $type, int $amount, \DateTimeImmutable $now): int
    {
        if ($amount <= 0) {
            return 0;
        }
        $unloadable = $planet->getRouteUnloadQuantity($type, $amount, $now);

        return $unloadable > 0 ? $this->stock->unloadToPlanet($ship, $planet, $type, $unloadable, $now) : 0;
    }

    /**
     * @param list<RouteGood>    $goods
     * @param array<string, int> $supplies T-358: ResourceType-Wert => Vorrat im Laderaum, der keine Ware ist
     *
     * @return list<ResourceType>
     */
    private function aboard(Ship $ship, array $goods, array $supplies = []): array
    {
        $types = array_map(static fn (RouteGood $good): ResourceType => $good->resource, $goods);

        return array_values(array_filter($types, static fn (ResourceType $type): bool => $ship->getCargo()->getResource($type) > ($supplies[$type->value] ?? 0)));
    }

    /**
     * T-331: Fracht an Bord, die hier ohne Raumhafen nicht landet.
     *
     * @param list<RouteGood>    $goods
     * @param array<string, int> $supplies siehe `aboard()`
     *
     * @return list<ResourceType>
     */
    private function refused(Planet $planet, Ship $ship, array $goods, \DateTimeImmutable $now, array $supplies = []): array
    {
        $landing = $planet->getCargoLanding($now);

        return array_values(array_filter($this->aboard($ship, $goods, $supplies), static fn (ResourceType $type): bool => !$landing->accepts($type)));
    }
}
