<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;

/** T-364: Die Heimat baut das HQ direkt nach dem Claim bis Stufe 4 aus, ohne Depot und ohne Umverteilen. */
final class HomeHqUpgradesFitStorageTest extends IntegrationTestCase
{
    public function test_the_home_affords_hq_2_3_and_4_with_what_its_storage_holds(): void
    {
        self::getContainer()->get(FactionSeedService::class)->seed();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $clock = self::getContainer()->get(AdjustableClock::class);
        $ledger = self::getContainer()->get(StockLedger::class);
        $planetId = PlanetId::generate();
        $bus->dispatch(new ClaimStartPlanetCommand(PlayerId::generate(), $planetId));
        $planet = self::getContainer()->get(PlanetRepository::class)->find($planetId);
        $hq = $this->hq($planet);

        foreach ([2 => [300, 150], 3 => [450, 225], 4 => [675, 338]] as $level => [$iron, $coal]) {
            // credit() hält sich wie jede Förderung an den Anteil: mehr als die Grenze kommt nicht an.
            foreach ([ResourceType::IRON_ORE, ResourceType::COAL] as $resource) {
                $ledger->credit($planet, $resource, 1_000_000, $clock->now());
                self::assertSame($planet->getStorageLimitQuantity($resource, $clock->now()), $planet->getResourceAmount($resource));
            }
            // Arbeiter und Wohnraum sind keine Lagerfrage.
            $planet->getPopulation()->setCap(1000);
            $planet->getPopulation()->grow(20);
            $this->em->flush();
            $before = [$planet->getResourceAmount(ResourceType::IRON_ORE), $planet->getResourceAmount(ResourceType::COAL)];

            $bus->dispatch(new UpgradeBuildingCommand($planetId, $hq->getId()));

            self::assertSame(
                [$before[0] - $iron, $before[1] - $coal],
                [$planet->getResourceAmount(ResourceType::IRON_ORE), $planet->getResourceAmount(ResourceType::COAL)],
                "HQ $level",
            );
            $clock->advanceSeconds(99_999);
            self::assertSame($level, $hq->getEffectiveLevel($clock->now()));
        }
    }

    private function hq(Planet $planet): Building
    {
        foreach ($planet->getBuildings() as $building) {
            if ($building->getType() === BuildingType::HQ) {
                return $building;
            }
        }
        self::fail('no HQ after the claim');
    }
}
