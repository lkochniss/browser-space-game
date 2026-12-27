<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\MoveFleetCommandService;
use App\Planet\Model\Planet;
use App\Resource\Model\Resource;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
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
 *                        Fixed mit return → load return + Move → GOING_TO_SOURCE.
 *                        Fixed ohne return → Move empty zurück → GOING_TO_SOURCE.
 *   - GOING_TO_SOURCE  → wait for arrival → unload return → AT_SOURCE → Loop.
 *
 * T-335: Liegt das Schiff bei AT_TARGET nicht am Ziel, wird nichts entladen: im Flug wartet die Route, anderswo pausiert sie.
 *
 * T-312: Nach dem Fortsetzen abseits der Etappe (`isResendingFleet`) wird die Flotte zuerst zu deren Ziel geschickt, sobald
 * sie liegt und der Vorrat reicht. Bis dahin lädt und entlädt die Route nichts und pausiert nicht.
 *
 * T-287: Decken Tank und Bestand den Flug nicht, wartet die Route, ohne zu laden. Ein zu weiter
 * Flug pausiert sie.
 *
 * T-331: Ohne Raumhafen landen nur Grundstoffe, mit Verlust. Fracht, die das Ziel nicht annimmt, wird nicht geladen:
 * die Route wartet am Start, eine solche Rückfracht bleibt liegen. Fehlt der Raumhafen erst bei der Ankunft,
 * wartet das Schiff dort damit, bis es wieder einen gibt oder der Spieler eingreift.
 *
 * T-290: Ein Fehler hält nur seine Route an (`PAUSED` mit Grund), die übrigen und der Tick laufen weiter.
 *
 * Stops gracefully wenn Source-Resource leer ist (bleibt in AT_SOURCE) oder
 * Target-Volume voll ist (bleibt in AT_TARGET mit dem Rest an Bord, T-240).
 */
