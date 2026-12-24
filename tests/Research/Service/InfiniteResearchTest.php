<?php

declare(strict_types=1);

namespace App\Tests\Research\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Fleet\Service\DriveService;
use App\Fleet\ValueObject\Drive;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Exception\InsufficientResearchResourcesException;
use App\Research\Model\PlayerResearch;
use App\Research\Service\ResearchCompletionService;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchTree;
use App\Research\Service\StartResearchCommandService;
use App\Resource\Service\MiningResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\ValueObject\PropulsionType;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-297: Forschung ohne Stufengrenze mit sinkendem Nutzen und steigenden Kosten.
 */
final class InfiniteResearchTest extends IntegrationTestCase
{
    /** @return iterable<string, array{string}> */
    public static function efficiencies(): iterable
    {
        yield 'system' => [DriveService::SYSTEM_EFFICIENCY];
        yield 'interstellar' => [DriveService::INTERSTELLAR_EFFICIENCY];
    }

    /** Stufe 49 ist vorhanden, Stufe 50 wird wie jede andere erforscht und wirkt. */
    #[DataProvider('efficiencies')]
    public function test_efficiency_research_has_no_level_limit(string $slug): void
    {
        [$player, $home] = $this->playerWithLab();
        foreach (['ftl_hyperdrive' => 1, $slug => 49] as $node => $level) {
            $this->em->persist(PlayerResearch::generate($player, $node, $level));
        }
        if ($slug === DriveService::SYSTEM_EFFICIENCY) {
            $this->em->persist(PlayerResearch::generate($player, 'propulsion_ion', 1));
        }
        $this->em->flush();
        $cost = (new ResearchDurationConfig())->resourceCost((new ResearchTree())->get($slug), 50, 2);
        foreach ($cost as $resource => $amount) {
            $home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();

        $active = self::getContainer()->get(StartResearchCommandService::class)($player->getId(), $slug);
        self::assertSame(50, $active->getTargetLevel());
        self::getContainer()->get(AdjustableClock::class)->reset($active->getFinishedAt());
        self::assertSame(1, self::getContainer()->get(ResearchCompletionService::class)->runTickForPlayer($player));

        $drives = self::getContainer()->get(DriveService::class)->drivesOf($player);
        $drive = $slug === DriveService::SYSTEM_EFFICIENCY ? $drives->system : $drives->interstellar;
        self::assertSame(50, $drive->efficiency);
    }

    public function test_an_unaffordable_high_level_is_rejected_without_changes(): void
    {
        [$player, $home] = $this->playerWithLab();
        $this->em->persist(PlayerResearch::generate($player, 'ftl_hyperdrive', 1));
        $this->em->persist(PlayerResearch::generate($player, DriveService::INTERSTELLAR_EFFICIENCY, 500));
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(1000);
        $this->em->flush();

        try {
            self::getContainer()->get(StartResearchCommandService::class)($player->getId(), DriveService::INTERSTELLAR_EFFICIENCY);
            self::fail('unbezahlbar');
        } catch (InsufficientResearchResourcesException) {
        }
        self::assertSame(1000, $home->getResourceAmount(ResourceType::IRON_BAR));
    }

    public function test_the_benefit_follows_the_curves(): void
    {
        // Stufe 0, 1, 4, 10, 20, 50: Ersparnis in Promille (T-297) und Tempo-Zuschlag (T-301)
        foreach ([0 => [0, 0.0], 1 => [3, 0.2], 4 => [55, 0.5], 10 => [200, 10 / 14], 20 => [320, 20 / 24], 50 => [384, 50 / 54]] as $level => [$saving, $speed]) {
            $drive = new Drive(PropulsionType::HYDROGEN, $level);
            self::assertSame(1000 - $saving, $drive->getConsumptionPermille(), "Stufe $level");
            self::assertEqualsWithDelta(1 + $speed, $drive->getSpeedMultiplier(), 1e-9, "Stufe $level");
        }
    }

    /** Wer vor T-297 (Stufe 1 bis 10) oder vor T-301 geforscht hat, ist nirgends schlechter gestellt. */
    public function test_levels_researched_before_are_never_worse_than_before(): void
    {
        for ($level = 1; $level <= 10; $level++) {
            $drive = new Drive(PropulsionType::HYDROGEN, $level);
            self::assertLessThanOrEqual(1000 - 2 * $level ** 2, $drive->getConsumptionPermille());
            self::assertGreaterThanOrEqual(1 + 0.03 * $level, $drive->getSpeedMultiplier());
        }
        foreach ([1, 10, 100, 100_000] as $level) {
            self::assertGreaterThan(1 + $level / ($level + 23), (new Drive(PropulsionType::HYDROGEN, $level))->getSpeedMultiplier());
        }
    }

    public function test_the_limits_are_never_reached_and_every_flight_costs_at_least_one(): void
    {
        foreach ([50, 1000, 1_000_000, 2_000_000_000, PHP_INT_MAX] as $level) {
            $drive = new Drive(PropulsionType::HYDROGEN, $level);
            self::assertGreaterThan(600, $drive->getConsumptionPermille(), "Stufe $level");
            self::assertLessThan(2.0, $drive->getSpeedMultiplier(), "Stufe $level");
            self::assertSame(1, Drive::suppliesFor(1, $drive->getConsumptionPermille()));
            // aufgerundet, nie auf die 60 Einheiten der Grenze
            self::assertGreaterThan(60, Drive::suppliesFor(100, $drive->getConsumptionPermille()));
        }
    }

    #[DataProvider('efficiencies')]
    public function test_cost_and_duration_grow_by_factor_one_point_six(string $slug): void
    {
        $node = (new ResearchTree())->get($slug);
        $config = new ResearchDurationConfig();

        self::assertNull($node->maxLevel);
        self::assertSame([20, 32, 52, 82], array_map(
            static fn (int $level): int => $config->resourceCost($node, $level)['iron_bar'],
            [1, 2, 3, 4],
        ));
        self::assertSame([900, 1440, 2304], array_map(
            static fn (int $level): int => $config->durationSeconds($node, $level, 1.0),
            [1, 2, 3],
        ));
    }

    public function test_very_high_levels_do_not_overflow(): void
    {
        $node = (new ResearchTree())->get(DriveService::SYSTEM_EFFICIENCY);
        $config = new ResearchDurationConfig();

        $last = 0;
        foreach ([50, 80, 100, 2000, PHP_INT_MAX] as $level) {
            $cost = $config->resourceCost($node, $level, 3, [1, 1])['iron_bar'];
            self::assertGreaterThanOrEqual($last, $cost);
            self::assertGreaterThan(0, $cost);
            $last = $cost;
            $duration = $config->durationSeconds($node, $level, 2.0);
            self::assertGreaterThan(0, $duration);
            self::assertLessThanOrEqual(ResearchDurationConfig::MAX_DURATION_SECONDS, $duration);
        }
        self::assertSame(PHP_INT_MAX, $last);
    }

    public function test_other_researches_keep_their_limit_and_double_per_level(): void
    {
        $infinite = [DriveService::SYSTEM_EFFICIENCY, DriveService::INTERSTELLAR_EFFICIENCY, MiningResearch::NODE];
        foreach ((new ResearchTree())->all() as $node) {
            if (in_array($node->slug, $infinite, true)) {
                continue;
            }
            self::assertNotNull($node->maxLevel, $node->slug);
            self::assertSame(2.0, $node->levelGrowth, $node->slug);
        }
    }

    /** @return array{Player, Planet} */
    private function playerWithLab(): array
    {
        $now = self::getContainer()->get(AdjustableClock::class)->now();
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $lab = new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 2);
        $lab->setFinishedAt($now->modify('-1 minute'));
        $planet->addBuilding($lab);
        $player->claimPlanet($planet);
        $this->em->persist($player);
        $this->em->persist($planet);
        $this->em->flush();

        return [$player, $planet];
    }
}
