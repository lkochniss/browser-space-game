<?php

declare(strict_types=1);

namespace App\Tests\SolarSystem\Service;

use App\Common\Interface\CommandBusInterface;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Service\FlightPlanner;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\FlightOutOfRangeException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-293: Karte, Flugdauer nach Entfernung und Reichweite je Schiff.
 */
final class SystemDistanceTest extends IntegrationTestCase
{
    public function test_new_galaxies_form_a_chain_of_single_steps_without_overlap(): void
    {
        $positions = [];
        $count = 0;
        for ($i = 0; $i < 6; $i++) {
            $home = $this->claim()->getPlanets()->first()->getSolarSystem();
            $systems = array_filter(
                $this->em->getRepository(SolarSystem::class)->findAll(),
                static fn (SolarSystem $s): bool => !isset($positions[(string) $s->getId()]),
            );
            self::assertCount(5, $systems);
            if ($positions !== []) {
                $nearest = min(array_map(
                    fn (string $id): int => $home->stepsTo($this->em->find(SolarSystem::class, new SolarSystemId($id))),
                    array_keys($positions),
                ));
                self::assertSame(2, $nearest, 'auch fremde Galaxien sind erreichbar');
            }
            $this->assertChain($home, $systems);
            foreach ($systems as $system) {
                $positions[(string) $system->getId()] = $system->getPositionX() . '/' . $system->getPositionY();
                ++$count;
            }
        }
        self::assertCount($count, array_unique($positions));
    }

    public function test_an_old_save_gets_positions_once_with_visited_systems_near_home(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $home = $player->getPlanets()->first()->getSolarSystem();
        $far = array_values(array_filter(
            $this->em->getRepository(SolarSystem::class)->findAll(),
            static fn (SolarSystem $s): bool => $s !== $home,
        ));
        // Die Letzten in der Reihenfolge der Datenbank: ein besiedeltes System und eines mit einem Schiff
        usort($far, static fn (SolarSystem $a, SolarSystem $b): int => (string) $b->getId() <=> (string) $a->getId());
        [$settled, $visited] = [$far[1], $far[0]];
        $player->claimPlanet($settled->getPlanets()->first());
        $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0);
        $ship->setPlanet($visited->getPlanets()->first());
        $this->em->persist($ship);
        $this->em->flush();
        [$homeId, $settledId, $visitedId] = [$home->getId(), $settled->getId(), $visited->getId()];
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE solar_systems DROP COLUMN position_x');
        $connection->executeStatement('ALTER TABLE solar_systems DROP COLUMN position_y');
        $connection->executeStatement('ALTER TABLE fleets DROP COLUMN colony_flight');
        $connection->executeStatement('ALTER TABLE ships DROP COLUMN colony_supplies');

        self::assertNotNull($session->findPlayer());
        $this->em->clear();

        $home = $this->em->find(SolarSystem::class, $homeId);
        $this->assertChain($home, $this->em->getRepository(SolarSystem::class)->findAll());
        self::assertSame(1, $home->stepsTo($this->em->find(SolarSystem::class, $settledId)));
        self::assertSame(2, $home->stepsTo($this->em->find(SolarSystem::class, $visitedId)));

