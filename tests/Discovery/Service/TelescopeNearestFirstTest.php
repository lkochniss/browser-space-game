<?php

declare(strict_types=1);

namespace App\Tests\Discovery\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\TelescopeDiscoveryService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/**
 * T-363: Die wenigsten Schritte vom Heimatsystem zuerst. Schritte sind die größere Achsendifferenz: (3,3) sind 3, also vor (4,0),
 * obwohl die Summe der Achsen größer ist. Angelegt wird das fernste zuerst, und eine Kolonie neben dem fernsten ändert nichts.
 */
final class TelescopeNearestFirstTest extends IntegrationTestCase
{
    private const POSITIONS = ['far' => [9, 0], 'five' => [0, 5], 'four' => [4, 0], 'diagonal' => [3, 3], 'two' => [2, 1], 'one' => [1, 1]];

    public function test_each_tick_reveals_the_nearest_unknown_system_from_home(): void
    {
        $player = $this->world(telescopeLevel: 1);
        $telescope = self::getContainer()->get(TelescopeDiscoveryService::class);

        foreach (['one', 'two', 'diagonal', 'four', 'five', 'far'] as $count => $expected) {
            self::assertSame(1, $telescope->runTickForPlayer($player));
            self::assertContains($expected, $this->known($player), 'Tick ' . ($count + 1));
            self::assertCount($count + 3, $this->known($player));
        }
    }

    public function test_a_higher_level_reveals_the_nearest_ones(): void
    {
        $player = $this->world(telescopeLevel: 3);

        self::assertSame(3, self::getContainer()->get(TelescopeDiscoveryService::class)->runTickForPlayer($player));

        self::assertEqualsCanonicalizing(['home', 'colony', 'one', 'two', 'diagonal'], $this->known($player));
    }

    /** @return list<string> */
    private function known(Player $player): array
    {
        return array_map(
            static fn ($discovery): string => $discovery->getSolarSystem()->getName(),
            self::getContainer()->get(PlayerSystemDiscoveryRepository::class)->findByPlayer($player),
        );
    }

    private function world(int $telescopeLevel): Player
    {
        $player = new Player(PlayerId::generate());
        foreach (self::POSITIONS as $name => [$x, $y]) {
            $this->system($name, $x, $y);
        }
        $systems = [];
        foreach (['home' => [0, 0], 'colony' => [10, 0]] as $name => [$x, $y]) {
            $planet = Planet::generatePlanet(PlanetId::generate());
            $systems[$name] = $this->system($name, $x, $y);
            $systems[$name]->addPlanet($planet);
            if ($name === 'home') {
                $planet->markAsHome();
                $telescope = new Building(BuildingId::generate(), BuildingType::TELESCOPE, $telescopeLevel);
                $telescope->setFinishedAt(new DateTimeImmutable('-1 minute'));
                $planet->addBuilding($telescope);
            }
            $player->claimPlanet($planet);
            $this->em->persist($planet);
        }
        $this->em->persist($player);
        $this->em->flush();
        $this->explore($player, ...array_values($systems));

        return $player;
    }

    private function system(string $name, int $x, int $y): SolarSystem
    {
        $system = new SolarSystem(SolarSystemId::generate(), $name);
        $system->placeAt($x, $y);
        $this->em->persist($system);

        return $system;
    }
}
