<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Common\Interface\CommandBusInterface;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Service\FlightPlanner;
use App\GameState\Service\GalaxyOverviewService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Service\OuterClusterService;
use App\SolarSystem\ValueObject\ClusterKind;
use App\Tests\Integration\IntegrationTestCase;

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

    /** @return list<SolarSystem> */
    private function outer(): array
    {
        return array_values(array_filter(
            $this->em->getRepository(SolarSystem::class)->findAll(),
            static fn (SolarSystem $system): bool => $system->getCluster() === ClusterKind::OUTER,
        ));
    }
}
