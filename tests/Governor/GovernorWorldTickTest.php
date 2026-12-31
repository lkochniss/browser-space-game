<?php

declare(strict_types=1);

namespace App\Tests\Governor;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\GovernorOverviewService;
use App\Governor\Command\RecallGovernorCommand;
use App\Governor\Model\GovernorPost;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-348: Gouverneure handeln im Welt-Tick, ohne dass ein Test ihren Dienst selbst ruft. */
final class GovernorWorldTickTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use GovernedColonies;
    use WorldSnapshots;

    private const TICK = 900;
    private const SUPPLIED = ['water' => 2000, 'food' => 2000, 'oxygen' => 3000];

    private AdjustableClock $clock;
    private PlayerId $playerId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = self::getContainer()->get(DemoSession::class)->reset()->getId();
    }

    // --- Bauen ---------------------------------------------------------------

    public function test_a_governed_colony_builds_in_the_tick_an_ungoverned_one_does_not(): void
    {
        $stock = ['iron_ore' => 400, 'water' => 200, 'food' => 2000];
        $governed = $this->colony($this->player(), stock: $stock);
        $alone = $this->colony($this->player(), stock: $stock);
        $this->built($governed, BuildingType::HUB);
        $this->built($alone, BuildingType::HUB);
        $this->govern($governed);

        $this->advance(self::TICK);

        self::assertSame(['hub', 'water_reclaimer'], $this->buildings($governed));
        self::assertSame(['hub'], $this->buildings($alone));
        self::assertSame(300, $this->fresh($governed)->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(5, $this->fresh($governed)->getPopulation()->getAssigned());
    }

    /** T-345: Nach tiefem Hunger ist niemand frei, den fehlenden Versorger baut er trotzdem. */
    public function test_he_builds_the_missing_supplier_of_a_starved_colony(): void
    {
        $colony = $this->colony($this->player(), stock: ['iron_ore' => 400, 'water' => 30, 'food' => 2000]);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::COAL_MINE, 10);
        (new StockLedger())->killPopulation($colony, 90);
        $this->em->flush();
        $this->govern($colony);

        $this->advance(self::TICK);

        self::assertContains('water_reclaimer', $this->buildings($colony));
        self::assertSame(55, $this->fresh($colony)->getPopulation()->getPositions());
    }

    /** Genau die Mitgift einer Gründung auf einem erdähnlichen Planeten, kein Gebäude. */
    public function test_he_builds_the_first_hub_of_a_new_colony_himself_and_then_keeps_half(): void
    {
        $colony = $this->colony($this->player(), people: 50, stock: ['iron_ore' => 300, 'coal' => 25, 'water' => 1920, 'food' => 1920]);
        $this->govern($colony);

        $this->advance(self::TICK);
        self::assertSame(['hub'], $this->buildings($colony));
        self::assertSame([250, 0], [$this->stock($colony)['iron_ore'], $this->stock($colony)['coal']]);

        $this->advance(self::TICK);
        self::assertSame(['hub', 'iron_mine'], $this->buildings($colony));
        self::assertGreaterThanOrEqual(125, $this->stock($colony)['iron_ore']);
    }

    /** Ein Eisenerz-Vorrat, eine Mine und zwei fehlende Versorger, aber je Tick nur ein Auftrag und keiner neben einem laufenden. */
    public function test_he_runs_one_project_at_a_time_and_only_ever_adds(): void
    {
        $colony = $this->colony($this->player(), stock: ['iron_ore' => 600, 'coal' => 400, 'water' => 100, 'food' => 100]);
        $this->built($colony, BuildingType::HUB);
        $this->govern($colony);
        $before = $this->levels($colony);

        for ($tick = 0; $tick < 60; ++$tick) {
            $this->advance(self::TICK);
            $planet = $this->fresh($colony);
            self::assertLessThanOrEqual(1, $planet->countActiveBuildJobs($this->clock->now()));
            $after = $this->levels($colony);
            foreach ($before as $id => $level) {
                self::assertGreaterThanOrEqual($level, $after[$id] ?? 0, 'nichts verschwindet und nichts sinkt');
            }
            self::assertLessThanOrEqual(1, array_sum($after) - array_sum($before));
            $before = $after;
        }
        self::assertGreaterThan(4, array_sum($before));
    }

    /** Gemessen am Bestand nach Produktion und Verbrauch desselben Ticks: die Gegenprobe läuft ohne Gouverneur. */
    public function test_no_order_costs_more_than_half_of_a_stock(): void
    {
        $colony = $this->colony($this->player(), PlanetType::VOLCANIC, stock: ['iron_ore' => 500, 'coal' => 200, ...self::SUPPLIED]);
        $this->built($colony, BuildingType::HUB);
        $post = $this->govern($colony);
        $orders = 0;
        for ($tick = 0; $tick < 80; ++$tick) {
            $start = $this->clock->now();
            $save = $this->dump();
            $this->em->getConnection()->executeStatement('DELETE FROM governor_posts');
            $this->advance(self::TICK);
            $without = $this->stock($colony);
            $this->restore($save, $start);
            $this->advance(self::TICK);
            $with = $this->stock($colony);
            foreach ($without as $type => $amount) {
                self::assertLessThanOrEqual($amount / 2, $amount - $with[$type], $type);
            }
            $orders += $with < $without ? 1 : 0;
        }
        self::assertGreaterThan(5, $orders);
        self::assertCount(GovernorPost::REPORT_LENGTH, $this->fresh($post)->getReport());
    }

    public function test_a_recalled_governor_stops_and_his_building_goes_on(): void
    {
        $colony = $this->colony($this->player(), stock: ['iron_ore' => 400, 'water' => 100, 'food' => 100]);
        $this->built($colony, BuildingType::HUB);
        $post = $this->govern($colony);
        $this->advance(self::TICK);
        self::assertCount(2, $this->buildings($colony));

        self::getContainer()->get(CommandBusInterface::class)->dispatch(new RecallGovernorCommand($this->playerId, $this->fresh($post)->getGovernor()->getId()));
        $this->advance(8 * self::TICK);

        self::assertCount(2, $this->buildings($colony));
        self::assertSame(0, $this->fresh($colony)->countActiveBuildJobs($this->clock->now()));
    }

    public function test_a_planet_that_is_lost_is_left_alone(): void
    {
        $colony = $this->colony($this->player(), stock: ['iron_ore' => 400, 'water' => 100, 'food' => 100]);
        $this->built($colony, BuildingType::HUB);
        $this->govern($colony);
        $colony->setPlayer(null);
        $this->em->flush();

        $this->advance(4 * self::TICK);

        self::assertCount(1, $this->buildings($colony));
    }

    // --- Handelsrouten -------------------------------------------------------

    public function test_surplus_goes_to_an_own_planet_in_need_by_a_free_transporter(): void
    {
        [$source, $target] = $this->ironWorlds();
        $ship = $this->ship($source);

        $this->advance(self::TICK);

        [$route] = $this->routes();
        self::assertSame(
            [(string) $source->getId(), (string) $target->getId(), (string) $ship->getId()],
            array_map(strval(...), [$route->getSourcePlanet()->getId(), $route->getTargetPlanet()->getId(), $route->getBoundShip()->getId()]),
        );
        [$good] = $route->getOutboundGoods();
        self::assertSame(ResourceType::IRON_ORE, $good->resource);
        self::assertGreaterThan(0, $good->reserve);

        $this->advance(96 * self::TICK);

        // Mit dem Eisen baut der Gouverneur dort die Versorger, die ihm gefehlt haben.
        self::assertGreaterThan(5, count($this->buildings($target)));
        self::assertCount(1, $this->routes(), 'die Ware ist versorgt, es braucht keine zweite Route');
    }

    public function test_without_a_free_transporter_there_is_no_route_and_he_says_so(): void
    {
        [$source] = $this->ironWorlds();
        $this->ship($source, cargo: 5);
        $this->ship($source, ShipType::SALVAGE);

        $this->advance(4 * self::TICK);

        self::assertSame([], $this->routes());
        $status = self::getContainer()->get(GovernorOverviewService::class)->governors($this->player())[(string) $source->getId()];
        self::assertStringContainsString('kein leerer Transporter', implode(' ', $status->blockers));
    }

    /** Das Eisenerz einer Gründung kommt nicht nach: es wäre das Material der nächsten Versorger. */
    public function test_a_stock_that_does_not_grow_back_is_no_surplus(): void
    {
        $source = $this->colony($this->player(), PlanetType::DESERT, stock: ['iron_ore' => 700, ...self::SUPPLIED]);
        $target = $this->colony($this->player(), PlanetType::ICE, stock: ['iron_ore' => 10]);
        $this->built($source, BuildingType::HUB);
        $this->built($target, BuildingType::HUB);
        $this->govern($source);
        $this->govern($target);
        $this->ship($source);

        $this->advance(4 * self::TICK);

        self::assertSame([], $this->routes());
    }

    public function test_a_route_the_player_ended_does_not_come_back(): void
    {
        [$source] = $this->ironWorlds();
        $this->ship($source);
        $this->advance(self::TICK);
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new CancelRouteCommand($this->routes()[0]->getId()));

        $this->advance(20 * self::TICK);

        self::assertCount(1, $this->routes());
        self::assertSame(TradeRouteStatus::CANCELLED, $this->routes()[0]->getStatus());
    }

    public function test_his_routes_rest_while_his_own_planet_runs_short_but_not_one_the_player_paused(): void
    {
        [$source, $target] = $this->ironWorlds();
        $this->ship($source);
        $this->advance(self::TICK);
        // Voll beliefert: das Schiff liegt zu Hause und wartet.
        foreach ([$target, $source] as $planet) {
            $this->fresh($planet)->getResource(ResourceType::IRON_ORE)->setAmount($planet === $target ? 600 : 100);
        }
        $this->em->flush();
        $this->advance(4 * self::TICK);

        $this->setSupply($source, 100);
        $this->advance(self::TICK);
        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::GOVERNOR], [$this->routes()[0]->getStatus(), $this->routes()[0]->getPauseReason()]);

        $this->setSupply($source, 2000);
        $this->advance(self::TICK);
        self::assertSame([TradeRouteStatus::ACTIVE, null], [$this->routes()[0]->getStatus(), $this->routes()[0]->getPauseReason()]);

        self::getContainer()->get(CommandBusInterface::class)->dispatch(new PauseRouteCommand($this->routes()[0]->getId()));
        $this->advance(3 * self::TICK);
        self::assertSame(TradeRoutePauseReason::PLAYER, $this->routes()[0]->getPauseReason());
    }

    /** Schiffe tanken Sauerstoff, den eine Kolonie mit Atemluft sonst nicht hat: ohne ihn käme die Route nie los. */
    /** T-353: Für seine Routen gilt dieselbe Startregel: Ein Los von 5 Erzen (10 von 200 m³) ist keinen Flug je Tick wert, aber einen am Tag. */
    public function test_his_route_flies_a_handful_once_a_day(): void
    {
        [$source, $target] = $this->ironWorlds();
        $this->ship($source);
        $this->advance(self::TICK);
        [$route] = $this->routes();
        self::assertNull($route->getPauseReason());
        [$good] = $route->getOutboundGoods();

        $departures = [];
        for ($tick = 0; $tick < 300; ++$tick) {
            $this->setSupply($source, 3000);
            $this->fresh($source)->ensureResource(ResourceType::IRON_ORE)->setAmount($good->reserve + 7);
            $this->fresh($target)->ensureResource(ResourceType::IRON_ORE)->setAmount(100);
            $this->em->flush();
            $this->advance(self::TICK);
            $departure = $this->routes()[0]->getLastDepartureAt()?->getTimestamp();
            if ($departure !== null) {
                $departures[$departure] = true;
            }
        }

        $departures = array_keys($departures);
        self::assertGreaterThanOrEqual(3, count($departures));
        foreach (array_slice($departures, 1) as $index => $departure) {
            self::assertSame(96 * self::TICK, $departure - $departures[$index]);
        }
    }

    public function test_a_colony_with_breathable_air_first_builds_what_the_ships_need(): void
    {
        [$source] = $this->ironWorlds(PlanetType::TERRAN);
        $this->ship($source);

        $this->advance(self::TICK);
        self::assertSame([], $this->routes());
        self::assertContains('atmospheric_processor', $this->buildings($source));

        $this->advance(4 * self::TICK);
        self::assertCount(1, $this->routes());
    }

    // --- Langer Sprung -------------------------------------------------------

    /** @return iterable<string, array{list<int>}> */
    public static function splits(): iterable
    {
        yield 'einzelne Ticks' => [array_fill(0, 60, self::TICK)];
        yield 'Hintergrundlauf' => [array_fill(0, 180, 300)];
        yield 'ungleiche Schritte neben der Tick-Grenze' => [[60, 840, 1, 899, 7200, 13, 23_000, 20_000, 1987]];
    }

    /** @param list<int> $steps */
    #[DataProvider('splits')]
    public function test_one_long_jump_equals_many_short_ones(array $steps): void
    {
        self::assertSame(60 * self::TICK, array_sum($steps));
        foreach (['basic_mining', 'advanced_mining'] as $slug) {
            $this->em->persist(PlayerResearch::generate($this->player(), $slug));
        }
        [$source] = $this->ironWorlds();
        $this->ship($source);
        $this->ship($source);
        $terran = $this->colony($this->player(), stock: ['iron_ore' => 300, 'water' => 900, 'food' => 900]);
        $this->built($terran, BuildingType::HUB);
        $this->govern($terran);
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(array_sum($steps));
        $atOnce = $this->comparable($this->dump());
        self::assertGreaterThan(20, count($atOnce['buildings']));
        self::assertNotEmpty($atOnce['trade_routes']);
        $this->restore($save, $start);
        foreach ($steps as $seconds) {
            $this->advance($seconds);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
    }

    /**
     * Die Quelle hat Eisenerz im Überfluss, dem Ziel fehlt es für Versorger.
     *
     * @return array{Planet, Planet}
     */
    private function ironWorlds(PlanetType $type = PlanetType::VOLCANIC): array
    {
        $source = $this->colony($this->player(), $type, people: 60, stock: ['iron_ore' => 640, 'water' => 2000, 'food' => 2000]
            + ($type->hasBreathableAir() ? [] : ['oxygen' => 3000]));
        $target = $this->colony($this->player(), PlanetType::ICE, people: 60, stock: ['iron_ore' => 100]);
        foreach ([$source, $target] as $planet) {
            $this->built($planet, BuildingType::HUB);
            $this->govern($planet);
        }
        // Mit einem Depot der höchsten Stufe, die er selbst baut, ist er mit dem Bauen fertig.
        $this->built($source, BuildingType::IRON_MINE);
        $this->built($source, BuildingType::DEPOT, 3);
        BulkShares::set($source, [ResourceType::IRON_ORE->value => 16]);

        return [$source, $target];
    }

    private function ship(Planet $planet, ShipType $type = ShipType::TRANSPORT_SMALL, int $cargo = 0): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: 200);
        if ($cargo > 0) {
            $ship->loadResourceCargo(ResourceType::COAL, $cargo);
        }
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function setSupply(Planet $planet, int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->fresh($planet)->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }

    /** @return list<TradeRoute> */
    private function routes(): array
    {
        return self::getContainer()->get(TradeRouteRepository::class)->findAll();
    }

    /** @return list<string> */
    private function buildings(Planet $planet): array
    {
        $types = array_map(static fn (Building $building): string => $building->getType()->value, $this->fresh($planet)->getBuildings()->toArray());
        sort($types);

        return $types;
    }

    /** @return array<string, int> */
    private function levels(Planet $planet): array
    {
        $levels = [];
        foreach ($this->fresh($planet)->getBuildings() as $building) {
            $levels[(string) $building->getId()] = $building->getLevel();
        }

        return $levels;
    }

    /** @return array<string, int> */
    private function stock(Planet $planet): array
    {
        $stock = [];
        foreach ($this->fresh($planet)->getResources() as $resource) {
            $stock[$resource->getType()->value] = $resource->getAmount();
        }
        ksort($stock);

        return $stock;
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }
}
