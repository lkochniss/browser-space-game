<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Tests\Building\TwoCrews;
use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\Service\Workforce;
use App\Building\ValueObject\BuildingType;
use App\Discovery\Exception\SystemNotExploredException;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Model\GovernorPost;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Model\Planet;
use App\Planet\Service\PlayerPlanetCapCalculator;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Exception\UnloadNotAtOwnPlanetException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipType;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\EnforcesForeignKeys;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\RuinWorld;
use App\Tests\Tick\WorldSnapshots;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\Command\ResumeRouteCommand;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\Model\TradeRoute;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-361: Aussterben, Verfall, Neubesiedlung. Ohne `KeepsEmptyColonies`.
 */
final class ColonyRuinTest extends IntegrationTestCase
{
    use EnforcesForeignKeys;
    use GovernedColonies;
    use RuinWorld, WorldSnapshots {
        RuinWorld::building insteadof GovernedColonies;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWorld();
    }

    // --- AC1 ---

    public function test_a_starved_colony_loses_its_owner_and_its_place_under_the_planet_cap(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $colony->getPopulation()->grow(1);
        $this->em->flush();
        $cap = self::getContainer()->get(PlayerPlanetCapCalculator::class);
        self::assertSame(2, $cap->currentUsage($player));

        // Ohne jeden Vorrat verhungert sie von selbst.
        $this->pass(self::DAY_SECONDS);

        $colony = $this->fresh($colony);
        self::assertSame(0, $colony->getPopulation()->getTotal());
        self::assertNull($colony->getPlayer());
        self::assertTrue($colony->isRuin());
        self::assertSame(1, $cap->currentUsage($this->fresh($player)));
    }

    public function test_a_dead_home_keeps_its_owner_and_is_no_ruin(): void
    {
        $player = $this->playerWithHome();
        $home = $player->getPlanets()->first();
        $this->building($home, BuildingType::IRON_SMELTER, 3);

        $home = $this->dieOut($home);
        $this->pass(20 * self::DAY_SECONDS);
        $home = $this->fresh($home);

        self::assertSame((string) $player->getId(), (string) $home->getPlayer()?->getId());
        self::assertFalse($home->isRuin());
        self::assertSame(['iron_smelter' => [[3, 100]]], $this->buildingsOf($home));
    }

    // --- AC2 ---

    public function test_stock_and_condition_stay_seven_days_then_fall_and_levels_drop(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $this->building($colony, BuildingType::IRON_SMELTER, 3);
        $this->building($colony, BuildingType::IRON_MINE, 1);
        $ruin = $this->dieOut($colony);
        $this->setStock($ruin, ResourceType::IRON_ORE, 1000);
        $this->setStock($ruin, ResourceType::IRON_BAR, 200);

        $ruin = $this->passToRuinDay($ruin, 7);
        self::assertSame(1000, $this->amount($ruin, ResourceType::IRON_ORE));
        self::assertSame(200, $this->amount($ruin, ResourceType::IRON_BAR));
        self::assertSame(['iron_mine' => [[1, 100]], 'iron_smelter' => [[3, 100]]], $this->buildingsOf($ruin));

        $ruin = $this->passToRuinDay($ruin, 8);
        self::assertSame(950, $this->amount($ruin, ResourceType::IRON_ORE));
        self::assertSame(['iron_mine' => [[1, 90]], 'iron_smelter' => [[3, 90]]], $this->buildingsOf($ruin));

        $ruin = $this->passToRuinDay($ruin, 14);
        // Sieben Mal 5 % vom Rest, je auf ganze Einheiten abgerundet.
        self::assertSame(696, $this->amount($ruin, ResourceType::IRON_ORE));
        self::assertSame(['iron_mine' => [[1, 30]], 'iron_smelter' => [[3, 30]]], $this->buildingsOf($ruin));

        $ruin = $this->passToRuinDay($ruin, 17);
        self::assertSame(['iron_smelter' => [[2, 100]]], $this->buildingsOf($ruin), 'Stufe 1 ist weg, Stufe 3 wird 2');
        self::assertNull($ruin->getPlayer());
    }

