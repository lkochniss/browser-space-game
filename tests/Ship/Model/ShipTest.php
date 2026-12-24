<?php

declare(strict_types=1);

namespace App\Tests\Ship\Model;

use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ShipTest extends TestCase
{
    public function test_new_ship_defaults(): void
    {
        $ship = new Ship(
            id: ShipId::generate(),
            type: ShipType::GENERIC,
            populationAssigned: 20,
        );

        self::assertSame(ShipType::GENERIC, $ship->getType());
        self::assertSame(20, $ship->getPopulationAssigned());
        self::assertSame(0, $ship->getSupply(ResourceType::WATER));
        self::assertSame(0, $ship->getSupply(ResourceType::FOOD));
        self::assertSame(0, $ship->getSupply(ResourceType::OXYGEN));
        self::assertSame(0, $ship->getTankTicks());
        self::assertSame(96, $ship->getRangeTicks());
        self::assertNull($ship->getPlanet());
        self::assertFalse($ship->isDocked());
        self::assertNull($ship->getFinishedAt());
        self::assertTrue($ship->isReady());
    }

    /** T-287 */
    public function test_range_per_type(): void
    {
        $ranges = [];
        foreach (ShipType::cases() as $type) {
            $ranges[$type->value] = (new Ship(ShipId::generate(), $type, 1))->getRangeTicks();
        }

        self::assertSame([
            'generic' => 96,
            'colony_ship' => 96,
            'transport_small' => 48,
            'transport_medium' => 144,
            'transport_large' => 192,
            'salvage' => 144,
        ], $ranges);
    }

    public function test_tank_lasts_as_long_as_the_scarcest_supply(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setSupplies(30, 7, 12);

        self::assertSame(7, $ship->getTankTicks());
    }

    public function test_dock_attaches_planet(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setPlanet($planet);

        self::assertTrue($ship->isDocked());
        self::assertSame($planet, $ship->getPlanet());
    }

    public function test_set_supplies_clamps_to_capacity(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setSupplies(100, 100, 100);

        self::assertSame(96, $ship->getSupply(ResourceType::WATER));
        self::assertSame(96, $ship->getSupply(ResourceType::FOOD));
        self::assertSame(96, $ship->getSupply(ResourceType::OXYGEN));
    }

    public function test_set_supplies_clamps_to_zero(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setSupplies(-10, -10, -10);

        self::assertSame(0, $ship->getSupply(ResourceType::WATER));
        self::assertSame(0, $ship->getSupply(ResourceType::FOOD));
        self::assertSame(0, $ship->getSupply(ResourceType::OXYGEN));
    }

    public function test_isReady_with_finishedAt_in_past(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));

        self::assertTrue($ship->isReady(new DateTimeImmutable()));
    }

    public function test_isReady_with_finishedAt_in_future(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setFinishedAt(new DateTimeImmutable('+1 hour'));

        self::assertFalse($ship->isReady(new DateTimeImmutable()));
    }

    public function test_isReady_without_now_is_false_when_finishedAt_set(): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::GENERIC, 20);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));

        self::assertFalse($ship->isReady(null));
    }
}
