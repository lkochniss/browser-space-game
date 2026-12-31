<?php

declare(strict_types=1);

namespace App\Tests\Governor;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\GovernorOverviewService;
use App\GameState\ValueObject\GovernorTaskStatus;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipCargoVolumeConfig;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Service\TimeAdvanceService;
use App\Trade\Repository\TradeRouteRepository;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-349: Ware mal Frachtergröße mal Entfernung, 8 Spieltage. Jede Ware hat ihre eigene Kolonie, frisch gegründet, und ihr eigenes Ziel. Was
 * dort landet, ist gleich verbraucht. Je Frachtergröße eine Klasse: paratest verteilt nur ganze Klassen.
 */
abstract class GovernorTaskMatrixTestCase extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use GovernedColonies;

    private const DAY = 86_400;
    private const PER_DAY = 1000;
    private const GOODS = [ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN, ResourceType::IRON_ORE, ResourceType::COAL, ResourceType::IRON_BAR];

    private PlayerId $playerId;

    abstract protected function shipType(): ShipType;

    /** @return iterable<string, array{int, bool}> */
    public static function distances(): iterable
    {
        yield 'im selben System' => [0, true];
        yield '2 Schritte' => [2, true];
        yield '1 Schritt, ohne Raumhafen' => [1, false];
    }

    #[DataProvider('distances')]
    public function test_no_task_stops_delivering_while_there_is_something_to_load(int $steps, bool $hasSpaceport): void
    {
        $type = $this->shipType();
        self::keepEmptyColonies();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = self::getContainer()->get(DemoSession::class)->reset()->getId();
        foreach (['basic_mining', 'advanced_mining', 'metallurgy', 'ftl_hyperdrive'] as $slug) {
            $this->em->persist(PlayerResearch::generate($this->player(), $slug));
        }
        $home = $this->player()->getPlanets()->first()->getSolarSystem();
        $system = $home;
        if ($steps > 0) {
            $system = new SolarSystem(SolarSystemId::generate(), 'Nachbar');
            $system->placeAt($home->getPositionX() + $steps, $home->getPositionY());
            $this->em->persist($system);
        }
        $this->em->flush();

        $hold = (new ShipCargoVolumeConfig())->getCargoVolume($type);
        $colonies = $targets = $trips = [];
        foreach (self::GOODS as $good) {
            if (!$hasSpaceport && $good === ResourceType::IRON_BAR) {
                continue;
            }
            $target = $this->target($system, $good, $hasSpaceport);
            $colony = $this->source($good);
            $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $hold);
            $ship->setPlanet($colony);
            $this->em->persist($ship);
            $this->em->flush();
            self::getContainer()->get(CommandBusInterface::class)->dispatch(
                new SetGovernorTaskCommand($this->playerId, $this->govern($colony)->getGovernor()->getId(), $target->getId(), $good, self::PER_DAY),
            );
            [$colonies[$good->value], $targets[$good->value], $trips[$good->value]] = [$colony, $target, 0];
        }

        for ($day = 1; $day <= 8; ++$day) {
            for ($part = 0; $part < 8; ++$part) {
                foreach ($targets as $value => $target) {
                    $this->fresh($target)->ensureResource(ResourceType::from($value))->setAmount(0);
                }
                $this->em->flush();
                self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, self::DAY / 8);
            }
            foreach ($colonies as $value => $colony) {
                $good = ResourceType::from($value);
                $status = $this->task($colony);
                $case = sprintf('%s, Tag %d: %s', $value, $day, implode(' | ', $status->reasons));
                self::assertLessThanOrEqual(self::PER_DAY, $status->yesterday, $case);
                // Am ersten Tag baut die Kolonie noch auf.
                if ($day >= 3) {
                    self::assertGreaterThan(0, $status->yesterday, $case);
                    self::assertTrue($status->isReached || $status->reasons !== [], $case);
                }
                // Startregel: ab 10 % Laderaum, dazu höchstens ein Tagesflug.
                $counted = $this->tripsFrom($colony);
                $most = (int) ceil(self::PER_DAY * 1.25 * ResourceVolumeConfig::getMultiForResource($good) / (0.1 * $hold)) + 1;
                self::assertLessThanOrEqual($most, intdiv($counted - $trips[$value] + 1, 2), $case);
                $trips[$value] = $counted;
                self::assertGreaterThan(0, $this->fresh($colony)->getPopulation()->getTotal(), $case);
                if (self::isNotProduced($good)) {
                    $this->fresh($colony)->ensureResource($good)->setAmount(300);
                }
            }
        }
    }

    /** Frisch gegründet, ohne Gebäude. */
    private function source(ResourceType $good): Planet
    {
        $type = match ($good) {
            ResourceType::WATER, ResourceType::FOOD => PlanetType::TERRAN,
            ResourceType::OXYGEN => PlanetType::BARREN,
            default => PlanetType::VOLCANIC,
        };
        $stock = ['iron_ore' => $type === PlanetType::TERRAN ? 300 : 400, 'coal' => 25];
        $consumption = new PopulationConsumptionConfig();
        foreach ($consumption->getSupplies($type) as $supply) {
            $stock[$supply->value] = 192 * $consumption->getDemandPerTick($supply, $type, 100);
        }

        return $this->colony($this->player(), $type, people: 50, stock: self::isNotProduced($good) ? [...$stock, $good->value => 300] : $stock);
    }

    /** Entsteht auf der Kolonie nicht: der Test füllt den Bestand jeden Tag auf. */
    private static function isNotProduced(ResourceType $good): bool
    {
        return in_array($good, [ResourceType::COAL, ResourceType::IRON_BAR], true);
    }

    private function target(SolarSystem $system, ResourceType $good, bool $hasSpaceport): Planet
    {
        $target = $this->colony($this->player(), PlanetType::VOLCANIC, people: 0);
        if ($system !== $target->getSolarSystem()) {
            $target->getSolarSystem()->getPlanets()->removeElement($target);
            $system->addPlanet($target);
        }
        if ($hasSpaceport) {
            $target->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        }
        if ($good->getStorageKind() === StorageKind::BULK) {
            $target->setBulkShares([$good->value => 100]);
        }

        return $target;
    }

    private function tripsFrom(Planet $colony): int
    {
        $trips = 0;
        foreach (self::getContainer()->get(TradeRouteRepository::class)->findOpenByPlayer($this->player()) as $route) {
            $trips += (string) $route->getSourcePlanet()->getId() === (string) $colony->getId() ? $route->getTripCounter() : 0;
        }

        return $trips;
    }

    private function task(Planet $planet): GovernorTaskStatus
    {
        return self::getContainer()->get(GovernorOverviewService::class)->governors($this->player())[(string) $planet->getId()]->task;
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }
}
