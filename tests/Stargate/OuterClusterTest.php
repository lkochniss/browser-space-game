<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Exception\SystemNotExploredException;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Discovery\Service\TelescopeDiscoveryService;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\Service\FlightPlanner;
use App\GameState\Service\GalaxyOverviewService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Probe\Command\LaunchProbeCommand;
use App\Probe\Model\Probe;
use App\Probe\Service\ProbeArrivalService;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Service\OuterClusterService;
use App\SolarSystem\ValueObject\ClusterKind;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Stargate\Exception\StargateRefusedException;
use App\Stargate\ValueObject\StargateRefusal;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TickPreviewService;
use DateTimeImmutable;

/** T-370: Stufe 4 des Sternentors öffnet den Außencluster. */
final class OuterClusterTest extends IntegrationTestCase
{
    use StargateWorld;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new ClaimStartPlanetCommand($id = PlayerId::generate(), PlanetId::generate()));
        $this->player = $this->em->find(Player::class, $id);
        $this->home = $this->player->getPlanets()->first();
        $this->secondPlanet();
    }

    public function test_stage_four_opens_three_discovered_systems_once(): void
    {
        $this->completeUpTo(3);
        $before = self::getContainer()->get(GalaxyOverviewService::class)->forPlayer($this->player);
        self::assertSame([], $this->outer());

        $this->completeUpTo(4);
        $this->tick();
        $outer = $this->outer();
        self::assertCount(3, $outer);

        $home = $this->home->getSolarSystem();
        $types = [];
        foreach ($outer as $system) {
            self::assertContains($system->getPlanets()->count(), [2, 3]);
            self::assertSame(1, $home->stepsTo($system));
            self::assertSame(1, $system->stepsTo($home));
            foreach ($outer as $other) {
                self::assertSame($other === $system ? 0 : 1, $system->stepsTo($other));
            }
            self::assertTrue(self::getContainer()->get(PlayerSystemDiscoveryRepository::class)->isDiscovered($this->player, $system));
            self::assertFalse(self::getContainer()->get(SystemExplorationService::class)->isExplored($this->player, $system));
            foreach ($system->getPlanets() as $planet) {
                self::assertNull($planet->getPlayer());
                self::assertNotNull($planet->getOrbit());
                self::assertContains($planet->getSize(), [PlanetSize::LARGE, PlanetSize::HUGE]);
                self::assertFalse($planet->getResourceDeposits()->isEmpty());
                $types[] = $planet->getType();
            }
        }
        self::assertContains(PlanetType::OCEAN, $types);
        self::assertTrue(in_array(PlanetType::ICE, $types, true) || in_array(PlanetType::VOLCANIC, $types, true));

        $after = self::getContainer()->get(GalaxyOverviewService::class)->forPlayer($this->player);
        self::assertSame($before->unknownSystems, $after->unknownSystems);
        self::assertCount(count($before->systems) + 3, $after->systems);
        self::assertStringContainsString('Außencluster', (string) $after->systems[array_key_last($after->systems)]->distance);
    }

    public function test_steps_go_through_the_gate_and_clusters_never_overlap(): void
    {
        $gate = $this->home->getSolarSystem();
        $far = $near = null;
        foreach ($this->em->getRepository(SolarSystem::class)->findAll() as $system) {
            $far = $gate->stepsTo($system) === 3 ? $system : $far;
            $near = $gate->stepsTo($system) === 1 ? $system : $near;
        }
        $service = self::getContainer()->get(OuterClusterService::class);
        $first = $service->open($this->player, $gate, 3);
        $second = $service->open($this->player, $gate, 3);

        self::assertNotNull($far);
        self::assertSame(4, $far->stepsTo($first[0]));
        self::assertSame(4, $first[0]->stepsTo($far));

        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
        $flights = self::getContainer()->get(FlightPlanner::class);
        $toNear = $flights->flight($this->home, $near, $this->player, 1.0);
        $toOuter = $flights->flight($this->home, $first[0], $this->player, 1.0);
        self::assertSame($toNear->seconds, $toOuter->seconds);
        self::assertSame($toNear->supplies(), $toOuter->supplies());

        $places = array_map(
            static fn (SolarSystem $s): string => $s->getPositionX() . '/' . $s->getPositionY(),
            $this->em->getRepository(SolarSystem::class)->findAll(),
        );
        self::assertSame($places, array_unique($places));
        self::assertCount(3, $second);
    }

    public function test_mines_in_the_outer_cluster_dig_half_as_much_again(): void
    {
        $planet = $this->colony($this->player);
        $inside = $planet->getEffectiveMiningMultiplier(ResourceType::IRON_ORE);
        $outer = self::getContainer()->get(OuterClusterService::class)->open($this->player, $this->home->getSolarSystem(), 1);
        $outer[0]->addPlanet($planet);

        self::assertSame(1.5 * $inside, $planet->getEffectiveMiningMultiplier(ResourceType::IRON_ORE));
        self::assertSame(1.5 * $inside, $planet->detachedCopy()->getEffectiveMiningMultiplier(ResourceType::IRON_ORE), 'auch in der Vorschau');
    }

    public function test_stage_four_needs_stage_three_and_takes_exactly_its_goods_in_portions(): void
    {
        $this->completeUpTo(2);
        try {
            $this->start(4);
            self::fail('Stufe 4 ohne Stufe 3');
        } catch (StargateRefusedException $e) {
            self::assertSame(StargateRefusal::PREVIOUS_STAGE_OPEN, $e->refusal);
        }
        self::assertNull($this->gate()->getRunningStage());

        $this->completeUpTo(3);
        $colony = $this->colony($this->player, stock: ['titanium_bar' => 40]);
        $this->start(4);
        $this->grant($this->home, ResourceType::HULL_PLATE, 200);
        $this->grant($this->home, ResourceType::SHIELD_MODULE, 157);
        $this->grant($this->home, ResourceType::TITANIUM_BAR, 299);
        $this->tick();

        self::assertSame(3, $this->gate()->getCompletedStages(), 'ein Barren fehlt');
        self::assertSame([], $this->outer(), 'erst beim Abschluss');
        self::assertSame(
            [200, 150, 299],
            [$this->gate()->getDelivered(ResourceType::HULL_PLATE), $this->gate()->getDelivered(ResourceType::SHIELD_MODULE), $this->gate()->getDelivered(ResourceType::TITANIUM_BAR)],
        );

        $this->grant($this->home, ResourceType::TITANIUM_BAR, 6);
        $this->tick();

        self::assertSame(4, $this->gate()->getCompletedStages());
        self::assertSame(
            [0, 7, 5, 40],
            [
                $this->home->getResourceAmount(ResourceType::HULL_PLATE),
                $this->home->getResourceAmount(ResourceType::SHIELD_MODULE),
                $this->home->getResourceAmount(ResourceType::TITANIUM_BAR),
                $colony->getResourceAmount(ResourceType::TITANIUM_BAR),
            ],
        );
        self::assertCount(3, $this->outer());
    }

    public function test_stage_four_completes_only_once(): void
    {
        $this->completeUpTo(4);
        $ids = array_map(static fn (SolarSystem $s): string => (string) $s->getId(), $this->outer());
        $before = $this->counts();
        $this->grant($this->home, ResourceType::HULL_PLATE, 200);
        $this->grant($this->home, ResourceType::SHIELD_MODULE, 150);
        $this->grant($this->home, ResourceType::TITANIUM_BAR, 300);
        $this->tick();
        $this->tick();
        try {
            $this->start(4);
            self::fail('Stufe 4 ist schon fertig');
        } catch (StargateRefusedException $e) {
            self::assertSame(StargateRefusal::ALREADY_DONE, $e->refusal);
        }

        self::assertSame($before, $this->counts());
        self::assertSame($ids, array_map(static fn (SolarSystem $s): string => (string) $s->getId(), $this->outer()));
        self::assertSame(300, $this->home->getResourceAmount(ResourceType::TITANIUM_BAR));
    }

    public function test_the_tick_preview_of_the_last_delivery_creates_nothing(): void
    {
        $this->completeUpTo(3);
        $this->start(4);
        $this->grant($this->home, ResourceType::HULL_PLATE, 200);
        $this->grant($this->home, ResourceType::SHIELD_MODULE, 150);
        $this->grant($this->home, ResourceType::TITANIUM_BAR, 300);
        $before = $this->counts();

        $preview = self::getContainer()->get(TickPreviewService::class)->preview($this->player, self::getContainer()->get(AdjustableClock::class)->now());
        $this->em->flush();

        // Die Vorschau hat die Lieferung wirklich durchgerechnet.
        self::assertSame(-300, $preview[(string) $this->home->getId()]->changeOf(ResourceType::TITANIUM_BAR));
        self::assertSame($before, $this->counts());
        self::assertSame(3, $this->gate()->getCompletedStages());

        $this->tick();
        self::assertSame($before['solar_systems'] + 3, $this->counts()['solar_systems']);
    }

    /** Oft wiederholt: ohne Garantie fehlte in fast jedem dritten Cluster die Ozeanwelt. */
    public function test_every_cluster_has_large_worlds_with_an_ocean_and_a_tritium_world(): void
    {
        $service = self::getContainer()->get(OuterClusterService::class);
        for ($run = 0; $run < 30; ++$run) {
            $types = [];
            foreach ($service->open($this->player, $this->home->getSolarSystem(), 3) as $system) {
                self::assertContains($system->getPlanets()->count(), [2, 3]);
                foreach ($system->getPlanets() as $planet) {
                    self::assertContains($planet->getSize(), [PlanetSize::LARGE, PlanetSize::HUGE]);
                    self::assertNull($planet->getPlayer());
                    $types[] = $planet->getType();
                }
            }
            self::assertContains(PlanetType::OCEAN, $types);
            self::assertNotSame([], array_filter($types, static fn (PlanetType $t): bool => $t === PlanetType::ICE || $t === PlanetType::VOLCANIC));
        }
    }

    public function test_another_players_outer_cluster_stays_out_of_lists_counters_and_telescopes(): void
    {
        $overview = self::getContainer()->get(GalaxyOverviewService::class);
        $before = $overview->forPlayer($this->player);
        [$stranger, $strangerHome] = $this->newPlayer();
        $withNeighbour = $overview->forPlayer($this->player);
        self::assertGreaterThan($before->unknownSystems, $withNeighbour->unknownSystems);

        $outer = self::getContainer()->get(OuterClusterService::class)->open($stranger, $strangerHome->getSolarSystem(), 3);
        $after = $overview->forPlayer($this->player);
        self::assertSame($withNeighbour->unknownSystems, $after->unknownSystems);
        self::assertSame(
            array_map(static fn ($s): string => $s->id, $withNeighbour->systems),
            array_map(static fn ($s): string => $s->id, $after->systems),
        );

        $this->built($this->home, BuildingType::TELESCOPE, 3);
        $this->built($this->home, BuildingType::HUB, 5);
        $telescope = self::getContainer()->get(TelescopeDiscoveryService::class);
        for ($i = 0; $i < 50 && $telescope->runTickForPlayer($this->player) > 0; ++$i);

        $final = $overview->forPlayer($this->player);
        self::assertSame(0, $final->unknownSystems, 'alles Findbare ist gefunden');
        $repository = self::getContainer()->get(PlayerSystemDiscoveryRepository::class);
        foreach ($outer as $system) {
            self::assertFalse($repository->isDiscovered($this->player, $system));
        }
    }

    public function test_a_new_start_never_lands_in_or_includes_an_outer_cluster(): void
    {
        $this->completeUpTo(4);
        $existing = array_map(static fn (SolarSystem $s): string => (string) $s->getId(), $this->em->getRepository(SolarSystem::class)->findAll());

        for ($i = 0; $i < 3; ++$i) {
            [$player, $home] = $this->newPlayer();
            self::assertSame(ClusterKind::START, $home->getSolarSystem()->getCluster());
            $new = array_filter(
                $this->em->getRepository(SolarSystem::class)->findAll(),
                static fn (SolarSystem $s): bool => !in_array((string) $s->getId(), $existing, true),
            );
            self::assertCount(5, $new);
            foreach ($new as $system) {
                self::assertSame(ClusterKind::START, $system->getCluster());
                $existing[] = (string) $system->getId();
            }
            foreach (self::getContainer()->get(PlayerSystemDiscoveryRepository::class)->findByPlayer($player) as $discovery) {
                self::assertSame(ClusterKind::START, $discovery->getSolarSystem()->getCluster());
            }
        }
        self::assertCount(3, $this->outer());
    }

    public function test_the_first_start_has_no_outer_system(): void
    {
        self::assertSame([], $this->outer());
    }

    public function test_probe_then_flight_then_colony_reaches_an_outer_planet(): void
    {
        $this->completeUpTo(4);
        $system = $this->outer()[0];
        $target = $system->getPlanets()->first();
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        foreach (['water' => 9000, 'food' => 9000, 'oxygen' => 9000, 'iron_ore' => 3000, 'coal' => 500] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->home->getPopulation()->grow(100);
        $this->home->getPopulation()->assign(50);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 50, cargoVolumeCapacity: 300);
        $ship->setPlanet($this->home);
        $probe = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $probe->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->persist($probe);
        $this->em->flush();
        $bus = self::getContainer()->get(CommandBusInterface::class);

        try {
            $bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
            self::fail('Ohne Erkundung kein Kolonieflug');
        } catch (SystemNotExploredException) {
        }

        $probe = $bus->dispatch(new LaunchProbeCommand($this->player->getId(), $probe->getId(), $system->getId()));
        self::getContainer()->get(ProbeArrivalService::class)->resolveArrivedProbes($probe->getArrivesAt());
        self::assertTrue(self::getContainer()->get(SystemExplorationService::class)->isExplored($this->player, $system));

        $fleet = $bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets($fleet->getArrivedAt());

        $targetId = $target->getId();
        $this->em->clear();
        $colony = $this->em->find(Planet::class, $targetId);
        self::assertSame((string) $this->player->getId(), (string) $colony->getPlayer()?->getId());
        self::assertSame(ClusterKind::OUTER, $colony->getSolarSystem()->getCluster());
    }

    public function test_the_flight_to_an_outer_planet_takes_as_long_as_to_the_next_neighbour(): void
    {
        $gate = $this->home->getSolarSystem();
        $near = $two = null;
        foreach ($this->em->getRepository(SolarSystem::class)->findAll() as $system) {
            $near = $gate->stepsTo($system) === 1 ? $system : $near;
            $two = $gate->stepsTo($system) === 2 ? $system : $two;
        }
        $this->completeUpTo(4);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
        // Gleiche Umlaufbahnen, sonst zählte der Weg zum Systemrand verschieden (T-333).
        $targets = [$near->getPlanets()->first(), $two->getPlanets()->first(), $this->outer()[0]->getPlanets()->first()];
        foreach ([$this->home, ...$targets] as $planet) {
            $planet->setOrbit(3);
        }
        $this->em->flush();
        $flights = self::getContainer()->get(FlightPlanner::class);
        [$toNear, $toTwo, $toOuter] = array_map(fn (Planet $p) => $flights->flight($this->home, $p, $this->player, 1.0), $targets);

        self::assertSame($toNear->seconds, $toOuter->seconds);
        self::assertSame($toNear->supplies(), $toOuter->supplies());
        self::assertGreaterThan($toOuter->seconds, $toTwo->seconds);
    }

    public function test_the_same_mine_digs_150_percent_on_the_same_planet_in_the_outer_cluster(): void
    {
        $outer = self::getContainer()->get(OuterClusterService::class)->open($this->player, $this->home->getSolarSystem(), 1);
        $inside = $this->colony($this->player, size: PlanetSize::LARGE);
        $outside = $this->colony($this->player, size: PlanetSize::LARGE);
        $outer[0]->addPlanet($outside);
        foreach ([$inside, $outside] as $planet) {
            $this->built($planet, BuildingType::HUB, 3);
            $this->built($planet, BuildingType::IRON_MINE, 2);
        }
        self::assertSame(ClusterKind::OUTER, $outside->getSolarSystem()->getCluster());

        $this->tick();

        $start = $inside->getResourceAmount(ResourceType::IRON_ORE);
        self::assertGreaterThan(0, $start);
        self::assertSame(0, $start % 2, 'sonst verschleiert das Abrunden den Faktor');
        self::assertSame($start * 3, $outside->getResourceAmount(ResourceType::IRON_ORE) * 2);
    }

    /** @return array{Player, Planet} */
    private function newPlayer(): array
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new ClaimStartPlanetCommand($id = PlayerId::generate(), PlanetId::generate()));
        $player = $this->em->find(Player::class, $id);

        return [$player, $player->getPlanets()->first()];
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        $counts = [];
        foreach (['solar_systems', 'planets', 'player_system_discoveries'] as $table) {
            $counts[$table] = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . $table);
        }

        return $counts;
    }

    /** @return list<SolarSystem> */
    private function outer(): array
    {
        return array_values(array_filter(
            $this->em->getRepository(SolarSystem::class)->findAll(),
            static fn (SolarSystem $system): bool => $system->getCluster() === ClusterKind::OUTER,
        ));
    }
}
