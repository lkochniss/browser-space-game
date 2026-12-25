<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Planet\Model\Planet;
use App\Planet\Service\ClaimStartPlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

final class ClaimStartPlanetCommandServiceTest extends IntegrationTestCase
{
    public function test_start_planet_is_marked_as_home(): void
    {
        // T-081: Start-Planet wird beim Claim automatisch als Heimat markiert
        $player = $this->claimFreshPlayer();
        $planet = $player->getPlanets()->first();

        self::assertTrue($planet->isHomePlanet());

        // Andere Galaxy-Planeten bleiben non-home
        $unowned = array_filter(
            $this->em->getRepository(\App\Planet\Model\Planet::class)->findAll(),
            fn ($p) => $p->getPlayer() === null,
        );
        foreach ($unowned as $other) {
            self::assertFalse($other->isHomePlanet());
        }
    }

    public function test_start_planet_has_iron_stock_and_deposits(): void
    {
        $player = $this->claimFreshPlayer();
        $planet = $player->getPlanets()->first();

        self::assertSame(600, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(5_256_000, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(0, $planet->getResource(ResourceType::COAL)->getAmount());
        self::assertSame(5_256_000, $planet->getResourceDeposit(ResourceType::COAL)->getAmount());
        self::assertSame(2_803_200, $planet->getResourceDeposit(ResourceType::COPPER_ORE)->getAmount());
        self::assertSame(2_102_400, $planet->getResourceDeposit(ResourceType::SILICON)->getAmount());
    }

    /** T-318: also for players outside the demo. 16 % (422) would pause the mine at once. */
    public function test_start_planet_has_an_iron_limit_of_923(): void
    {
        $player = $this->claimFreshPlayer();
        $planetId = $player->getPlanets()->first()->getId();
        $playerId = $player->getId();
        $this->em->clear();

        $planet = $this->em->find(Planet::class, $planetId);
        self::assertTrue($planet->hasCustomStorageLimit(ResourceType::IRON_ORE));
        self::assertSame(923, $planet->getStorageLimitQuantity(ResourceType::IRON_ORE, new \DateTimeImmutable('+1 day')));
        self::assertFalse($planet->hasCustomStorageLimit(ResourceType::COAL));

        // 600 + 10 ticks of 75 would be 1350: the mine runs up to the limit and stops there
        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, 10 * 900);
        $this->em->clear();
        self::assertSame(923, $this->em->find(Planet::class, $planetId)->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_start_planet_has_provisions_for_the_first_day(): void
    {
        $player = $this->claimFreshPlayer();
        $planet = $player->getPlanets()->first();

        self::assertSame(1950, $planet->getResource(ResourceType::WATER)->getAmount());
        self::assertSame(1950, $planet->getResource(ResourceType::FOOD)->getAmount());
        self::assertSame(100, $planet->getResource(ResourceType::OXYGEN)->getAmount());
    }

    /** T-305: der erste Tag ganz ohne Aktion, dann erst wird es knapp. */
    public function test_a_start_without_any_action_lacks_nothing_for_96_ticks(): void
    {
        $player = $this->claimFreshPlayer();
        $planetId = $player->getPlanets()->first()->getId();
        foreach (StorageKind::cases() as $kind) {
            self::assertGreaterThanOrEqual(0, $player->getPlanets()->first()->getStorageVolumeFree($kind), $kind->value);
        }
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $people = 50;
        for ($tick = 1; $tick <= 96; ++$tick) {
            $time->advance($player->getId(), 900);
            $planet = $this->em->find(Planet::class, $planetId);
            self::assertGreaterThanOrEqual($people, $planet->getPopulation()->getTotal(), "Tick $tick: niemand stirbt");
            $people = $planet->getPopulation()->getTotal();
            foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
                self::assertGreaterThan(0, $planet->getResourceAmount($type), "Tick $tick: $type->value");
            }
        }
        self::assertSame(225, $people);
        self::assertSame([30, 30], [$planet->getResourceAmount(ResourceType::WATER), $planet->getResourceAmount(ResourceType::FOOD)]);
    }

    public function test_renewables_have_no_deposits(): void
    {
        $player = $this->claimFreshPlayer();
        $planet = $player->getPlanets()->first();

        self::assertNull($planet->getResourceDeposits()->filter(
            fn ($d) => $d->getResourceType() === ResourceType::WATER
        )->first() ?: null);

        self::assertSame(7, $planet->getResourceDeposits()->count());
    }

    public function test_resources_persisted_after_claim(): void
    {
        $player = $this->claimFreshPlayer();
        $playerId = $player->getId();

        $this->em->clear();

        $reloaded = $this->em->find(Player::class, $playerId);
        $planet = $reloaded->getPlanets()->first();

        self::assertSame(10, $planet->getResources()->count());
        self::assertSame(1950, $planet->getResource(ResourceType::WATER)->getAmount());
    }

    public function test_start_planet_population_is_50_of_225_cap(): void
    {
        // ClaimStartPlanet baut HQ L1 (+25 Cap), HUB L1 (+100 Cap) und IRON_MINE auto.
        $player = $this->claimFreshPlayer();
        $planet = $player->getPlanets()->first();

        $pop = $planet->getPopulation();
        self::assertSame(50, $pop->getTotal());
        self::assertSame(0, $pop->getAssigned());
        self::assertSame(225, $pop->getCap());
        self::assertSame(50, $pop->getFree());
    }

    public function test_galaxy_has_5_systems(): void
    {
        $this->claimFreshPlayer();

        $repo = $this->em->getRepository(\App\SolarSystem\Model\SolarSystem::class);
        $allSystems = $repo->findAll();

        self::assertCount(5, $allSystems);

        // T-283: Heimatsystem mit 4 Planeten, die anderen mit einem
        $sizes = array_map(static fn ($system): int => $system->getPlanets()->count(), $allSystems);
        sort($sizes);
        self::assertSame([1, 1, 1, 1, 4], $sizes);
    }

    public function test_start_planet_belongs_to_a_system(): void
    {
        $player = $this->claimFreshPlayer();
        $startPlanet = $player->getPlanets()->first();

        self::assertNotNull($startPlanet->getSolarSystem());
        self::assertStringStartsWith('Sol-', $startPlanet->getSolarSystem()->getName());
    }

    public function test_only_start_planet_has_player(): void
    {
        $this->claimFreshPlayer();

        $allPlanets = $this->em->getRepository(\App\Planet\Model\Planet::class)->findAll();
        $owned = array_filter($allPlanets, fn ($p) => $p->getPlayer() !== null);

        self::assertCount(8, $allPlanets, '4 in the home system, 1 in each other');
        self::assertCount(1, $owned, 'only the start planet is claimed');
    }

    public function test_start_planet_is_terran_medium(): void
    {
        $player = $this->claimFreshPlayer();
        $planet = $player->getPlanets()->first();

        self::assertSame(\App\Planet\ValueObject\PlanetType::TERRAN, $planet->getType());
        self::assertSame(\App\Planet\ValueObject\PlanetSize::MEDIUM, $planet->getSize());
    }

    public function test_other_planets_have_random_type_and_size(): void
    {
        $this->claimFreshPlayer();

        $allPlanets = $this->em->getRepository(\App\Planet\Model\Planet::class)->findAll();
        $unowned = array_filter($allPlanets, fn ($p) => $p->getPlayer() === null);

        self::assertCount(7, $unowned);
        foreach ($unowned as $planet) {
            self::assertInstanceOf(\App\Planet\ValueObject\PlanetType::class, $planet->getType());
            self::assertInstanceOf(\App\Planet\ValueObject\PlanetSize::class, $planet->getSize());
        }
    }

    public function test_t255_generated_galaxy_planets_get_the_deposits_of_their_type_and_size(): void
    {
        // Mehrere Galaxien, damit verschiedene Typen und Größen vorkommen
        for ($i = 0; $i < 5; $i++) {
            $this->claimFreshPlayer();
        }
        $this->em->clear();

        $unowned = $this->em->getRepository(\App\Planet\Model\Planet::class)->findBy(['player' => null]);
        self::assertCount(35, $unowned);
        foreach ($unowned as $planet) {
            $actual = [];
            foreach ($planet->getResourceDeposits() as $deposit) {
                $actual[$deposit->getResourceType()->value] = $deposit->getAmount();
            }
            $expected = $planet->getType()->generateDeposits($planet->getSize());
            ksort($actual);
            ksort($expected);
            self::assertSame($expected, $actual, $planet->getType()->value . ' ' . $planet->getSize()->value);
        }
    }

    public function test_t262_every_deposit_in_the_galaxy_has_a_stock_row_after_reload(): void
    {
        $this->claimFreshPlayer();
        $this->claimFreshPlayer();
        $this->em->clear();

        $planets = $this->em->getRepository(\App\Planet\Model\Planet::class)->findAll();
        $checkedUnowned = 0;
        foreach ($planets as $planet) {
            $rows = array_map(
                static fn ($resource): string => $resource->getType()->value,
                $planet->getResources()->toArray(),
            );
            foreach ($planet->getResourceDeposits() as $deposit) {
                self::assertContains($deposit->getResourceType()->value, $rows, $planet->getType()->value);
                $checkedUnowned += $planet->getPlayer() === null ? 1 : 0;
            }
        }
        self::assertGreaterThan(0, $checkedUnowned);
    }

    public function test_t085_wormhole_pair_spawns_in_galaxy(): void
    {
        $this->claimFreshPlayer();

        $repo = self::getContainer()->get(\App\POI\Repository\PoiRepository::class);
        $wormholes = array_values(array_filter(
            $repo->findAll(),
            fn ($poi) => $poi instanceof \App\POI\Model\Wormhole,
        ));

        self::assertCount(2, $wormholes, '1 wormhole-pair = 2 POI-rows');
        self::assertNotNull($wormholes[0]->getTwin());
        self::assertNotNull($wormholes[1]->getTwin());

        $ids = [$wormholes[0]->getId()->__toString(), $wormholes[1]->getId()->__toString()];
        $twinIds = [
            $wormholes[0]->getTwin()->getId()->__toString(),
            $wormholes[1]->getTwin()->getId()->__toString(),
        ];
        sort($ids);
        sort($twinIds);
        self::assertSame($ids, $twinIds, 'twins reference each other bidirectionally');

        self::assertNotSame(
            $wormholes[0]->getSolarSystem()->getId()->__toString(),
            $wormholes[1]->getSolarSystem()->getId()->__toString(),
            'wormhole-pair connects 2 different systems',
        );

        self::assertSame('ftl_warp', $wormholes[0]->getRequiredTechSlug());
    }

    public function test_t020_asteroid_fields_spawn_with_finite_resources(): void
    {
        // Multiple Runs damit RNG-Variabilität nicht zu false-negative führt
        $totalFields = 0;
        for ($run = 0; $run < 10; $run++) {
            $this->setUp();
            $this->claimFreshPlayer();
            $repo = self::getContainer()->get(\App\POI\Repository\PoiRepository::class);
            $fields = array_filter(
                $repo->findAll(),
                fn ($poi) => $poi instanceof \App\POI\Model\AsteroidField,
            );
            $totalFields += count($fields);
            foreach ($fields as $field) {
                self::assertGreaterThan(0, $field->getTotalAmount(), 'asteroid field should have content at spawn');
                foreach ($field->getContents() as $resourceValue => $amount) {
                    $type = \App\Resource\ValueObject\ResourceType::from($resourceValue);
                    self::assertSame(
                        \App\Resource\ValueObject\ResourceCategory::FINITE,
                        $type->getCategory(),
                        sprintf('Only FINITE resources allowed in asteroids, got %s', $resourceValue),
                    );
                    self::assertGreaterThanOrEqual(200_000, $amount);
                    self::assertLessThanOrEqual(500_000, $amount);
                }
            }
        }
        // Über 10 Runs × 5 Systeme × max 2 Felder = max 100; im Schnitt ~50.
        // Mind. 1 Feld erwartet — ansonsten ist Spawn-Logic broken.
        self::assertGreaterThan(0, $totalFields, 'expected at least 1 asteroid field across 10 runs');
    }

    private function claimFreshPlayer(): Player
    {
        $service = self::getContainer()->get(ClaimStartPlanetCommandService::class);

        return $service(PlayerId::generate(), PlanetId::generate());
    }
}
