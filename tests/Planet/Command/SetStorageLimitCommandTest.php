<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Exception\InvalidStorageLimitException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-257: Der Spieler setzt je Planet und Rohstoff eine Grenze von 0 bis 100 %. Sie bremst
 * nur die Produktion, nicht Entladen und Erstattung.
 */
final class SetStorageLimitCommandTest extends IntegrationTestCase
{
    #[DataProvider('validPercents')]
    public function test_the_owner_can_set_the_bounds_of_the_range(int $percent, int $quantity): void
    {
        [$playerId, $planetId] = $this->claim();

        $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::IRON_ORE, $percent));

        $planet = $this->planet($planetId);
        self::assertSame($percent, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertTrue($planet->hasCustomStorageLimit(ResourceType::IRON_ORE));
        self::assertSame($quantity, $planet->getStorageLimitQuantity(ResourceType::IRON_ORE, new DateTimeImmutable('+1 day')));
        // Nur dieser Rohstoff, die Vorgabe bei sechs Vorkommen bleibt
        self::assertSame(16, $planet->getStorageLimitPercent(ResourceType::COAL));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function validPercents(): iterable
    {
        yield '0 %' => [0, 0];
        // 5.275 m³ Schüttgut / 2 m³
        yield '100 %' => [100, 2637];
    }

    #[DataProvider('invalidPercents')]
    public function test_a_percent_outside_the_range_is_rejected_and_keeps_the_old_limit(int $percent): void
    {
        [$playerId, $planetId] = $this->claim();
        $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::IRON_ORE, 40));

        try {
            $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::IRON_ORE, $percent));
            self::fail('Die Grenze muss abgelehnt werden');
        } catch (InvalidStorageLimitException) {
        }

        self::assertSame(40, $this->planet($planetId)->getStorageLimitPercent(ResourceType::IRON_ORE));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidPercents(): iterable
    {
        yield '-1' => [-1];
        yield '101' => [101];
    }

    public function test_a_foreign_planet_is_rejected_without_changes(): void
    {
        [, $foreignPlanetId] = $this->claim();
        [$playerId] = $this->claim();

        try {
            $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $foreignPlanetId, ResourceType::IRON_ORE, 0));
            self::fail('Fremde Planeten dürfen nicht eingestellt werden');
        } catch (PlanetNotFoundException) {
        }

        // T-318: the claim already sets 35 % on the home planet, the rejected 0 must not replace it
        self::assertSame(35, $this->planet($foreignPlanetId)->getStorageLimitPercent(ResourceType::IRON_ORE));
    }

    public function test_an_unowned_planet_is_rejected_without_changes(): void
    {
        [$playerId] = $this->claim();
        $unowned = Planet::generatePlanet(PlanetId::generate());
        $this->em->persist($unowned);
        $this->em->flush();
        $unownedId = $unowned->getId();

        try {
            $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $unownedId, ResourceType::IRON_ORE, 0));
            self::fail('Unbewohnte Planeten dürfen nicht eingestellt werden');
        } catch (PlanetNotFoundException) {
        }

        self::assertFalse($this->planet($unownedId)->hasCustomStorageLimit(ResourceType::IRON_ORE));
    }

    public function test_player_limits_on_the_start_planet_survive_reload_and_ticks(): void
    {
        // T-262: 40 % liegt über der Vorgabe (16 %), 25 % entspricht der alten Vorgabe
        [$playerId, $planetId] = $this->claim();
        $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::IRON_ORE, 40));
        $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::COAL, 25));
        self::assertCount(7, $this->planet($planetId)->getResourceDeposits());

        $time = self::getContainer()->get(TimeAdvanceService::class);
        for ($i = 0; $i < 150; $i++) {
            $time->advance($playerId, 900);
        }

        $planet = $this->planet($planetId);
        self::assertSame(40, $planet->getStorageLimitPercent(ResourceType::IRON_ORE));
        self::assertSame(25, $planet->getStorageLimitPercent(ResourceType::COAL));
        self::assertSame(16, $planet->getStorageLimitPercent(ResourceType::SILICON));
        // Die Start-Mine füllt bis zur eigenen Grenze, weit über die Vorgabe (422) hinaus
        $limit = $planet->getStorageLimitQuantity(ResourceType::IRON_ORE, new DateTimeImmutable('+30 days'));
        self::assertGreaterThan(1000, $limit);
        self::assertSame($limit, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_unloading_a_ship_goes_above_the_limit_up_to_the_storage_kind(): void
    {
        [$playerId, $planetId] = $this->claim();
        $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::IRON_ORE, 0));
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 15, cargoVolumeCapacity: 100);
        $ship->setPlanet($this->planet($planetId));
        $ship->loadResourceCargo(ResourceType::IRON_ORE, 40);
        $this->em->persist($ship);
        $this->em->flush();
        $before = $this->iron($planetId);

        $this->bus()->dispatch(new UnloadCargoCommand($ship->getId(), [ResourceType::IRON_ORE->value => 40]));

        self::assertSame($before + 40, $this->iron($planetId));
    }

    public function test_a_cancel_refund_goes_above_the_limit(): void
    {
        [$playerId, $planetId] = $this->claim();
        $this->bus()->dispatch(new SetStorageLimitCommand($playerId, $planetId, ResourceType::IRON_ORE, 0));
        // Der Startplanet hat keine Kohle
        $this->planet($planetId)->getResource(ResourceType::COAL)->setAmount(25);
        $this->em->flush();
        $before = $this->iron($planetId);
        // HUB kostet 50 Eisen und 25 Kohle, die Hälfte kommt zurück
        $hub = $this->bus()->dispatch(new BuildBuildingCommand($planetId, BuildingType::HUB));

        $this->bus()->dispatch(new CancelBuildCommand($planetId, $hub->getId()));

        self::assertSame($before - 25, $this->iron($planetId));
    }

    /**
     * @return array{PlayerId, PlanetId}
     */
    private function claim(): array
    {
        [$playerId, $planetId] = [PlayerId::generate(), PlanetId::generate()];
        $this->bus()->dispatch(new ClaimStartPlanetCommand($playerId, $planetId));

        return [$playerId, $planetId];
    }

    private function bus(): CommandBusInterface
    {
        return self::getContainer()->get(CommandBusInterface::class);
    }

    private function planet(PlanetId $id): Planet
    {
        $this->em->clear();

        return $this->em->find(Planet::class, $id);
    }

    private function iron(PlanetId $id): int
    {
        return $this->planet($id)->getResource(ResourceType::IRON_ORE)->getAmount();
    }
}