    public function test_one_long_jump_equals_many_small_ones(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $this->building($colony, BuildingType::IRON_SMELTER, 3);
        $this->building($colony, BuildingType::IRON_MINE, 1);
        $this->transporter($colony);
        $this->setStock($colony, ResourceType::IRON_BAR, 777);
        $colony = $this->fresh($colony);
        $colony->getPopulation()->grow(1);
        $this->em->flush();
        $start = $this->dump();
        $from = $this->clock->now();
        // Das Aussterben liegt 900 s nach dem Start: 18 volle Tage als Ruine.
        $seconds = 19 * self::DAY_SECONDS;

        $this->pass($seconds);
        $long = $this->comparable($this->dump());
        self::assertSame([[2, 90]], $this->buildingsOf($colony)['iron_smelter'] ?? [], 'der Verfall lief wirklich');

        $this->restore($start, $from);
        for ($passed = 0; $passed < $seconds; $passed += 4500) {
            $this->pass(min(4500, $seconds - $passed));
        }

        self::assertSame($long, $this->comparable($this->dump()));
    }

    public function test_an_emptied_ruin_becomes_an_ordinary_free_planet(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $this->building($colony, BuildingType::IRON_MINE, 1);
        $ruin = $this->dieOut($colony);
        // Was der Todes-Tick im Lager ließ, abräumen: sonst bleibt sie noch lange Ruine.
        foreach ($ruin->getResources() as $resource) {
            $resource->setAmount(0);
        }
        $this->em->flush();

        $this->pass(18 * self::DAY_SECONDS);

        $planet = $this->fresh($ruin);
        self::assertCount(0, $planet->getBuildings());
        self::assertFalse($planet->isRuin());
        self::assertNull($planet->getPlayer());
    }

    // --- AC3, AC4 ---

