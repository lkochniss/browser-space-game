<?php

declare(strict_types=1);

namespace App\Trade\Service;

use App\Fleet\Model\Fleet;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\PreparedFlight;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Model\Ship;
use Symfony\Contracts\Service\ResetInterface;
use WeakMap;

/**
 * T-341: Plant die Flüge der Handelsrouten. Die Routensuche ist teuer: eine Route, der Vorrat fehlt oder deren Fracht sich mit dem
 * Tankbedarf noch nicht lohnt, soll sie nicht in jedem Tick wiederholen.
 *
 * Gemerkt wird nur, was sich ohne neue Suche sicher sagen lässt: solange Forschung, eigene Planeten, Tank und Fracht gleich sind,
 * braucht ein Flug ohne Zwischenstopp denselben Vorrat. Bei Zwischenstopps entscheiden bei Gleichstand Bestände über den Weg, darum
 * wird dort immer neu geplant.
 */
class TradeRouteDepartures implements ResetInterface
{
    /** @var array<string, array{state: string, stock: array<string, int>, demands: array<string, int>}> Flug => was er vom Planeten braucht */
    private array $known = [];

    /** @var WeakMap<Player, string> Forschung und eigene Planeten, einmal je Tick: danach sind es neue Objekte */
    private WeakMap $players;

    public function __construct(
        private readonly MoveFleetCommandService $moveFleet,
        private readonly PlayerResearchRepository $research,
    ) {
        $this->players = new WeakMap();
    }

    /** Vor jedem Tick: Forschung und Planeten können sich geändert haben. */
    public function startTick(): void
    {
        $this->players = new WeakMap();
    }

    public function reset(): void
    {
        $this->known = [];
        $this->startTick();
    }

    /**
     * @return PreparedFlight|null NULL, solange Tank und Bestand den Flug nicht decken: dann wartet die Route
     *
     * @throws \DomainException wenn der Flug gar nicht geht
     */
    public function prepare(Fleet $fleet, Planet $target, \DateTimeImmutable $now, bool $forWayBack = true): ?PreparedFlight
    {
        $known = $this->recall($fleet, $target);
        foreach ($known['stock'] ?? [] as $value => $needed) {
            if ($this->stockAt($fleet, $value) < $needed) {
                return null;
            }
        }
        try {
            $flight = $this->moveFleet->planFlight($fleet->getId(), $target->getId(), $now, $forWayBack);
        } catch (InsufficientShipSuppliesException) {
            return null;
        }
        $known = ['state' => $this->stateOf($fleet), 'stock' => [], 'demands' => $this->tankDemands($flight)];
        $isReady = true;
        try {
            $this->moveFleet->assertReady($flight);
        } catch (InsufficientShipSuppliesException $e) {
            $isReady = false;
            foreach ($e->missing as $value => $missing) {
                $known['stock'][$value] = $this->stockAt($fleet, $value) + $missing;
            }
        }
        // Eine laufende Bergung ändert Fracht und Laderaum mit der Zeit.
        if ($flight->route->stops() === [] && !$fleet->getShips()->exists(static fn (int|string $key, Ship $ship): bool => $ship->isSalvaging())) {
            $this->known[self::key($fleet, $target)] = $known;
        }
        if (!$isReady) {
            return null;
        }

        return $flight;
    }

    /**
     * Dieselbe Prüfung wie `prepare()` für die Anzeige: nennt den fehlenden Vorrat und merkt sich nichts.
     *
     * @throws InsufficientShipSuppliesException solange Tank und Bestand den Flug nicht decken
     * @throws \DomainException                  wenn der Flug gar nicht geht
     */
    public function check(Fleet $fleet, Planet $target, \DateTimeImmutable $now, bool $forWayBack = true): PreparedFlight
    {
        $flight = $this->moveFleet->planFlight($fleet->getId(), $target->getId(), $now, $forWayBack);
        $this->moveFleet->assertReady($flight);

        return $flight;
    }

    /**
     * Was der Tank vom Startplaneten braucht. Er geht vor: sonst nähme die Fracht dem Schiff den Vorrat für den Flug.
     *
     * @return array<string, int> ResourceType-Wert => Menge
     */
    public function tankDemands(PreparedFlight $flight): array
    {
        $demands = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $demands[$type->value] = $this->moveFleet->tankDemand($flight, $type);
        }

        return $demands;
    }

    /** @return array<string, int> Tankbedarf des letzten gleichen Flugplans, leer ohne einen */
    public function lastTankDemands(Fleet $fleet, Planet $target): array
    {
        return $this->recall($fleet, $target)['demands'] ?? [];
    }

    public function launch(PreparedFlight $flight): void
    {
        unset($this->known[self::key($flight->fleet, $flight->route->destination())]);
        $this->moveFleet->launch($flight);
    }

    /** @return array{state: string, stock: array<string, int>, demands: array<string, int>}|null */
    private function recall(Fleet $fleet, Planet $target): ?array
    {
        $known = $this->known[self::key($fleet, $target)] ?? null;

        return $known !== null && $known['state'] === $this->stateOf($fleet) ? $known : null;
    }

    private function stockAt(Fleet $fleet, string $resource): int
    {
        return $fleet->getOriginPlanet()?->getResourceAmount(ResourceType::from($resource)) ?? 0;
    }

    private static function key(Fleet $fleet, object $target): string
    {
        return $fleet->getId() . '>' . $target->getId();
    }

    /** Alles außer dem Bestand, wovon Weg und Tankbedarf abhängen. */
    private function stateOf(Fleet $fleet): string
    {
        $ships = [];
        foreach ($fleet->getShips() as $ship) {
            $ships[] = [(string) $ship->getId(), $ship->getCargo()->getResources(), ...array_map($ship->getSupply(...), Ship::TANK_RESOURCES)];
        }

        return json_encode([(string) $fleet->getOriginPlanet()?->getId(), $ships, $this->players[$fleet->getPlayer()] ??= $this->stateOfPlayer($fleet->getPlayer())], JSON_THROW_ON_ERROR);
    }

    private function stateOfPlayer(Player $player): string
    {
        $state = [];
        foreach ($this->research->findByPlayer($player) as $research) {
            $state[] = $research->getNodeSlug() . $research->getLevel();
        }
        foreach ($player->getPlanets() as $planet) {
            if ($planet->isOwnedBy($player)) {
                $state[] = (string) $planet->getId();
            }
        }
        sort($state);

        return implode(',', $state);
    }
}
