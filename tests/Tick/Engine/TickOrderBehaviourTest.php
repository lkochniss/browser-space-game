<?php

declare(strict_types=1);

namespace App\Tests\Tick\Engine;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Service\Randomizer;
use App\GameState\Model\GameState;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Engine\TickEngine;

/**
 * T-223: Wirkung der Tick-Reihenfolge, gemessen über die TickEngine aus dem echten Container.
 */
final class TickOrderBehaviourTest extends IntegrationTestCase
{
    public function test_water_from_reclaimer_is_consumed_in_the_same_tick_without_deaths(): void
    {
        $planet = $this->planetWith(BuildingType::HUB, BuildingType::WATER_RECLAIMER);
        $planet->addResource(Resource::generateWithAmount(ResourceType::WATER, 0));
        $planet->addResource(Resource::generateWithAmount(ResourceType::FOOD, 100));
        $planet->getPopulation()->grow(50);

        $after = $this->tick($this->persist($planet));

        self::assertGreaterThanOrEqual(50, $after->getPopulation()->getTotal(), 'niemand verdurstet');
        // 10 produziert, 50 Einwohner verbrauchen 5.
        self::assertSame(5, $after->getResource(ResourceType::WATER)->getAmount());
        self::assertSame(95, $after->getResource(ResourceType::FOOD)->getAmount());
    }

    public function test_ore_mined_in_a_tick_is_refined_in_the_same_tick(): void
    {
        $planet = $this->planetWith(BuildingType::HUB, BuildingType::IRON_MINE, BuildingType::IRON_SMELTER);
        $planet->getPopulation()->grow(100); // T-271: genug Arbeiter
        // Ohne Erz im Lager: nur Förderung aus diesem Tick kann Barren liefern.
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 0));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 10));
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 0));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1000));

        $after = $this->tick($this->persist($planet));

        self::assertSame(985, $after->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(3, $after->getResource(ResourceType::IRON_BAR)->getAmount());
        self::assertSame(9, $after->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(7, $after->getResource(ResourceType::COAL)->getAmount());
    }

    public function test_recycling_output_is_usable_only_from_the_next_tick(): void
    {
        // Fester Wurf (immer Minimum): je DEBRIS_LOW 5 Eisenerz. Vor dem ersten Zugriff auf die Engine setzen.
        self::getContainer()->set(Randomizer::class, new class extends Randomizer {
            public function intBetween(int $min, int $max): int
            {
                return $min;
            }
        });

        $planet = $this->planetWith(BuildingType::HUB, BuildingType::RECYCLING_PLANT, BuildingType::IRON_SMELTER);
        $planet->getPopulation()->grow(100); // T-271: genug Arbeiter
        $planet->addResource(Resource::generateWithAmount(ResourceType::DEBRIS_LOW, 2));
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 0));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 10));
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 0));
        $planetId = $this->persist($planet);

        $first = $this->tick($planetId);

        self::assertSame(0, $first->getResource(ResourceType::DEBRIS_LOW)->getAmount());
        self::assertSame(10, $first->getResource(ResourceType::IRON_ORE)->getAmount(), 'Ertrag liegt im Lager');
        self::assertSame(0, $first->getResource(ResourceType::IRON_BAR)->getAmount(), 'noch nicht verarbeitet');
        self::assertSame(10, $first->getResource(ResourceType::COAL)->getAmount());

        $second = $this->tick($planetId);

        self::assertSame(3, $second->getResource(ResourceType::IRON_BAR)->getAmount());
        self::assertSame(4, $second->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(7, $second->getResource(ResourceType::COAL)->getAmount());
    }

    private function planetWith(BuildingType ...$types): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        (new Player(PlayerId::generate()))->claimPlanet($planet);
        foreach ($types as $type) {
            $planet->addBuilding(Building::createNewBuilding($type));
        }

        return $planet;
    }

    private function persist(Planet $planet): PlanetId
    {
        $this->em->persist($planet->getPlayer());
        $this->em->flush();
        $this->em->clear();

        return $planet->getId();
    }

    private function tick(PlanetId $planetId): Planet
    {
        $player = $this->em->find(Planet::class, $planetId)->getPlayer();
        $state = new GameState($player, self::getContainer()->get(ClockInterface::class));
        self::getContainer()->get(TickEngine::class)->run($state);
        $this->em->clear();

        return $this->em->find(Planet::class, $planetId);
    }
}
