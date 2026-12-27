<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\JettisonCargoCommand;
use App\Ship\Exception\CargoNeededForFlightException;
use App\Ship\Exception\InsufficientCargoException;
use App\Ship\Exception\InvalidJettisonAmountException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Model\Ship;
use App\Ship\Service\JettisonCargoCommandService;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-350: Fracht ins All abwerfen. */
final class JettisonCargoTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->reset();
        $this->home = $this->player->getPlanets()->first();
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(500);
        }
        $this->em->flush();
    }

    public function test_it_lowers_the_cargo_and_nothing_lands_anywhere(): void
    {
        $ship = $this->ship([[ResourceType::IRON_BAR, 30], [ResourceType::WATER, 20]]);
        $stock = $this->home->getResourceAmount(ResourceType::IRON_BAR);

        $this->jettison($ship, ResourceType::IRON_BAR, 12);

        self::assertSame(['iron_bar' => 18, 'water' => 20], $ship->getCargo()->getResources());
        self::assertSame($stock, $this->home->getResourceAmount(ResourceType::IRON_BAR));

        $this->jettison($ship, ResourceType::IRON_BAR, 18);
        self::assertSame(['water' => 20], $ship->getCargo()->getResources());
    }

    /** @return iterable<string, array{int, class-string<\DomainException>}> */
    public static function badAmounts(): iterable
    {
        yield 'null' => [0, InvalidJettisonAmountException::class];
        yield 'negativ' => [-5, InvalidJettisonAmountException::class];
        yield 'mehr als an Bord' => [31, InsufficientCargoException::class];
    }

    /** @param class-string<\DomainException> $expected */
    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_changes_nothing(int $amount, string $expected): void
    {
        $ship = $this->ship([[ResourceType::IRON_BAR, 30]]);
        try {
            $this->jettison($ship, ResourceType::IRON_BAR, $amount);
            self::fail('angenommen');
        } catch (\DomainException $e) {
            self::assertInstanceOf($expected, $e);
        }
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_BAR));
    }

    public function test_a_foreign_ship_is_refused(): void
    {
        $ship = $this->ship([[ResourceType::IRON_BAR, 30]]);
        try {
            $this->bus->dispatch(new JettisonCargoCommand(PlayerId::generate(), $ship->getId(), ResourceType::IRON_BAR, 1));
            self::fail('angenommen');
        } catch (ShipNotFoundException) {
        }
        self::assertSame(30, $ship->getCargo()->getResource(ResourceType::IRON_BAR));
    }

    public function test_in_flight_between_own_planets_cargo_can_go_overboard(): void
    {
        $colony = $this->planet(true);
        $ship = $this->ship([[ResourceType::IRON_BAR, 30], [ResourceType::WATER, 40]]);
        $this->fly($ship, $colony);

        $this->jettison($ship, ResourceType::IRON_BAR, 30);
        $this->jettison($ship, ResourceType::WATER, 40);

        self::assertSame([], $ship->getCargo()->getResources());
    }

    /** Sonst säße das Schiff auf dem freien Planeten fest (T-335). */
    public function test_the_supplies_for_the_flight_and_the_way_home_stay_aboard(): void
    {
        $free = $this->planet(false);
        $ship = $this->ship([[ResourceType::WATER, 100]]);
        $this->fly($ship, $free);
        $ship->setSupplies(0, 500, 500);
        $this->em->flush();
        $allowed = self::getContainer()->get(JettisonCargoCommandService::class)->jettisonable($ship)['water'];
        self::assertGreaterThan(0, $allowed);
        self::assertLessThan(100, $allowed);

        try {
            $this->jettison($ship, ResourceType::WATER, $allowed + 1);
            self::fail('angenommen');
        } catch (CargoNeededForFlightException $e) {
            self::assertSame($allowed, $e->allowed);
        }
        $this->jettison($ship, ResourceType::WATER, $allowed);
        self::assertSame(100 - $allowed, $ship->getCargo()->getResource(ResourceType::WATER));
    }

    public function test_the_way_home_from_a_free_planet_stays_aboard(): void
    {
        $free = $this->planet(false);
        $ship = $this->ship([[ResourceType::WATER, 100]]);
        $this->fly($ship, $free);
        self::getContainer()->get(AdjustableClock::class)->reset($ship->getFleet()->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertSame([true, $free], [$ship->getFleet()->isDocked(), $ship->getPlanet()]);
        $ship->setSupplies(0, 500, 500);
        $this->em->flush();
        $onBoard = $ship->getCargo()->getResource(ResourceType::WATER);

        try {
            $this->jettison($ship, ResourceType::WATER, $onBoard);
            self::fail('angenommen');
        } catch (CargoNeededForFlightException $e) {
            self::assertGreaterThan(0, $e->allowed);
            self::assertLessThan($onBoard, $e->allowed);
        }
        self::assertSame($onBoard, $ship->getCargo()->getResource(ResourceType::WATER));
    }

    private function jettison(Ship $ship, ResourceType $type, int $amount): void
    {
        $this->bus->dispatch(new JettisonCargoCommand($this->player->getId(), $ship->getId(), $type, $amount));
    }

    private function fly(Ship $ship, Planet $target): void
    {
        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        self::assertTrue($fleet->isInTransit());
    }

    /** @param list<array{ResourceType, int}> $cargo */
    private function ship(array $cargo): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        $ship->setPlanet($this->home);
        foreach ($cargo as [$type, $amount]) {
            $ship->loadResourceCargo($type, $amount);
        }
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function planet(bool $isOwn): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        if ($isOwn) {
            $this->player->claimPlanet($planet);
        }
        $this->home->getSolarSystem()->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }
}
