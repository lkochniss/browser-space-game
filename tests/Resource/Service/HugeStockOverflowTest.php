<?php

declare(strict_types=1);

namespace App\Tests\Resource\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;

/**
 * T-255: Sehr große Bestände und Vorkommen laufen nicht über.
 */
final class HugeStockOverflowTest extends IntegrationTestCase
{
    /** Passt noch in eine 32-Bit-Spalte, das Lagervolumen (× 2 m³) nicht mehr */
    private const HUGE_STOCK = 2_000_000_000;

    /** Größtes Planeten-Vorkommen: Kohle auf HUGE */
    private const HUGE_DEPOSIT = 10_512_000;

    public function test_ticking_huge_deposit_and_huge_stock_keeps_exact_numbers(): void
    {
        $playerId = PlayerId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));
        $planet = $this->planet($playerId);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::COAL_MINE, 5));
        $planet->getResourceDeposit(ResourceType::IRON_ORE)->setAmount(self::HUGE_DEPOSIT);
        $planet->getResourceDeposit(ResourceType::COAL)->setAmount(self::HUGE_DEPOSIT);
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(self::HUGE_STOCK);
        $this->em->flush();
        $this->em->clear();

        $loaded = self::getContainer()->get(PlayerRepository::class)->find($playerId);
        self::getContainer()->get(TimeAdvanceService::class)->advance($loaded->getId(), 900);
        $this->em->clear();

        $planet = $this->planet($playerId);
        // Schüttgutlager voll durch das Eisen: beide Minen pausieren, nichts geht verloren oder kippt
        self::assertSame(self::HUGE_STOCK, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(0, $planet->getResource(ResourceType::COAL)->getAmount());
        self::assertSame(self::HUGE_DEPOSIT, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(self::HUGE_DEPOSIT, $planet->getResourceDeposit(ResourceType::COAL)->getAmount());
        self::assertSame(2 * self::HUGE_STOCK, $planet->getStorageVolumeUsed(StorageKind::BULK));
        self::assertSame(0, $planet->getStorageVolumeFree(StorageKind::BULK));

        $ledger = self::getContainer()->get(StockLedger::class);
        self::assertSame(0, $ledger->credit($planet, ResourceType::IRON_ORE, self::HUGE_DEPOSIT, null));
        self::assertSame(self::HUGE_STOCK, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    public function test_huge_mine_on_huge_deposit_takes_only_what_fits(): void
    {
        $playerId = PlayerId::generate();
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));
        $planet = $this->planet($playerId);
        // Förderwunsch (15 × 1.000.000) liegt über dem Vorkommen
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 100_000));
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::COAL_MINE, 1_000_000));
        $planet->getResourceDeposit(ResourceType::COAL)->setAmount(self::HUGE_DEPOSIT);
        $this->em->flush();
        $this->em->clear();

        self::getContainer()->get(TimeAdvanceService::class)->advance($playerId, 900);
        $this->em->clear();

        $planet = $this->planet($playerId);
        $stored = $planet->getResource(ResourceType::COAL)->getAmount();
        self::assertGreaterThan(0, $stored);
        self::assertLessThanOrEqual($planet->getStorageLimitQuantity(ResourceType::COAL, $this->now()), $stored);
        self::assertSame(self::HUGE_DEPOSIT, $stored + $planet->getResourceDeposit(ResourceType::COAL)->getAmount());
    }

    public function test_full_asteroid_field_persists_with_exact_total(): void
    {
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), PlanetId::generate()));
        $system = $this->em->getRepository(\App\SolarSystem\Model\SolarSystem::class)->findAll()[0];
        $id = PoiId::generate();
        $this->em->persist(new AsteroidField($id, $system, 'Big', [
            ResourceType::IRON_ORE->value => 500_000,
            ResourceType::COAL->value => 500_000,
            ResourceType::URANIUM_ORE->value => 500_000,
        ]));
        $this->em->flush();
        $this->em->clear();

        $field = $this->em->find(AsteroidField::class, $id);

        self::assertSame(1_500_000, $field->getTotalAmount());
        self::assertSame(50, $field->extract(ResourceType::COAL, 50));
        self::assertSame(1_499_950, $field->getTotalAmount());
    }

    private function now(): \DateTimeImmutable
    {
        return self::getContainer()->get(ClockInterface::class)->now();
    }

    private function planet(PlayerId $playerId): Planet
    {
        return self::getContainer()->get(PlayerRepository::class)->find($playerId)->getPlanets()->first();
    }
}
