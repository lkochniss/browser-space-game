<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\RemoveBuildOrderCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingAlreadyExistsException;
use App\Building\Exception\BuildingLockedException;
use App\Building\Exception\BuildingMaxLevelReachedException;
use App\Building\Exception\BuildingNotDemolishableException;
use App\Building\Exception\IndustrialComplexSiteException;
use App\Building\Exception\MineOnIndustrialWorldException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\Service\ResourceBuildingMap;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\IndustrialComplexRefusal;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\ConstructionCompletionService;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-340: Industriekomplex: Bauregeln, Ausschluss von Minen, Schutz des Raumhafens, letzte Eisenmine. */
final class IndustrialComplexTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Planet $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $player = new Player(PlayerId::generate());
        $this->planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::LARGE);
        $player->claimPlanet($this->planet);
        $this->planet->getPopulation()->grow(500);
        foreach (['iron_ore', 'coal', 'iron_bar', 'silicon'] as $resource) {
            $this->planet->ensureResource(ResourceType::from($resource))->setAmount(20_000);
        }
        $this->add(BuildingType::HUB);
        $this->em->persist($player);
        $this->em->persist($this->planet);
        foreach (['metallurgy', 'basic_mining', 'advanced_mining'] as $slug) {
            $this->em->persist(PlayerResearch::generate($player, $slug));
        }
        $this->em->flush();
    }

    public function test_it_costs_500_bars_200_silicon_30_people_and_6_slots(): void
    {
        $this->add(BuildingType::SPACEPORT);
        $before = $this->state();

        $this->build(BuildingType::INDUSTRIAL_COMPLEX);

        $after = $this->state();
        self::assertSame($before['iron_bar'] - 500, $after['iron_bar']);
        self::assertSame($before['silicon'] - 200, $after['silicon']);
        self::assertSame($before['iron_ore'], $after['iron_ore']);
        self::assertSame($before['free'] - 30, $after['free']);
        self::assertSame($before['slots'] + 6, $after['slots']);
        $this->assertRefused(BuildingAlreadyExistsException::class, fn () => $this->build(BuildingType::INDUSTRIAL_COMPLEX));
    }

    public function test_it_needs_metallurgy(): void
    {
        $this->add(BuildingType::SPACEPORT);
        $this->em->remove($this->em->getRepository(PlayerResearch::class)->findOneBy(['nodeSlug' => 'metallurgy']));
        $this->em->flush();

        $this->assertRefused(BuildingLockedException::class, fn () => $this->build(BuildingType::INDUSTRIAL_COMPLEX));
    }

    public function test_the_home_planet_is_refused(): void
    {
        $this->planet->markAsHome();

        $this->assertSiteRefused(IndustrialComplexRefusal::HOME_PLANET);
    }

    public function test_it_needs_a_finished_standing_spaceport(): void
    {
        $this->assertSiteRefused(IndustrialComplexRefusal::NEEDS_SPACEPORT);

        $port = $this->build(BuildingType::SPACEPORT);
        $this->assertSiteRefused(IndustrialComplexRefusal::NEEDS_SPACEPORT);

        $this->finishJobs();
        $this->demolish($port);
        $this->assertSiteRefused(IndustrialComplexRefusal::NEEDS_SPACEPORT);
    }

    /** @return iterable<string, array{BuildingType}> */
    public static function mines(): iterable
    {
        foreach (BuildingType::cases() as $type) {
            if ($type->isMine()) {
                yield $type->value => [$type];
            }
        }
    }

    #[DataProvider('mines')]
    public function test_any_mine_blocks_the_complex_and_the_complex_blocks_any_mine(BuildingType $mine): void
    {
        // T-362: Harz- und Tritiummine brauchen ein Vorkommen.
        foreach ([BuildingType::PLASTIC_RESIN_MINE->value => ResourceType::PLASTIC_RESIN, BuildingType::TRITIUM_MINE->value => ResourceType::TRITIUM_ORE] as $type => $resource) {
            if ($mine->value === $type) {
                self::getContainer()->get(\App\Resource\Service\StockLedger::class)->createDeposit($this->planet, $resource, 100);
            }
        }
        $this->add(BuildingType::SPACEPORT);
        $building = $this->add($mine);
        $this->assertSiteRefused(IndustrialComplexRefusal::HAS_MINES);

        $this->demolish($building);
        $this->assertSiteRefused(IndustrialComplexRefusal::HAS_MINES);

        $this->finishJobs();
        $complex = $this->build(BuildingType::INDUSTRIAL_COMPLEX);
        $this->assertRefused(MineOnIndustrialWorldException::class, fn () => $this->build($mine));

        $this->finishJobs();
        $this->assertRefused(MineOnIndustrialWorldException::class, fn () => $this->build($mine));

        $this->demolish($complex);
        $this->assertRefused(MineOnIndustrialWorldException::class, fn () => $this->build($mine));

        $this->finishJobs();
        self::assertSame($mine, $this->build($mine)->getType(), 'nach dem Abriss geht wieder eine Mine');
    }

    public function test_is_mine_covers_exactly_the_buildings_that_extract_a_deposit(): void
    {
        $extracting = [];
        foreach (ResourceType::cases() as $resource) {
            $extracting = [...$extracting, ...(new ResourceBuildingMap())->getBuildingsForResource($resource)];
        }

        self::assertEqualsCanonicalizing($extracting, array_keys(iterator_to_array(self::mines())));
    }

    public function test_the_spaceport_stays_as_long_as_the_complex_stands(): void
    {
        $port = $this->add(BuildingType::SPACEPORT);
        $complex = $this->build(BuildingType::INDUSTRIAL_COMPLEX);
        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($port));

        $this->finishJobs();
        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($port));

        $this->demolish($complex);
        $this->finishJobs();
        $this->demolish($port);
        self::assertTrue($port->isBeingDemolished());
    }

    /** T-365 */
    public function test_a_waiting_spaceport_demolition_blocks_the_complex_until_it_is_removed(): void
    {
        $port = $this->add(BuildingType::SPACEPORT);
        $this->build(BuildingType::HUB);
        $this->demolish($port);
        $order = $this->planet->getBuildOrders()[0];
        self::assertFalse($port->isBeingDemolished(), 'der Abriss wartet');

        $this->assertSiteRefused(IndustrialComplexRefusal::NEEDS_SPACEPORT);

        $this->bus->dispatch(new RemoveBuildOrderCommand($this->planet->getId(), $order->getId()));
        self::assertInstanceOf(BuildOrder::class, $this->build(BuildingType::INDUSTRIAL_COMPLEX));
    }

    /** T-365 */
    public function test_a_waiting_complex_keeps_the_spaceport(): void
    {
        $port = $this->add(BuildingType::SPACEPORT);
        $this->build(BuildingType::HUB);
        self::assertInstanceOf(BuildOrder::class, $this->build(BuildingType::INDUSTRIAL_COMPLEX));

        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($port));
        self::assertCount(1, $this->planet->getBuildOrders());
    }

    /** T-365 */
    public function test_a_waiting_spaceport_demolition_keeps_the_last_iron_mine(): void
    {
        $mine = $this->add(BuildingType::IRON_MINE);
        $port = $this->add(BuildingType::SPACEPORT);
        $this->build(BuildingType::HUB);
        $this->demolish($port);

        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($mine));
        self::assertCount(1, $this->planet->getBuildOrders());
    }

    public function test_cancelling_the_build_frees_the_planet_again(): void
    {
        $port = $this->add(BuildingType::SPACEPORT);
        $complex = $this->build(BuildingType::INDUSTRIAL_COMPLEX);

        $this->bus->dispatch(new CancelBuildCommand($this->planet->getId(), $complex->getId()));

        $this->build(BuildingType::IRON_MINE);
        $this->finishJobs();
        $this->demolish($port);
        self::assertTrue($port->isBeingDemolished());
    }

    public function test_the_last_iron_mine_of_a_colony_goes_only_with_a_finished_spaceport(): void
    {
        $mine = $this->add(BuildingType::IRON_MINE);
        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($mine));

        $this->build(BuildingType::SPACEPORT);
        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($mine));

        $this->finishJobs();
        $this->demolish($mine);
        $this->finishJobs();
        self::assertFalse($this->planet->hasMine());
    }

    public function test_the_last_iron_mine_at_home_stays(): void
    {
        $mine = $this->add(BuildingType::IRON_MINE);
        $this->planet->markAsHome();
        $this->em->flush();

        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($mine));
    }

    public function test_the_last_hub_stays_even_with_a_spaceport(): void
    {
        $this->add(BuildingType::SPACEPORT);
        $hub = $this->planet->getBuildings()->first();

        $this->assertRefused(BuildingNotDemolishableException::class, fn () => $this->demolish($hub));
    }

    public function test_it_can_be_upgraded_to_level_4_only(): void
    {
        $this->add(BuildingType::HUB);
        $this->planet->getPopulation()->grow(500);
        $this->add(BuildingType::SPACEPORT);
        $complex = $this->build(BuildingType::INDUSTRIAL_COMPLEX);
        for ($level = 1; $level <= 4; ++$level) {
            self::assertEqualsWithDelta(1 + 0.25 * ($level - 1), $this->planet->getIndustryMultiplier($this->clock->now()), 0.0001, 'im Bau gilt die alte Stufe');
            $this->finishJobs();
            self::assertEqualsWithDelta(1 + 0.25 * $level, $this->planet->getIndustryMultiplier($this->clock->now()), 0.0001);
            if ($level < 4) {
                $this->upgrade($complex);
            }
        }

        $this->assertRefused(BuildingMaxLevelReachedException::class, fn () => $this->upgrade($complex));
    }

    private function assertSiteRefused(IndustrialComplexRefusal $refusal): void
    {
        $e = $this->assertRefused(IndustrialComplexSiteException::class, fn () => $this->build(BuildingType::INDUSTRIAL_COMPLEX));
        self::assertSame($refusal, $e->refusal);
    }

    /**
     * @template T of DomainException
     *
     * @param class-string<T> $exception
     *
     * @return T
     */
    private function assertRefused(string $exception, callable $action): DomainException
    {
        $before = $this->state();
        try {
            $action();
        } catch (DomainException $e) {
            self::assertInstanceOf($exception, $e);
            self::assertSame($before, $this->state());

            return $e;
        }
        self::fail('expected ' . $exception);
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        $state = [
            'free' => $this->planet->getPopulation()->getFree(),
            'slots' => $this->planet->getBuildingSlotsUsed(),
            'buildings' => array_map(
                static fn (Building $b): array => [$b->getType()->value, $b->getLevel(), $b->isBeingDemolished()],
                $this->planet->getBuildings()->getValues(),
            ),
        ];
        foreach ($this->planet->getResources() as $resource) {
            $state[$resource->getType()->value] = $resource->getAmount();
        }

        return $state;
    }

    private function add(BuildingType $type): Building
    {
        $building = Building::createNewBuilding($type);
        $this->planet->addBuilding($building);
        $this->em->flush();

        return $building;
    }

    private function build(BuildingType $type): Building|BuildOrder
    {
        return $this->bus->dispatch(new BuildBuildingCommand($this->planet->getId(), $type));
    }

    private function upgrade(Building $building): void
    {
        $this->bus->dispatch(new UpgradeBuildingCommand($this->planet->getId(), $building->getId()));
    }

    private function demolish(Building $building): void
    {
        $this->bus->dispatch(new DemolishBuildingCommand($this->planet->getId(), $building->getId()));
    }

    private function finishJobs(): void
    {
        $this->clock->advanceSeconds(999_999);
        self::getContainer()->get(ConstructionCompletionService::class)->complete([$this->planet]);
        $this->em->flush();
    }
}
