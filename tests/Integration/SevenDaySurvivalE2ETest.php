<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\StartResearchCommand;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tick\Service\TimeAdvanceService;
use DomainException;

/**
 * T-276: A scripted game from the real start, game actions only (no fixtures, no gifted supplies).
 * The player looks in once per tick and works down one build plan: survive 7 days on the home planet
 * and keep a colony in the home system alive 2 days after founding it.
 */
final class SevenDaySurvivalE2ETest extends IntegrationTestCase
{
    private const SEVEN_DAYS = 672;
    private const TWO_DAYS = 192;
    /** The script founds the colony well before this; later would mean the early game got much slower. */
    private const LATEST_FOUNDING = self::SEVEN_DAYS - self::TWO_DAYS;

    /** T-321: half a day between the finished shipyard and the start of the colony ship. */
    private const LONGEST_WAIT_FOR_COLONY_SHIP = 48;

    private PlayerId $playerId;

    public function test_scripted_player_survives_seven_days_and_keeps_a_home_system_colony(): void
    {
        self::getContainer()->get(AdjustableClock::class)->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = PlayerId::generate();
        $this->act(new ClaimStartPlanetCommand($this->playerId, PlanetId::generate()));
        $this->splitBulkStorage();
        $time = self::getContainer()->get(TimeAdvanceService::class);

        $colonyId = null;
        $founded = null;
        $colonyPopAfterTwoDays = null;
        $homePopAfterSevenDays = null;
        for ($tick = 1; $tick <= self::SEVEN_DAYS; ++$tick) {
            $time->advance($this->playerId, 900);
            $this->em->clear();

            $colonyId = $this->playHome($colonyId);
            $colony = $colonyId === null ? null : $this->ownPlanet($colonyId);
            if ($colony !== null) {
                $founded ??= $tick;
                $this->playColony($colonyId);
                if ($tick === $founded + self::TWO_DAYS) {
                    $colonyPopAfterTwoDays = $this->ownPlanet($colonyId)?->getPopulation()->getTotal();
                }
            }
            if ($tick === self::SEVEN_DAYS) {
                $homePopAfterSevenDays = $this->home()->getPopulation()->getTotal();
            }
        }

        self::assertGreaterThan(0, $homePopAfterSevenDays, 'home planet has no population after 7 days');
        self::assertNotNull($founded, 'no colony was founded in the home system');
        self::assertLessThanOrEqual(self::LATEST_FOUNDING, $founded);
        self::assertGreaterThan(0, $colonyPopAfterTwoDays, 'colony has no population 2 days after founding');
        self::assertEquals(
            $this->home()->getSolarSystem()?->getId(),
            $this->ownPlanet($colonyId)?->getSolarSystem()?->getId(),
        );
    }

    /** T-321: same player and build plan as above, one look per tick. */
    public function test_the_colony_ship_is_started_at_most_half_a_day_after_the_shipyard_is_finished(): void
    {
        $clock = self::getContainer()->get(AdjustableClock::class);
        $clock->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = PlayerId::generate();
        $this->act(new ClaimStartPlanetCommand($this->playerId, PlanetId::generate()));
        $this->splitBulkStorage();
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $ships = self::getContainer()->get(ShipRepository::class);

        $colonyId = null;
        $yardFinished = null;
        $shipStarted = null;
        for ($tick = 1; $tick <= self::SEVEN_DAYS && $shipStarted === null; ++$tick) {
            $time->advance($this->playerId, 900);
            $this->em->clear();
            if ($yardFinished === null && $this->home()->hasShipyard($clock->now())) {
                $yardFinished = $tick;
            }

            $colonyId = $this->playHome($colonyId);
            if ($ships->findAll() !== []) {
                $shipStarted = $tick;
            }
        }

        self::assertNotNull($yardFinished, 'no shipyard was finished within 7 days');
        self::assertNotNull($shipStarted, 'no colony ship was started within 7 days');
        self::assertSame(ShipType::COLONY_SHIP, $ships->findAll()[0]->getType());
        $wait = $shipStarted - $yardFinished;
        self::assertLessThanOrEqual(
            self::LONGEST_WAIT_FOR_COLONY_SHIP,
            $wait,
            sprintf('colony ship started %d ticks after the shipyard (tick %d -> %d)', $wait, $yardFinished, $shipStarted),
        );
    }

