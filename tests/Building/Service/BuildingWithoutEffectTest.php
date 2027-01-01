<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingWithoutEffectException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\BuildQueueStarter;
use App\Building\Service\UpgradeBuildingCommandService;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-362: Wirkungslose Gebäude werden weder gebaut noch ausgebaut. */
final class BuildingWithoutEffectTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(2000);
        $this->home->ensureResource(ResourceType::COAL)->setAmount(1000);
        $this->home->getPopulation()->grow(200);
        $this->em->flush();
    }

    /** @return iterable<string, array{BuildingType, bool}> */
    public static function blocked(): iterable
    {
        yield 'resin mine without deposit' => [BuildingType::PLASTIC_RESIN_MINE, true];
        yield 'tritium mine without deposit' => [BuildingType::TRITIUM_MINE, true];
        foreach ([BuildingType::TEMPLE, BuildingType::PLANETARY_SHIELD, BuildingType::DEFENSE_TURRET, BuildingType::SENSOR_ARRAY, BuildingType::AA_BATTERY] as $type) {
            yield $type->value => [$type, false];
        }
    }

    #[DataProvider('blocked')]
    public function test_build_and_upgrade_are_refused_and_the_old_building_can_be_demolished(BuildingType $type, bool $noDeposit): void
    {
        $build = self::getContainer()->get(BuildBuildingCommandService::class);
        $upgrade = self::getContainer()->get(UpgradeBuildingCommandService::class);
        $before = $this->snapshot();

        $blocker = $build->findBlocker($this->home, $type);
        self::assertInstanceOf(BuildingWithoutEffectException::class, $blocker);
        self::assertSame($noDeposit, $blocker->noDeposit);
        // Der Weg des Gouverneurs
        $this->assertRefused(fn () => $build->buildAt($this->home, $type, null, $this->clock->now()));
        $this->assertRefused(fn () => $this->bus->dispatch(new BuildBuildingCommand($this->home->getId(), $type)));
        self::assertSame($before, $this->snapshot());

        $building = $this->existing($type);
        $before = $this->snapshot();
        $this->assertRefused(fn () => $upgrade->upgradeAt($this->home, $building, null, $this->clock->now()));
        $this->assertRefused(fn () => $this->bus->dispatch(new UpgradeBuildingCommand($this->home->getId(), $building->getId())));
        self::assertSame($before, $this->snapshot());

        $this->bus->dispatch(new DemolishBuildingCommand($this->home->getId(), $building->getId()));
        self::assertTrue($building->isBeingDemolished());
    }

    public function test_a_resin_mine_is_built_on_a_deposit_and_refused_once_it_is_exhausted(): void
    {
        self::getContainer()->get(StockLedger::class)->createDeposit($this->home, ResourceType::PLASTIC_RESIN, 100);
        $this->em->flush();
        $service = self::getContainer()->get(BuildBuildingCommandService::class);
        self::assertNull($service->findBlocker($this->home, BuildingType::PLASTIC_RESIN_MINE));
        self::assertInstanceOf(Building::class, $this->bus->dispatch(new BuildBuildingCommand($this->home->getId(), BuildingType::PLASTIC_RESIN_MINE)));

        foreach ($this->home->getResourceDeposits() as $deposit) {
            if ($deposit->getResourceType() === ResourceType::PLASTIC_RESIN) {
                $deposit->setAmount(0);
            }
        }

        self::assertInstanceOf(BuildingWithoutEffectException::class, $service->findBlocker($this->home, BuildingType::PLASTIC_RESIN_MINE));
    }

    /** Aufträge aus einem alten Spielstand. */
    public function test_waiting_orders_without_effect_are_dropped_and_refunded(): void
    {
        $mine = $this->existing(BuildingType::TRITIUM_MINE);
        $now = $this->clock->now();
        $this->home->addBuildOrder(new BuildOrder(BuildingId::generate(), $this->home, BuildJob::BUILD, BuildingType::TEMPLE, 1, $now, ['iron_ore' => 150]));
        $this->home->addBuildOrder(new BuildOrder(BuildingId::generate(), $this->home, BuildJob::UPGRADE, BuildingType::TRITIUM_MINE, 2, $now, ['iron_ore' => 150], $mine->getId()));
        // Platz im Lager, sonst verfiele die Erstattung.
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(500);
        $this->em->flush();
        $iron = $this->home->getResourceAmount(ResourceType::IRON_ORE);

        self::getContainer()->get(BuildQueueStarter::class)->startWaiting($this->home, $now);

        self::assertSame([], $this->home->getBuildOrders());
        self::assertSame($iron + 300, $this->home->getResourceAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->home->hasBuildingOfType(BuildingType::TEMPLE));
        self::assertSame(1, $mine->getLevel());
    }

    public function test_every_building_type_has_its_own_sentence(): void
    {
        foreach (BuildingType::cases() as $type) {
            // Ein neuer Typ ohne Satz wirft hier UnhandledMatchError.
            self::assertStringEndsWith('.', $type->getDescription(), $type->value);
        }
    }

    private function existing(BuildingType $type): Building
    {
        $building = Building::createNewBuilding($type);
        $building->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->home->addBuilding($building);
        $this->em->flush();

        return $building;
    }

    private function assertRefused(callable $action): void
    {
        try {
            $action();
            self::fail('Expected a refusal');
        } catch (BuildingWithoutEffectException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @return list<int> */
    private function snapshot(): array
    {
        return [
            $this->home->getResourceAmount(ResourceType::IRON_ORE),
            $this->home->getResourceAmount(ResourceType::COAL),
            $this->home->getPopulation()->getFree(),
            $this->home->getBuildings()->count(),
            count($this->home->getBuildOrders()),
        ];
    }
}
