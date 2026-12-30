<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/** T-357: Der Anteil an den Rändern: fast voll, über dem Anteil, alte Spielstände. */
final class BulkShareLimitsTest extends IntegrationTestCase
{
    private PlayerId $playerId;
    private PlanetId $planetId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->playerId, $this->planetId] = [PlayerId::generate(), PlanetId::generate()];
        $this->dispatch(new ClaimStartPlanetCommand($this->playerId, $this->planetId));
    }

    /** @return iterable<string, array{int, int, int}> Platz im Anteil, angekommen, an Bord geblieben */
    public static function shareRoom(): iterable
    {
        // 8 Einheiten kommen von 10 an (80 %), ein Kappen der Fracht auf 8 gäbe nur 6.
        yield 'Platz für 8' => [8, 8, 30];
        yield 'Anteil voll' => [0, 0, 40];
    }

    #[DataProvider('shareRoom')]
    public function test_unloading_without_a_spaceport_takes_only_the_cargo_that_fits_the_share(int $room, int $arrives, int $stays): void
    {
        $colony = Planet::generatePlanet(PlanetId::generate());
        $this->em->find(Player::class, $this->playerId)->claimPlanet($colony);
        $colony->setBulkShares(['iron_ore' => 10, 'coal' => 90]);
        $limit = $colony->getStorageLimitQuantity(ResourceType::IRON_ORE);
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount($limit - $room);
        self::assertGreaterThan(100, $colony->physicalRoom(ResourceType::IRON_ORE));
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $ship->setPlanet($colony);
        $ship->loadResourceCargo(ResourceType::IRON_ORE, 40);
        $this->em->persist($colony);
        $this->em->persist($ship);
        $this->em->flush();

        $this->dispatch(new UnloadCargoCommand($ship->getId(), [ResourceType::IRON_ORE->value => 40]));

        $this->em->clear();
        self::assertSame($limit - $room + $arrives, $this->em->find(Planet::class, $colony->getId())->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame($stays, $this->em->find(Ship::class, $ship->getId())->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    public function test_a_cancel_refund_stops_at_the_share(): void
    {
        $this->planet()->ensureResource(ResourceType::COAL)->setAmount(25);
        $this->em->flush();
        $hub = $this->dispatch(new BuildBuildingCommand($this->planetId, BuildingType::HUB));
        $planet = $this->planet();
        $limit = $planet->getStorageLimitQuantity(ResourceType::IRON_ORE, new DateTimeImmutable());
        // Die Erstattung wäre 25 Eisen, im Anteil ist Platz für 10.
        $planet->getResource(ResourceType::IRON_ORE)->setAmount($limit - 10);
        $this->em->flush();

        $this->dispatch(new CancelBuildCommand($this->planetId, $hub->getId()));

        self::assertSame($limit, $this->planet()->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_stock_above_its_share_stays_and_the_others_grow_only_into_the_free_room(): void
    {
        $this->dispatch(new SetBulkSharesCommand($this->playerId, $this->planetId, ['iron_ore' => 5, 'coal' => 95]));
        $planet = $this->planet();
        $now = new DateTimeImmutable('+1 day');
        $free = $planet->physicalRoom(ResourceType::COAL, $now);
        self::assertGreaterThan($planet->getStorageLimitQuantity(ResourceType::IRON_ORE, $now), 600);
        self::assertGreaterThan($free, $planet->getStorageLimitQuantity(ResourceType::COAL, $now));

        $credited = self::getContainer()->get(StockLedger::class)->credit($planet, ResourceType::COAL, 1_000_000, $now);

        self::assertSame($free, $credited);
        self::assertSame(600, $planet->getResourceAmount(ResourceType::IRON_ORE));
        self::assertLessThanOrEqual($planet->getStorageVolumeCapacity(StorageKind::BULK, $now), $planet->getStorageVolumeUsed(StorageKind::BULK));
    }

    public function test_an_old_save_over_100_is_split_to_100_and_keeps_its_stock(): void
    {
        $planet = $this->planet();
        (new ReflectionProperty(Planet::class, 'storageLimits'))->setValue($planet, ['iron_ore' => 60, 'coal' => 90]);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(2000);
        $planet->ensureResource(ResourceType::COAL)->setAmount(300);
        $this->em->flush();

        $loaded = $this->planet();

        self::assertSame(100, array_sum($loaded->getBulkShares()));
        self::assertLessThan(2000, $loaded->getStorageLimitQuantity(ResourceType::IRON_ORE));
        self::assertSame(2000, $loaded->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(300, $loaded->getResourceAmount(ResourceType::COAL));
    }

    /** Gebäudestand aus Nachtlauf F1: HQ 3 und 20 Minenstufen, mit T-364 dort 13.500 m³ Schüttgutlager. */
    public function test_the_home_holds_the_iron_for_hq_4_with_the_buildings_at_hq_3(): void
    {
        $planet = $this->planet();
        $hq = $planet->getBuildings()->filter(static fn (Building $b): bool => $b->getType() === BuildingType::HQ)->first();
        $hq->setLevel(3);
        // Die Eisenmine des Claims hat Stufe 5, dazu fünf Nebenerz-Minen auf Stufe 3.
        foreach ([BuildingType::COAL_MINE, BuildingType::COPPER_MINE, BuildingType::SILICON_MINE, BuildingType::ALUMINUM_MINE, BuildingType::TITANIUM_MINE] as $type) {
            $mine = Building::createNewBuilding($type);
            $mine->setLevel(3);
            $planet->addBuilding($mine);
        }
        $now = new DateTimeImmutable('+1 day');

        self::assertSame(13_500, $planet->getStorageVolumeCapacity(StorageKind::BULK, $now));
        self::assertGreaterThanOrEqual(675, $planet->getStorageLimitQuantity(ResourceType::IRON_ORE, $now));
    }

    private function dispatch(object $command): mixed
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function planet(): Planet
    {
        $this->em->clear();

        return $this->em->find(Planet::class, $this->planetId) ?? self::fail('Planet fehlt');
    }
}