readonly class TradeRouteProcessor
{
    public function __construct(
        private EntityManagerInterface $em,
        private TradeRouteRepository $repo,
        private MoveFleetCommandService $moveFleet,
        private ClockInterface $clock,
        private StockLedger $stock,
        private LoggerInterface $logger,
    ) {
    }

    /** @param \DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit */
    public function runTick(?\DateTimeImmutable $now = null): int
    {
        $now ??= $this->clock->now();
        $processed = 0;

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
    public function waitingCause(TradeRoute $route): ?InsufficientShipSuppliesException
    {
        $fleet = $route->getBoundShip()->getFleet();
        if (!$route->isResendingFleet() || $fleet === null || $route->isFleetOnCourse($fleet) || !$this->hasNoFlight($fleet)) {
            return null;
        }
        try {
            $this->moveFleet->preview($fleet->getId(), $route->getLegDestination()->getId());
        } catch (InsufficientShipSuppliesException $e) {
            return $e;
        }

        return null;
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
        if ($this->hasNoFlight($fleet) && $this->canDepart($fleet, $destination, $now)) {
            $this->moveFleet->__invoke($fleet->getId(), $destination->getId(), now: $now);
            $route->setLeg($destination === $route->getSourcePlanet() ? TradeRouteLeg::GOING_TO_SOURCE : TradeRouteLeg::GOING_TO_TARGET);
            $route->setResendFleet(false);
        }

        return true;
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
                if (!$route->getTargetPlanet()->getCargoLanding($now)->accepts($route->getOutboundResource())) {
                    return;
                }
                if (!$this->canDepart($fleet, $route->getTargetPlanet(), $now)) {
                    return;
                }
                $loaded = $this->loadOnto(
                    $route->getTargetPlanet(),
                    $route->getSourcePlanet(),
                    $ship,
                    $route->getOutboundResource(),
                    $route->getOutboundQty(),
                    $now,
                );
                if ($loaded <= 0) {
                    return; // Source-Resource leer → graceful wait
                }
                $this->moveFleet->__invoke($fleet->getId(), $route->getTargetPlanet()->getId(), now: $now);
                $route->setLeg(TradeRouteLeg::GOING_TO_TARGET);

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
                if ($this->isRefused($route->getTargetPlanet(), $ship, $route->getOutboundResource(), $now)) {
                    return;
                }
                $this->unloadInto(
                    $route->getTargetPlanet(),
                    $ship,
                    $route->getOutboundResource(),
                    $now,
                );
                // T-240: Ziel voll → die Route wartet mit dem Rest an Bord, die Fahrt ist noch nicht vollendet.
                if ($ship->getCargo()->getResource($route->getOutboundResource()) > 0) {
                    return;
                }
                $route->recordOutboundDelivery($now);

                if ($route->getStatus() === TradeRouteStatus::SINGLE_TRIP) {
                    $route->cancel();

                    return;
                }

                if (!$this->canDepart($fleet, $route->getSourcePlanet(), $now)) {
                    return;
                }
                if ($route->hasReturn() && $route->getSourcePlanet()->getCargoLanding($now)->accepts($route->getReturnResource())) {
                    $loaded = $this->loadOnto(
                        $route->getSourcePlanet(),
                        $route->getTargetPlanet(),
                        $ship,
                        $route->getReturnResource(),
                        $route->getReturnQty(),
                        $now,
                    );
                    if ($loaded <= 0) {
                        // Wait — Return-Resource am Target nicht verfügbar.
                        return;
                    }
                }
                $this->moveFleet->__invoke($fleet->getId(), $route->getSourcePlanet()->getId(), now: $now);
                $route->startReturn();

                return;

            case TradeRouteLeg::GOING_TO_SOURCE:
                if ($this->isAt($fleet, $route->getSourcePlanet())) {
                    if ($route->hasReturn()) {
                        if ($this->isRefused($route->getSourcePlanet(), $ship, $route->getReturnResource(), $now)) {
                            return;
                        }
                        $this->unloadInto(
                            $route->getSourcePlanet(),
                            $ship,
                            $route->getReturnResource(),
                            $now,
                        );
                    }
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

    private function canDepart(Fleet $fleet, Planet $target, \DateTimeImmutable $now): bool
    {
        try {
            $this->moveFleet->preview($fleet->getId(), $target->getId(), $now);
        } catch (InsufficientShipSuppliesException) {
            return false;
        }

        return true;
    }

    /**
     * T-290: Füllt die Fracht bis `$qty` auf. Was schon an Bord ist, zählt mit: ein liegen gebliebener Rest wächst nicht von Fahrt zu Fahrt.
     *
     * @return int Menge an Bord
     */
    private function loadOnto(Planet $destination, Planet $planet, Ship $ship, ResourceType $type, int $qty, \DateTimeImmutable $now): int
    {
        $aboard = $ship->getCargo()->getResource($type);
        $qty -= $aboard;
        $resource = $this->findResource($planet, $type);
        if ($resource === null || $qty <= 0) {
            return $aboard;
        }
        // Der Tank geht vor: sonst nähme die Fracht dem Schiff den Vorrat für den Flug.
        $forTank = in_array($type, Ship::TANK_RESOURCES, true)
            ? $this->moveFleet->tankDemand($ship->getFleet()->getId(), $destination->getId(), $type, $now)
            : 0;
        $available = $resource->getAmount() - $forTank;
        if ($available <= 0) {
            return $aboard;
        }
        $loadable = min($qty, $available, $ship->maxAddableResource($type, $qty));
        if ($loadable <= 0) {
            return $aboard;
        }
        $this->stock->loadFromPlanet($planet, $ship, $type, $loadable);

        return $aboard + $loadable;
    }

    /** T-290: Rückfracht, die beim letzten Mal nicht ins Lager passte. Sonst belegte sie den Laderaum, bis die Hinfracht nicht mehr passt. */
    private function unloadLeftReturnCargo(TradeRoute $route, Ship $ship, \DateTimeImmutable $now): void
    {
        $source = $route->getSourcePlanet();
        if ($route->hasReturn() && $route->getReturnResource() !== $route->getOutboundResource() && !$this->isRefused($source, $ship, $route->getReturnResource(), $now)) {
            $this->unloadInto($source, $ship, $route->getReturnResource(), $now);
        }
    }

    /** T-331: An Bord ist Fracht, die hier ohne Raumhafen nicht landet. */
    private function isRefused(Planet $planet, Ship $ship, ResourceType $type, \DateTimeImmutable $now): bool
    {
        return $ship->getCargo()->getResource($type) > 0 && !$planet->getCargoLanding($now)->accepts($type);
    }

    private function unloadInto(Planet $planet, Ship $ship, ResourceType $type, \DateTimeImmutable $now): int
    {
        $loaded = $ship->getCargo()->getResource($type);
        if ($loaded <= 0) {
            return 0;
        }
        $unloadable = $planet->getUnloadableQuantity($type, $loaded, $now);
        // T-240: Passt nur ein Teil, gehen ohne Raumhafen nur ganze Lose ab. Der Rest wartet auf Platz.
        if ($unloadable < $loaded) {
            $unloadable = $planet->getCargoLanding($now)->wholeLots($unloadable);
        }
        if ($unloadable <= 0) {
            return 0;
        }
        // Routen entladen nur, was passt: der Rest bleibt an Bord statt zu verfallen.
        $this->stock->unloadToPlanet($ship, $planet, $type, $unloadable, $now);

        return $unloadable;
    }

    private function findResource(Planet $planet, ResourceType $type): ?Resource
    {
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType() === $type) {
                return $resource;
            }
        }

        return null;
    }
}
