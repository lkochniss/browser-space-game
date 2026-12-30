<?php

declare(strict_types=1);

namespace App\Tests\Building\Service;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\BuildingNotInProgressException;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;

final class CancelBuildCommandServiceTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_cancel_initial_build_removes_building_and_refunds(): void
    {
        $planet = $this->bootstrapPlanet();
        $iron = $planet->getResource(ResourceType::IRON_ORE)->getAmount();
        $popFreeBefore = $planet->getPopulation()->getFree();

        // T-172: HUB cost = 50 IRON_ORE + 25 COAL + 5 pop
        $built = $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));

        $hasHub = false;
        foreach ($planet->getBuildings() as $b) {
            if ($b->getType() === BuildingType::HUB) {
                $hasHub = true;
                break;
            }
        }
        self::assertTrue($hasHub);
        self::assertSame($iron - 50, $planet->getResource(ResourceType::IRON_ORE)->getAmount());

        $result = $this->bus->dispatch(new CancelBuildCommand($planet->getId(), $built->getId()));
        self::assertNull($result, 'Initial-Cancel returns null (Building gelöscht)');

        $found = false;
        foreach ($planet->getBuildings() as $b) {
            if ($b->getId()->equals($built->getId())) {
                $found = true;
                break;
            }
        }
        self::assertFalse($found, 'Building nach Cancel weg');

        // Refund 50% von 50 = 25 → Netto -25 IRON
        self::assertSame($iron - 25, $planet->getResource(ResourceType::IRON_ORE)->getAmount(), '50% Iron-Refund');
        self::assertSame($popFreeBefore, $planet->getPopulation()->getFree(), 'Pop voll released');
    }

    public function test_cancel_upgrade_reverts_level_and_refunds(): void
    {
        $planet = $this->bootstrapPlanet();

        // Initial HUB bauen + sofort fertigstellen
        $hub = $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->advanceSeconds(99999);
        $this->em->refresh($hub);

        // T-172: HUB-Upgrade L1→L2 cost = 50×1,5 = 75 IRON + 25×1,5 = 38 COAL
        $ironBefore = $planet->getResource(ResourceType::IRON_ORE)->getAmount();
        $popFreeBefore = $planet->getPopulation()->getFree();
        $this->bus->dispatch(new UpgradeBuildingCommand($planet->getId(), $hub->getId()));

        self::assertSame(2, $hub->getLevel(), 'L2 während Upgrade');
        self::assertFalse($hub->isReady($clock->now()));

        $result = $this->bus->dispatch(new CancelBuildCommand($planet->getId(), $hub->getId()));
        self::assertNotNull($result);
        self::assertSame(1, $result->getLevel(), 'L1 nach Upgrade-Cancel');
        self::assertNull($result->getFinishedAt(), 'finishedAt cleared → ready');
        self::assertTrue($result->isReady($clock->now()));

        // Upgrade-Cost 75 IRON abgezogen, Refund 50% = 37 zurück → Netto -38
        self::assertSame($ironBefore - 38, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        // Upgrade-Pop (20) released → free wieder wie vorher
        self::assertSame($popFreeBefore, $planet->getPopulation()->getFree());
    }

    /** T-214: Stufe 3 im Ausbau auf 4, damit alte, neue und keine Wirkung verschieden sind. */
    public function test_cancel_keeps_old_level_and_refunds_half_of_the_upgrade(): void
    {
        $planet = $this->bootstrapPlanet();
        $clock = self::getContainer()->get(AdjustableClock::class);
        $mine = null;
        foreach ($planet->getBuildings() as $b) {
            if ($b->getType() === BuildingType::IRON_MINE) {
                $mine = $b;
            }
        }
        self::assertNotNull($mine);
        $mine->setLevel(3);
        $mine->setFinishedAt(null);
        $this->em->flush();
        $iron = $planet->getResource(ResourceType::IRON_ORE)->getAmount();
        $popFree = $planet->getPopulation()->getFree();

        $this->bus->dispatch(new UpgradeBuildingCommand($planet->getId(), $mine->getId()));
        self::assertSame($iron - 169, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(3, $mine->getEffectiveLevel($clock->now()));

        $result = $this->bus->dispatch(new CancelBuildCommand($planet->getId(), $mine->getId()));

        self::assertSame(3, $result->getLevel());
        self::assertSame(3, $result->getEffectiveLevel($clock->now()));
        self::assertSame($iron - 85, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame($popFree, $planet->getPopulation()->getFree());
        $clock->advanceSeconds(999_999);
        $this->em->refresh($result);
        self::assertSame(3, $result->getEffectiveLevel($clock->now()), 'the cancelled level 4 never arrives');
    }

    /** T-364: Vor der Änderung kostete Stufe 3 auf 4 der Eisenmine 400 Eisen (50 × 2^3), heute 169. */
    public function test_cancelling_an_upgrade_ordered_at_the_old_price_refunds_no_more_than_half_of_the_new_one(): void
    {
        $planet = $this->bootstrapPlanet();
        $clock = self::getContainer()->get(AdjustableClock::class);
        $mine = null;
        foreach ($planet->getBuildings() as $b) {
            if ($b->getType() === BuildingType::IRON_MINE) {
                $mine = $b;
            }
        }
        self::assertNotNull($mine);
        // Laufender Auftrag von vorher: Stufe schon 4, noch nicht fertig, 400 Eisen sind längst abgebucht.
        $mine->setLevel(4);
        $mine->setFinishedAt($clock->now()->modify('+1 hour'));
        $this->em->flush();
        $iron = $planet->getResource(ResourceType::IRON_ORE)->getAmount();

        $this->bus->dispatch(new CancelBuildCommand($planet->getId(), $mine->getId()));

        // Hälfte von 169, abgerundet; die Hälfte des alten Preises wären 200.
        self::assertSame($iron + 84, $planet->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertSame(3, $mine->getLevel());
    }

    public function test_cancel_finished_building_throws(): void
    {
        $planet = $this->bootstrapPlanet();
        $hub = $this->bus->dispatch(new BuildBuildingCommand($planet->getId(), BuildingType::HUB));
        // Clock voraus → fertig
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds(99999);
        $this->em->refresh($hub);

        $this->expectException(BuildingNotInProgressException::class);
        $this->bus->dispatch(new CancelBuildCommand($planet->getId(), $hub->getId()));
    }

    private function bootstrapPlanet(): \App\Planet\Model\Planet
    {
        self::getContainer()->get(FactionSeedService::class)->seed();
        $playerId = PlayerId::generate();
        $planetId = PlanetId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand($playerId, $planetId));
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);

        // Genug für HUB-Bau und -Ausbau, aber mit Platz im Lager für die Erstattung
        try {
            $planet->getResource(ResourceType::IRON_ORE)->setAmount(500);
        } catch (\Throwable) {
            $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, 500));
        }
        try {
            $planet->getResource(ResourceType::COAL)->setAmount(500);
        } catch (\Throwable) {
            $planet->addResource(Resource::generateWithAmount(ResourceType::COAL, 500));
        }
        $planet->getPopulation()->grow(500);
        $this->em->flush();

        return $planet;
    }
}
