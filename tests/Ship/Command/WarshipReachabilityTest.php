<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\PlayerResearchRepository;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\ValueObject\ShipClass;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\ConstructionCompletionService;
use DateInterval;
use DateTimeImmutable;

/**
 * T-398: Jede Klasse ist baubar. Werft, Lager, HQ und Wohnraum entstehen nur über die echten Bauaktionen, und jede
 * Kosten (Ausbau wie Schiff) müssen vorher über den StockLedger in das Lager passen. Rohstoffe kommen von außen,
 * nichts wird über die Lagergrenze gesetzt. Mk I und II auf der Heimat, Mk III auf einer riesigen Kolonie.
 */
final class WarshipReachabilityTest extends IntegrationTestCase
{
    private Player $player;
    private Planet $planet;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->planet = $this->player->getPlanets()->first();
        $known = self::getContainer()->get(PlayerResearchRepository::class);
        $slugs = ['shipbuilding'];
        foreach (ShipClass::cases() as $class) {
            $slugs[] = $class->getRequiredResearchSlug();
        }
        foreach (array_unique(array_filter($slugs)) as $slug) {
            if ($known->findOneByPlayerAndSlug($this->player, $slug) === null) {
                $this->em->persist(PlayerResearch::generate($this->player, $slug, 1));
            }
        }
        $this->em->flush();
    }

    public function test_mk1_and_mk2_of_every_class_fit_the_expanded_home_planet(): void
    {
        self::assertTrue($this->planet->isHomePlanet());
        $hub = $this->of(BuildingType::HUB)[0];
        $hq = $this->of(BuildingType::HQ)[0];

        $this->grow([[$hq, 9], [$hub, 11]], bulkDepots: 10, depotLevel: 9);
        $this->climb([[$this->build(BuildingType::SHIPYARD), 8]]);
        $this->swapToWarehouse(array_fill(0, 5, 9));

        $this->assertBuilds(array_filter(ShipClass::cases(), static fn (ShipClass $c): bool => $c->getTier() < 3));
    }

    public function test_mk3_of_every_class_fits_an_expanded_huge_colony(): void
    {
        $colony = Planet::generatePlanet(PlanetId::generate(), PlanetType::BARREN, PlanetSize::HUGE);
        $colony->setOrbit(9);
        $this->planet->getSolarSystem()->addPlanet($colony);
        $this->player->claimPlanet($colony);
        $hq = Building::createNewBuilding(BuildingType::HQ);
        $colony->addBuilding($hq);
        $this->em->persist($colony);
        $this->em->flush();
        $this->planet = $colony;
        $this->settle();

        $hubs = [$this->build(BuildingType::HUB), $this->build(BuildingType::HUB)];
        $this->grow([[$hq, 11], [$hubs[0], 12], [$hubs[1], 12]], bulkDepots: 21, depotLevel: 12, firstPass: 11);
        $this->climb([[$this->build(BuildingType::SHIPYARD), 8]]);
        // Zwei Lagerhäuser brauchen den größten Schüttgutspeicher, die anderen kommen mit einem kleineren aus.
        $this->swapToWarehouse([12, 12]);
        $this->swapToWarehouse(array_fill(0, 10, 11));

        $this->assertBuilds(array_filter(ShipClass::cases(), static fn (ShipClass $c): bool => $c->getTier() === 3));
    }

    /**
     * HQ, Wohnraum und Schüttgut-Depots, immer der billigste Schritt zuerst.
     *
     * @param list<array{Building, int}> $targets
     */
    private function grow(array $targets, int $bulkDepots, int $depotLevel, ?int $firstPass = null): void
    {
        $depots = [];
        foreach ([$firstPass ?? $depotLevel, $depotLevel] as $level) {
            while (true) {
                if (count($depots) < $bulkDepots && $this->planet->getBuildingSlotsUsed() + 2 <= $this->planet->getEffectiveBuildingSlotCap($this->now())) {
                    $depots[] = $this->build(BuildingType::DEPOT, StorageKind::BULK);
                    continue;
                }
                $pending = array_filter(
                    [...$targets, ...array_map(static fn (Building $d): array => [$d, $level], $depots)],
                    static fn (array $t): bool => $t[0]->getLevel() < $t[1],
                );
                if ($pending === []) {
                    break;
                }
                usort($pending, fn (array $a, array $b): int => $this->nextVolume($a[0]) <=> $this->nextVolume($b[0]));
                $this->upgrade($pending[0][0]);
            }
        }
        self::assertCount($bulkDepots, $depots);
    }

    /** @param list<array{Building, int}> $targets */
    private function climb(array $targets): void
    {
        foreach ($targets as [$building, $level]) {
            while ($building->getLevel() < $level) {
                $this->upgrade($building);
            }
        }
    }

    /**
     * Reißt je Eintrag ein Schüttgut-Depot ab und baut an seiner Stelle ein Lagerhaus-Depot dieser Stufe.
     *
     * @param list<int> $levels
     */
    private function swapToWarehouse(array $levels): void
    {
        foreach ($levels as $level) {
            $bulk = array_values(array_filter(
                $this->of(BuildingType::DEPOT),
                static fn (Building $d): bool => $d->getStorageKinds()[0] === StorageKind::BULK,
            ))[0];
            $this->emptyStorage();
            $this->dispatch(new DemolishBuildingCommand($this->planet->getId(), $bulk->getId()));
            $this->settle();
            $depot = $this->build(BuildingType::DEPOT, StorageKind::WAREHOUSE);
            while ($depot->getLevel() < $level) {
                $this->upgrade($depot, StorageKind::WAREHOUSE);
            }
        }
    }

    /** @param array<ShipClass> $classes */
    private function assertBuilds(array $classes): void
    {
        self::assertNotEmpty($classes);
        foreach ($classes as $class) {
            $this->em->persist(new Crew(CrewId::generate(), $this->player, CrewType::CAPTAIN, CrewStatus::IDLE));
            $this->em->flush();
            $this->supply((new ShipBlueprintRegistry())->get($class)->buildCost, $class->value);
            $this->settle();

            $ship = $this->dispatch(new BuildShipCommand(planetId: $this->planet->getId(), shipClass: $class));

            self::assertInstanceOf(Ship::class, $ship);
            self::assertSame($class, $ship->getShipClass());
            // Jede Klasse für sich: die Besatzung des vorigen Schiffs zählt nicht mit.
            self::getContainer()->get(StockLedger::class)->releasePopulation($this->planet, $ship->getPopulationBound());
        }
    }

    private function build(BuildingType $type, ?StorageKind $kind = null): Building
    {
        $this->supply((new BuildingCostConfig())->getCost($type)->resources, $type->value);
        $building = $this->dispatch(new BuildBuildingCommand($this->planet->getId(), $type, $kind));
        self::assertInstanceOf(Building::class, $building);
        $this->settle();

        return $building;
    }

    private function upgrade(Building $building, ?StorageKind $kind = null): void
    {
        $type = $building->getType();
        $kind ??= $type === BuildingType::DEPOT ? StorageKind::BULK : null;
        $level = $building->getLevel();
        $this->supply((new BuildingCostConfig())->getCost($type, $level)->resources, $type->value . ' ' . ($level + 1));
        $this->dispatch(new UpgradeBuildingCommand($this->planet->getId(), $building->getId(), $kind));
        self::assertSame($level + 1, $building->getLevel());
        $this->settle();
    }

    private function nextVolume(Building $building): float
    {
        $volume = 0.0;
        foreach ((new BuildingCostConfig())->getCost($building->getType(), $building->getLevel())->resources as $resource => $amount) {
            $volume += $amount * ResourceVolumeConfig::getMultiForResource(ResourceType::from($resource));
        }

        return $volume;
    }

    /**
     * Lager leeren, Schüttgut auf die Kosten aufteilen und alles liefern. Was nicht passt, lässt den Test scheitern.
     *
     * @param array<string, int> $cost
     */
    private function supply(array $cost, string $what): void
    {
        $this->emptyStorage();
        $capacity = $this->planet->getStorageVolumeCapacity(StorageKind::BULK, $this->now());
        $shares = [];
        foreach ($cost as $resource => $amount) {
            $type = ResourceType::from($resource);
            if ($type->getStorageKind() === StorageKind::BULK) {
                $shares[$resource] = (int) ceil($amount * ResourceVolumeConfig::getMultiForResource($type) * 100 / $capacity);
            }
        }
        if ($shares !== []) {
            self::assertLessThanOrEqual(100, array_sum($shares), sprintf('%s: Schüttgut passt nicht in %d m³', $what, $capacity));
            $shares[array_key_first($shares)] += 100 - array_sum($shares);
            $this->planet->setBulkShares($shares);
        }
        $ledger = self::getContainer()->get(StockLedger::class);
        foreach ($cost as $resource => $amount) {
            self::assertSame(
                $amount,
                $ledger->credit($this->planet, ResourceType::from($resource), $amount, $this->now()),
                sprintf('%s: %s passt nicht ins Lager', $what, $resource),
            );
        }
        $this->em->flush();
    }

    private function emptyStorage(): void
    {
        foreach ($this->planet->getResources() as $stock) {
            $stock->setAmount(0);
        }
        $this->em->flush();
    }

    /** Bauzeit abwarten, Einwohner wachsen bis zur Grenze nach. */
    private function settle(): void
    {
        self::getContainer()->get(AdjustableClock::class)->advance(new DateInterval('P400D'));
        self::getContainer()->get(ConstructionCompletionService::class)->complete([$this->planet]);
        $this->planet->recalculatePopulationCap($this->now());
        $this->planet->getPopulation()->grow(100_000);
        $this->em->flush();
    }

    /** @return list<Building> */
    private function of(BuildingType $type): array
    {
        return array_values(array_filter(
            $this->planet->getBuildings()->toArray(),
            static fn (Building $b): bool => $b->getType() === $type,
        ));
    }

    private function now(): DateTimeImmutable
    {
        return self::getContainer()->get(AdjustableClock::class)->now();
    }

    private function dispatch(object $command): mixed
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }
}
