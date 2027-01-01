<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Building\Service\Workforce;
use App\Crew\Repository\CrewRepository;
use App\Discovery\Exception\SystemNotExploredException;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Governor\Repository\GovernorPostRepository;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Player\Model\Player;
use App\Probe\Repository\ProbeRepository;
use App\Resource\Service\StockLedger;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRoutePauseReason;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;

/**
 * T-361: Eine ausgestorbene Kolonie wird zur Ruine: Der Planet ist frei, Lager und Gebäude bleiben liegen und verfallen nach einer Woche
 * langsam. Wer sie neu besiedelt, bekommt, was noch da ist. Die Heimat wird nie zur Ruine, sie bekommt neue Siedler (T-260).
 */
readonly class ColonyRuinService
{
    /** So viele volle Tage bleibt alles, wie es war. */
    public const GRACE_DAYS = 7;
    /** Danach verliert jeder Bestand je Tag diesen Anteil vom Rest. */
    public const STOCK_LOSS_PERCENT = 5;
    /** Und jedes Gebäude so viele Punkte Zustand. */
    public const CONDITION_LOSS = 10;

    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planets,
        private ShipRepository $ships,
        private FleetRepository $fleets,
        private TradeRouteRepository $tradeRoutes,
        private GovernorPostRepository $governorPosts,
        private CrewRepository $crew,
        private ProbeRepository $probes,
        private SystemExplorationService $exploration,
        private PlayerPlanetCapCalculator $planetCap,
        private Workforce $workforce,
        private StockLedger $stock,
    ) {
    }

    /**
     * Macht jede Kolonie des Spielers ohne Einwohner zur Ruine. Im Welt-Tick nach Verbrauch und Hunger aufrufen: so liegt das Aussterben
     * immer auf einem Tick, egal in wie vielen Sprüngen die Zeit vergeht. Auch Kolonien, deren letzte Einwohner fortgezogen sind, und
     * ausgestorbene aus alten Spielständen fallen darunter.
     */
    public function abandonExtinct(Player $player, DateTimeImmutable $at): void
    {
        foreach ($player->getPlanets()->toArray() as $planet) {
            if (!$planet->isHomePlanet() && $planet->isOwnedBy($player) && $planet->getPopulation()->getTotal() === 0) {
                $this->abandon($player, $planet, $at);
            }
        }
    }

    /** Verfall aller Ruinen bis zu dieser Zeit, je vollem Tag einmal. Braucht keinen Spieler. */
    public function decayAll(DateTimeImmutable $at): void
    {
        foreach ($this->planets->findRuins() as $ruin) {
            $this->decay($ruin, $at);
        }
    }

    /**
     * Ob dieser Spieler die Ruine mit abgesetzten Passagieren besiedeln darf. Kolonieschiffe auf dem Hinweg zählen wie beim Start eines
     * weiteren mit.
     *
     * @throws SystemNotExploredException
     * @throws PlanetCapReachedException
     */
    public function assertMayResettle(Player $player, Planet $ruin): void
    {
        $this->exploration->assertExplored($player, $ruin);
        $cap = $this->planetCap->compute($player);
        $current = $this->planetCap->currentUsage($player) + count($this->fleets->findOutboundColonyFlights($player));
        if ($current >= $cap) {
            throw new PlanetCapReachedException($current, $cap);
        }
    }

    /**
     * Ein freier Planet bekommt einen Besitzer, bevor die Siedler aussteigen. Eine Ruine behält Bestand, Gebäude und Zustand, ihr Verfall
     * endet, und ihre Gebäude brauchen wieder ihre Arbeiter.
     */
    public function settle(Player $player, Planet $planet): void
    {
        $player->claimPlanet($planet);
        if ($planet->isRuin()) {
            $planet->endRuin();
            $this->stock->restorePositions($planet, $this->workforce->boundIn($planet));
        }

        // T-150: Bubble-Exit-Trigger — ab dem 2. Planeten endet die Tutorial-Phase.
        if ($player->getPlanets()->count() >= 2) {
            $player->exitBubble();
        }
        // T-096: Lifetime-Counter
        $player->recordPlanetColonized();
    }

    private function decay(Planet $ruin, DateTimeImmutable $at): void
    {
        $age = $ruin->getRuinAge($at);
        if ($ruin->getRuinDays() >= $age) {
            return;
        }
        while ($ruin->getRuinDays() < $age) {
            $ruin->countRuinDay();
            if ($ruin->getRuinDays() <= self::GRACE_DAYS) {
                continue;
            }
            foreach ($ruin->getBuildings()->toArray() as $building) {
                if (!$building->decay(self::CONDITION_LOSS)) {
                    $ruin->getBuildings()->removeElement($building);
                }
            }
            $this->stock->decayStocks($ruin, self::STOCK_LOSS_PERCENT);
        }
        $ruin->recalculatePopulationCap($at);

        $hasStock = $ruin->getResources()->exists(static fn (int|string $key, $resource): bool => $resource->getAmount() > 0);
        if ($ruin->getBuildings()->isEmpty() && !$hasStock) {
            // Nichts mehr übrig: ein freier Planet wie jeder andere.
            $ruin->endRuin();
        }
    }

    private function abandon(Player $player, Planet $planet, DateTimeImmutable $at): void
    {
        // Sonst wäre das System nicht mehr erkundet: bisher reichte der eigene Planet darin.
        $system = $planet->getSolarSystem();
        if ($system !== null) {
            $this->exploration->markExplored($player, $system, $at);
        }

        foreach ($planet->getBuildings()->toArray() as $building) {
            if (!$building->abandonJob($at)) {
                $planet->getBuildings()->removeElement($building);
            }
        }
        $planet->clearBuildOrders();
        $planet->recalculatePopulationCap($at);

        $player->losePlanet($planet);
        $planet->becomeRuin($at);

        $this->dropUnfinished($planet, $at);
        // T-392: Ohne Werft keine Reparatur.
        foreach ($this->ships->findByPlanet($planet) as $ship) {
            $ship->dropRepair($at);
        }
        $this->evacuateShips($player, $planet, $at);
        $this->rehomeCrews($player, $planet);

        foreach ($this->tradeRoutes->findOpenTouching($planet) as $route) {
            $route->pause(TradeRoutePauseReason::PLANET_LOST);
        }
        $post = $this->governorPosts->findByPlanet($planet);
        if ($post !== null) {
            $post->getGovernor()->unassign();
            $this->em->remove($post);
        }

        // Was im selben Tick noch folgt (Flotten, Gouverneure), fragt die Datenbank.
        $this->em->flush();
    }

    /** Schiffe und Sonden im Bau enden wie jeder Bauauftrag ohne Rückgabe. */
    private function dropUnfinished(Planet $planet, DateTimeImmutable $at): void
    {
        foreach ($this->ships->findByPlanet($planet) as $ship) {
            if ($ship->isReady($at)) {
                continue;
            }
            foreach ($this->crew->findBy(['assignedShip' => $ship]) as $member) {
                $member->unassign();
            }
            $this->tradeRoutes->removeOf($ship);
            $this->em->remove($ship);
        }
        foreach ($this->probes->findByPlanet($planet) as $probe) {
            if (!$probe->isLaunched() && !$probe->isReady($at)) {
                $this->em->remove($probe);
            }
        }
    }

    /** Auf einem freien Planeten lässt sich keine Flotte bilden: Schiffe ohne Flotte kämen nie wieder weg. */
    private function evacuateShips(Player $player, Planet $planet, DateTimeImmutable $at): void
    {
        $alone = array_filter(
            $this->ships->findByPlanet($planet),
            static fn (Ship $ship): bool => $ship->isReady($at) && $ship->getFleet() === null
                && ($ship->getOwner() ?? $player) === $player,
        );
        if ($alone === []) {
            return;
        }
        // Feste ID: ein langer Zeitsprung ergibt denselben Stand wie viele kurze.
        $fleet = new Fleet(
            id: new FleetId(Uuid::uuid5((string) $planet->getId(), sprintf('evacuation:%d', $at->getTimestamp()))->toString()),
            player: $player,
            status: FleetStatus::DOCKED,
            originPlanet: $planet,
        );
        foreach ($alone as $ship) {
            $fleet->attachShip($ship);
        }
        $this->em->persist($fleet);
    }

    /**
     * Besatzungen und Passagiere der toten Kolonie leben weiter. Blieben sie dort gebunden, gehörte ein Schiff ohne Flotte dem nächsten
     * Besitzer der Ruine, und jedes verlorene Schiff kostete ihn Einwohner.
     */
    private function rehomeCrews(Player $player, Planet $planet): void
    {
        $home = null;
        foreach ($player->getPlanets() as $candidate) {
            if ($home === null || $candidate->isHomePlanet()) {
                $home = $candidate;
            }
        }
        foreach ($this->ships->findBy(['homePlanet' => $planet], ['id' => 'ASC']) as $ship) {
            if (!$this->em->getUnitOfWork()->isScheduledForDelete($ship)) {
                $this->stock->rehomeCrew($ship, $home);
            }
        }
        foreach ($this->ships->findWithPassengers() as $ship) {
            $ship->getCargo()->forgetPopOrigin((string) $planet->getId());
        }
    }
}
