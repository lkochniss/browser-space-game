<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Trade\RoundTripWorld;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRouteStatus;

/** T-358: Langlauf mit hungernden Zielen ohne Sauerstoff in 1 bis 4 Schritten. Am Ende sitzt kein Schiff fest. */
final class StrandedLongRunTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use GovernedColonies;
    use RoundTripWorld;

    /** Die ersten Tage läuft alles, dann fehlt der Quelle Vorrat, dann gehen unterwegs Vorräte verloren, dann ist wieder Ruhe. */
    private const CALM = 2 * self::DAY;
    private const DRY = 3 * self::DAY;
    private const LOSSES = 5 * self::DAY;
    private const END = 8 * self::DAY;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->buildWorld();
    }

    public function test_routes_to_starving_targets_without_oxygen_never_leave_a_ship_behind(): void
    {
        $goods = [1 => ResourceType::WATER, 2 => ResourceType::FOOD, 3 => ResourceType::OXYGEN, 4 => ResourceType::IRON_BAR];
        $targets = $routes = [];
        $this->set($this->home, ResourceType::IRON_BAR, 5000);
        foreach ($goods as $distance => $good) {
            $targets[$distance] = $this->planet($distance, type: PlanetType::BARREN);
            $routes[$distance] = $this->route($this->home, $targets[$distance], good: $good);
        }

        $this->runLong($routes, $targets, [$this->home], function () use ($targets): void {
            $this->set($this->home, ResourceType::IRON_BAR, 5000);
            // Sonst wäre das Lager am Ziel irgendwann voll und die Route wartete zu Recht.
            $this->set($targets[4], ResourceType::IRON_BAR, 0);
        });
    }

    public function test_governor_routes_to_starving_targets_without_oxygen_never_leave_a_ship_behind(): void
    {
        $sources = $targets = [];
        foreach ([1, 2, 3, 4] as $distance) {
            $source = $this->colony($this->player(), PlanetType::VOLCANIC, people: 60, stock: ['iron_ore' => 640, 'water' => 3000, 'food' => 3000, 'oxygen' => 3000]);
            $target = $this->colony($this->player(), PlanetType::ICE, people: 60, stock: ['iron_ore' => 100]);
            $this->em->find(SolarSystem::class, $this->systems[$distance]->getId())->addPlanet($target);
            $this->em->flush();
            foreach ([$source, $target] as $planet) {
                $this->built($planet, BuildingType::HUB);
                $this->govern($planet);
            }
            $this->built($source, BuildingType::IRON_MINE);
            $this->built($source, BuildingType::DEPOT, 3);
            BulkShares::set($source, [ResourceType::IRON_ORE->value => 16]);
            $this->ship($source);
            $sources[] = $source;
            $targets[$distance] = $target;
        }
        $keepSurplus = function () use ($sources, $targets): void {
            foreach ($sources as $source) {
                $this->set($source, ResourceType::IRON_ORE, 640);
            }
            foreach ($targets as $target) {
                $this->set($target, ResourceType::IRON_ORE, 100);
            }
        };
        $keepSurplus();
        $this->advance();

        $routes = [];
        foreach (self::getContainer()->get(TradeRouteRepository::class)->findAll() as $route) {
            foreach ($targets as $distance => $target) {
                if ($route->getTargetPlanet()->getId()->equals($target->getId())) {
                    $routes[$distance] = $route;
                }
            }
        }
        ksort($routes);
        self::assertSame([1, 2, 3, 4], array_keys($routes), 'der Gouverneur beliefert jede Entfernung');

        $this->runLong($routes, $targets, $sources, $keepSurplus);
    }

    /**
     * @param array<int, TradeRoute> $routes  Schritte => Route
     * @param array<int, Planet>     $targets Schritte => Ziel
     * @param list<Planet>           $sources
     * @param \Closure(): void       $keepBusy
     */
    private function runLong(array $routes, array $targets, array $sources, \Closure $keepBusy): void
    {
        $ships = array_map(static fn (TradeRoute $route): Ship => $route->getBoundShip(), $routes);
        $away = array_fill_keys(array_keys($routes), 0);
        $tripsBeforeEnd = [];
        $emergencies = 0;
        for ($tick = 0; $tick < self::END; ++$tick) {
            $dry = $tick >= self::CALM && $tick < self::DRY;
            foreach ($sources as $source) {
                $this->stockUp($source, $dry ? 0 : 5000);
            }
            $keepBusy();
            foreach ($targets as $target) {
                $this->stockUp($target, 0);
                if ($tick % self::DAY === 0) {
                    (new StockLedger())->growPopulation($this->fresh($target), 100);
                    $this->em->flush();
                }
            }
            // Alle 61 Ticks verliert jedes fliegende Schiff Tank und Vorrat an Bord.
            if ($tick >= self::DRY && $tick < self::LOSSES && $tick % 61 < 3) {
                foreach ($ships as $ship) {
                    $this->loseSupplies($ship);
                }
            }
            $this->advance();

            foreach ($routes as $distance => $route) {
                $fleet = $this->fleetOf($ships[$distance]);
                $emergencies += $fleet->isEmergencyFlight() && $fleet->isInTransit() ? 1 : 0;
                $atSource = $fleet->isDocked() && $fleet->getOriginPlanet()?->getId()->equals($route->getSourcePlanet()->getId());
                $away[$distance] = $fleet->isDocked() && !$atSource ? $away[$distance] + 1 : 0;
                self::assertLessThanOrEqual(self::DAY + 1, $away[$distance], "$distance Schritte, Tick $tick: sitzt fest");
            }
            if ($tick < self::DRY) {
                self::assertSame(0, $emergencies, "Tick $tick: wer an der Quelle lädt, braucht keinen Notheimflug");
            }
            if ($tick === self::END - 2 * self::DAY) {
                foreach ($routes as $distance => $route) {
                    $tripsBeforeEnd[$distance] = $this->fresh($route)->getTripCounter();
                }
            }
        }

        self::assertGreaterThan(0, $emergencies, 'die Verluste haben Schiffe stranden lassen');
        foreach ($routes as $distance => $route) {
            $route = $this->fresh($route);
            self::assertSame(TradeRouteStatus::ACTIVE, $route->getStatus(), "$distance Schritte: " . $route->getPauseReason()?->value);
            self::assertGreaterThan($tripsBeforeEnd[$distance], $route->getTripCounter(), "$distance Schritte fährt nicht mehr");
            self::assertNull($this->fleetOf($ships[$distance])->getStrandedSince(), "$distance Schritte");
        }
        foreach ($targets as $target) {
            self::assertFalse($this->fresh($target)->getType()->hasBreathableAir());
        }
    }

    private function loseSupplies(Ship $ship): void
    {
        $ship = $this->fresh($ship);
        if ($ship->getFleet()?->isInTransit() !== true) {
            return;
        }
        $ship->setSupplies(0, 0, 0);
        foreach (Ship::TANK_RESOURCES as $type) {
            if ($ship->getCargo()->getResource($type) > 0) {
                (new StockLedger())->jettison($ship, $type, $ship->getCargo()->getResource($type));
            }
        }
        $this->em->flush();
    }
}
