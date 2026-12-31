<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InsufficientPopulationException;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-270: Sind alle Einwohner gebunden, lässt sich die Siedlung trotzdem bauen und ausbauen und schafft freie Arbeiter.
 */
final class SettlementWithoutFreeWorkersTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $planetId;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->bus->dispatch(new ClaimStartPlanetCommand($this->playerId = PlayerId::generate(), $this->planetId = PlanetId::generate()));
        $this->em->persist(PlayerResearch::generate($this->em->find(Player::class, $this->playerId), 'basic_mining', 1));
        $this->em->flush();

        // Wohnraum voll und alle gebunden: ohne neuen Wohnraum kommt niemand mehr dazu.
        $population = $this->planet()->getPopulation();
        $population->grow($population->getCap() - $population->getTotal());
        $population->assign($population->getFree());
        $this->em->flush();
    }

    public function test_other_buildings_are_refused_and_waiting_frees_nobody(): void
    {
        $this->advanceHours(12);
        self::assertSame(0, $this->planet()->getPopulation()->getFree());

        $this->expectException(InsufficientPopulationException::class);
        $this->bus->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::COAL_MINE));
    }

    /** @return iterable<string, array{bool}> */
    public static function ways(): iterable
    {
        yield 'build a new settlement' => [false];
        yield 'upgrade the start settlement' => [true];
    }

    #[DataProvider('ways')]
    public function test_the_settlement_needs_no_workers_and_creates_free_ones(bool $upgrade): void
    {
        $cap = $this->planet()->getPopulation()->getCap();
        $assigned = $this->planet()->getPopulation()->getAssigned();
        self::assertSame(0, $this->planet()->getPopulation()->getFree());

        if ($upgrade) {
            $hub = $this->planet()->getBuildings()->filter(static fn ($building): bool => $building->getType() === BuildingType::HUB)->first();
            $this->bus->dispatch(new UpgradeBuildingCommand($this->planetId, $hub->getId()));
        } else {
            $this->bus->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::HUB));
        }
        $this->advanceHours(12);

        $population = $this->planet()->getPopulation();
        self::assertGreaterThan($cap, $population->getCap());
        self::assertSame($assigned, $population->getAssigned());
        self::assertGreaterThanOrEqual(5, $population->getFree());
        // Die neuen Arbeiter reichen für den nächsten Bau.
        $this->bus->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::COAL_MINE));
        self::assertSame($assigned + 5, $this->planet()->getPopulation()->getAssigned());
    }

    public function test_the_settlement_costs_no_workers_at_any_level(): void
    {
        $costs = self::getContainer()->get(BuildingCostConfig::class);
        for ($level = 0; $level <= 100; ++$level) {
            self::assertSame(0, $costs->getCost(BuildingType::HUB, $level)->populationCost, "Stufe $level");
        }
        self::assertSame(0, $costs->getWorkers(BuildingType::HUB, 100));
    }

    private function advanceHours(int $hours): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $hours * 3600);
        $this->em->clear();
    }

    /** Mit frischem Bestand, damit nur die Einwohner zählen. */
    private function planet(): Planet
    {
        $planet = $this->em->find(Planet::class, $this->planetId);
        foreach ([ResourceType::IRON_ORE, ResourceType::COAL, ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $type) {
            $planet->ensureResource($type)->setAmount(1000);
        }

        return $planet;
    }
}
