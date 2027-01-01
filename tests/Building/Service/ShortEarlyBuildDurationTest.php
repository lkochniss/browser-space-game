<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\RemoveBuildOrderCommand;
use App\Building\Model\BuildOrder;
use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\Service\BuildingDurationConfig;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-311: Die ersten Stufen dauern Sekunden, ab Stufe 9 gilt wieder base × 2^Stufe. */
final class ShortEarlyBuildDurationTest extends IntegrationTestCase
{
    private const string START = '2030-01-01 12:00:00';

    /** @return array<string, array{BuildingType, int}> */
    public static function newBuildProvider(): array
    {
        return [
            'iron_mine'       => [BuildingType::IRON_MINE, 10],
            'water_reclaimer' => [BuildingType::WATER_RECLAIMER, 30],
            'research_lab'    => [BuildingType::RESEARCH_LAB, 90],
            'hq'              => [BuildingType::HQ, 120],
        ];
    }

    #[DataProvider('newBuildProvider')]
    public function test_new_build_duration(BuildingType $type, int $seconds): void
    {
        self::assertSame($seconds, (new BuildingDurationConfig())->getDurationSeconds($type));
    }

    /**
     * HQ fehlt: der Startplanet hat schon eines und es ist einmalig.
     *
     * @return array<string, array{BuildingType, int}>
     */
    public static function buildableOnStartPlanetProvider(): array
    {
        return array_diff_key(self::newBuildProvider(), ['hq' => true]);
    }

    #[DataProvider('buildableOnStartPlanetProvider')]
    public function test_new_build_on_start_planet_is_scheduled_with_short_duration(BuildingType $type, int $seconds): void
    {
        [$bus, $planetId, $clock] = $this->startPlanet();

        $building = $bus->dispatch(new BuildBuildingCommand($planetId, $type));

        self::assertSame($clock->now()->getTimestamp() + $seconds, $building->getFinishedAt()?->getTimestamp());
    }

    /** @return array<string, array{BuildingType, int, int}> */
    public static function upgradeProvider(): array
    {
        return [
            'iron_mine 1->2'    => [BuildingType::IRON_MINE, 1, 30],
            'iron_mine 2->3'    => [BuildingType::IRON_MINE, 2, 90],
            'water 2->3'        => [BuildingType::WATER_RECLAIMER, 2, 270],
            'research_lab 2->3' => [BuildingType::RESEARCH_LAB, 2, 810],
            'hq 2->3'           => [BuildingType::HQ, 2, 1080],
        ];
    }

    #[DataProvider('upgradeProvider')]
    public function test_upgrade_triples_per_level(BuildingType $type, int $level, int $seconds): void
    {
        self::assertSame($seconds, (new BuildingDurationConfig())->getDurationSeconds($type, $level));
    }

    /**
     * Stufe 8: neue Kurve liegt noch unter der alten. Ab Stufe 9: alte Werte.
     * Stufe 45 deckt ab, dass 3^N über den int-Bereich hinauswächst.
     *
     * @return array<string, array{BuildingType, int}>
     */
    public static function oldBaseProvider(): array
    {
        return [
            'iron_mine'       => [BuildingType::IRON_MINE, 300],
            'water_reclaimer' => [BuildingType::WATER_RECLAIMER, 900],
            'research_lab'    => [BuildingType::RESEARCH_LAB, 2700],
            'hq'              => [BuildingType::HQ, 3600],
        ];
    }

    #[DataProvider('oldBaseProvider')]
    public function test_never_longer_than_before_and_equal_from_level_9(BuildingType $type, int $oldBase): void
    {
        $config = new BuildingDurationConfig();

        self::assertSame(intdiv($oldBase, 30) * 6561, $config->getDurationSeconds($type, 8));
        self::assertLessThan($oldBase * 256, $config->getDurationSeconds($type, 8));
        foreach ([9, 10, 20] as $level) {
            self::assertSame($oldBase * (2 ** $level), $config->getDurationSeconds($type, $level), "level $level");
        }
        foreach (range(0, 8) as $level) {
            self::assertLessThan($oldBase * (2 ** $level), $config->getDurationSeconds($type, $level), "level $level");
        }
    }