        $before = $connection->fetchAllAssociative('SELECT * FROM solar_systems ORDER BY id');
        self::assertNotNull($session->findPlayer());
        self::assertSame($before, $connection->fetchAllAssociative('SELECT * FROM solar_systems ORDER BY id'));
    }

    public function test_steps_count_diagonals_as_one_and_are_never_zero_between_systems(): void
    {
        $a = SolarSystem::generate(SolarSystemId::generate());
        $b = SolarSystem::generate(SolarSystemId::generate());
        self::assertSame(1, $a->stepsTo($b), 'ohne Position');
        $a->placeAt(0, 0);
        $b->placeAt(-2, 3);
        self::assertSame(3, $a->stepsTo($b));
        self::assertSame(3, $b->stepsTo($a));
        $b->placeAt(0, 0);
        self::assertSame(1, $a->stepsTo($b));
        self::assertSame(0, $a->stepsTo($a));
    }

    public function test_a_flight_takes_48_minutes_per_step_divided_by_the_speed(): void
    {
        [$player, $home] = $this->explorer();
        $planner = self::getContainer()->get(FlightPlanner::class);

        // T-333: dazu je 20 min zum Rand und vom Rand
        foreach ([0 => 240, 1 => 5280, 2 => 8160, 5 => 16_800] as $steps => $seconds) {
            $target = $this->planetAt($steps, $home);
            self::assertSame($seconds, $planner->flight($home, $target, $player, 1.0)->seconds);
            self::assertSame($seconds * 2, $planner->flight($target, $home, $player, 0.5)->seconds);
        }
    }

    /** @return iterable<string, array{ShipType, int}> größte Entfernung mit Rückweg */
    public static function roundTrips(): iterable
    {
        foreach (ShipType::cases() as $type) {
            if ($type !== ShipType::COLONY_SHIP) {
                yield $type->value => [$type, 1];
            }
        }
    }

    #[DataProvider('roundTrips')]
    public function test_every_ship_reaches_a_free_planet_and_returns(ShipType $type, int $steps): void
    {
        [$player, $home] = $this->explorer();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $near = $this->planetAt($steps, $home);
        $far = $this->planetAt($steps + 1, $home);
        $fleet = $bus->dispatch(new CreateFleetCommand($player->getId(), [$this->ship($type, $home)->getId()]));

        try {
            $bus->dispatch(new MoveFleetCommand($fleet->getId(), $far->getId()));
            self::fail('außer Reichweite');
        } catch (FlightOutOfRangeException|JumpRangeExceededException) {
        }
        $bus->dispatch(new MoveFleetCommand($fleet->getId(), $near->getId()));
        self::assertTrue($fleet->isInTransit());
    }

    public function test_the_colony_ship_reaches_two_steps_one_way(): void
    {
        [, $home] = $this->explorer();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $ship = $this->ship(ShipType::COLONY_SHIP, $home);
        // T-333: Vorräte und Tank brauchen für 2 Schritte etwas mehr, als das Grundlager (2000) fasst.
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $home->ensureResource($type)->setAmount(2100);
        }

        try {
            $bus->dispatch(new ColonizePlanetCommand($ship->getId(), $this->planetAt(3, $home)->getId()));
            self::fail('außer Reichweite');
        } catch (JumpRangeExceededException $e) {
            self::assertSame(3, $e->steps);
        }
        self::assertTrue($bus->dispatch(new ColonizePlanetCommand($ship->getId(), $this->planetAt(2, $home)->getId()))->isInTransit());
    }

    /** @param iterable<SolarSystem> $systems */
    private function assertChain(SolarSystem $home, iterable $systems): void
    {
        $steps = [];
        foreach ($systems as $system) {
            $steps[] = $home->stepsTo($system);
            if ($system === $home) {
                continue;
            }
            // Ein Vorgänger liegt näher an der Heimat und höchstens 2 Schritte entfernt
            $predecessors = array_filter([...$systems], static fn (SolarSystem $other): bool => $other !== $system
                && $other->stepsTo($system) <= 2
                && $home->stepsTo($other) < $home->stepsTo($system));
            self::assertNotSame([], $predecessors);
        }
        sort($steps);
        self::assertSame([0, 1, 2, 3, 4], $steps);
    }

    private function claim(): Player
    {
        $id = PlayerId::generate();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new ClaimStartPlanetCommand($id, PlanetId::generate()));

        return $this->em->find(Player::class, $id);
    }

    /** @return array{Player, Planet} Spieler mit Hyperraum-Antrieb und einem vollen Lager */
    private function explorer(): array
    {
        $player = new Player(PlayerId::generate());
        $home = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $player->claimPlanet($home);
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt(0, 0);
        $system->addPlanet($home);
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN, ResourceType::IRON_ORE, ResourceType::COAL] as $type) {
            (new StockLedger())->credit($home, $type, 1000 + ($type === ResourceType::WATER || $type === ResourceType::FOOD ? 1000 : 0), null);
        }
        $this->em->persist($system);
        $this->em->persist($player);
        $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        $this->em->flush();

        return [$player, $home];
    }

    private function planetAt(int $steps, Planet $home): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        if ($steps === 0) {
            $home->getSolarSystem()->addPlanet($planet);
        } else {
            $system = SolarSystem::generate(SolarSystemId::generate());
            $system->placeAt($steps, 0);
            $system->addPlanet($planet);
            $this->em->persist($system);
        }
        $this->em->persist($planet);
        $this->explore($home->getPlayer(), $planet->getSolarSystem());

        return $planet;
    }

    private function ship(ShipType $type, Planet $planet): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0);
        $ship->setPlanet($planet);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }
}
