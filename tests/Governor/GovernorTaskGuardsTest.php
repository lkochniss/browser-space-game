<?php

declare(strict_types=1);

namespace App\Tests\Governor;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\GovernorOverviewService;
use App\GameState\ValueObject\GovernorTaskStatus;
use App\Governor\Command\ClearGovernorTaskCommand;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Model\GovernorPost;
use App\Governor\Service\GovernorTaskPlanner;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorTask;
use App\Governor\ValueObject\GovernorTaskFuel;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Command\CancelRouteCommand;
use App\Trade\Command\PauseRouteCommand;
use App\Trade\Model\TradeRoute;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\TradeRouteProcessor;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-349: Flugvorrat, Schiffswahl, Grund „Rest zu klein“ und Schlupflöcher der Aufgabe. */
final class GovernorTaskGuardsTest extends IntegrationTestCase
{
    use GovernedColonies;

    private const TICK = 900;

    private AdjustableClock $clock;
    private PlayerId $playerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 00:00:00'));
        $this->playerId = self::getContainer()->get(DemoSession::class)->reset()->getId();
        $this->home()->setBulkShares(['iron_ore' => 90, 'copper_ore' => 10]);
        foreach ($this->home()->getResources() as $stock) {
            if ($stock->getType()->getStorageKind() === StorageKind::BULK) {
                $stock->setAmount(0);
            }
        }
        foreach (['basic_mining', 'advanced_mining'] as $slug) {
            $this->em->persist(PlayerResearch::generate($this->player(), $slug));
        }
        $this->em->flush();
    }

    // --- Flugvorrat ------------------------------------------------------------

    /** 200 m³ fassen 100 Eisenerz. */
    public function test_fuel_counts_one_round_trip_per_shipload_up_to_what_fits_into_a_day(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        self::assertEquals(new GovernorTaskFuel(), $this->fuel($colony, $target, 100), 'ohne Schiff kein Flug');

        $this->ship($colony);
        $one = $this->fuel($colony, $target, 100);
        self::assertGreaterThan(0, $one->perTrip);
        self::assertSame($one->perTrip, $one->perDay);
        self::assertSame(3 * $one->perTrip, $this->fuel($colony, $target, 250)->perDay, '250 sind drei Ladungen');

        // Mehr Flüge als in einen Tag passen, gibt es nicht.
        $most = $this->fuel($colony, $target, 100_000);
        self::assertEquals($most, $this->fuel($colony, $target, 1_000_000));
        self::assertGreaterThan($one->perDay, $most->perDay);
        self::assertLessThanOrEqual(96 * $one->perTrip, $most->perDay);
    }

    public function test_fuel_is_counted_with_the_ship_of_the_route_not_with_a_larger_free_one(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 250, $target);
        $this->advance(self::TICK);
        self::assertCount(1, $this->routes());
        $this->ship($this->fresh($colony), 2000);

        $fuel = $this->fuel($this->fresh($colony), $this->fresh($target), 250);

        self::assertSame(3 * $fuel->perTrip, $fuel->perDay);
    }

    public function test_an_unreachable_target_costs_no_fuel(): void
    {
        $colony = $this->richWorld();
        $this->ship($colony);
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $far = new SolarSystem(SolarSystemId::generate(), 'Fern');
        $far->placeAt(500, 500);
        $this->em->persist($far);
        $target->getSolarSystem()->getPlanets()->removeElement($target);
        $far->addPlanet($target);
        $this->em->flush();

        self::assertEquals(new GovernorTaskFuel(), $this->fuel($colony, $target, 100));
    }

    // --- Schiffswahl -------------------------------------------------------------

    /** @return iterable<string, array{array<string, int>, bool}> */
    public static function cargoes(): iterable
    {
        yield 'Flugvorrat vom letzten Rückflug' => [['water' => 40, 'food' => 40, 'oxygen' => 40], true];
        yield 'Ware der Aufgabe bis zur Tagesmenge' => [['iron_ore' => 100], true];
        yield 'mehr Ware als die Tagesmenge' => [['iron_ore' => 101], false];
        yield 'fremde Fracht' => [['coal' => 1], false];
    }

    /** @param array<string, int> $cargo */
    #[DataProvider('cargoes')]
    public function test_find_ship_takes_one_with_leftovers_of_its_own_flights(array $cargo, bool $isTaken): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $target->addBuilding(\App\Building\Model\Building::createNewBuilding(BuildingType::SPACEPORT));
        $ship = $this->ship($colony, 2000);
        foreach ($cargo as $resource => $amount) {
            $ship->getCargo()->loadResource(ResourceType::from($resource), $amount);
        }
        $this->em->flush();
        $post = $this->govern($colony);
        $task = new GovernorTask('00000000-0000-4000-8000-000000000001', ResourceType::IRON_ORE, (string) $target->getId(), 100);

        $found = self::getContainer()->get(GovernorTaskPlanner::class)->findShip($post, $task, $target, $this->clock->now());

        if ($isTaken) {
            self::assertSame($ship, $found);
        } else {
            self::assertInstanceOf(GovernorBlocker::class, $found);
            self::assertSame(GovernorBlockerReason::NO_TRANSPORTER, $found->reason);
        }
    }

    // --- Grund „Rest zu klein“ -------------------------------------------------

    /** @return iterable<string, array{int, bool}> Fehlmenge gestern; 10 Eisenerz sind 10 % von 200 m³ */
    public static function rests(): iterable
    {
        yield 'unter 10 % Laderaum' => [9, true];
        yield 'genau 10 % Laderaum' => [10, false];
    }

    #[DataProvider('rests')]
    public function test_the_overview_names_a_rest_too_small_for_a_trip_of_its_own(int $missing, bool $isRest): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        // Mehr erreicht er nicht: so bleibt kein Vorhaben als Grund.
        $this->built($colony, BuildingType::IRON_MINE, 12);
        $this->ship($colony);
        $this->order($this->govern($colony), ResourceType::IRON_ORE, 200, $target);
        $this->advance(86_400);
        while ($this->openRoute()->getCurrentLeg() !== TradeRouteLeg::GOING_TO_TARGET || $this->fresh($colony)->countActiveBuildJobs($this->clock->now()) > 0) {
            $this->advance(self::TICK);
        }
        $route = $this->openRoute();
        // Den Zähler neu beginnen, dann steht gestern genau die gewünschte Menge.
        $route->recordLanded(1, $this->clock->now()->modify('-3 days'));
        $route->recordLanded(200 - $missing, $this->clock->now()->modify('-1 day'));
        $this->em->flush();
        self::assertNull(self::getContainer()->get(TradeRouteProcessor::class)->waiting($route));

        $status = $this->task($colony);

        self::assertSame([200 - $missing, false], [$status->yesterday, $status->isReached]);
        self::assertSame($isRest, str_contains(implode(' ', $status->reasons), 'Bis auf einen kleinen Rest'), implode(' | ', $status->reasons));
    }

    // --- Schlupflöcher und Sackgassen ----------------------------------------

    public function test_deleting_and_giving_the_task_again_and_again_never_lands_more_than_the_amount(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);

        for ($tick = 0; $tick < 60; ++$tick) {
            $this->advance(self::TICK);
            if ($tick % 3 === 0) {
                $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
            } elseif ($tick % 3 === 1) {
                $this->order($post, ResourceType::IRON_ORE, 100, $target);
            }
        }

        self::assertSame(100, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_switching_the_target_away_and_back_does_not_start_a_new_day_count(): void
    {
        $colony = $this->richWorld();
        $first = $this->colony($this->player(), PlanetType::VOLCANIC);
        $second = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $this->ship($colony);
        $post = $this->govern($colony);
        foreach ([$first, $second, $first, $second] as $target) {
            $this->order($post, ResourceType::IRON_ORE, 100, $target);
            $this->advance(10 * self::TICK);
        }

        self::assertSame(
            [100, 100],
            [$this->fresh($first)->getResourceAmount(ResourceType::IRON_ORE), $this->fresh($second)->getResourceAmount(ResourceType::IRON_ORE)],
        );
    }

    /**
     * Ein halb gelöschtes Schiff bringt Ware heim, die nicht von Bord kann. Mit der nächsten Aufgabe darf sie nicht zusätzlich zu dem
     * landen, was heute schon ankam: 60 sind da, die neue Menge ist 150.
     */
    public function test_cargo_left_on_board_does_not_land_on_top_of_what_already_arrived_today(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $ship = $this->ship($colony, 400);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 200, $target);
        while ($this->routes() === [] || $this->openRoute()->getCurrentLeg() !== TradeRouteLeg::GOING_TO_TARGET) {
            $this->advance(self::TICK);
        }
        $full = $this->fresh($target)->getStorageLimitQuantity(ResourceType::IRON_ORE);
        $this->fresh($target)->ensureResource(ResourceType::IRON_ORE)->setAmount($full - 60);
        $this->em->flush();
        $this->advance(8 * self::TICK);
        $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
        for ($tick = 0; $tick < 20; ++$tick) {
            $this->fillIron($colony);
            $this->advance(self::TICK);
        }
        self::assertNull($this->fresh($ship)->getFleet(), 'das Schiff ist wieder frei');
        self::assertSame(125, $this->fresh($ship)->getCargo()->getResource(ResourceType::IRON_ORE), '60 sind gelandet, ohne Raumhafen dafür 75 entladen');

        $this->fresh($target)->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();
        $this->order($post, ResourceType::IRON_ORE, 150, $target);
        for ($tick = 0; $tick < 20; ++$tick) {
            $this->fillIron($colony);
            $this->advance(self::TICK);
        }

        self::assertLessThanOrEqual(150 - 60, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE), '60 kamen heute schon an');
    }

    public function test_changing_the_amount_keeps_the_players_pause(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(self::TICK);
        $this->bus(new PauseRouteCommand($this->openRoute()->getId()));
        $this->advance(20 * self::TICK);
        $landed = $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE);

        $this->order($post, ResourceType::IRON_ORE, 400, $target);
        $this->advance(86_400);

        self::assertCount(1, $this->routes());
        self::assertSame([TradeRouteStatus::PAUSED, TradeRoutePauseReason::PLAYER], [$this->openRoute()->getStatus(), $this->openRoute()->getPauseReason()]);
        self::assertSame($landed, $this->fresh($target)->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** Der Ausweg, den der Grund nennt: Aufgabe löschen und neu geben. */
    public function test_after_the_player_ended_the_route_a_new_task_delivers_again(): void
    {
        $colony = $this->richWorld();
        $target = $this->colony($this->player(), PlanetType::VOLCANIC);
        $this->ship($colony);
        $post = $this->govern($colony);
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(self::TICK);
        $this->bus(new CancelRouteCommand($this->openRoute()->getId()));
        $this->advance(self::TICK);

        $this->bus(new ClearGovernorTaskCommand($this->playerId, $post->getGovernor()->getId()));
        $this->order($post, ResourceType::IRON_ORE, 100, $target);
        $this->advance(86_400);

        self::assertSame(100, $this->task($colony)->yesterday);
    }

    // --- Aufbau --------------------------------------------------------------

    private function richWorld(): Planet
    {
        $colony = $this->colony($this->player(), PlanetType::VOLCANIC, people: 100, stock: ['iron_ore' => 600, 'water' => 2000, 'food' => 2000, 'oxygen' => 3000]);
        $this->built($colony, BuildingType::HUB);
        $this->built($colony, BuildingType::IRON_MINE, 2);

        return $colony;
    }

    private function fillIron(Planet $planet): void
    {
        $planet = $this->fresh($planet);
        $stock = $planet->getResource(ResourceType::IRON_ORE);
        $stock->setAmount($stock->getAmount() + $planet->maxAddableQuantity(ResourceType::IRON_ORE, PHP_INT_MAX, $this->clock->now()));
        $this->em->flush();
    }

    private function fuel(Planet $planet, Planet $target, int $perDay): GovernorTaskFuel
    {
        $task = new GovernorTask('00000000-0000-4000-8000-000000000001', ResourceType::IRON_ORE, (string) $target->getId(), $perDay);

        return self::getContainer()->get(GovernorTaskPlanner::class)->fuel($planet, $task, $target, $this->clock->now());
    }

    private function order(GovernorPost $post, ResourceType $resource, int $perDay, Planet $target): void
    {
        $this->bus(new SetGovernorTaskCommand($this->playerId, $post->getGovernor()->getId(), $target->getId(), $resource, $perDay));
    }

    private function task(Planet $planet): GovernorTaskStatus
    {
        return self::getContainer()->get(GovernorOverviewService::class)->governors($this->player())[(string) $planet->getId()]->task;
    }

    private function ship(Planet $planet, int $cargo = 200): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: $cargo);
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function home(): Planet
    {
        return $this->player()->getPlanets()->first();
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    /** @return list<TradeRoute> */
    private function routes(): array
    {
        return self::getContainer()->get(TradeRouteRepository::class)->findAll();
    }

    private function openRoute(): TradeRoute
    {
        return self::getContainer()->get(TradeRouteRepository::class)->findOpenByPlayer($this->player())[0];
    }

    private function bus(object $command): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }
}