    public function test_huge_level_keeps_the_old_int_value(): void
    {
        self::assertSame(300 * (2 ** 45), (new BuildingDurationConfig())->getDurationSeconds(BuildingType::IRON_MINE, 45));
    }

    public function test_new_iron_mine_is_ready_after_10_seconds_without_a_tick(): void
    {
        [$bus, $planetId, $clock] = $this->startPlanet();
        $id = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::IRON_MINE))->getId();
        $finishedAt = $this->building($planetId, $id)->getFinishedAt()?->getTimestamp();
        self::assertNotNull($finishedAt);
        $wait = $finishedAt - $clock->now()->getTimestamp();
        self::assertGreaterThan(0, $wait);
        self::assertLessThanOrEqual(10, $wait);

        $clock->advanceSeconds($wait - 1);
        self::assertFalse($this->building($planetId, $id)->isReady($clock->now()));
        self::assertSame(0, $this->building($planetId, $id)->getEffectiveLevel($clock->now()));
        // T-365: Vorher wartet der Ausbau.
        $order = $bus->dispatch(new UpgradeBuildingCommand($planetId, $id));
        self::assertInstanceOf(BuildOrder::class, $order);
        $bus->dispatch(new RemoveBuildOrderCommand($planetId, $order->getId()));

        $clock->advanceSeconds(10 - ($wait - 1));
        self::assertTrue($this->building($planetId, $id)->isReady($clock->now()));
        self::assertSame(1, $this->building($planetId, $id)->getEffectiveLevel($clock->now()));

        $upgraded = $bus->dispatch(new UpgradeBuildingCommand($planetId, $id));
        self::assertSame($clock->now()->getTimestamp() + 30, $upgraded->getFinishedAt()?->getTimestamp());
    }

    /** Spielstand von vor T-311: der Neubau wurde mit 300 s gespeichert. */
    public function test_running_build_from_an_old_save_keeps_its_finish_time(): void
    {
        [$bus, $planetId, $clock] = $this->startPlanet();
        $id = $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::IRON_MINE))->getId();
        $oldFinish = $clock->now()->modify('+300 seconds');
        $this->building($planetId, $id)->setFinishedAt($oldFinish);
        $this->em->flush();
        $this->em->clear();

        $clock->advanceSeconds(10);
        // Eine weitere Bau-Aktion darf den laufenden Bau nicht neu berechnen.
        $bus->dispatch(new BuildBuildingCommand($planetId, BuildingType::WATER_RECLAIMER));
        $this->em->clear();

        self::assertSame($oldFinish->getTimestamp(), $this->building($planetId, $id)->getFinishedAt()?->getTimestamp());
        self::assertFalse($this->building($planetId, $id)->isReady($clock->now()));
        $clock->advanceSeconds(289);
        self::assertFalse($this->building($planetId, $id)->isReady($clock->now()));
        $clock->advanceSeconds(1);
        self::assertTrue($this->building($planetId, $id)->isReady($clock->now()));
    }

    private function building(PlanetId $planetId, BuildingId $id): Building
    {
        foreach ($this->planet($planetId)->getBuildings() as $building) {
            if ($building->getId()->equals($id)) {
                return $building;
            }
        }
        self::fail('Building not found');
    }

    private function planet(PlanetId $planetId): Planet
    {
        return self::getContainer()->get(PlanetRepository::class)->find($planetId);
    }

    /** @return array{CommandBusInterface, PlanetId, AdjustableClock} */
    private function startPlanet(): array
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new DateTimeImmutable(self::START));
        $planetId = PlanetId::generate();
        $bus->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $planetId));

        $planet = $this->planet($planetId);
        foreach ([ResourceType::IRON_ORE, ResourceType::COAL] as $type) {
            try {
                $planet->getResource($type)->setAmount(10000);
            } catch (\Throwable) {
                $planet->addResource(Resource::generateWithAmount($type, 10000));
            }
        }
        $planet->getPopulation()->grow(500);
        $this->em->flush();

        return [$bus, $planetId, $clock];
    }
}
