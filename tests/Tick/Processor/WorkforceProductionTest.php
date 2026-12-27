<?php

declare(strict_types=1);

namespace App\Tests\Tick\Processor;

use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\Workforce;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Model\ResourceDeposit;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Processor\RecyclingProcessor;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** T-271: Fehlen Arbeiter, sinken Förderung und Verarbeitung anteilig; Versorger und Strom laufen voll. */
final class WorkforceProductionTest extends KernelTestCase
{
    private const START = 1_893_456_000;

    /** @return iterable<string, array{float, int, int}> Anteil des Bedarfs, Erz und Barren in 4 Ticks */
    public static function staffing(): iterable
    {
        // Bedarf 30: Eisenhütte und Wasseraufbereiter je 10, die Minen je 5.
        yield 'nobody' => [0.0, 0, 0];
        yield 'half' => [0.5, 30, 6];
        yield 'full' => [1.0, 60, 12];
        yield 'more than needed' => [2.0, 60, 12];
    }

    #[DataProvider('staffing')]
    public function test_mining_and_refining_follow_the_workforce(float $share, int $ore, int $bars): void
    {
        $planet = $this->planet([BuildingType::IRON_MINE, BuildingType::IRON_SMELTER, BuildingType::WATER_RECLAIMER, BuildingType::COAL_MINE]);
        $this->staff($planet, $share);
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1_000));
        $planet->ensureResource(ResourceType::COAL)->setAmount(100);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(100);

        $this->run4(ResourceProductionProcessor::class, $planet);
        self::assertSame(1_000 - $ore, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(100 + $ore, $planet->getResourceAmount(ResourceType::IRON_ORE));

        $this->run4(RefinementProductionProcessor::class, $planet);
        self::assertSame($bars, $planet->getResourceAmount(ResourceType::IRON_BAR));
        self::assertSame(100 - $bars, $planet->getResourceAmount(ResourceType::COAL));
        self::assertSame(100 + $ore - 2 * $bars, $planet->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** Eine Anlage mit 1 Einheit je Tick darf bei halber Quote nicht stehen bleiben. */
    public function test_small_refinery_works_every_second_tick_at_half_workforce(): void
    {
        $planet = $this->planet([BuildingType::TITANIUM_REFINERY, BuildingType::COAL_MINE]);
        $this->staff($planet, 0.5);
        $planet->ensureResource(ResourceType::TITANIUM_ORE)->setAmount(100);
        $planet->ensureResource(ResourceType::COAL)->setAmount(100);

        $this->run4(RefinementProductionProcessor::class, $planet);

        self::assertSame(2, $planet->getResourceAmount(ResourceType::TITANIUM_BAR));
        self::assertSame(96, $planet->getResourceAmount(ResourceType::TITANIUM_ORE));
    }

    public function test_recycling_follows_the_workforce(): void
    {
        $planet = $this->planet([BuildingType::RECYCLING_PLANT]);
        $this->staff($planet, 0.5);
        $planet->ensureResource(ResourceType::DEBRIS_LOW)->setAmount(100);

        $this->run4(RecyclingProcessor::class, $planet);

        self::assertSame(96, $planet->getResourceAmount(ResourceType::DEBRIS_LOW));
    }

    public function test_suppliers_and_power_run_without_people(): void
    {
        $planet = $this->planet([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR]);
        self::assertSame(0, $planet->getPopulation()->getTotal());

        $this->run4(RenewableProductionProcessor::class, $planet);

        self::assertSame(40, $planet->getResourceAmount(ResourceType::WATER));
        self::assertSame(48, $planet->getResourceAmount(ResourceType::FOOD));
        self::assertSame(24, $planet->getResourceAmount(ResourceType::OXYGEN));
        self::assertSame(300, $planet->getPowerProduced(new DateTimeImmutable('@' . self::START)));
    }

    /** Hunger senkt `assigned`, Wachstum bringt es nie zurück: gezählt wird deshalb die Gesamtzahl. */
    public function test_output_recovers_on_its_own_when_the_population_regrows(): void
    {
        $planet = $this->planet([BuildingType::IRON_MINE, BuildingType::IRON_SMELTER]);
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount(ResourceType::IRON_ORE, 1_000));
        $demand = (new Workforce())->demandOf($planet);
        $planet->getPopulation()->grow($demand);
        $planet->getPopulation()->assign($demand);
        $planet->getPopulation()->kill($demand);
        $this->run4(ResourceProductionProcessor::class, $planet);
        self::assertSame(0, $planet->getResourceAmount(ResourceType::IRON_ORE));

        $planet->getPopulation()->grow($demand);

        self::assertSame(0, $planet->getPopulation()->getAssigned());
        $this->run4(ResourceProductionProcessor::class, $planet);
        self::assertSame(60, $planet->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** Startplanet: Hauptquartier und Start-Mine Stufe 5 sind geschenkt und binden niemanden. */
    public function test_a_healthy_home_with_a_lab_stays_at_full_output(): void
    {
        $home = $this->home();
        self::assertSame([0, 0.0], $this->demandAndRatio($home), 'ohne Einwohner steht auch die geschenkte Mine');
        $home->getPopulation()->grow(50);
        self::assertSame([0, 1.0], $this->demandAndRatio($home));

        $this->pay($home, BuildingType::RESEARCH_LAB);

        self::assertSame([15, 1.0], $this->demandAndRatio($home));
        self::assertSame(35, $home->getPopulation()->getFree());
    }

    public function test_a_fully_bound_home_stays_at_full_output_until_it_loses_people(): void
    {
        $home = $this->home();
        $home->getPopulation()->grow(50);
        for ($i = 0; $i < 10; ++$i) {
            $this->pay($home, BuildingType::COAL_MINE);
        }
        self::assertSame(0, $home->getPopulation()->getFree());
        self::assertSame([50, 1.0], $this->demandAndRatio($home));

        // Ausbau der Start-Mine: nur die bezahlte sechste Stufe zählt.
        $home->getPopulation()->grow(5);
        $mine = $home->getBuildings()->filter(static fn (Building $b): bool => $b->getType() === BuildingType::IRON_MINE)->first();
        $mine->raiseLevel();
        $mine->recordPaidLevel();
        $home->getPopulation()->assign(5);
        self::assertSame([55, 1.0], $this->demandAndRatio($home));

        $home->getPopulation()->kill(11);
        self::assertSame([55, 0.8], $this->demandAndRatio($home));
    }

    /** Vor T-261 fehlt `paidLevels`: nur das Hauptquartier und fünf Stufen einer Eisenmine gelten als geschenkt. */
    public function test_a_home_from_an_old_save_counts_everything_but_the_gifts(): void
    {
        $home = $this->home();
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, 2));
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 2));
        $home->getPopulation()->grow(40);
        $home->getPopulation()->assign(40);

        self::assertSame([40, 1.0], $this->demandAndRatio($home));
    }

    /** Ein Neubau braucht noch niemanden, ein Ausbau so viele wie die alte Stufe, ein Abriss niemanden. */
    public function test_demand_counts_effective_levels(): void
    {
        $now = new DateTimeImmutable('@' . self::START);
        $planet = $this->planet([]);
        $mine = new Building(BuildingId::generate(), BuildingType::IRON_MINE, 3);
        $planet->addBuilding($mine);
        $workforce = new Workforce();
        self::assertSame(15, $workforce->demandOf($planet, $now));

        $mine->setFinishedAt($now->modify('+1 hour'));
        self::assertSame(10, $workforce->demandOf($planet, $now));
        $mine->setLevel(1);
        self::assertSame([0, 1.0], [$workforce->demandOf($planet, $now), $workforce->ratioOf($planet, $now)]);

        $mine->setFinishedAt(null);
        $mine->startDemolition($now->modify('+1 hour'));
        self::assertSame(0, $workforce->demandOf($planet, $now));
    }

    public function test_every_building_type_has_a_worker_demand(): void
    {
        $costs = new BuildingCostConfig();
        foreach (BuildingType::cases() as $type) {
            $sum = 0;
            foreach ([0, 1, 2] as $level) {
                $sum += $costs->getCost($type, $level)->populationCost;
            }
            self::assertSame([0, $sum], [$costs->getWorkers($type, 0), $costs->getWorkers($type, 3)], $type->value);
        }
    }

    private function home(): Planet
    {
        $home = $this->planet([BuildingType::HQ]);
        $home->markAsHome();
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::IRON_MINE, 5));

        return $home;
    }

    /** Baut wie im Spiel: bezahlt und mit gebundenen Einwohnern. */
    private function pay(Planet $planet, BuildingType $type): void
    {
        $building = new Building(BuildingId::generate(), $type, 1);
        $building->recordPaidLevel();
        $planet->addBuilding($building);
        $planet->getPopulation()->assign((new BuildingCostConfig())->getCost($type)->populationCost);
    }

    /** @return array{int, float} */
    private function demandAndRatio(Planet $planet): array
    {
        return [(new Workforce())->demandOf($planet), (new Workforce())->ratioOf($planet)];
    }

    /** @param list<BuildingType> $types Stufe 1, dazu ein HUB für den Strom, der niemanden braucht */
    private function planet(array $types): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 10));
        foreach ($types as $type) {
            $planet->addBuilding(new Building(BuildingId::generate(), $type, 1));
        }

        return $planet;
    }

    private function staff(Planet $planet, float $share): void
    {
        $workers = (new Workforce())->demandOf($planet) * $share;
        self::assertSame((float) (int) $workers, $workers, 'Bedarf teilbar');
        $planet->getPopulation()->grow((int) $workers);
    }

    /** @param class-string $processor */
    private function run4(string $processor, Planet $planet): void
    {
        for ($tick = 0; $tick < 4; ++$tick) {
            self::getContainer()->get($processor)->process($planet, new DateTimeImmutable('@' . (self::START + $tick * 900)));
        }
    }
}
