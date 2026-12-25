<?php

declare(strict_types=1);

namespace App\Tests\SolarSystem\Service;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Service\PlanetOrbitService;
use App\SolarSystem\ValueObject\SolarSystemId;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** T-333 */
final class PlanetOrbitServiceTest extends TestCase
{
    /** @return iterable<string, array{int, int}> Planeten, belegte Bahnen */
    public static function counts(): iterable
    {
        yield 'few' => [3, 3];
        yield 'as many as orbits' => [7, 7];
        yield 'more than orbits' => [10, 7];
    }

    #[DataProvider('counts')]
    public function test_planets_share_an_orbit_only_when_all_are_taken(int $planets, int $used): void
    {
        $system = $this->system(array_fill(0, $planets, null));

        self::assertTrue((new PlanetOrbitService())->distribute($system));

        $orbits = $this->orbits($system);
        self::assertCount($used, array_unique($orbits));
        self::assertGreaterThanOrEqual(1, min($orbits));
        self::assertLessThanOrEqual(7, max($orbits));

        self::assertFalse((new PlanetOrbitService())->distribute($system));
        self::assertSame($orbits, $this->orbits($system));
    }

    /** Die Heimat steht zuletzt in der Liste: ihre Bahn darf vorher niemand bekommen. */
    public function test_the_home_planet_always_gets_its_orbit_and_known_orbits_stay(): void
    {
        for ($round = 0; $round < 20; $round++) {
            $system = $this->system([null, 2, null, null, null, null]);
            $home = Planet::generatePlanet(PlanetId::generate());
            $home->markAsHome();
            $system->addPlanet($home);

            (new PlanetOrbitService())->distribute($system);

            $orbits = $this->orbits($system);
            self::assertSame([2, PlanetOrbitService::HOME_ORBIT], [$orbits[1], $orbits[6]]);
            self::assertCount(7, array_unique($orbits));
        }
    }

    /** @param list<int|null> $orbits */
    private function system(array $orbits): SolarSystem
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        foreach ($orbits as $orbit) {
            $planet = Planet::generatePlanet(PlanetId::generate());
            if ($orbit !== null) {
                $planet->setOrbit($orbit);
            }
            $system->addPlanet($planet);
        }

        return $system;
    }

    /** @return list<int|null> */
    private function orbits(SolarSystem $system): array
    {
        return array_values($system->getPlanets()->map(static fn (Planet $planet): ?int => $planet->getOrbit())->toArray());
    }
}
