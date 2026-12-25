<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\ValueObject\Drives;
use App\Fleet\ValueObject\FlightRoute;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\FleetOverview;
use App\GameState\ValueObject\FleetStatusView;
use App\GameState\ValueObject\FlightPreview;
use App\GameState\ValueObject\FlightTargets;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\PlanetShips;
use App\GameState\ValueObject\ShipStatus;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Player\Model\Player;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use DateTimeImmutable;

/**
 * T-315: Schiffe, Flotten und Flugziele eines Spielers für die Anzeige. Nur lesend.
 */
readonly class FleetOverviewService
{
    public function __construct(
        private ShipRepository $ships,
        private FleetRepository $fleets,
        private PlanetRepository $planets,
        private DriveService $drives,
        private FleetRouteService $routes,
        private ShipOptionService $shipOptions,
        private ClockInterface $clock,
    ) {
    }

    public function forPlayer(Player $player): FleetOverview
    {
        $now = $this->clock->now();
        $drives = $this->drives->drivesOf($player);

        $docked = [];
        $stray = [];
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            $planet = $ship->getPlanet();
            if ($planet?->isOwnedBy($player) === true) {
                $docked[(string) $planet->getId()][] = $this->ship($ship, $drives, $now);
            } elseif ($ship->getFleet() === null) {
                $stray[] = $this->ship($ship, $drives, $now);
            }
        }

        $planets = [];
        foreach ($player->getPlanets() as $planet) {
            $id = (string) $planet->getId();
            $planets[] = new PlanetShips($id, ObjectLabel::planet($planet), $docked[$id] ?? [], $this->shipOptions->forPlanet($planet));
        }

        $fleets = [];
        foreach ($this->fleets->findBy(['player' => $player], ['id' => 'ASC']) as $fleet) {
            $fleets[] = $this->fleet($fleet, $drives, $now);
        }

        return new FleetOverview($planets, $stray, $fleets, $this->targets($player));
    }

    public function forFleet(Fleet $fleet): FleetStatusView
    {
        return $this->fleet($fleet, $this->drives->drivesOf($fleet->getPlayer()), $this->clock->now());
    }

    public function flightPreview(FlightRoute $route): FlightPreview
    {
        return new FlightPreview(
            DurationLabel::fromSeconds($route->seconds()),
            $route->ticks(),
            $route->supplies(),
            array_map(ObjectLabel::planet(...), $route->stops()),
        );
    }

    /**
     * Alle Planeten der Galaxie wie in der Konsole, das nächste System zur Heimat zuerst.
     *
     * @return list<FlightTargets>
     */
    public function targets(Player $player): array
    {
        $home = null;
        foreach ($player->getPlanets() as $planet) {
            $home = $planet->isHomePlanet() ? $planet->getSolarSystem() : $home;
        }

        $groups = [];
        foreach ($this->planets->findAll() as $planet) {
            $system = $planet->getSolarSystem();
            $key = $system === null ? '' : (string) $system->getId();
            $groups[$key] ??= [
                'steps' => $system === null || $home === null ? null : $home->stepsTo($system),
                'name' => $system?->getName() ?? 'Unbekanntes System',
                'planets' => [],
            ];
            $owner = match (true) {
                $planet->isOwnedBy($player) => 'eigen',
                $planet->getPlayer() === null => 'frei',
                default => 'fremd',
            };
            $groups[$key]['planets'][(string) $planet->getId()] = sprintf('%s (%s)', ObjectLabel::planetInSystem($planet), $owner);
        }
        usort($groups, static fn (array $a, array $b): int => [$a['steps'] ?? PHP_INT_MAX, $a['name']] <=> [$b['steps'] ?? PHP_INT_MAX, $b['name']]);

        return array_map(static function (array $group): FlightTargets {
            asort($group['planets']);
            $distance = match ($group['steps']) {
                null => '',
                0 => ' (Heimat)',
                1 => ' (1 Schritt von der Heimat)',
                default => sprintf(' (%d Schritte von der Heimat)', $group['steps']),
            };

            return new FlightTargets($group['name'] . $distance, $group['planets']);
        }, $groups);
    }

    private function fleet(Fleet $fleet, Drives $drives, DateTimeImmutable $now): FleetStatusView
    {
        $origin = $fleet->getOriginPlanet();
        $inTransit = $fleet->isInTransit();
        $waiting = $fleet->isWaitingAtStopover();
        $onRoute = $fleet->getRouteDestination() !== null;

        return new FleetStatusView(
            (string) $fleet->getId(),
            ObjectLabel::fleet($fleet),
            array_values(array_map(fn (Ship $ship): ShipStatus => $this->ship($ship, $drives, $now), $fleet->getShips()->toArray())),
            $inTransit,
            $origin === null ? null : (string) $origin->getId(),
            self::planetLabel($origin),
            $origin?->isOwnedBy($fleet->getPlayer()) === true,
            $inTransit || $waiting ? self::planetLabel($fleet->getDestination()) : null,
            $inTransit ? self::planetLabel($fleet->getTargetPlanet()) : null,
            $inTransit ? self::remaining($fleet->getArrivedAt(), $now) : null,
            $onRoute ? $fleet->getRouteLeg() : null,
            $onRoute ? $fleet->getRouteLegs() : null,
            $waiting,
            $this->routes->waitingReason($fleet),
            $fleet->getColonyFlight(),
        );
    }

    private function ship(Ship $ship, Drives $drives, DateTimeImmutable $now): ShipStatus
    {
        $fleet = $ship->getFleet();
        $planet = $ship->getPlanet();
        // Abgebucht wird bei der Ankunft, angezeigt wird der Stand von jetzt.
        $used = $fleet?->isInTransit() === true ? $fleet->getUsedSupplies($now) : 0;

        return new ShipStatus(
            (string) $ship->getId(),
            ObjectLabel::ship($ship),
            $ship->isReady($now) ? null : self::remaining($ship->getFinishedAt(), $now),
            max(0, $ship->getTankTicks() - $used),
            $drives->tankTicks($ship->getType()),
            $ship->isSalvaging() ? ($ship->getSalvageResourceType()?->getLabel() ?? 'Rohstoffe') : null,
            $planet !== null ? ObjectLabel::planet($planet) : ($ship->getStation() !== null ? 'Raumstation' : null),
            $fleet === null ? null : (string) $fleet->getId(),
            $fleet === null ? null : ObjectLabel::fleet($fleet),
        );
    }

    private static function planetLabel(?Planet $planet): ?string
    {
        return $planet === null ? null : ObjectLabel::planet($planet);
    }

    private static function remaining(?DateTimeImmutable $end, DateTimeImmutable $now): string
    {
        return DurationLabel::fromSeconds(max(0, ($end?->getTimestamp() ?? 0) - $now->getTimestamp()));
    }
}