    /** @return PlanetId|null target of the colony ship once it has been sent */
    private function playHome(?PlanetId $colonyId): ?PlanetId
    {
        $this->ensure(BuildingType::WATER_RECLAIMER, 3);
        $this->ensure(BuildingType::AGRI_DOME, 2);
        $this->ensure(BuildingType::ATMOSPHERIC_PROCESSOR, 1);
        $this->ensure(BuildingType::RESEARCH_LAB, 1);
        $this->research('basic_mining');
        if ($this->researched('basic_mining')) {
            $this->ensure(BuildingType::COAL_MINE, 1);
            if (!$this->researched('advanced_mining')) {
                $this->ensure(BuildingType::COPPER_MINE, 1);
            }
        }
        $this->ensure(BuildingType::IRON_MINE, 2);
        $this->research('metallurgy');
        if ($this->researched('metallurgy')) {
            $this->ensure(BuildingType::IRON_SMELTER, 2);
        }
        $this->research('shipbuilding');
        $this->research('advanced_mining');
        if (!$this->researched('advanced_mining')) {
            return $colonyId;
        }

        // Copper has done its job, the shipyard needs the slot.
        $this->demolish(BuildingType::COPPER_MINE);
        $this->ensure(BuildingType::HQ, 2);
        $this->ensure(BuildingType::ALUMINUM_MINE, 1);
        $this->ensure(BuildingType::TITANIUM_MINE, 1);
        $this->ensure(BuildingType::SHIPYARD, 1);
        if ($colonyId !== null) {
            return $colonyId;
        }

        $ship = null;
        foreach (self::getContainer()->get(ShipRepository::class)->findAll() as $candidate) {
            $ship = $candidate;
        }
        if ($ship === null) {
            $this->act(new BuildShipCommand($this->home()->getId(), ShipType::COLONY_SHIP));

            return null;
        }
        // T-320: the colony takes two days of water, food and (without air) oxygen along, home has to produce a surplus.
        $this->ensure(BuildingType::WATER_RECLAIMER, 4);
        $this->ensure(BuildingType::AGRI_DOME, 4);
        $target = $this->targetInHomeSystem();

        $this->expandStorageFor($ship->getId(), $target);

        return $this->act(new ColonizePlanetCommand($ship->getId(), $target)) ? $target : null;
    }

    /** T-320: a depot level whenever the home planet cannot store the two-day supplies of the target. */
    private function expandStorageFor(ShipId $ship, PlanetId $target): void
    {
        $cause = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($ship, $target)->cause;
        $kind = $cause instanceof InsufficientColonyProvisionsException ? ($cause->tooSmall[0] ?? null)?->resource->getStorageKind() : null;
        if ($kind === null) {
            return;
        }
        $home = $this->home();
        $depot = $this->buildings($home, BuildingType::DEPOT)[0] ?? null;
        $this->act($depot === null
            ? new BuildBuildingCommand($home->getId(), BuildingType::DEPOT, $kind)
            : new UpgradeBuildingCommand($home->getId(), $depot->getId(), $kind));
    }

    private function playColony(PlanetId $colonyId): void
    {
        foreach ([BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::HUB, BuildingType::ATMOSPHERIC_PROCESSOR] as $type) {
            $colony = $this->ownPlanet($colonyId);
            if ($colony !== null && $this->buildings($colony, $type) === []) {
                $this->act(new BuildBuildingCommand($colonyId, $type));
            }
        }
    }

    /** One of the two home system planets that always carry iron. */
    private function targetInHomeSystem(): PlanetId
    {
        foreach ($this->home()->getSolarSystem()?->getPlanets() ?? [] as $planet) {
            if ($planet->getPlayer() === null && \in_array($planet->getType(), [PlanetType::TERRAN, PlanetType::BARREN, PlanetType::VOLCANIC], true)) {
                return $planet->getId();
            }
        }
        self::fail('home system has no free planet with iron');
    }

    /** T-357: the start split leaves too little room for the aluminium of the shipyard. */
    private function splitBulkStorage(): void
    {
        self::assertTrue($this->act(new SetBulkSharesCommand($this->playerId, $this->home()->getId(), [
            'iron_ore' => 38, 'coal' => 16, 'copper_ore' => 10, 'silicon' => 14, 'aluminum_ore' => 9, 'titanium_ore' => 7, 'uranium_ore' => 6,
        ])));
    }

    /** Builds the type or raises it by one level; refusals just mean "not yet". */
    private function ensure(BuildingType $type, int $level): void
    {
        $home = $this->home();
        $building = $this->buildings($home, $type)[0] ?? null;
        if ($building === null) {
            $this->act(new BuildBuildingCommand($home->getId(), $type));
        } elseif ($building->getLevel() < $level) {
            $this->act(new UpgradeBuildingCommand($home->getId(), $building->getId()));
        }
    }

    private function demolish(BuildingType $type): void
    {
        $home = $this->home();
        $building = $this->buildings($home, $type)[0] ?? null;
        if ($building !== null) {
            $this->act(new DemolishBuildingCommand($home->getId(), $building->getId()));
        }
    }

    private function research(string $slug): void
    {
        if (!$this->researched($slug)) {
            $this->act(new StartResearchCommand($this->playerId, $slug));
        }
    }

    private function researched(string $slug): bool
    {
        return self::getContainer()->get(PlayerResearchRepository::class)->findOneByPlayerAndSlug($this->player(), $slug) !== null;
    }

    private function act(CommandInterface $command): bool
    {
        try {
            self::getContainer()->get(CommandBusInterface::class)->dispatch($command);

            return true;
        } catch (DomainException) {
            return false;
        } finally {
            $this->em->clear();
        }
    }

    /** @return list<Building> */
    private function buildings(Planet $planet, BuildingType $type): array
    {
        return array_values(array_filter(
            $planet->getBuildings()->toArray(),
            static fn (Building $building): bool => $building->getType() === $type && !$building->isBeingDemolished(),
        ));
    }

    private function player(): Player
    {
        return self::getContainer()->get(PlayerRepository::class)->find($this->playerId) ?? self::fail('player lost');
    }

    private function home(): Planet
    {
        foreach ($this->player()->getPlanets() as $planet) {
            if ($planet->isHomePlanet()) {
                return $planet;
            }
        }
        self::fail('home planet lost');
    }

    private function ownPlanet(PlanetId $id): ?Planet
    {
        foreach ($this->player()->getPlanets() as $planet) {
            if ($planet->getId()->equals($id)) {
                return $planet;
            }
        }

        return null;
    }
}
