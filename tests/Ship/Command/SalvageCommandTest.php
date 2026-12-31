<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Common\Interface\AdvanceableClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\Poi;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\StorageTooSmall;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Research\Model\PlayerResearch;
use App\Ship\Command\JettisonCargoCommand;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Command\StopSalvageCommand;
use App\Ship\Exception\InsufficientShipSuppliesException;
use App\Ship\Exception\InvalidSalvageTargetException;
use App\Ship\Exception\NotASalvageShipException;
use App\Ship\Exception\PoiNotFoundException;
use App\Ship\Exception\SalvageTargetNotInSystemException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

final class SalvageCommandTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_start_salvage_marks_ship_active(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();

        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            $field->getId(),
            ResourceType::IRON_ORE,
        ));

        $this->em->clear();
        $reloaded = self::getContainer()->get(ShipRepository::class)->find($ship->getId());

        self::assertTrue($reloaded->isSalvaging());
        self::assertSame($field->getId()->__toString(), $reloaded->getSalvageTargetPoiId());
        self::assertSame(ResourceType::IRON_ORE, $reloaded->getSalvageResourceType());
        self::assertNotNull($reloaded->getSalvageLastTickAt());
    }

    public function test_start_salvage_rejects_non_salvage_ship(): void
    {
        [$ship, $field] = $this->seedSalvageScenario(shipType: ShipType::GENERIC);

        $this->expectException(NotASalvageShipException::class);
        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            $field->getId(),
            ResourceType::IRON_ORE,
        ));
    }

    public function test_start_salvage_rejects_ship_in_different_system(): void
    {
        [$ship, , $otherSystem] = $this->seedSalvageScenarioWithCrossSystem();
        $foreignField = new AsteroidField(
            id: PoiId::generate(),
            solarSystem: $otherSystem,
            contents: [ResourceType::IRON_ORE->value => 1000],
        );
        $this->em->persist($foreignField);
        $this->em->flush();

        $this->expectException(SalvageTargetNotInSystemException::class);
        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            $foreignField->getId(),
            ResourceType::IRON_ORE,
        ));
    }

    public function test_start_salvage_rejects_when_field_lacks_resource(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();

        $this->expectException(InvalidSalvageTargetException::class);
        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            $field->getId(),
            ResourceType::URANIUM_ORE, // not in field
        ));
    }

    public function test_start_salvage_rejects_when_poi_not_asteroid_field(): void
    {
        [$ship, , $system] = $this->seedSalvageScenarioWithCrossSystem();
        $genericPoi = new Poi(PoiId::generate(), $system, 'Other-POI');
        $this->em->persist($genericPoi);
        $this->em->flush();

        $this->expectException(InvalidSalvageTargetException::class);
        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            $genericPoi->getId(),
            ResourceType::IRON_ORE,
        ));
    }

    public function test_stop_salvage_clears_state(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();

        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            $field->getId(),
            ResourceType::IRON_ORE,
        ));
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        $this->em->clear();
        $reloaded = self::getContainer()->get(ShipRepository::class)->find($ship->getId());

        self::assertFalse($reloaded->isSalvaging());
        self::assertNull($reloaded->getSalvageTargetPoiId());
        self::assertNull($reloaded->getSalvageResourceType());
        self::assertNull($reloaded->getSalvageLastTickAt());
    }

    /** T-281: Stoppen rechnet die Zeit seit dem letzten Tick ab. */
    public function test_stop_salvage_books_the_time_since_the_last_tick(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $water = $ship->getSupply(ResourceType::WATER);

        $clock->advanceSeconds(600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        $this->em->clear();
        $reloaded = self::getContainer()->get(ShipRepository::class)->find($ship->getId());
        self::assertSame(500, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(500, self::getContainer()->get(PoiRepository::class)->find($field->getId())->getAmount(ResourceType::IRON_ORE));
        self::assertSame($water - 1, $reloaded->getSupply(ResourceType::WATER));
        self::assertFalse($reloaded->isSalvaging());
    }

    public function test_stop_salvage_stays_within_the_field(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(3600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        $this->em->clear();
        self::assertSame(1000, self::getContainer()->get(ShipRepository::class)->find($ship->getId())->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertNull(self::getContainer()->get(PoiRepository::class)->find($field->getId()));
    }

    /**
     * T-281: Überfällige Welt-Ticks ändern nichts am Ergebnis. Stoppen rechnet wie der Tick je Abschnitt ab.
     */
    public function test_stop_salvage_with_overdue_ticks_costs_as_much_as_running_them(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        self::getContainer()->get(WorldTickStore::class)->start($clock->now());
        $clock->advanceSeconds(600);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $water = $ship->getSupply(ResourceType::WATER);

        $clock->advanceSeconds(600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        $this->em->clear();
        $reloaded = self::getContainer()->get(ShipRepository::class)->find($ship->getId());
        self::assertSame(500, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame($water - 2, $reloaded->getSupply(ResourceType::WATER), 'ein Tick dazwischen: zwei Abschnitte');
    }

    public function test_repeated_start_and_stop_never_beats_continuous_salvage(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        $planet = $ship->getPlanet();
        $planet->ensureResource(ResourceType::WATER)->setAmount(500);
        $planet->ensureResource(ResourceType::FOOD)->setAmount(500);
        $planet->ensureResource(ResourceType::OXYGEN)->setAmount(500);
        $ship->setSupplies(0, 0, 0);
        $this->em->flush();
        $supplies = static fn (): int => $planet->getResourceAmount(ResourceType::WATER) + $ship->getSupply(ResourceType::WATER);
        $before = $supplies();

        foreach ([1, 1, 7, 59, 61, 2, 3] as $seconds) {
            $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
            $clock->advanceSeconds($seconds);
            $this->bus->dispatch(new StopSalvageCommand($ship->getId()));
            $this->bus->dispatch(new StopSalvageCommand($ship->getId()));
        }

        // Durchgehend: 134 s ergeben 111 Einheiten und kosten 1 Vorrat.
        self::assertLessThanOrEqual(111, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertGreaterThanOrEqual(1, $before - $supplies());
    }

    /** T-281: Der Frachtraum begrenzt auch die Abrechnung beim Stoppen: frei sind 100 m³ = 50 Erz, möglich wären 500. */
    public function test_stop_salvage_stays_within_the_hold(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $ship->loadResourceCargo(ResourceType::WATER, 2900);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(50, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(0, $reloaded->getCargoVolumeFree());
        self::assertSame(950, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertFalse($reloaded->isSalvaging());
    }

    /** T-281: Ist der Frachtraum beim Stoppen schon voll, verlässt nichts das Feld. */
    public function test_stop_salvage_with_an_already_full_hold_takes_nothing(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $ship->loadResourceCargo(ResourceType::WATER, 3000);
        $this->em->flush();

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(0, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(1000, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertFalse($reloaded->isSalvaging());
    }

    /** T-281: 1 Vorrat reicht für 1 Tick (750 Erz), nicht für die ganze Stunde (3000). */
    public function test_stop_salvage_with_a_nearly_empty_tank_pays_only_one_tick(): void
    {
        [$ship, $field] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $ship->setSupplies(1, 1, 1);
        $this->em->flush();

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(3600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(750, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(9250, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame(0, $reloaded->getTankTicks());
    }

    /** T-281: An einem fremden Planeten bleibt beim Stoppen der Heimweg im Tank. */
    public function test_stop_salvage_away_from_home_keeps_the_way_home_reserve(): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $foreign = Planet::generatePlanet(PlanetId::generate());
        $foreign->setSolarSystem($system);
        $this->em->persist($foreign);
        $ship->setPlanet($foreign);
        $reserve = self::getContainer()->get(FlightPlanner::class)->reserveOf($ship);
        self::assertGreaterThan(0, $reserve);
        $ship->setSupplies($reserve + 2, $reserve + 2, $reserve + 2);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(3600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded] = $this->reload($ship, $field);
        self::assertSame(1500, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE), '2 Ticks Arbeit');
        self::assertSame($reserve, $reloaded->getTankTicks());
    }

    /** T-281: Auch ein Trümmerfeld wird beim Stoppen abgerechnet. */
    public function test_stop_salvage_books_a_debris_field(): void
    {
        [$ship, , $system] = $this->seedSalvageScenario();
        $debris = new DebrisField(PoiId::generate(), $system, contents: [ResourceType::DEBRIS_LOW->value => 1000]);
        $this->em->persist($debris);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $debris->getId(), ResourceType::DEBRIS_LOW));
        $water = $ship->getSupply(ResourceType::WATER);

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded, $reloadedField] = $this->reload($ship, $debris);
        self::assertSame(500, $reloaded->getCargo()->getResource(ResourceType::DEBRIS_LOW));
        self::assertSame(500, $reloadedField->getAmount(ResourceType::DEBRIS_LOW));
        self::assertSame($water - 1, $reloaded->getSupply(ResourceType::WATER));
    }

    /** T-350: Die Bergung bis jetzt zählt vor dem Abwerfen. */
    public function test_jettisoning_books_the_running_salvage_first(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);

        $this->bus->dispatch(new JettisonCargoCommand($ship->getOwner()->getId(), $ship->getId(), ResourceType::IRON_ORE, 100));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(400, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(500, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertTrue($reloaded->isSalvaging());
    }

    /** T-281: Die beim Stoppen nachgerechneten Ticks bucht der folgende Weltlauf nicht noch einmal. */
    public function test_advancing_the_world_after_stop_books_nothing_twice(): void
    {
        [$ship, $field] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $this->em->flush();
        $playerId = $ship->getOwner()->getId();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        self::getContainer()->get(WorldTickStore::class)->start($clock->now());
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        $clock->advanceSeconds(2000);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));
        [$stopped] = $this->reload($ship, $field);
        $tank = $stopped->getTankTicks();

        $clock->advanceSeconds(1800);
        $result = self::getContainer()->get(WorldTickService::class)->advanceTo($clock->now(), $playerId);

        self::assertSame(4, $result->ticksProcessed);
        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        // 900 s + 900 s + 200 s: 750 + 750 + 166.
        self::assertSame(1666, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(8334, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame($tank, $reloaded->getTankTicks());
        self::assertFalse($reloaded->isSalvaging());
    }

    /** @return iterable<string, array{bool}> */
    public static function ticksRunOrOverdue(): iterable
    {
        yield 'Ticks gelaufen' => [true];
        yield 'Ticks überfällig' => [false];
    }

    /**
     * T-281: Abschnitte 293, 900, 900 und 307 s ergeben 244 + 750 + 750 + 255 Erz und 4 Vorrat, ob die Ticks vorher liefen oder
     * erst beim Stoppen nachgerechnet werden. In einem Stück wären es 2000 Erz und 3 Vorrat.
     */
    #[DataProvider('ticksRunOrOverdue')]
    public function test_stop_salvage_gives_the_same_whether_ticks_ran_or_are_overdue(bool $runTicks): void
    {
        [$ship, $field] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $this->em->flush();
        $playerId = $ship->getOwner()->getId();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        self::getContainer()->get(WorldTickStore::class)->start($clock->now());
        $clock->advanceSeconds(607);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        [$started] = $this->reload($ship, $field);
        $tank = $started->getTankTicks();

        $clock->advanceSeconds(2400);
        if ($runTicks) {
            self::getContainer()->get(WorldTickService::class)->advanceTo($clock->now(), $playerId);
        }
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(1999, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(8001, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame($tank - 4, $reloaded->getTankTicks());
    }

    /**
     * T-281: Start/Stopp in Schleife über Tickgrenzen hinweg. Durchgehend ergeben 2331 s 1942 Erz und kosten 3 Vorrat.
     */
    public function test_start_stop_loop_across_ticks_never_beats_continuous_salvage(): void
    {
        [$ship, $field] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $this->em->flush();
        $playerId = $ship->getOwner()->getId();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        self::getContainer()->get(WorldTickStore::class)->start($clock->now());

        $spent = 0;
        foreach ([7, 59, 901, 1, 1300, 61, 2] as $seconds) {
            $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
            [$started] = $this->reload($ship, $field);
            $tank = $started->getTankTicks();
            $clock->advanceSeconds($seconds);
            self::getContainer()->get(WorldTickService::class)->advanceTo($clock->now(), $playerId);
            $this->bus->dispatch(new StopSalvageCommand($ship->getId()));
            $this->bus->dispatch(new StopSalvageCommand($ship->getId()));
            [$stopped] = $this->reload($ship, $field);
            $spent += $tank - $stopped->getTankTicks();
        }

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        $mined = $reloaded->getCargo()->getResource(ResourceType::IRON_ORE);
        self::assertLessThanOrEqual(1942, $mined);
        self::assertGreaterThan(1900, $mined, 'jeder Abbruch bucht seine Zeit');
        self::assertSame(10_000 - $mined, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertGreaterThanOrEqual(3, $spent);
    }

    /** T-342: Der Abflug schreibt gut wie ein Stopp, für das Kommando und für die Flotte, die an einem Zwischenstopp weiterfliegt. */
    #[DataProvider('departures')]
    public function test_departure_books_the_salvage_like_a_stop(bool $byCommand): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario();
        [$fleet, $target] = $this->seedFleet($ship, $system, ownTarget: true);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        if (!$byCommand) {
            $fleet->followRoute($target, 1, 2, false, null);
            $this->em->flush();
        }

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        if ($byCommand) {
            $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        } else {
            $this->retryWaitingFleets($ship);
        }

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertTrue($reloaded->getFleet()->isInTransit());
        self::assertSame(500, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(500, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame(95, $reloaded->getSupply(ResourceType::WATER));
        self::assertFalse($reloaded->isSalvaging());
    }

    /** @return iterable<string, array{bool}> */
    public static function departures(): iterable
    {
        yield 'MoveFleet' => [true];
        yield 'Weiterflug' => [false];
    }

    /**
     * T-235: Wer in ein anderes System fliegt, birgt dort nicht weiter aus dem alten Feld, weder im Flug noch nach der Ankunft.
     * Feld und Frachtraum sind groß genug, dass eine weiterlaufende Bergung sichtbar bliebe.
     */
    public function test_leaving_the_system_ends_the_salvage_for_good(): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $otherSystem = new SolarSystem(SolarSystemId::generate(), 'Sol-Other');
        $this->em->persist($otherSystem);
        // Ein eigener Planet dort: das System gilt damit als erkundet.
        [$fleet, $target] = $this->seedFleet($ship, $system, ownTarget: true);
        $target->setSolarSystem($otherSystem);
        $this->em->persist(PlayerResearch::generate($ship->getOwner(), 'ftl_hyperdrive', 1));
        $this->em->flush();
        $playerId = $ship->getOwner()->getId();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        self::getContainer()->get(WorldTickStore::class)->start($clock->now());
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        $clock->advanceSeconds(600);
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));

        [$departed, $departedField] = $this->reload($ship, $field);
        self::assertTrue($departed->getFleet()->isInTransit());
        self::assertFalse($departed->isSalvaging());
        self::assertSame(500, $departed->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(9500, $departedField->getAmount(ResourceType::IRON_ORE));
        $arrival = $departed->getFleet()->getArrivedAt();

        $clock->advanceSeconds($arrival->getTimestamp() - $clock->now()->getTimestamp() + 1800);
        self::getContainer()->get(WorldTickService::class)->advanceTo($clock->now(), $playerId);

        [$arrived, $arrivedField] = $this->reload($ship, $field);
        self::assertTrue($arrived->getFleet()->isDocked());
        self::assertSame((string) $otherSystem->getId(), (string) $arrived->getPlanet()->getSolarSystem()->getId());
        self::assertFalse($arrived->isSalvaging());
        self::assertSame(500, $arrived->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(9500, $arrivedField->getAmount(ResourceType::IRON_ORE));
    }

    public function test_refused_departure_books_nothing(): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario();
        [$fleet, $target] = $this->seedFleet($ship, $system, ownTarget: false);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $ship->setSupplies(1, 1, 1);
        $this->em->flush();

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        try {
            $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
            self::fail('Vorrat reicht nicht für Hin- und Rückweg');
        } catch (InsufficientShipSuppliesException) {
        }

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertTrue($reloaded->isSalvaging());
        self::assertSame(0, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(1000, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame(1, $reloaded->getSupply(ResourceType::WATER));
    }

    /**
     * T-342: Eine wartende Flotte versucht den Abflug bei jedem Zeitsprung. Solange er scheitert, darf er nichts abrechnen: jeder
     * angebrochene Tick kostete sonst einen vollen Vorrat.
     */
    #[DataProvider('waitingFleets')]
    public function test_a_waiting_fleet_salvages_as_if_it_never_tried_to_depart(int $overNeed, int $inField): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario();
        $field->setAmount(ResourceType::IRON_ORE, $inField);
        [$fleet, $target] = $this->seedFleet($ship, $system, ownTarget: true);
        $movement = self::getContainer()->get(MoveFleetCommandService::class);
        $need = $movement->preview($fleet->getId(), $target->getId())->first()->flight->supplies();
        $tank = $need + $overNeed;
        $ship->setSupplies($tank, $tank, $tank);
        $this->em->flush();
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        $world = self::getContainer()->get(WorldTickService::class);
        $playerId = $ship->getOwner()->getId();
        $world->advanceTo($clock->now(), $playerId);
        [$ship, $field] = $this->reload($ship, $field);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $ship->getFleet()->followRoute($this->em->find(Planet::class, $target->getId()), 1, 2, false, null);
        $this->em->flush();
        [$ship] = $this->reload($ship, $field);
        $since = $ship->getSalvageLastTickAt();

        for ($i = 0; $i < 10; ++$i) {
            $clock->advanceSeconds(2);
            $world->advanceTo($clock->now(), $playerId);
            $this->retryWaitingFleets($ship);
        }

        [$ship, $field] = $this->reload($ship, $field);
        self::assertTrue($ship->getFleet()->isWaitingAtStopover());
        self::assertTrue($ship->isSalvaging());
        self::assertEquals($since, $ship->getSalvageLastTickAt());
        self::assertSame($tank, $ship->getSupply(ResourceType::WATER));
        self::assertSame(0, $ship->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame($inField, $field->getAmount(ResourceType::IRON_ORE));
        self::assertNotNull(self::getContainer()->get(FleetRouteService::class)->waitingReason($ship->getFleet()));
        try {
            $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
            self::fail('nach der Abrechnung reicht der Vorrat nicht');
        } catch (InsufficientShipSuppliesException) {
        }
        self::assertEquals([$since, $tank], [$ship->getSalvageLastTickAt(), $ship->getSupply(ResourceType::WATER)]);

        // Vorrat kommt an: jetzt fliegt sie, und die 22 Sekunden sind einmal abgerechnet.
        foreach (Ship::TANK_RESOURCES as $type) {
            $ship->getPlanet()->ensureResource($type)->setAmount(1000);
        }
        $this->em->flush();
        $clock->advanceSeconds(2);
        $world->advanceTo($clock->now(), $playerId);
        $this->retryWaitingFleets($ship);

        [$ship] = $this->reload($ship, $field);
        self::assertTrue($ship->getFleet()->isInTransit());
        self::assertFalse($ship->isSalvaging());
        self::assertSame(min(18, $inField), $ship->getCargo()->getResource(ResourceType::IRON_ORE));
    }

    /** T-346: Der neue Versuch, den sonst nur der Welt-Tick macht, hier zu einer beliebigen Zeit. */
    private function retryWaitingFleets(Ship $ship): void
    {
        $player = $this->em->find(Player::class, $ship->getOwner()->getId());
        self::getContainer()->get(FleetArrivalService::class)
            ->retryWaitingFleets($player, self::getContainer()->get(AdvanceableClockInterface::class)->now());
    }

    /** @return iterable<string, array{int, int}> */
    public static function waitingFleets(): iterable
    {
        yield 'Tank reicht nicht' => [-1, 1000];
        yield 'Tank reicht nur ohne Abrechnung' => [0, 1000];
        yield 'Feld fast leer' => [0, 1];
    }

    /** T-342: Der Stopp gehört dem Spieler nicht, der Vorrat reicht nicht weiter: auch der Rückzug schreibt gut. */
    public function test_a_retreat_books_the_salvage_once(): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario();
        [$fleet, $target] = $this->seedFleet($ship, $system, ownTarget: false);
        $home = $ship->getPlanet();
        $stop = Planet::generatePlanet(PlanetId::generate());
        $stop->setSolarSystem($system);
        $this->em->persist($stop);
        $fleet->setOrigin($stop);
        $ship->setPlanet($stop);
        $tank = self::getContainer()->get(FlightPlanner::class)->reserveOf($ship) + 1;
        $ship->setSupplies($tank, $tank, $tank);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $fleet->followRoute($target, 1, 2, false, null);
        $this->em->flush();

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        $this->retryWaitingFleets($ship);
        $this->retryWaitingFleets($ship);

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertTrue($reloaded->getFleet()->isInTransit());
        self::assertEquals($home->getId(), $reloaded->getFleet()->getTargetPlanet()->getId());
        self::assertFalse($reloaded->isSalvaging());
        self::assertSame(500, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(500, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame($tank - 1, $reloaded->getSupply(ResourceType::WATER));
    }

    public function test_starting_the_same_salvage_again_changes_nothing(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        [$started] = $this->reload($ship, $field);
        $since = $started->getSalvageLastTickAt();

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertEquals($since, $reloaded->getSalvageLastTickAt());
        self::assertSame(0, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(1000, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame(96, $reloaded->getSupply(ResourceType::WATER));
    }

    #[DataProvider('newTargets')]
    public function test_starting_another_salvage_books_the_old_one_first(bool $otherField): void
    {
        [$ship, $field, $system] = $this->seedSalvageScenario();
        $field->setAmount(ResourceType::COPPER_ORE, 1000);
        $other = new AsteroidField(PoiId::generate(), $system, 'Zweites Feld', [ResourceType::IRON_ORE->value => 1000]);
        $this->em->persist($other);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));

        self::getContainer()->get(AdvanceableClockInterface::class)->advanceSeconds(600);
        $resource = $otherField ? ResourceType::IRON_ORE : ResourceType::COPPER_ORE;
        $targetId = $otherField ? $other->getId() : $field->getId();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $targetId, $resource));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(500, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(500, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame((string) $targetId, $reloaded->getSalvageTargetPoiId());
        self::assertSame($resource, $reloaded->getSalvageResourceType());
        self::assertSame(95, $reloaded->getSupply(ResourceType::WATER));
    }

    /** @return iterable<string, array{bool}> */
    public static function newTargets(): iterable
    {
        yield 'anderes Feld' => [true];
        yield 'anderer Rohstoff' => [false];
    }

    /**
     * T-342: Ein anderer Prozess bucht zwischen dem Laden und der Sperre. Die geladenen Entities sind dann veraltet: ohne
     * Neuladen kostete das Stoppen nur einen statt zwei Vorräte und schriebe dem Feld das fremd Abgebaute wieder gut.
     */
    public function test_stop_salvage_after_a_parallel_tick_books_nothing_twice(): void
    {
        [$ship, $field] = $this->seedSalvageScenario(cargoVolume: 20_000);
        $field->setAmount(ResourceType::IRON_ORE, 10_000);
        $this->em->flush();
        $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
        $clock = self::getContainer()->get(AdvanceableClockInterface::class);
        $clock->advanceSeconds(600);

        // Am EntityManager vorbei, wie der Tick eines anderen Prozesses: 500 Erz gebucht, dazu 5500 von anderen geholt.
        $connection = $this->em->getConnection();
        $connection->executeStatement(
            'UPDATE ships SET salvage_last_tick_at = ?, cargo_resources = ?, supply_water = 95, supply_food = 95, supply_oxygen = 95 WHERE id = ?',
            [$clock->now()->format('Y-m-d H:i:s'), json_encode([ResourceType::IRON_ORE->value => 500]), (string) $ship->getId()],
        );
        $connection->executeStatement(
            'UPDATE pois SET asteroid_contents = ? WHERE id = ?',
            [json_encode([ResourceType::IRON_ORE->value => 4000]), (string) $field->getId()],
        );

        $clock->advanceSeconds(300);
        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        [$reloaded, $reloadedField] = $this->reload($ship, $field);
        self::assertSame(750, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(3750, $reloadedField->getAmount(ResourceType::IRON_ORE));
        self::assertSame(94, $reloaded->getSupply(ResourceType::WATER));
    }

    public function test_stop_salvage_idempotent_for_inactive_ship(): void
    {
        [$ship] = $this->seedSalvageScenario();

        $this->bus->dispatch(new StopSalvageCommand($ship->getId()));

        $this->em->clear();
        $reloaded = self::getContainer()->get(ShipRepository::class)->find($ship->getId());
        self::assertFalse($reloaded->isSalvaging());
    }

    public function test_throws_when_ship_not_found(): void
    {
        $this->expectException(ShipNotFoundException::class);
        $this->bus->dispatch(new StartSalvageCommand(
            ShipId::generate(),
            PoiId::generate(),
            ResourceType::IRON_ORE,
        ));
    }

    public function test_throws_when_poi_not_found(): void
    {
        [$ship] = $this->seedSalvageScenario();

        $this->expectException(PoiNotFoundException::class);
        $this->bus->dispatch(new StartSalvageCommand(
            $ship->getId(),
            PoiId::generate(),
            ResourceType::IRON_ORE,
        ));
    }

    /**
     * T-337: Bergen braucht 1 Wasser im Tank, das Lager fasst 2100. 20980 Einwohner trinken 2098 je Tick, es kann also liegen.
     * 21000 trinken alles weg: dann hilft nur ein Depot.
     */
    public function test_salvage_refusal_names_the_depot_when_the_population_drinks_the_whole_storage(): void
    {
        [$ship, $field] = $this->seedSalvageScenario();
        $ship->setSupplies(0, 0, 0);
        $planet = $ship->getPlanet();
        $planet->ensureResource(ResourceType::FOOD)->setAmount(10);
        $planet->ensureResource(ResourceType::OXYGEN)->setAmount(10);
        $planet->getPopulation()->setCap(30_000);

        foreach ([20_980 => [], 21_000 => [new StorageTooSmall(ResourceType::WATER, 1, 2100, 2100)]] as $people => $expected) {
            (new StockLedger())->growPopulation($planet, $people - $planet->getPopulation()->getTotal());
            self::assertSame($people, $planet->getPopulation()->getTotal());
            $this->em->flush();
            try {
                $this->bus->dispatch(new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE));
                self::fail('kein Wasser für den Tank');
            } catch (InsufficientShipSuppliesException $e) {
                self::assertSame(['water' => 1], $e->missing);
                self::assertEquals($expected, $e->tooSmall);
                self::assertSame($expected !== [], str_contains($e->getMessage(), 'Storage too small'), $e->getMessage());
            }
            self::assertFalse($ship->isSalvaging());
            self::assertSame([0, 10], [$ship->getSupply(ResourceType::WATER), $planet->getResourceAmount(ResourceType::FOOD)]);
        }
    }

    /** @return array{Ship, SalvageableField|null} */
    private function reload(Ship $ship, Poi $field): array
    {
        $this->em->clear();

        return [
            self::getContainer()->get(ShipRepository::class)->find($ship->getId()),
            self::getContainer()->get(PoiRepository::class)->find($field->getId()),
        ];
    }

    /** @return array{Fleet, Planet} Flotte mit dem Schiff am Planeten, dessen Lager leer ist, und ein zweiter Planet als Ziel */
    private function seedFleet(Ship $ship, SolarSystem $system, bool $ownTarget): array
    {
        $home = $ship->getPlanet();
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $type) {
            $home->ensureResource($type)->setAmount(0);
        }
        $target = Planet::generatePlanet(PlanetId::generate());
        $target->setSolarSystem($system);
        if ($ownTarget) {
            $ship->getOwner()->claimPlanet($target);
        }
        $fleet = new Fleet(FleetId::generate(), $ship->getOwner(), FleetStatus::DOCKED, $home);
        $fleet->attachShip($ship);
        $this->em->persist($target);
        $this->em->persist($fleet);
        $this->em->flush();

        return [$fleet, $target];
    }

    /**
     * @return array{Ship, AsteroidField, SolarSystem}
     */
    private function seedSalvageScenario(ShipType $shipType = ShipType::SALVAGE, int $cargoVolume = 3000): array
    {
        $player = new Player(PlayerId::generate());
        $system = new SolarSystem(SolarSystemId::generate(), 'Sol-Test');
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setSolarSystem($system);
        $player->claimPlanet($planet);

        $field = new AsteroidField(
            id: PoiId::generate(),
            solarSystem: $system,
            name: 'Test-Field',
            contents: [ResourceType::IRON_ORE->value => 1000],
        );

        $ship = new Ship(
            id: ShipId::generate(),
            type: $shipType,
            populationAssigned: 25,
            cargoVolumeCapacity: $cargoVolume,
        );
        $ship->setPlanet($planet);
        $ship->setSupplies(96, 96, 96);
        $ship->setFinishedAt(new DateTimeImmutable('-1 hour'));

        $this->em->persist($player);
        $this->em->persist($system);
        $this->em->persist($field);
        $this->em->persist($ship);
        $this->em->flush();

        return [$ship, $field, $system];
    }

    /**
     * @return array{Ship, AsteroidField, SolarSystem}
     */
    private function seedSalvageScenarioWithCrossSystem(): array
    {
        [$ship, $field, $homeSystem] = $this->seedSalvageScenario();
        $otherSystem = new SolarSystem(SolarSystemId::generate(), 'Sol-Other');
        $this->em->persist($otherSystem);
        $this->em->flush();

        return [$ship, $field, $otherSystem];
    }
}
