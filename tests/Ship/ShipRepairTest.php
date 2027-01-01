<?php

declare(strict_types=1);

namespace App\Tests\Ship;

use App\Battle\Command\AttackNestCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\POI\Model\PirateNest;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\RepairShipCommand;
use App\Ship\Exception\InsufficientResourcesException;
use App\Ship\Exception\ShipRepairRefusedException;
use App\Ship\Exception\ShipUnderRepairException;
use App\Ship\Model\Ship;
use App\Ship\Service\RepairShipCommandService;
use App\Ship\ValueObject\ShipRepairRefusal;
use App\Tests\Battle\NestWorld;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use DomainException;

/** T-392 */
final class ShipRepairTest extends IntegrationTestCase
{
    use NestWorld;

    private AdjustableClock $clock;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->home->ensureResource(ResourceType::STEEL)->setAmount(1000);
        $this->home->ensureResource(ResourceType::IRON_BAR)->setAmount(1000);
        $this->em->flush();
    }

    public function test_damage_stays_after_a_battle_and_carries_into_the_next(): void
    {
        $fleet = $this->fleetAt($this->player, $this->home, ships: 2);
        $nest = $this->nestIn($this->home->getSolarSystem());

        $this->send(new AttackNestCommand($this->player->getId(), $fleet->getId(), $nest->getId()));
        $ship = $fleet->getShips()->first();
        $after = $ship->getBattleCurrentHp();

        self::assertNotNull($after);
        self::assertLessThan(1000, $after);

        $this->clock->advanceSeconds(6 * 86400);
        $this->send(new AttackNestCommand($this->player->getId(), $fleet->getId(), $nest->getId()));

        self::assertLessThan($after, $ship->getBattleCurrentHp());
    }

    public function test_a_half_damaged_ship_costs_a_quarter_of_resources_and_time(): void
    {
        $this->addShipyard();
        $ship = $this->damagedShip();

        $this->repair($ship);

        self::assertSame(875, $this->home->getResourceAmount(ResourceType::STEEL));
        self::assertSame(950, $this->home->getResourceAmount(ResourceType::IRON_BAR));
        self::assertEquals(new DateTimeImmutable('2030-01-01 13:30:00'), $ship->getRepairFinishedAt());
    }

    public function test_the_hull_is_full_when_the_time_is_over_after_one_jump_or_many(): void
    {
        $this->addShipyard();
        $ship = $this->damagedShip();
        $this->repair($ship);

        foreach ([1800, 1800, 1799] as $step) {
            $this->clock->advanceSeconds($step);
            self::assertTrue($ship->isUnderRepair($this->clock->now()));
            self::assertSame(500, $ship->getHullDamagedTo($this->clock->now()));
        }
        $this->clock->advanceSeconds(1);

        self::assertFalse($ship->isUnderRepair($this->clock->now()));
        self::assertNull($ship->getHullDamagedTo($this->clock->now()));
        self::assertNull($ship->getHullDamagedTo($this->clock->now()->modify('+10 days')));
        $this->expectRefusal(ShipRepairRefusal::NOT_DAMAGED, $ship);
    }

    public function test_refusals_name_the_reason_and_change_nothing(): void
    {
        $ship = $this->damagedShip();
        $this->expectRefusal(ShipRepairRefusal::NO_SHIPYARD, $ship);
        $this->addShipyard();

        $ship->setBattleCurrentHp(null);
        $this->expectRefusal(ShipRepairRefusal::NOT_DAMAGED, $ship);
        $ship->setBattleCurrentHp(500);

        $ship->setPlanet(null);
        $this->expectRefusal(ShipRepairRefusal::NOT_AT_PLANET, $ship);
        $ship->setPlanet($this->home);

        $fleet = $this->fleetAt($this->player, $this->home);
        $flying = $fleet->getShips()->first();
        $flying->setBattleCurrentHp(500);
        $flying->setPlanet(null);
        $fleet->setStatus(FleetStatus::IN_TRANSIT);
        $this->expectRefusal(ShipRepairRefusal::IN_FLIGHT, $flying);

        $this->home->ensureResource(ResourceType::IRON_BAR)->setAmount(49);
        try {
            $this->repair($ship);
            self::fail('Zu wenig Rohstoffe.');
        } catch (InsufficientResourcesException) {
        }
        self::assertSame(1000, $this->home->getResourceAmount(ResourceType::STEEL));
        self::assertSame(49, $this->home->getResourceAmount(ResourceType::IRON_BAR));
        self::assertNull($ship->getRepairFinishedAt());
        self::assertSame(500, $ship->getBattleCurrentHp());
    }

    public function test_a_ship_under_repair_joins_no_fleet_and_does_not_fly_or_fight(): void
    {
        $this->addShipyard();
        $alone = $this->damagedShip();
        $this->repair($alone);
        $this->assertUnderRepair(new CreateFleetCommand($this->player->getId(), [$alone->getId()]));

        $fleet = $this->fleetAt($this->player, $this->home);
        $member = $fleet->getShips()->first();
        $member->setBattleCurrentHp(500);
        $this->repair($member);
        $this->assertUnderRepair(new MoveFleetCommand($fleet->getId(), $this->home->getSolarSystem()->getId()));

        $attack = new AttackNestCommand($this->player->getId(), $fleet->getId(), $this->nestIn($this->home->getSolarSystem())->getId());
        try {
            $this->send($attack);
            self::fail('Angriff trotz Reparatur.');
        } catch (DomainException) {
        }
        self::assertSame(500, $member->getBattleCurrentHp());
        self::assertTrue($this->home === $member->getPlanet());
    }

    private function damagedShip(): Ship
    {
        $fleet = $this->fleetAt($this->player, $this->home);
        $ship = $fleet->getShips()->first();
        $fleet->detachShip($ship);
        $this->em->remove($fleet);
        $ship->setBattleCurrentHp(500);
        $this->em->flush();

        return $ship;
    }

    private function addShipyard(): void
    {
        $this->home->addBuilding(new Building(BuildingId::generate(), BuildingType::SHIPYARD, 1));
        $this->em->flush();
    }

    private function repair(Ship $ship): void
    {
        $this->send(new RepairShipCommand($ship->getId()));
    }

    private function send(object $command): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function expectRefusal(ShipRepairRefusal $reason, Ship $ship): void
    {
        $blocker = self::getContainer()->get(RepairShipCommandService::class)->findBlocker($ship);
        self::assertInstanceOf(ShipRepairRefusedException::class, $blocker);
        self::assertSame($reason, $blocker->reason);
    }

    private function assertUnderRepair(object $command): void
    {
        try {
            $this->send($command);
            self::fail('Trotz Reparatur angenommen.');
        } catch (ShipUnderRepairException) {
        }
    }
}
