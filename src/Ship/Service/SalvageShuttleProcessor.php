<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetMovementConfig;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\Service\StopoverSupplyService;
use App\Fleet\ValueObject\PreparedFlight;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Exception\ShipUnderRepairException;
use App\Ship\Model\Ship;
use App\Ship\Repository\SalvagingShipRepository;
use App\Ship\ValueObject\ShuttleWait;
use App\Ship\ValueObject\ShuttleWaitReason;
use App\Tick\ValueObject\TickLength;
use Closure;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-397: Führt Pendelaufträge im Welt-Tick aus, nach der Bergung und mit der Zeit des Ticks.
 *
 * Gespeichert sind nur Feld und Zielplanet. Was als Nächstes kommt, ergibt sich jedes Mal aus Ort, Fracht und Feld (`next()`), darum
 * findet ein Schiff auch nach einem Rückzug oder Umweg weiter. Anzeige und Tick fragen dieselbe Stelle.
 */
readonly class SalvageShuttleProcessor
{
    /** Entladen, neu starten, abfliegen: mehr Schritte hat ein Tick nicht. */
    private const MAX_STEPS = 5;

    public function __construct(
        private EntityManagerInterface $em,
        private SalvagingShipRepository $ships,
        private PoiRepository $pois,
        private PlanetRepository $planets,
        private SalvageShuttleService $shuttles,
        private MoveFleetCommandService $movement,
        private FleetRouteService $routes,
        private FlightPlanner $planner,
        private FleetMovementConfig $movementConfig,
        private DriveService $drives,
        private ShipTankService $tanks,
        private StopoverSupplyService $stopoverSupplies,
        private StockLedger $stock,
    ) {
    }

    /** Nur im Welt-Tick aufrufen. */
    public function runTick(DateTimeImmutable $at): void
    {
        $ships = $this->ships->findShuttles();
        foreach ($ships as $ship) {
            for ($step = 0; $step < self::MAX_STEPS && $ship->isShuttling(); ++$step) {
                $next = $this->next($ship, $at);
                if (!$next instanceof Closure) {
                    break;
                }
                $next();
            }
        }
        if ($ships !== []) {
            $this->em->flush();
        }
    }

    /** Worauf das Schiff wartet, NULL: es ist beschäftigt oder macht mit dem nächsten Tick weiter. Ändert nichts. */
    public function waiting(Ship $ship, DateTimeImmutable $now): ?ShuttleWait
    {
        $next = $ship->isShuttling() ? $this->next($ship, $now) : null;

        return $next instanceof ShuttleWait ? $next : null;
    }

    /** @return (Closure(): void)|ShuttleWait|null der nächste Schritt, der Grund zu warten oder NULL, solange das Schiff fliegt oder birgt */
    private function next(Ship $ship, DateTimeImmutable $now): Closure|ShuttleWait|null
    {
        try {
            return $this->nextStep($ship, $now);
        } catch (DomainException $e) {
            return new ShuttleWait(ShuttleWaitReason::FLIGHT, $e);
        }
    }

    /** @throws DomainException warum Flug oder Bergung gerade nicht gehen */
    private function nextStep(Ship $ship, DateTimeImmutable $now): Closure|ShuttleWait|null
    {
        $fleet = $ship->getFleet();
        $owner = $ship->getOwner();
        if ($fleet === null || $owner === null) {
            return fn () => $this->shuttles->end($ship);
        }
        if ($ship->isSalvaging() || $fleet->isInTransit()) {
            return null;
        }
        if ($fleet->isWaitingAtStopover()) {
            // Weiter schickt sie `FleetArrivalService`.
            $cause = $this->routes->waitingCause($fleet);

            return $cause === null ? null : new ShuttleWait(ShuttleWaitReason::FLIGHT, $cause);
        }
        if ($ship->isUnderRepair($now)) {
            throw new ShipUnderRepairException($ship->getId());
        }
        $target = $this->planets->find(new PlanetId((string) $ship->getShuttlePlanetId()));
        if ($target === null || !$target->isOwnedBy($owner)) {
            return new ShuttleWait(ShuttleWaitReason::TARGET_LOST);
        }

        $port = $ship->getPlanet();
        $hasCargo = $ship->getCargo()->getResources() !== [];
        if ($port === $target && $hasCargo) {
            return $this->unload($ship, $target, $now);
        }
        $field = $this->pois->find(new PoiId((string) $ship->getShuttleFieldId()));
        if (!$field instanceof SalvageableField || $field->isEmpty()) {
            return $port === $target ? fn () => $this->shuttles->end($ship) : $this->fly($fleet, $target, $now);
        }
        if ($port !== null && $port->getSolarSystem() === $field->getSolarSystem()) {
            return $this->work($ship, $fleet, $port, $target, $field, $owner, $now);
        }
        // Nur an eigenen Planeten füllt es den Tank für die Arbeit.
        if ($hasCargo || $port?->isOwnedBy($owner) !== true) {
            return $this->fly($fleet, $target, $now);
        }
        $workplace = $this->workplace($field, $target, $owner);

        return $workplace === null
            ? new ShuttleWait(ShuttleWaitReason::NO_PORT)
            : $this->fly($fleet, $workplace, $now, fn (PreparedFlight $flight) => $this->assertCanWorkAfter($flight, $ship, $field, $owner));
    }

    /** Alles, was ins Lager passt. Der Rest bleibt an Bord, und das Schiff wartet. */
    private function unload(Ship $ship, Planet $target, DateTimeImmutable $now): Closure|ShuttleWait
    {
        $amounts = [];
        $blocked = [];
        $landing = $target->getCargoLanding($now);
        foreach ($ship->getCargo()->getResources() as $value => $amount) {
            $type = ResourceType::from($value);
            $fits = $landing->accepts($type) ? $target->getRouteUnloadQuantity($type, $amount, $now) : 0;
            if ($fits > 0) {
                $amounts[$value] = $fits;
            } else {
                $blocked[$landing->accepts($type) ? 'full' : 'port'][] = $type;
            }
        }
        if ($amounts === []) {
            return isset($blocked['port'])
                ? new ShuttleWait(ShuttleWaitReason::NEEDS_SPACEPORT, resources: $blocked['port'])
                : new ShuttleWait(ShuttleWaitReason::STORAGE_FULL, resources: $blocked['full']);
        }

        return function () use ($ship, $target, $amounts, $now): void {
            foreach ($amounts as $value => $amount) {
                $type = ResourceType::from($value);
                // Lagerplatz teilen sich Rohstoffe derselben Lagerart.
                $fits = $target->getRouteUnloadQuantity($type, $amount, $now);
                if ($fits > 0) {
                    $this->stock->unloadToPlanet($ship, $target, $type, $fits, $now);
                }
            }
        };
    }

    /** Im System des Felds: bergen, und wenn nichts mehr passt oder der Tank es nicht hergibt, zum Ziel. */
    private function work(Ship $ship, Fleet $fleet, Planet $port, Planet $target, SalvageableField $field, Player $owner, DateTimeImmutable $now): Closure|ShuttleWait
    {
        $resource = null;
        foreach ($field->getContents() as $value => $amount) {
            if ($amount > 0 && $ship->maxAddableResource(ResourceType::from($value), 1) > 0) {
                $resource = ResourceType::from($value);
                break;
            }
        }
        if ($resource === null) {
            return $ship->getCargo()->getResources() === []
                ? new ShuttleWait(ShuttleWaitReason::HOLD_FULL)
                : $this->fly($fleet, $target, $now);
        }
        $reserve = $this->planner->reserveOf($ship);
        try {
            $this->tanks->assertCovered([$ship], $port, $owner, 1, $reserve);
        } catch (FlightOutOfRangeException|InsufficientShipSuppliesException $e) {
            // Am eigenen Planeten ohne Fracht kommt der Vorrat noch, sonst holt es ihn zu Hause.
            if ($port === $target || ($port->isOwnedBy($owner) && $ship->getCargo()->getResources() === [])) {
                throw $e;
            }

            return $this->fly($fleet, $target, $now);
        }

        return function () use ($ship, $port, $owner, $reserve, $resource, $now): void {
            $this->tanks->fillForSalvage($ship, $port, $owner, $reserve);
            $ship->startSalvage((string) $ship->getShuttleFieldId(), $resource, $now);
        };
    }

    /**
     * @param (Closure(PreparedFlight): void)|null $check weitere Bedingung für den Abflug
     *
     * @throws DomainException
     */
    private function fly(Fleet $fleet, Planet $to, DateTimeImmutable $now, ?Closure $check = null): Closure
    {
        $flight = $this->movement->planFlight($fleet->getId(), $to->getId(), $now);
        $this->movement->assertReady($flight);
        if ($check !== null) {
            $check($flight);
        }

        return fn () => $this->movement->launch($flight);
    }

    /**
     * Ohne Vorrat für die Arbeit käme das Schiff leer zurück und flöge gleich wieder los. Verlangt wird, was das Feld an Ticks
     * braucht, höchstens was ein Start tankt. Tanken kann es zuletzt am letzten Zwischenstopp, sonst am Abflugort.
     *
     * @throws FlightOutOfRangeException
     * @throws InsufficientShipSuppliesException
     * @throws StopoverSuppliesMissingException
     */
    private function assertCanWorkAfter(PreparedFlight $flight, Ship $ship, SalvageableField $field, Player $owner): void
    {
        $legs = $flight->route->legs;
        $travel = $legs[count($legs) - 1]->flight->supplies() + $flight->route->reserve;
        $capacity = $this->drives->drivesOf($owner)->tankTicks($ship->getType());
        if ($travel >= $capacity) {
            throw new FlightOutOfRangeException($ship->getType(), $travel + 1, $capacity, $flight->route->reserve);
        }
        $ticks = 0;
        foreach ($field->getContents() as $amount) {
            $ticks += intdiv($amount - 1, $ship->getType()->getSalvageRatePerMinute() * intdiv(TickLength::SECONDS, 60)) + 1;
        }
        $needed = $travel + min($ticks, ShipTankService::SALVAGE_TICKS, $capacity - $travel);

        $stops = $flight->route->stops();
        $stop = $stops === [] ? null : $stops[count($stops) - 1];
        $stock = $stop === null ? $this->tanks->stockOf($flight->fleet->getOrigin(), $owner) : $this->stopoverSupplies->available($stop, $flight->at);
        $missing = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $lacking = $needed - ($stock[$type->value] ?? 0) - ($stop === null ? $ship->getSupply($type) : 0);
            if ($lacking > 0) {
                $missing[$type->value] = $lacking;
            }
        }
        if ($missing !== []) {
            throw $stop === null
                ? new InsufficientShipSuppliesException($missing, $needed, true, $flight->route->reserve)
                : new StopoverSuppliesMissingException($stop, $missing);
        }
    }

    /** Wo das Schiff beim Bergen liegt: am Ziel, sonst an einem eigenen Planeten, sonst am nächsten zum Rand des Systems. */
    private function workplace(SalvageableField $field, Planet $target, Player $owner): ?Planet
    {
        $planets = $field->getSolarSystem()->getPlanets()->toArray();
        usort($planets, fn (Planet $a, Planet $b): int => [$b === $target, $b->isOwnedBy($owner), $this->movementConfig->getRimSupplies($a), (string) $a->getId()]
            <=> [$a === $target, $a->isOwnedBy($owner), $this->movementConfig->getRimSupplies($b), (string) $b->getId()]);

        return $planets[0] ?? null;
    }
}
