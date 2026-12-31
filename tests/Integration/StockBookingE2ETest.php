<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\AdjustableClock;
use App\Common\Service\Randomizer;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StockOverflow;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Planet\BulkShares;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-213: Die Buchungsregeln über CommandBus und Ticks, ab dem echten Spielstart.
 * Alles wird vor dem Prüfen neu aus der DB geladen.
 */
final class StockBookingE2ETest extends IntegrationTestCase
{
    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        // Immer das Minimum, damit das Recycling vorhersagbar ist. Vor dem ersten Zugriff ersetzen.
        self::getContainer()->set(Randomizer::class, new class extends Randomizer {
            public function intBetween(int $min, int $max): int
            {
                return $min;
            }
        });
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = PlayerId::generate();
        $this->homeId = PlanetId::generate();
        $this->dispatch(new ClaimStartPlanetCommand($this->playerId, $this->homeId));
    }

    public function test_unloading_resources_on_a_full_planet_leaves_the_rest_on_board(): void
    {
        $shipId = $this->buildShip(ShipType::TRANSPORT_SMALL);
        $this->dispatch(new LoadCargoCommand($shipId, [ResourceType::IRON_ORE->value => 20]));
        $this->fillStorageLeaving($this->homeId, 10);
        $ironBefore = $this->amount($this->homeId, ResourceType::IRON_ORE);
        $this->ledger()->pullOverflow();

        $this->dispatch(new UnloadCargoCommand($shipId, [ResourceType::IRON_ORE->value => 20]));

        // T-357: 10 m³ frei, Erz braucht 2 m³: 5 passen, 15 bleiben an Bord.
        self::assertSame([], $this->overflowOf($this->homeId));
        $this->em->clear();
        self::assertSame($ironBefore + 5, $this->amount($this->homeId, ResourceType::IRON_ORE));
        self::assertSame(15, $this->ship($shipId)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(0, $this->planet($this->homeId)->getStorageVolumeFree(StorageKind::BULK, $this->now()));
    }

    /**
     * @return iterable<string, array{int, int}> freie Plätze für Eisenbarren, verfallene Barren
     */
    public static function warehouseRoom(): iterable
    {
        yield 'room for a part' => [5, 15];
        yield 'completely full' => [0, 20];
    }

    /** T-237: Anders als Schüttgut bleibt Ware nicht an Bord, der Überschuss verfällt mit Hinweis. */
    #[DataProvider('warehouseRoom')]
    public function test_unloading_goods_on_a_full_planet_discards_the_rest_with_a_notice(int $room, int $lost): void
    {
        $shipId = $this->buildShip(ShipType::TRANSPORT_SMALL);
        $this->planet($this->homeId)->ensureResource(ResourceType::IRON_BAR)->setAmount(20);
        $this->em->flush();
        $this->dispatch(new LoadCargoCommand($shipId, [ResourceType::IRON_BAR->value => 20]));

        $home = $this->planet($this->homeId);
        self::assertTrue($home->hasSpaceport($this->now()));
        $stock = $home->ensureResource(ResourceType::IRON_BAR);
        $stock->setAmount($stock->getAmount() + $home->physicalRoom(ResourceType::IRON_BAR, $this->now()) - $room);
        $this->em->flush();
        self::assertSame($room, $home->physicalRoom(ResourceType::IRON_BAR, $this->now()));
        $full = $stock->getAmount() + $room;
        $this->ledger()->pullOverflow();

        $this->dispatch(new UnloadCargoCommand($shipId, [ResourceType::IRON_BAR->value => 20]));

        self::assertSame([ResourceType::IRON_BAR->value . ':' . $lost], $this->overflowOf($this->homeId));
        $this->em->clear();
        self::assertSame($full, $this->amount($this->homeId, ResourceType::IRON_BAR));
        self::assertSame(0, $this->ship($shipId)->getCargo()->getResource(ResourceType::IRON_BAR));
    }

    /**
     * @return iterable<string, array{int, ?int, int}> Bevölkerung am Ziel, freies Schüttgutlager, Ankünfte
     */
    public static function fullTargets(): iterable
    {
        yield 'population cap' => [95, null, 5];
        // T-257: Menschen belegen kein Lager
        yield 'full storage' => [0, 0, 10];
        yield 'nothing fits' => [100, null, 0];
    }

    #[DataProvider('fullTargets')]
    public function test_people_without_room_stay_aboard_and_bound_at_home(int $population, ?int $free, int $arrive): void
    {
        $shipId = $this->buildShip(ShipType::TRANSPORT_SMALL);
        $this->dispatch(new LoadCargoCommand($shipId, popCount: 10));
        $targetId = $this->colony($population);
        $this->moveShip($shipId, $targetId);
        if ($free !== null) {
            $this->fillStorageLeaving($targetId, $free);
        }
        [$total, $assigned] = $this->population($this->homeId);
        $targetBefore = $this->population($targetId)[0];

        $this->dispatch(new UnloadCargoCommand($shipId, popCount: 10));
        $this->em->clear();

        self::assertSame($targetBefore + $arrive, $this->population($targetId)[0]);
        self::assertSame([$total - $arrive, $assigned - $arrive], $this->population($this->homeId));
        self::assertSame(10 - $arrive, $this->ship($shipId)->getCargo()->getPopCount());

        // Die Gebliebenen lassen sich zu Hause wieder absetzen, ohne Verlust oder Doppelung.
        if ($arrive < 10) {
            $this->moveShip($shipId, $this->homeId);
            [$total, $assigned] = $this->population($this->homeId);
            $this->dispatch(new UnloadCargoCommand($shipId, popCount: 10 - $arrive));
            $this->em->clear();
            self::assertSame([$total, $assigned - (10 - $arrive)], $this->population($this->homeId));
            self::assertSame(0, $this->ship($shipId)->getCargo()->getPopCount());
        }
    }

    public function test_unloading_at_a_full_home_frees_the_passengers_without_adding_people(): void
    {
        $shipId = $this->buildShip(ShipType::TRANSPORT_SMALL);
        [$total, $assigned] = $this->population($this->homeId);
        $this->dispatch(new LoadCargoCommand($shipId, popCount: 10));
        self::assertSame([$total, $assigned + 10], $this->population($this->homeId));
        $this->fillStorageLeaving($this->homeId, 0);

        $this->dispatch(new UnloadCargoCommand($shipId, popCount: 10));
        $this->em->clear();

        self::assertSame([$total, $assigned], $this->population($this->homeId));
        self::assertSame(0, $this->ship($shipId)->getCargo()->getPopCount());
    }

    /**
     * @return iterable<string, array{int, int}> freies Volumen, erstattetes Eisenerz
     */
    public static function refundRoom(): iterable
    {
        yield 'room for a part' => [10, 5];
        yield 'completely full' => [0, 0];
    }

    #[DataProvider('refundRoom')]
    public function test_refund_of_a_cancelled_build_stops_at_the_storage_limit(int $free, int $refunded): void
    {
        $assigned = $this->population($this->homeId)[1];
        $building = $this->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::WATER_RECLAIMER));
        $this->fillStorageLeaving($this->homeId, $free);
        $iron = $this->amount($this->homeId, ResourceType::IRON_ORE);
        $this->ledger()->pullOverflow();

        $this->dispatch(new CancelBuildCommand($this->homeId, $building->getId()));

        // Kosten 100 Eisenerz, erstattet werden 50.
        self::assertSame([ResourceType::IRON_ORE->value . ':' . (50 - $refunded)], $this->overflowOf($this->homeId));
        $this->em->clear();
        self::assertSame($iron + $refunded, $this->amount($this->homeId, ResourceType::IRON_ORE));
        self::assertSame($assigned, $this->population($this->homeId)[1]);
    }

    public function test_recycling_on_a_full_planet_only_fills_the_room_the_debris_leaves(): void
    {
        // Mit dem Minimum-Zufall wird jeder DEBRIS_LOW zu 5 Eisenerz (10 m³).
        $colonyId = $this->colony(50);
        $colony = $this->planet($colonyId);
        $plant = Building::createNewBuilding(BuildingType::RECYCLING_PLANT);
        $plant->setFinishedAt(new DateTimeImmutable('2030-01-01 00:00:00'));
        $colony->addBuilding($plant);
        $colony->ensureResource(ResourceType::DEBRIS_LOW)->setAmount(6);
        $this->em->flush();
        $this->fillStorageLeaving($colonyId, 0);
        $capacity = $this->planet($colonyId)->getStorageVolumeCapacity(StorageKind::BULK, $this->now());
        $this->ledger()->pullOverflow();

        $this->advance(900);

        // 2 Trümmer weg = 2 m³ frei = 1 Eisenerz, die übrigen 9 verfallen.
        self::assertContains(ResourceType::IRON_ORE->value . ':9', $this->overflowOf($colonyId));
        $this->em->clear();
        self::assertSame(4, $this->amount($colonyId, ResourceType::DEBRIS_LOW));
        self::assertSame(1, $this->amount($colonyId, ResourceType::IRON_ORE));
        self::assertLessThanOrEqual($capacity, $this->planet($colonyId)->getStorageVolumeUsed(StorageKind::BULK));
    }

    /** T-287: Am Liegeplatz fehlt alles, trotzdem lebt das Schiff weiter und verbraucht nichts. */
    public function test_a_ship_in_a_port_without_supplies_loses_nobody(): void
    {
        $shipId = $this->buildShip(ShipType::TRANSPORT_SMALL);
        $this->dispatch(new LoadCargoCommand($shipId, popCount: 5));
        $berthId = $this->colony(0, oxygen: 0);
        $this->moveShip($shipId, $berthId);
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $resource) {
            $this->ledger()->debit($this->planet($berthId), $resource, $this->amount($berthId, $resource));
        }
        $this->ledger()->drainTank($this->ship($shipId), 48);
        $this->em->flush();
        $assigned = $this->population($this->homeId)[1];

        $this->advance(86_400);
        $this->em->clear();

        self::assertSame((string) $berthId, (string) $this->ship($shipId)->getPlanet()?->getId());
        self::assertSame(5, $this->ship($shipId)->getCargo()->getPopCount());
        self::assertSame($assigned, $this->population($this->homeId)[1]);
    }

    public function test_colonizing_from_a_berth_away_from_home_moves_people_out_of_their_own_planets(): void
    {
        $this->growToCap($this->homeId);
        $shipId = $this->buildShip(ShipType::COLONY_SHIP);
        $crew = $this->ship($shipId)->getPopulationAssigned();
        $berthId = $this->colony(60);
        $this->moveShip($shipId, $berthId);
        $this->dispatch(new LoadCargoCommand($shipId, popCount: 4));
        $targetId = $this->unownedPlanet();
        // T-227: Vorräte und Baumaterial für die Siedler vom Abflugplaneten
        BulkShares::set($this->planet($berthId), [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::IRON_ORE, ResourceType::COAL] as $resource) {
            $this->ledger()->credit($this->planet($berthId), $resource, 1500, $this->now());
        }
        $this->em->flush();
        [$total, $assigned] = $this->population($this->homeId);
        [$berthTotal, $berthAssigned] = $this->population($berthId);
        self::assertSame(4, $berthAssigned);

        $fleet = $this->dispatch(new ColonizePlanetCommand($shipId, $targetId));
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets($fleet->getArrivedAt());
        $this->em->clear();

        self::assertSame([$total - $crew, $assigned - $crew], $this->population($this->homeId));
        self::assertSame([$berthTotal - 4, 0], $this->population($berthId));
        self::assertSame([$crew + 4, 0], $this->population($targetId));
        self::assertNull($this->em->find(Ship::class, $shipId));
    }

    /**
     * @template T
     * @param CommandInterface<T> $command
     * @return T
     */
    private function dispatch(CommandInterface $command): mixed
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function ledger(): StockLedger
    {
        return self::getContainer()->get(StockLedger::class);
    }

    private function now(): DateTimeImmutable
    {
        return self::getContainer()->get(AdjustableClock::class)->now();
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }

    private function planet(PlanetId $id): Planet
    {
        return $this->em->find(Planet::class, $id) ?? self::fail('Planet fehlt');
    }

    private function ship(ShipId $id): Ship
    {
        return $this->em->find(Ship::class, $id) ?? self::fail('Schiff fehlt');
    }

    private function amount(PlanetId $id, ResourceType $type): int
    {
        return $this->planet($id)->getResource($type)->getAmount();
    }

    /**
     * @return array{int, int} gesamt, gebunden
     */
    private function population(PlanetId $id): array
    {
        $population = $this->planet($id)->getPopulation();

        return [$population->getTotal(), $population->getAssigned()];
    }

    /**
     * @return list<string> "rohstoff:menge"
     */
    private function overflowOf(PlanetId $id): array
    {
        return array_values(array_map(
            static fn (StockOverflow $lost): string => $lost->resource->value . ':' . $lost->amount,
            array_filter(
                $this->ledger()->pullOverflow(),
                static fn (StockOverflow $lost): bool => (string) $lost->planetId === (string) $id,
            ),
        ));
    }

    /** Füllt das Schüttgutlager mit Trümmern (1 m³) auf, bis genau $free m³ frei sind. */
    private function fillStorageLeaving(PlanetId $id, int $free): void
    {
        $planet = $this->planet($id);
        $fill = $planet->getStorageVolumeFree(StorageKind::BULK, $this->now()) - $free;
        self::assertGreaterThanOrEqual(0, $fill);
        // Direkt gesetzt: Trümmer haben im Startwert keinen Anteil.
        $stock = $planet->ensureResource(ResourceType::DEBRIS_HIGH);
        $stock->setAmount($stock->getAmount() + $fill);
        $this->em->flush();
        self::assertSame($free, $planet->getStorageVolumeFree(StorageKind::BULK, $this->now()));
    }

    private function growToCap(PlanetId $id): void
    {
        $this->ledger()->growPopulation($this->planet($id), 10_000);
        $this->em->flush();
    }

    /** Fertige Werft und Baustoffe auf dem Startplaneten, dann regulär bauen. */
    private function buildShip(ShipType $type): ShipId
    {
        $home = $this->planet($this->homeId);
        if (!$home->hasShipyard($this->now())) {
            $yard = Building::createNewBuilding(BuildingType::SHIPYARD);
            $yard->setFinishedAt($this->now());
            $home->addBuilding($yard, $this->now());
        }
        foreach ([ResourceType::IRON_BAR, ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $resource) {
            $home->ensureResource($resource)->setAmount(5000);
        }
        $this->em->flush();

        $shipId = $this->dispatch(new BuildShipCommand($this->homeId, $type))->getId();
        $this->advance(7200);
        $this->em->clear();

        // Das Guthaben wieder abbauen, sonst bleibt das Lager weit über der Grenze.
        $home = $this->planet($this->homeId);
        foreach ([ResourceType::IRON_BAR, ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $resource) {
            $keep = $resource === ResourceType::IRON_BAR ? 0 : 500;
            $this->ledger()->consume($home, $resource, $home->getResource($resource)->getAmount() - $keep);
        }
        $this->em->flush();

        return $shipId;
    }

    /** Zweiter Planet des Spielers im Heimatsystem, mit reichlich Verpflegung. */
    private function colony(int $population, int $oxygen = 500): PlanetId
    {
        $id = $this->unownedPlanet();
        $planet = $this->planet($id);
        $player = self::getContainer()->get(PlayerRepository::class)->find($this->playerId);
        $player->claimPlanet($planet);
        $this->ledger()->growPopulation($planet, $population);
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $resource) {
            $this->ledger()->credit($planet, $resource, 500, null);
        }
        $this->ledger()->credit($planet, ResourceType::OXYGEN, $oxygen, null);
        $this->em->flush();

        return $id;
    }

    private function unownedPlanet(): PlanetId
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        $this->planet($this->homeId)->getSolarSystem()->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet->getId();
    }

    private function moveShip(ShipId $shipId, PlanetId $target): void
    {
        $fleetId = $this->ship($shipId)->getFleet()?->getId()
            ?? $this->dispatch(new CreateFleetCommand($this->playerId, [$shipId]))->getId();
        self::assertInstanceOf(FleetId::class, $fleetId);
        $this->dispatch(new MoveFleetCommand($fleetId, $target));
        // Genau bis zur Ankunft, sonst wachsen die Planeten weiter.
        $arrivesAt = $this->ship($shipId)->getFleet()?->getArrivedAt() ?? self::fail('Flotte fliegt nicht');
        $this->advance($arrivesAt->getTimestamp() - $this->now()->getTimestamp() + 1);
        $this->em->clear();
        self::assertSame((string) $target, (string) $this->ship($shipId)->getPlanet()?->getId());
    }
}
