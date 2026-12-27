<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Exception\BuildingAlreadyExistsException;
use App\Building\Exception\SpaceportNotNeededException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\CargoLanding;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Exception\SpaceportRequiredException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-331: Bau des Raumhafens und Entladen mit und ohne ihn.
 */
final class SpaceportRuleTest extends IntegrationTestCase
{
    public function test_building_costs_exactly_500_iron_ore_100_coal_10_people_and_2_slots(): void
    {
        $planet = $this->colony();
        [$ore, $coal, $free, $slots] = $this->buildState($planet);

        $this->bus()->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::SPACEPORT));

        $planet = $this->reload($planet);
        self::assertSame([$ore - 500, $coal - 100, $free - 10, $slots + 2], $this->buildState($planet));
        self::assertFalse($planet->hasSpaceport($this->now()), 'still under construction');
    }

    public function test_a_second_spaceport_is_refused_and_changes_nothing(): void
    {
        $planet = $this->colony();
        $this->bus()->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::SPACEPORT));

        $this->assertBuildRefused($this->reload($planet), BuildingAlreadyExistsException::class);
    }

    public function test_the_home_planet_refuses_a_spaceport_and_changes_nothing(): void
    {
        $planet = $this->colony();
        $planet->markAsHome();
        $this->em->flush();

        $this->assertBuildRefused($planet, SpaceportNotNeededException::class);
    }

    /** @return iterable<string, array{?string, int}> */
    public static function spaceports(): iterable
    {
        yield 'none' => [null, 80];
        yield 'under construction' => ['building', 80];
        yield 'being demolished' => ['demolishing', 80];
        yield 'finished' => ['finished', 100];
    }

    #[DataProvider('spaceports')]
    public function test_only_a_finished_standing_spaceport_lands_everything(?string $state, int $arrives): void
    {
        $planet = $this->colony($state);
        $ship = $this->freighter($planet, ['water' => 100]);
        $stock = $planet->getResourceAmount(ResourceType::WATER);

        $this->unload($ship, ['water' => 100]);

        self::assertSame($stock + $arrives, $this->reload($planet)->getResourceAmount(ResourceType::WATER));
        self::assertSame(0, $this->cargo($ship, ResourceType::WATER));
    }

    /** @return iterable<string, array{string}> */
    public static function unfinished(): iterable
    {
        yield 'under construction' => ['building'];
        yield 'being demolished' => ['demolishing'];
    }

    #[DataProvider('unfinished')]
    public function test_bars_stay_on_board_while_the_spaceport_does_not_count(string $state): void
    {
        $planet = $this->colony($state);
        $ship = $this->freighter($planet, ['iron_bar' => 20]);

        try {
            $this->unload($ship, ['iron_bar' => 20]);
            self::fail('unload accepted');
        } catch (SpaceportRequiredException) {
        }
        self::assertSame(20, $this->cargo($ship, ResourceType::IRON_BAR));
    }

    /** Wasser steht vorn: wer erst beim Barren ablehnt, hätte das Wasser schon entladen. */
    public function test_a_mixed_unload_with_bars_changes_nothing(): void
    {
        $planet = $this->colony();
        $ship = $this->freighter($planet, ['water' => 100, 'iron_bar' => 20]);
        $ship->loadPopCargo(5);
        $this->em->flush();
        $before = [$this->stocks($planet), $planet->getPopulation()->getTotal()];

        try {
            $this->bus()->dispatch(new UnloadCargoCommand($ship->getId(), ['water' => 100, 'iron_bar' => 20], 5));
            self::fail('unload accepted');
        } catch (SpaceportRequiredException $e) {
            self::assertSame(ResourceType::IRON_BAR, $e->resourceType);
            self::assertStringContainsString('spaceport', $e->getMessage());
        }
        $this->em->flush();

        $planet = $this->reload($planet);
        self::assertSame($before, [$this->stocks($planet), $planet->getPopulation()->getTotal()]);
        $cargo = $this->em->find(Ship::class, $ship->getId())->getCargo();
        self::assertSame([100, 20, 5], [$cargo->getResource(ResourceType::WATER), $cargo->getResource(ResourceType::IRON_BAR), $cargo->getPopCount()]);
    }

    /** 80 % von 1 sind abgerundet 0: die Einheit ist weg, nichts kommt an. */
    public function test_a_single_unit_is_lost_without_a_spaceport(): void
    {
        $planet = $this->colony();
        $ship = $this->freighter($planet, ['water' => 2]);
        $stock = $planet->getResourceAmount(ResourceType::WATER);

        $this->unload($ship, ['water' => 1]);

        self::assertSame($stock, $this->reload($planet)->getResourceAmount(ResourceType::WATER));
        self::assertSame(1, $this->cargo($ship, ResourceType::WATER));
    }

    public function test_people_disembark_completely_without_a_spaceport(): void
    {
        $planet = $this->colony();
        $ship = $this->freighter($planet, []);
        $ship->loadPopCargo(5);
        $this->em->flush();
        $total = $planet->getPopulation()->getTotal();

        $this->bus()->dispatch(new UnloadCargoCommand($ship->getId(), [], 5));

        self::assertSame($total + 5, $this->reload($planet)->getPopulation()->getTotal());
        self::assertSame(0, $this->em->find(Ship::class, $ship->getId())->getCargo()->getPopCount());
    }

    /** @return iterable<string, array{ResourceType, bool}> */
    public static function everyResource(): iterable
    {
        $raw = [
            'water', 'food', 'oxygen', 'iron_ore', 'coal', 'copper_ore', 'silicon', 'aluminum_ore',
            'titanium_ore', 'uranium_ore', 'plastic_resin', 'tritium_ore',
        ];
        foreach (ResourceType::cases() as $type) {
            yield $type->value => [$type, in_array($type->value, $raw, true)];
        }
    }

    #[DataProvider('everyResource')]
    public function test_without_a_spaceport_only_raw_materials_land(ResourceType $type, bool $raw): void
    {
        $landing = new CargoLanding(false);

        self::assertSame($raw, $landing->accepts($type));
        self::assertSame($raw ? 80 : 0, $landing->landed($type, 100));
        self::assertSame(100, (new CargoLanding(true))->landed($type, 100));
    }

    public function test_an_old_demo_save_has_a_spaceport_at_home_without_a_building(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $this->em->clear();
        $home = $session->findPlayer()->getPlanets()->first();
        self::assertFalse($home->hasBuildingOfType(BuildingType::SPACEPORT));
        $ship = $this->freighter($home, ['iron_bar' => 20, 'water' => 100]);
        $id = $home->getId();
        $bars = $home->getResourceAmount(ResourceType::IRON_BAR);
        $water = $home->getResourceAmount(ResourceType::WATER);
        $this->em->clear();

        $session->findPlayer();
        $this->unload($ship, ['iron_bar' => 20, 'water' => 100]);

        $this->em->clear();
        $home = $this->em->find(Planet::class, $id);
        self::assertSame([$bars + 20, $water + 100], [
            $home->getResourceAmount(ResourceType::IRON_BAR),
            $home->getResourceAmount(ResourceType::WATER),
        ]);
    }

    /** @param class-string<DomainException> $exception */
    private function assertBuildRefused(Planet $planet, string $exception): void
    {
        $before = [$this->buildState($planet), $planet->getBuildings()->count()];
        try {
            $this->bus()->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::SPACEPORT));
            self::fail('build accepted');
        } catch (DomainException $e) {
            self::assertInstanceOf($exception, $e);
        }
        $this->em->flush();

        $planet = $this->reload($planet);
        self::assertSame($before, [$this->buildState($planet), $planet->getBuildings()->count()]);
    }

    private function colony(?string $spaceport = null): Planet
    {
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($planet);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(700);
        $planet->ensureResource(ResourceType::COAL)->setAmount(150);
        $planet->ensureResource(ResourceType::WATER)->setAmount(10);
        $planet->getPopulation()->grow(30);
        if ($spaceport !== null) {
            $building = Building::createNewBuilding(BuildingType::SPACEPORT);
            if ($spaceport === 'building') {
                $building->setFinishedAt($this->now()->modify('+1 hour'));
            } elseif ($spaceport === 'demolishing') {
                $building->startDemolition($this->now()->modify('+1 hour'));
            }
            $planet->addBuilding($building, $this->now());
        }
        $this->em->persist($player);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    /** @param array<string, int> $cargo */
    private function freighter(Planet $planet, array $cargo): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($planet);
        foreach ($cargo as $type => $amount) {
            $ship->loadResourceCargo(ResourceType::from($type), $amount);
        }
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /** @param array<string, int> $resources */
    private function unload(Ship $ship, array $resources): void
    {
        $this->bus()->dispatch(new UnloadCargoCommand(new ShipId((string) $ship->getId()), $resources));
    }

    private function cargo(Ship $ship, ResourceType $type): int
    {
        return $this->em->find(Ship::class, $ship->getId())->getCargo()->getResource($type);
    }

    /** @return array{int, int, int, int} */
    private function buildState(Planet $planet): array
    {
        return [
            $planet->getResourceAmount(ResourceType::IRON_ORE),
            $planet->getResourceAmount(ResourceType::COAL),
            $planet->getPopulation()->getFree(),
            $planet->getBuildingSlotsUsed(),
        ];
    }

    /** @return array<string, int> */
    private function stocks(Planet $planet): array
    {
        $stocks = [];
        foreach ($planet->getResources() as $resource) {
            $stocks[$resource->getType()->value] = $resource->getAmount();
        }
        ksort($stocks);

        return $stocks;
    }

    private function reload(Planet $planet): Planet
    {
        $id = $planet->getId();
        $this->em->clear();

        return $this->em->find(Planet::class, $id);
    }

    private function bus(): CommandBusInterface
    {
        return self::getContainer()->get(CommandBusInterface::class);
    }

    private function now(): \DateTimeImmutable
    {
        return self::getContainer()->get(ClockInterface::class)->now();
    }
}
