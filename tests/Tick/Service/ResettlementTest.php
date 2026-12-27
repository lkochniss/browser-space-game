<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\RenewableProductionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Processor\ResettlementProcessor;
use App\Tick\Service\TimeAdvanceService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-260: Neue Siedler auf der leeren Heimat, vom echten Spielstart über TimeAdvanceService.
 */
final class ResettlementTest extends IntegrationTestCase
{
    /** 50 Siedler × 0,1 je Tick × 96 Ticks auf der Terran-Heimat. */
    private const EMERGENCY = 480;

    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->playerId = PlayerId::generate();
        $this->homeId = PlanetId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($this->playerId, $this->homeId));
    }

    public function test_dead_home_with_stock_gets_50_free_settlers_after_96_ticks_and_not_before(): void
    {
        $this->killEveryone();

        $this->ticks(95);
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
        self::assertSame(95, $this->home()->getResettlementWaitTicks());

        $this->ticks(1);
        self::assertSame(50, $this->home()->getPopulation()->getTotal());
        self::assertSame(50, $this->home()->getPopulation()->getFree());
        self::assertSame(0, $this->home()->getResettlementWaitTicks());
        // Vorrat vom Start: kein Notvorrat obendrauf
        self::assertSame([1950, 1950], $this->waterAndFood());
    }

    public function test_dead_home_without_stock_and_suppliers_gets_emergency_load_and_can_build_up_again(): void
    {
        $this->setStock(ResourceType::WATER, 0);
        $this->setStock(ResourceType::FOOD, 0);
        $this->setStock(ResourceType::IRON_ORE, 0);
        $this->killEveryone();

        $this->ticks(95);
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
        self::assertSame([0, 0], $this->waterAndFood());

        $this->ticks(1);
        self::assertSame(50, $this->home()->getPopulation()->getTotal());
        self::assertSame([self::EMERGENCY, self::EMERGENCY], $this->waterAndFood());

        // T-271: Ohne Einwohner förderte die Mine nichts, das Eisen kommt erst mit den Siedlern.
        self::assertSame(0, $this->home()->getResourceAmount(ResourceType::IRON_ORE));
        $this->ticks(4);
        $bus = self::getContainer()->get(CommandBusInterface::class);
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $bus->dispatch(new BuildBuildingCommand($this->homeId, $type));
        }
        $lowest = PHP_INT_MAX;
        for ($i = 0; $i < 300; $i++) {
            $this->ticks(1);
            $lowest = min($lowest, $this->home()->getPopulation()->getTotal());
        }

        self::assertGreaterThanOrEqual(50, $lowest);
        $output = self::getContainer()->get(RenewableProductionConfig::class);
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $resource) {
            self::assertGreaterThan(
                0,
                $output->getOutputPerTick($this->home(), $resource, $this->now()),
                $resource->value,
            );
        }
    }

    /** @return iterable<string, array{int, int, array{int, int}}> */
    public static function oneGoodMissing(): iterable
    {
        yield 'only water left' => [1, 0, [1, self::EMERGENCY]];
        yield 'only food left' => [0, 1, [self::EMERGENCY, 1]];
    }

    /** @param array{int, int} $expected */
    #[DataProvider('oneGoodMissing')]
    public function test_emergency_load_covers_only_the_good_whose_stock_is_empty(int $water, int $food, array $expected): void
    {
        $this->setStock(ResourceType::WATER, $water);
        $this->setStock(ResourceType::FOOD, $food);
        $this->killEveryone();

        $this->ticks(96);

        self::assertSame(50, $this->home()->getPopulation()->getTotal());
        self::assertSame($expected, $this->waterAndFood());
    }

    public function test_output_without_stock_counts_as_supply(): void
    {
        // Direkt am Processor: über einen ganzen Tick wäre durch die Produktion schon Vorrat da
        $home = Planet::generatePlanet(PlanetId::generate());
        $home->markAsHome();
        $home->addBuilding($this->finished(BuildingType::HUB));
        $home->addBuilding($this->finished(BuildingType::WATER_RECLAIMER));
        $processor = new ResettlementProcessor(new PopulationConsumptionConfig(), new RenewableProductionConfig());

        for ($i = 0; $i < 96; $i++) {
            $processor->process($home, $this->now());
        }

        self::assertSame(50, $home->getPopulation()->getTotal());
        self::assertSame(0, $home->getResourceAmount(ResourceType::WATER));
        self::assertSame(self::EMERGENCY, $home->getResourceAmount(ResourceType::FOOD));
    }

    public function test_wait_starts_only_when_the_supplier_under_construction_is_finished(): void
    {
        $this->setStock(ResourceType::WATER, 0);
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::WATER_RECLAIMER))
            ->setFinishedAt($this->now()->modify(sprintf('+%d seconds', 101 * 900)));
        $this->killEveryone();

        $this->ticks(100);
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
        self::assertSame(0, $this->home()->getResettlementWaitTicks());

        $this->ticks(1);
        self::assertSame(1, $this->home()->getResettlementWaitTicks());
        $this->ticks(94);
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
        $this->ticks(1);
        self::assertSame(50, $this->home()->getPopulation()->getTotal());
    }

    public function test_supplier_under_construction_pauses_the_counter_without_resetting_it(): void
    {
        $this->setStock(ResourceType::FOOD, 0);
        $this->killEveryone();
        $this->ticks(40);

        $dome = Building::createNewBuilding(BuildingType::AGRI_DOME);
        $dome->setFinishedAt($this->now()->modify('+1 day'));
        $this->home()->addBuilding($dome, $this->now());
        $this->em->flush();
        $this->ticks(70);

        self::assertSame(40, $this->home()->getResettlementWaitTicks());
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
    }

    public function test_supplier_under_construction_does_not_pause_while_that_good_is_in_stock(): void
    {
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::WATER_RECLAIMER))
            ->setFinishedAt($this->now()->modify('+2 days'));
        $this->killEveryone();

        $this->ticks(96);

        self::assertSame(50, $this->home()->getPopulation()->getTotal());
    }

    public function test_counter_restarts_after_people_came_back(): void
    {
        $this->killEveryone();
        $this->ticks(60);
        (new StockLedger())->growPopulation($this->home(), 10);
        $this->em->flush();
        $this->ticks(1);
        self::assertSame(0, $this->home()->getResettlementWaitTicks());

        $this->killEveryone();
        $this->ticks(95);
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
        $this->ticks(1);
        self::assertSame(50, $this->home()->getPopulation()->getTotal());
    }

    public function test_dead_colony_gets_neither_settlers_nor_supply(): void
    {
        $colony = Planet::generatePlanet(PlanetId::generate());
        $this->em->find(Player::class, $this->playerId)->claimPlanet($colony);
        $this->em->persist($colony);
        $this->em->flush();
        $this->killEveryone();

        $this->ticks(96);

        $colony = $this->em->find(Planet::class, $colony->getId());
        self::assertSame(0, $colony->getPopulation()->getTotal());
        self::assertSame(0, $colony->getResourceAmount(ResourceType::WATER));
        self::assertSame(0, $colony->getResourceAmount(ResourceType::FOOD));
        // Gegenprobe: im selben Lauf wurde die Heimat neu besiedelt
        self::assertSame(50, $this->home()->getPopulation()->getTotal());
    }

    public function test_repeated_extinction_never_stacks_emergency_loads(): void
    {
        $this->setStock(ResourceType::WATER, 0);
        $this->setStock(ResourceType::FOOD, 0);
        $untouched = $this->otherStocks();
        $this->killEveryone();
        $this->ticks(96);
        self::assertSame([self::EMERGENCY, self::EMERGENCY], $this->waterAndFood());

        // Sofort wieder leer, der Notvorrat liegt noch da: nichts kommt dazu
        for ($i = 0; $i < 3; $i++) {
            $this->killEveryone();
            $this->ticks(96);
            self::assertSame(50, $this->home()->getPopulation()->getTotal());
            self::assertSame([self::EMERGENCY, self::EMERGENCY], $this->waterAndFood());
        }

        // Erst bei leerem Lager wieder genau eine Ladung
        $this->setStock(ResourceType::WATER, 0);
        $this->setStock(ResourceType::FOOD, 0);
        $this->killEveryone();
        $this->ticks(96);
        self::assertSame([self::EMERGENCY, self::EMERGENCY], $this->waterAndFood());
        self::assertSame($untouched, $this->otherStocks());
    }

    private function ticks(int $count): void
    {
        $time = self::getContainer()->get(TimeAdvanceService::class);
        for ($i = 0; $i < $count; $i++) {
            $time->advance($this->playerId, 900);
            // Query-Log leeren, sonst läuft der Speicher bei vielen Ticks voll
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
        }
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function now(): \DateTimeImmutable
    {
        return self::getContainer()->get(ClockInterface::class)->now();
    }

    private function killEveryone(): void
    {
        (new StockLedger())->killPopulation($this->home(), $this->home()->getPopulation()->getTotal());
        $this->em->flush();
        self::assertSame(0, $this->home()->getPopulation()->getTotal());
    }

    private function setStock(ResourceType $type, int $amount): void
    {
        $ledger = new StockLedger();
        $ledger->debit($this->home(), $type, $this->home()->getResourceAmount($type));
        $ledger->credit($this->home(), $type, $amount, $this->now());
        $this->em->flush();
    }

    /** @return array{int, int} */
    private function waterAndFood(): array
    {
        return [
            $this->home()->getResourceAmount(ResourceType::WATER),
            $this->home()->getResourceAmount(ResourceType::FOOD),
        ];
    }

    /** Alles außer Wasser, Nahrung und dem Eisen der Start-Mine. @return array<string, int> */
    private function otherStocks(): array
    {
        $stocks = [];
        foreach ([ResourceType::OXYGEN, ResourceType::COAL, ResourceType::COPPER_ORE, ResourceType::SILICON] as $type) {
            $stocks[$type->value] = $this->home()->getResourceAmount($type);
        }

        return $stocks;
    }

    private function finished(BuildingType $type): Building
    {
        $building = Building::createNewBuilding($type);
        $building->setFinishedAt($this->now());

        return $building;
    }
}
