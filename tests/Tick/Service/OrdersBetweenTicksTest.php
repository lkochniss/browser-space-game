<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Model\Building;
use App\Building\Service\DemolitionRefund;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\QueueResearchCommand;
use App\Research\Model\ActiveResearch;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use App\Tick\ValueObject\TimeAdvanceResult;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-346: Was zwischen zwei Ticks gebucht wird und was auf den nächsten Tick wartet. Ein langer Sprung ergibt denselben
 * Weltzustand wie der Hintergrundlauf (T-044), der alle paar Sekunden bucht.
 */
final class OrdersBetweenTicksTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use WorldSnapshots;

    private const START = '2030-01-01 12:00:00';
    private const TICK = 900;
    /** Flugzeit einer Etappe und ihr Vorrat (siehe `FlightRouteTest`). */
    private const LEG = 13_600;
    private const LEG_SUPPLIES = 114;
    /** So viel tankt die Flotte am Stopp, wenn genug da ist: eine Reserve kommt dazu. */
    private const FULL_TANK = 192;
    /** Die Ankunft am Stopp liegt 100 s nach Tick 15, der nächste Tick 800 s später. */
    private const TICK_BEFORE_STOP = 15;

    private AdjustableClock $clock;
    private CommandBusInterface $bus;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable(self::START));
        self::getContainer()->get(WorldTickStore::class)->start($this->clock->now());
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0);
    }

    // --- Wartende Flotte ----------------------------------------------------------------------

    /** @return iterable<string, array{int}> */
    public static function stepSizes(): iterable
    {
        yield 'je Tick' => [self::TICK];
        yield 'neben der Tick-Grenze' => [700];
        yield 'Hintergrundlauf' => [100];
    }

    /** Der Vorrat entsteht mitten im Sprung: das Wasser kommt aus der Produktion des Stopps. */
    #[DataProvider('stepSizes')]
    public function test_a_waiting_fleet_leaves_at_the_same_tick_in_one_jump_and_in_short_steps(int $step): void
    {
        [$fleet, $stop] = $this->fleetToStop(oxygen: 500);
        $stop->ensureResource(ResourceType::WATER)->setAmount(self::LEG_SUPPLIES - 1);
        $stop->addBuilding(Building::createNewBuilding(BuildingType::HUB));
        $plant = Building::createNewBuilding(BuildingType::WATER_RECLAIMER);
        $plant->setFinishedAt($this->time(self::TICK_BEFORE_STOP * self::TICK + 1000));
        $stop->addBuilding($plant);
        $this->em->flush();

        $this->assertSameBothWays(self::LEG + 4 * self::TICK, $step);

        // Fertig vor Tick 17: dessen Ertrag reicht, die Flotte fliegt zu diesem Tick.
        $this->assertDeparture($fleet, (self::TICK_BEFORE_STOP + 2) * self::TICK);
    }

    public function test_a_waiting_fleet_does_not_leave_between_two_ticks(): void
    {
        [$fleet, $stop] = $this->fleetToStop(oxygen: 0);
        $this->advanceTo(self::LEG);
        self::assertTrue($this->reload($fleet)->isWaitingAtStopover());
        $this->em->find(Planet::class, $stop->getId())->ensureResource(ResourceType::OXYGEN)->setAmount(500);
        $this->em->flush();

        $this->advanceTo(self::LEG + 799);
        self::assertTrue($this->reload($fleet)->isWaitingAtStopover());

        $this->advanceTo(self::LEG + 800);
        $this->assertDeparture($fleet, (self::TICK_BEFORE_STOP + 1) * self::TICK);
    }

    /** T-347: Der Tick versucht die wartenden Flotten aller Spieler, nicht nur die des ersten. */
    public function test_a_waiting_fleet_of_a_second_player_leaves_at_the_tick_too(): void
    {
        [$first, $firstStop] = $this->fleetToStop(oxygen: 0);
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0);
        [$second, $secondStop] = $this->fleetToStop(oxygen: 0);
        $this->advanceTo(self::LEG);
        foreach ([$firstStop, $secondStop] as $stop) {
            $this->em->find(Planet::class, $stop->getId())->ensureResource(ResourceType::OXYGEN)->setAmount(500);
        }
        $this->em->flush();

        $this->advanceTo(self::LEG + 800);

        $departure = (self::TICK_BEFORE_STOP + 1) * self::TICK;
        $this->assertDeparture($first, $departure);
        $this->assertDeparture($second, $departure);
    }

    /** @return iterable<string, array{int, int}> */
    public static function lossesAtTheStop(): iterable
    {
        foreach (self::stepSizes() as $name => [$step]) {
            yield "vor der Ankunft, $name" => [-50, $step];
            yield "nach der Ankunft, $name" => [200, $step];
        }
    }

    /** Ein Abriss kostet Lagerplatz. Nach der Ankunft hat die Flotte schon getankt, vorher tankt sie vom Rest. */
    #[DataProvider('lossesAtTheStop')]
    public function test_a_demolition_at_the_stop_counts_from_the_moment_it_is_due(int $offset, int $step): void
    {
        [$fleet, $stop] = $this->fleetToStop(oxygen: 500);
        $this->demolishDepot($stop, self::LEG + $offset, StorageKind::WATER_TANK);
        $this->em->flush();
        // Im Lager über der Grenze: erst der fertige Abriss lässt den Überhang verfallen.
        $stop->ensureResource(ResourceType::WATER)->setAmount(3000);
        $this->em->flush();

        $this->assertSameBothWays(self::LEG + 2 * self::TICK, $step);

        $this->assertDeparture($fleet, self::LEG);
        $stop = $this->em->find(Planet::class, $stop->getId());
        $limit = StorageKind::WATER_TANK->getBaseVolume();
        self::assertSame($offset < 0 ? $limit - self::FULL_TANK : $limit, $stop->getResourceAmount(ResourceType::WATER));
    }

    // --- Vorgemerkte Forschung ----------------------------------------------------------------

    /** @return iterable<string, array{int, int, int}> */
    public static function refundsForResearch(): iterable
    {
        foreach (self::stepSizes() as $name => [$step]) {
            yield "Erstattung vorher, $name" => [1000, 1200, $step];
            yield "Erstattung danach, $name" => [1400, 2 * self::TICK, $step];
        }
    }

    /** Die laufende Forschung endet nach 1200 s, der nächsten fehlt genau die Erstattung. */
    #[DataProvider('refundsForResearch')]
    public function test_queued_research_that_needs_a_refund_starts_at_the_same_time(int $refundAt, int $startsAt, int $step): void
    {
        $this->home->addBuilding(Building::createNewBuilding(BuildingType::RESEARCH_LAB));
        $iron = $this->demolishDepot($this->home, $refundAt);
        $this->home->ensureResource(ResourceType::COAL)->setAmount(500);
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(100 - $iron);
        $this->em->persist(ActiveResearch::generate($this->player, 'basic_mining', 1, $this->time(0), $this->time(1200)));
        $this->em->flush();
        $this->bus->dispatch(new QueueResearchCommand($this->player->getId(), 'mining_efficiency'));

        $save = $this->dump();
        $this->advanceTo($startsAt + 10);
        $active = $this->em->getRepository(ActiveResearch::class)->findAll();
        self::assertCount(1, $active);
        self::assertSame('mining_efficiency', $active[0]->getNodeSlug());
        self::assertSame($this->time($startsAt)->getTimestamp(), $active[0]->getStartedAt()->getTimestamp());

        $this->restore($save, $this->time(0));
        $this->assertSameBothWays(3 * self::TICK, $step);
    }

    /** Vorgemerkt, als die vorige schon fertig, aber noch nicht gebucht war: sie startet zur Vormerkung, nicht erst im Tick. */
    public function test_research_queued_after_an_unbooked_completion_starts_without_a_tick(): void
    {
        $this->home->addBuilding(Building::createNewBuilding(BuildingType::RESEARCH_LAB));
        $this->home->ensureResource(ResourceType::COAL)->setAmount(500);
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(500);
        $this->em->persist(ActiveResearch::generate($this->player, 'basic_mining', 1, $this->time(0), $this->time(100)));
        $this->em->flush();
        $this->clock->reset($this->time(120));
        $this->bus->dispatch(new QueueResearchCommand($this->player->getId(), 'mining_efficiency'));

        self::assertSame(0, $this->advanceTo(130)->ticksProcessed);

        $active = $this->em->getRepository(ActiveResearch::class)->findAll();
        self::assertCount(1, $active);
        self::assertSame($this->time(120)->getTimestamp(), $active[0]->getStartedAt()->getTimestamp());
    }

    // --- Ohne Tick ----------------------------------------------------------------------------

    public function test_due_orders_are_still_booked_without_a_tick(): void
    {
        [$fleet, $stop] = $this->fleetToStop(oxygen: 500);
        $iron = $this->demolishDepot($this->home, self::LEG - 20);
        $before = $this->home->getResourceAmount(ResourceType::IRON_ORE);
        $this->em->persist(ActiveResearch::generate($this->player, 'basic_mining', 1, $this->time(0), $this->time(self::LEG - 10)));
        $this->em->flush();
        $this->advanceTo(self::TICK_BEFORE_STOP * self::TICK);

        $result = $this->advanceTo(self::LEG);

        self::assertSame([0, 1], [$result->ticksProcessed, $result->researchCompleted]);
        self::assertSame($before + $iron, $this->em->find(Planet::class, $this->home->getId())->getResourceAmount(ResourceType::IRON_ORE));
        // Am Stopp getankt und zur Ankunftszeit weitergeflogen.
        $this->assertDeparture($fleet, self::LEG);
        self::assertSame(500 - self::FULL_TANK, $this->em->find(Planet::class, $stop->getId())->getResourceAmount(ResourceType::OXYGEN));

        $this->advanceTo(30 * self::TICK);
        $arrived = $this->advanceTo(2 * self::LEG);
        self::assertSame(1, $arrived->fleetsArrived);
        self::assertTrue($this->reload($fleet)->isDocked());
    }

    // --- Helfer -------------------------------------------------------------------------------

    /**
     * Eine Flotte mit Vorrat für eine Etappe auf dem Weg über einen Stopp zu einem eigenen Ziel.
     *
     * @return array{Fleet, Planet}
     */
    private function fleetToStop(int $oxygen): array
    {
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $stop = $this->planet(2);
        $target = $this->planet(4);
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(self::LEG_SUPPLIES);
            $stop->ensureResource($type)->setAmount(1000);
        }
        $stop->ensureResource(ResourceType::OXYGEN)->setAmount($oxygen);
        $ship = new Ship(id: ShipId::generate(), type: ShipType::TRANSPORT_LARGE, populationAssigned: 0, cargoVolumeCapacity: 500);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        self::assertSame($this->time(self::LEG)->getTimestamp(), $fleet->getArrivedAt()->getTimestamp());

        return [$fleet, $stop];
    }

    /** @return int erstattetes Eisenerz */
    private function demolishDepot(Planet $planet, int $dueAt, StorageKind $kind = StorageKind::BULK): int
    {
        $depot = Building::createNewBuilding(BuildingType::DEPOT, $kind);
        $depot->recordPaidLevel();
        $depot->startDemolition($this->time($dueAt));
        $planet->addBuilding($depot);
        foreach ((new DemolitionRefund())->of($depot)->iterateResources() as [$type, $amount]) {
            if ($type === ResourceType::IRON_ORE) {
                return $amount;
            }
        }
        self::fail('Das Depot erstattet kein Eisenerz.');
    }

    private function planet(int $x): Planet
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 0);
        $this->em->persist($system);
        $planet = Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($planet);
        $this->player->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function assertSameBothWays(int $seconds, int $step): void
    {
        $save = $this->dump();
        $start = $this->clock->now();
        $this->advanceTo($seconds);
        $atOnce = $this->comparable($this->dump());

        $this->restore($save, $start);
        for ($at = $step; $at < $seconds; $at += $step) {
            $this->advanceTo($at);
        }
        $this->advanceTo($seconds);

        self::assertSame($atOnce, $this->comparable($this->dump()));
    }

    private function assertDeparture(Fleet $fleet, int $seconds): void
    {
        $fleet = $this->reload($fleet);
        self::assertTrue($fleet->isInTransit());
        self::assertSame($this->time($seconds)->getTimestamp(), $fleet->getDepartedAt()->getTimestamp());
    }

    private function advanceTo(int $seconds): TimeAdvanceResult
    {
        $this->clock->reset($this->time($seconds));

        return self::getContainer()->get(WorldTickService::class)->advanceTo($this->clock->now());
    }

    private function reload(Fleet $fleet): Fleet
    {
        $this->em->clear();

        return $this->em->find(Fleet::class, $fleet->getId());
    }

    private function time(int $seconds): DateTimeImmutable
    {
        return (new DateTimeImmutable(self::START))->modify(sprintf('+%d seconds', $seconds));
    }
}
