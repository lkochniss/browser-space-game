<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Exception\PlanetSlotsFullException;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-319: Der Heimatplanet hat 4 Bauplätze mehr als ein gleich großer anderer Planet.
 */
final class HomeSlotBonusTest extends IntegrationTestCase
{
    private const NOW = '2030-01-01 12:00:00';

    /**
     * Erwartete Werte fest statt berechnet. Die hohen Stufen liegen am Deckel des HQ-Bonus:
     * ein Aufschlag, der im Deckel mitgezählt wird, fällt dort auf.
     *
     * @return iterable<string, array{PlanetSize, int, int}>
     */
    public static function capCases(): iterable
    {
        yield 'medium without hq' => [PlanetSize::MEDIUM, 0, 18];
        yield 'medium hq L1' => [PlanetSize::MEDIUM, 1, 18];
        yield 'medium hq L3' => [PlanetSize::MEDIUM, 3, 20];
        yield 'medium hq above bonus cap' => [PlanetSize::MEDIUM, 20, 24];
        yield 'tiny hq L1' => [PlanetSize::TINY, 1, 8];
        yield 'tiny hq above bonus cap' => [PlanetSize::TINY, 20, 10];
        yield 'huge hq above bonus cap' => [PlanetSize::HUGE, 20, 50];
    }

    #[DataProvider('capCases')]
    public function test_home_has_four_slots_more_than_a_planet_of_same_size_and_hq(
        PlanetSize $size,
        int $hqLevel,
        int $otherCap,
    ): void {
        $now = new DateTimeImmutable(self::NOW);
        $other = $this->planetWithHq($size, $hqLevel);
        $home = $this->planetWithHq($size, $hqLevel);
        $home->markAsHome();

        self::assertSame($otherCap, $other->getEffectiveBuildingSlotCap($now));
        self::assertSame($otherCap + 4, $home->getEffectiveBuildingSlotCap($now));
    }

    /** Spielstand, der nach altem Stand voll war (18 belegt): nach dem Laden ist wieder Platz. */
    public function test_saved_home_planet_that_was_full_can_build_after_reload(): void
    {
        $this->resetClock();
        $homeId = $this->startGame();
        $this->fillTo($this->planet($homeId), 18);
        $this->em->flush();
        $this->em->clear();

        $home = $this->planet($homeId);
        self::assertTrue($home->isHomePlanet());
        self::assertSame(18, $home->getBuildingSlotsUsed());
        self::assertSame(22, $home->getEffectiveBuildingSlotCap(new DateTimeImmutable(self::NOW)));

        $this->build($homeId, BuildingType::RESEARCH_LAB);
        $this->em->clear();

        self::assertSame(21, $this->planet($homeId)->getBuildingSlotsUsed());
    }

    public function test_build_allows_the_22nd_slot_at_hq_l1_and_refuses_the_next(): void
    {
        $this->resetClock();
        $homeId = $this->startGame();
        $home = $this->planet($homeId);
        self::assertSame(PlanetSize::MEDIUM, $home->getSize());
        self::assertSame(1, $home->getHqLevel(new DateTimeImmutable(self::NOW)));
        $this->fillTo($home, 19);
        $this->em->flush();

        $this->build($homeId, BuildingType::RESEARCH_LAB);
        $this->em->clear();
        $home = $this->planet($homeId);
        self::assertSame(22, $home->getBuildingSlotsUsed());

        $count = $home->getBuildings()->count();
        $iron = $home->getResource(ResourceType::IRON_ORE)->getAmount();
        $this->assertRefused($homeId, 22);
        $this->em->clear();
        $home = $this->planet($homeId);
        self::assertSame($count, $home->getBuildings()->count());
        self::assertSame($iron, $home->getResource(ResourceType::IRON_ORE)->getAmount());
    }

    /** Kolonie (gleiche Größe wie die Heimat) und freier Planet behalten 18. */
    public function test_colony_and_unowned_planet_keep_their_cap(): void
    {
        $this->resetClock();
        $homeId = $this->startGame();
        $player = $this->planet($homeId)->getPlayer();
        self::assertNotNull($player);
        $colony = new Planet(PlanetId::generate(), null, PlanetType::TERRAN, PlanetSize::MEDIUM);
        $free = new Planet(PlanetId::generate(), null, PlanetType::TERRAN, PlanetSize::MEDIUM);
        $player->claimPlanet($colony);
        $colony->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 500));
        $colony->getPopulation()->grow(100);
        $this->fillTo($colony, 18);
        $this->em->persist($colony);
        $this->em->persist($free);
        $this->em->flush();
        $colonyId = $colony->getId();
        $freeId = $free->getId();
        $playerId = $player->getId();
        $this->em->clear();

        $caps = [];
        foreach (self::getContainer()->get(PlayerStatusService::class)->getStatus($playerId)->planets as $view) {
            $caps[$view->id] = $view->buildingSlotCap;
        }
        self::assertSame(22, $caps[(string) $homeId]);
        self::assertSame(18, $caps[(string) $colonyId]);
        self::assertSame(18, $this->planet($freeId)->getEffectiveBuildingSlotCap(new DateTimeImmutable(self::NOW)));
        $this->assertRefused($colonyId, 18);
    }

    private function resetClock(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));
    }

    private function startGame(): PlanetId
    {
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();

        return $player->getPlanets()->first()->getId();
    }

    private function planet(PlanetId $id): Planet
    {
        $planet = self::getContainer()->get(PlanetRepository::class)->find($id);
        self::assertInstanceOf(Planet::class, $planet);

        return $planet;
    }

    private function build(PlanetId $id, BuildingType $type): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new BuildBuildingCommand($id, $type));
    }

    private function assertRefused(PlanetId $id, int $cap): void
    {
        try {
            $this->build($id, BuildingType::IRON_MINE);
        } catch (PlanetSlotsFullException $e) {
            self::assertStringContainsString((string) $cap, $e->getMessage());

            return;
        }
        self::fail('Bau über der Bauplatz-Grenze wurde angenommen.');
    }

    /** Fertige Minen (1 Platz), damit die Warteschlange frei bleibt. */
    private function fillTo(Planet $planet, int $slots): void
    {
        $past = new DateTimeImmutable('2000-01-01 00:00:00');
        while ($planet->getBuildingSlotsUsed() < $slots) {
            $mine = new Building(BuildingId::generate(), BuildingType::IRON_MINE, 1);
            $mine->setFinishedAt($past);
            $planet->addBuilding($mine, $past);
        }
    }

    private function planetWithHq(PlanetSize $size, int $level): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, $size);
        if ($level > 0) {
            $hq = new Building(BuildingId::generate(), BuildingType::HQ, $level);
            $hq->setFinishedAt(new DateTimeImmutable(self::NOW));
            $planet->addBuilding($hq, new DateTimeImmutable(self::NOW));
        }

        return $planet;
    }
}