    public function test_the_old_owner_resettles_by_colony_ship_in_a_system_he_only_knew_through_the_colony(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(1, $player);
        $this->building($colony, BuildingType::IRON_SMELTER, 3);
        $ruin = $this->dieOut($colony);
        $this->setStock($ruin, ResourceType::IRON_BAR, 400);
        $ruin = $this->passToRuinDay($ruin, 10);
        $left = $this->amount($ruin, ResourceType::IRON_BAR);
        self::assertSame(342, $left);
        $home = $this->homeOf($player);
        $this->supply($home);
        $ship = $this->colonyShip($this->fresh($home));

        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $ruin->getId()));
        $this->pass(self::DAY_SECONDS);

        $planet = $this->fresh($ruin);
        self::assertSame((string) $player->getId(), (string) $planet->getPlayer()?->getId());
        self::assertFalse($planet->isRuin());
        self::assertSame($left, $this->amount($planet, ResourceType::IRON_BAR), 'Restbestand bleibt, der Verfall steht');
        self::assertSame(['iron_smelter' => [[3, 70]]], $this->buildingsOf($planet));

        $this->supply($this->fresh($planet));
        $this->pass(10 * self::DAY_SECONDS);
        self::assertSame(['iron_smelter' => [[3, 70]]], $this->buildingsOf($planet));
    }

    /** Die Besatzung belegt nur freie Stellen der Heimat und gibt später auch nur diese wieder frei. */
    #[DataProvider('nearlyFullHomes')]
    public function test_a_crew_of_the_dead_colony_never_frees_workers_of_home_buildings(int $positions, int $bound): void
    {
        [$home, $ship, $ruin] = $this->crewOfADeadColony($positions);
        self::assertSame([50, $bound], [$ship->getPopulationAssigned(), $ship->getPopulationBound()]);
        self::assertSame($positions + $bound, $this->fresh($home)->getPopulation()->getPositions());

        // Nach einem Tag ohne Vorrat fliegt das Schiff von selbst heim, dann besiedelt es die Ruine neu.
        $this->pass(self::DAY_SECONDS + 7200);
        self::assertTrue($this->fresh($ship)->getPlanet()?->isHomePlanet());
        $this->supply($this->fresh($home));
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $ruin->getId()));
        $this->pass(900);

        self::assertNull($this->em->find(Ship::class, $ship->getId()));
        self::assertGreaterThanOrEqual(50, $this->fresh($ruin)->getPopulation()->getTotal());
        self::assertSame($positions, $this->fresh($home)->getPopulation()->getPositions());
        // Auch wenn die Heimat wieder voll ist, sind nur ihre eigenen freien Leute frei.
        $this->supply($this->fresh($home));
        $this->pass(self::DAY_SECONDS);
        $population = $this->fresh($home)->getPopulation();
        self::assertSame([100, $positions, 100 - $positions], [$population->getTotal(), $population->getPositions(), $population->getFree()]);
    }

    #[DataProvider('nearlyFullHomes')]
    public function test_a_lost_ship_of_the_dead_colony_costs_the_home_only_its_bound_crew(int $positions, int $bound): void
    {
        [$home, $ship] = $this->crewOfADeadColony($positions);

        (new StockLedger())->loseShipPopulation($this->fresh($ship));
        $this->em->flush();
        $this->em->clear();

        $population = $this->fresh($home)->getPopulation();
        self::assertSame([100 - $bound, $positions], [$population->getTotal(), $population->getPositions()]);
    }

    /** @return iterable<string, array{int, int}> belegte Stellen der Heimat (100 Einwohner), davon gebundene Besatzung */
    public static function nearlyFullHomes(): iterable
    {
        yield 'fast voll' => [90, 10];
        yield 'ganz voll' => [100, 0];
        yield 'genug frei' => [40, 50];
    }

    public function test_another_player_resettles_a_ruin_only_after_exploring_its_system(): void
    {
        $owner = $this->playerWithHome();
        $other = $this->playerWithHome(1);
        $colony = $this->world(0, $owner);
        $this->building($colony, BuildingType::IRON_SMELTER, 3);
        $ruin = $this->dieOut($colony);
        $this->setStock($ruin, ResourceType::IRON_BAR, 400);
        $home = $this->homeOf($other);
        $this->supply($home);
        $ship = $this->colonyShip($this->fresh($home));

        try {
            $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $ruin->getId()));
            self::fail('Unerkundetes System');
        } catch (SystemNotExploredException) {
        }
        self::assertNull($this->fresh($ruin)->getPlayer());

        $this->explore($this->fresh($other), $this->fresh($ruin)->getSolarSystem());
        $this->supply($this->fresh($home));
        $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $ruin->getId()));
        $this->pass(self::DAY_SECONDS);

        $planet = $this->fresh($ruin);
        self::assertSame((string) $other->getId(), (string) $planet->getPlayer()?->getId());
        self::assertSame(400, $this->amount($planet, ResourceType::IRON_BAR));
        self::assertSame(['iron_smelter' => [[3, 100]]], $this->buildingsOf($planet));
    }

    public function test_dropped_passengers_resettle_and_the_buildings_need_their_workers_again(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $colony->getPopulation()->grow(100);
        $this->building($colony, BuildingType::IRON_SMELTER, 3);
        $this->building($colony, BuildingType::IRON_MINE, 1);
        $bound = (new Workforce())->boundIn($colony);
        self::assertGreaterThan(20, $bound);
        $colony->getPopulation()->assign($bound);
        $this->em->flush();
        $ruin = $this->dieOut($colony);
        self::assertSame(0, $ruin->getPopulation()->getPositions());
        $this->setStock($ruin, ResourceType::IRON_BAR, 123);
        $ship = $this->shipAt($player, $ruin, passengers: 20);

        $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), [], 20));

        $planet = $this->fresh($ruin);
        self::assertSame((string) $player->getId(), (string) $planet->getPlayer()?->getId());
        self::assertFalse($planet->isRuin());
        self::assertSame(123, $this->amount($planet, ResourceType::IRON_BAR));
        self::assertSame(20, $planet->getPopulation()->getTotal());
        self::assertSame($bound, $planet->getPopulation()->getPositions());
        self::assertSame(0, $planet->getPopulation()->getFree(), 'Aussterben schenkt keine freien Arbeiter');
        self::assertEqualsWithDelta(20 / $bound, (new Workforce())->ratioOf($planet, $this->clock->now()), 0.0001);
    }

    public function test_passengers_of_another_player_need_the_explored_system(): void
    {
        $owner = $this->playerWithHome();
        $other = $this->playerWithHome(1);
        $colony = $this->world(0, $owner);
        $this->building($colony, BuildingType::IRON_MINE);
        $ruin = $this->dieOut($colony);
        // Das Schiff liegt schon dort, ohne dass das System erkundet wäre.
        $ship = $this->transporter($this->fresh($ruin));
        $fleet = $this->dockedFleet($other, $ship, $ruin);
        $ship = $this->fresh($ship);
        $ship->getCargo()->loadPop(20);
        $this->em->flush();

        try {
            $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), [], 20));
            self::fail('Unerkundetes System');
        } catch (SystemNotExploredException) {
        }
        self::assertNull($this->fresh($ruin)->getPlayer());
        self::assertSame(20, $this->fresh($ship)->getCargo()->getPopCount());

        $this->explore($this->fresh($other), $this->fresh($ruin)->getSolarSystem());
        $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), [], 20));
        self::assertSame((string) $other->getId(), (string) $this->fresh($ruin)->getPlayer()?->getId());
    }

    public function test_unloading_goods_without_passengers_at_a_ruin_is_refused(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $this->building($colony, BuildingType::IRON_MINE);
        $ruin = $this->dieOut($colony);
        $ship = $this->shipAt($player, $ruin, passengers: 10);
        $ship->getCargo()->loadResource(ResourceType::IRON_BAR, 5);
        $this->em->flush();

        try {
            $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), ['iron_bar' => 5], 0));
            self::fail('Ohne Siedler kein Entladen');
        } catch (UnloadNotAtOwnPlanetException) {
        }
        self::assertNull($this->fresh($ruin)->getPlayer());
    }

    // --- Planetenlimit ---

    public function test_the_planet_cap_holds_for_passengers_and_counts_colony_flights(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $this->building($colony, BuildingType::IRON_MINE);
        $ruin = $this->dieOut($colony);
        $ship = $this->shipAt($player, $ruin, passengers: 10);
        for ($i = 0; $i < PlayerPlanetCapCalculator::BASE_CAP - 2; ++$i) {
            $filler = $this->world(0, $this->fresh($player));
            $filler->getPopulation()->grow(10);
            $this->em->flush();
        }
        // Vier eigene Planeten, ein Kolonieflug unterwegs: voll.
        $home = $this->homeOf($player);
        $this->supply($home);
        $target = $this->world(0);
        $colonyShip = $this->colonyShip($this->fresh($home));
        $this->bus->dispatch(new ColonizePlanetCommand($colonyShip->getId(), $target->getId()));

        try {
            $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), [], 10));
            self::fail('Limit erreicht');
        } catch (PlanetCapReachedException) {
        }
        self::assertNull($this->fresh($ruin)->getPlayer());
        self::assertTrue($this->fresh($ruin)->isRuin());
        self::assertSame(10, $this->fresh($ship)->getCargo()->getPopCount());
    }

    // --- Randfälle ---

    public function test_a_resettled_colony_can_die_again_and_gets_a_new_week_with_its_damage_kept(): void
    {
        $player = $this->playerWithHome();
        $colony = $this->world(0, $player);
        $this->building($colony, BuildingType::IRON_SMELTER, 3);
        $ruin = $this->dieOut($colony);
        $ruin = $this->passToRuinDay($ruin, 10);
        $ship = $this->shipAt($player, $ruin, passengers: 20);
        $this->bus->dispatch(new UnloadCargoCommand($ship->getId(), [], 20));

        $ruin = $this->dieOut($ruin);
        self::assertTrue($ruin->isRuin());
        self::assertSame(0, $ruin->getRuinDays());
        $this->setStock($ruin, ResourceType::IRON_BAR, 100);
        $ruin = $this->passToRuinDay($ruin, 7);
        self::assertSame(100, $this->amount($ruin, ResourceType::IRON_BAR));
        self::assertSame(['iron_smelter' => [[3, 70]]], $this->buildingsOf($ruin));
        $ruin = $this->passToRuinDay($ruin, 8);
        self::assertSame(95, $this->amount($ruin, ResourceType::IRON_BAR));
        self::assertSame(['iron_smelter' => [[3, 60]]], $this->buildingsOf($ruin));
    }

    public function test_a_colony_flight_turning_back_to_a_ruin_leaves_no_stuck_ship(): void
    {
        $this->enforceForeignKeys();
        $player = $this->playerWithHome();
        $origin = $this->world(0, $player);
        $origin->getPopulation()->grow(100);
        $this->supply($origin);
        $this->building($origin, BuildingType::IRON_MINE);
        $ship = $this->colonyShip($origin);
        $target = $this->world(0);
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        $this->bus->dispatch(new AbortColonyFlightCommand($player->getId(), $fleet->getId()));
        $origin = $this->fresh($origin);
        $origin->getPopulation()->kill($origin->getPopulation()->getTotal());
        $this->em->flush();

        $this->pass(2 * self::DAY_SECONDS);

        self::assertTrue($this->fresh($origin)->isRuin());
        self::assertNull($this->fresh($origin)->getPlayer());
        $ship = $this->fresh($ship);
        $fleet = $ship->getFleet();
        self::assertNotNull($fleet);
        self::assertTrue($fleet->isDocked(), 'nicht in einem endlosen Flug');
        $home = $this->homeOf($player);
        self::assertSame((string) $home->getId(), (string) $ship->getHomePlanet()?->getId());

        // Kein toter Zustand: die Flotte ist schon zu Hause oder kommt per Befehl dorthin.
        if ((string) $ship->getPlanet()?->getId() !== (string) $home->getId()) {
            $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $home->getId()));
            $this->pass(2 * self::DAY_SECONDS);
        }
        self::assertSame((string) $home->getId(), (string) $this->fresh($ship)->getPlanet()?->getId());
    }

    // --- AC7 ---

    public function test_routes_governor_queue_and_fleets_do_not_hang_after_the_extinction(): void
    {
        $this->enforceForeignKeys();
        $player = $this->playerWithHome();
        $home = $this->homeOf($player);
        $this->building($home, BuildingType::SPACEPORT);
        $colony = $this->world(0, $this->fresh($player));
        $colony->getPopulation()->grow(300);
        $this->supply($colony);
        $this->setStock($colony, ResourceType::IRON_ORE, 1500);
        $this->setStock($colony, ResourceType::COAL, 600);
        $colony = $this->fresh($colony);
        $this->building($colony, BuildingType::SPACEPORT);
        $this->building($colony, BuildingType::SHIPYARD);
        $smelter = $this->building($colony, BuildingType::IRON_SMELTER);

        $outShip = $this->transporter($this->fresh($home));
        $backShip = $this->transporter($this->fresh($colony));
        $out = $this->bus->dispatch(new CreateFixedRouteCommand($player->getId(), $outShip->getId(), $home->getId(), $colony->getId(), [new RouteGood(ResourceType::WATER, 100_000, 0)], []));
        $back = $this->bus->dispatch(new CreateFixedRouteCommand($player->getId(), $backShip->getId(), $colony->getId(), $home->getId(), [new RouteGood(ResourceType::IRON_ORE, 100_000, 0)], []));
        $post = $this->govern($this->fresh($colony));
        $postId = $post->getId();
        $governorId = $post->getGovernor()->getId();
        $this->bus->dispatch(new SetGovernorTaskCommand($player->getId(), $governorId, $home->getId(), ResourceType::IRON_ORE, 100));

        $idle = $this->transporter($this->fresh($colony));
        $docked = $this->transporter($this->fresh($colony));
        $dockedFleet = $this->bus->dispatch(new CreateFleetCommand($player->getId(), [$docked->getId()]));
        $this->setStock($colony, ResourceType::IRON_ORE, 1500);
        $this->setStock($colony, ResourceType::COAL, 600);
        foreach ([ResourceType::IRON_BAR, ResourceType::STEEL] as $bars) {
            $this->setStock($colony, $bars, 200);
        }
        TwoCrews::give($this->em, $this->fresh($player));
        $new = $this->bus->dispatch(new BuildBuildingCommand($colony->getId(), BuildingType::WATER_RECLAIMER));
        $this->bus->dispatch(new UpgradeBuildingCommand($colony->getId(), $smelter->getId()));
        $underway = $this->bus->dispatch(new BuildShipCommand($colony->getId(), ShipType::TRANSPORT_SMALL));
        // Alle drei Aufträge laufen beim Aussterben noch.
        $later = $this->clock->now()->modify('+1 day');
        $this->em->find(Building::class, $new->getId())->setFinishedAt($later);
        $this->em->find(Building::class, $smelter->getId())->setFinishedAt($later);
        $this->em->find(Ship::class, $underway->getId())->setFinishedAt($later);
        $this->em->flush();
        [$newId, $underwayId, $idleId, $dockedId] = [$new->getId(), $underway->getId(), $idle->getId(), $docked->getId()];

        // Alle sterben, noch bevor etwas fertig ist.
        $ruin = $this->fresh($colony);
        $ruin->getPopulation()->kill($ruin->getPopulation()->getTotal());
        $this->em->flush();
        $this->pass(900);
        $this->pass(3 * self::DAY_SECONDS);

        $ruin = $this->fresh($colony);
        self::assertTrue($ruin->isRuin());
        self::assertNull($this->em->find(Building::class, $newId), 'Neubau endet');
        self::assertSame(1, $this->em->find(Building::class, $smelter->getId())->getLevel(), 'Ausbau fällt zurück');
        self::assertNull($this->em->find(Ship::class, $underwayId), 'Schiff im Bau endet');
        foreach ([$out, $back] as $route) {
            $route = $this->fresh($route);
            self::assertSame(TradeRouteStatus::PAUSED, $route->getStatus());
            self::assertSame(TradeRoutePauseReason::PLANET_LOST, $route->getPauseReason());
            try {
                $this->bus->dispatch(new ResumeRouteCommand($route->getId()));
                self::fail('Route zu einem freien Planeten');
            } catch (InvalidTradeRouteException) {
            }
        }
        self::assertNull($this->em->find(GovernorPost::class, $postId));

        // Die Flotten am Planeten kommen heim.
        foreach ([$idleId, $dockedId] as $shipId) {
            $ship = $this->em->find(Ship::class, $shipId);
            self::assertNotNull($ship->getFleet(), 'ohne Flotte säße das Schiff fest');
        }
        foreach (array_unique([(string) $this->em->find(Ship::class, $idleId)->getFleet()->getId(), (string) $dockedFleet->getId()]) as $fleetId) {
            $fleet = $this->em->getRepository(Fleet::class)->find($fleetId);
            if ((string) $fleet->getOriginPlanet()?->getId() !== (string) $home->getId() && !$fleet->isInTransit()) {
                $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $home->getId()));
            }
        }
        $this->pass(2 * self::DAY_SECONDS);
        foreach ([$idleId, $dockedId] as $shipId) {
            self::assertSame((string) $home->getId(), (string) $this->em->find(Ship::class, $shipId)->getPlanet()?->getId());
        }
    }

    /** @return array{Planet, Ship, Planet} Heimat mit 100 Einwohnern, Kolonieschiff (Besatzung 50) der toten Kolonie, Ruine */
    private function crewOfADeadColony(int $positions): array
    {
        $player = $this->playerWithHome();
        $home = $this->homeOf($player);
        $home->getPopulation()->assign($positions);
        $colony = $this->world(0, $player);
        $colony->getPopulation()->grow(50);
        $ship = $this->colonyShip($colony);
        $ruin = $this->dieOut($colony);

        return [$home, $this->fresh($ship), $ruin];
    }

    private function homeOf(Player $player): Planet
    {
        foreach ($this->fresh($player)->getPlanets() as $planet) {
            if ($planet->isHomePlanet()) {
                return $planet;
            }
        }
        self::fail('Spieler ohne Heimat');
    }

    /** Transporter des Spielers, per echtem Flug zur Ruine gebracht, mit Passagieren von der Heimat. */
    private function shipAt(Player $player, Planet $ruin, int $passengers): Ship
    {
        $home = $this->homeOf($player);
        $this->supply($home);
        $ship = $this->transporter($this->fresh($home));
        $this->bus->dispatch(new LoadCargoCommand($ship->getId(), [], $passengers));
        $fleet = $this->bus->dispatch(new CreateFleetCommand($player->getId(), [$ship->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $ruin->getId()));
        // Nur so weit, dass das Schiff ankommt, der Verfall rechnet in Tagen.
        for ($i = 0; $i < 20 && $this->fresh($ship)->getPlanet() === null; ++$i) {
            $this->pass(900);
        }
        self::assertSame((string) $ruin->getId(), (string) $this->fresh($ship)->getPlanet()?->getId());

        return $this->fresh($ship);
    }

    private function dockedFleet(Player $player, Ship $ship, Planet $at): Fleet
    {
        $fleet = new Fleet(
            id: \App\Fleet\ValueObject\FleetId::generate(),
            player: $this->fresh($player),
            status: \App\Fleet\ValueObject\FleetStatus::DOCKED,
            originPlanet: $this->fresh($at),
        );
        $fleet->attachShip($this->fresh($ship));
        $this->em->persist($fleet);
        $this->em->flush();

        return $fleet;
    }
}
