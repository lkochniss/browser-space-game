<?php

declare(strict_types=1);

namespace App\Tests\Ship\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\DisbandFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\GameState\Service\RefusalText;
use App\GameState\Service\ShuttleOverviewService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\ValueObject\PoiId;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Command\StartShuttleCommand;
use App\Ship\Command\StopSalvageCommand;
use App\Ship\Command\StopShuttleCommand;
use App\Ship\Exception\InvalidSalvageTargetException;
use App\Ship\Exception\NotASalvageShipException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Exception\ShipTypeResearchNotMetException;
use App\Ship\Exception\ShuttleRefusedException;
use App\Ship\Model\Ship;
use App\Ship\Service\BuildShipCommandService;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Ship\ShuttleWorld;
use App\Tests\Tick\WorldSnapshots;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-397: Großes Bergungsschiff und Pendelbergung, nur über Commands und Welt-Ticks. */
final class SalvageShuttleTest extends IntegrationTestCase
{
    use ShuttleWorld;
    use WorldSnapshots;

    private const TICK = 900;

    /** 1200 m³: mit 500 m³ Laderaum drei Fahrten. */
    private const CONTENTS = ['iron_bar' => 600, 'steel' => 300];

    private AdjustableClock $clock;
    private CommandBusInterface $bus;
    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $this->homeId = $player->getPlanets()->first()->getId();
        $this->prepareHome($this->home());
    }

    public function test_the_large_ship_costs_three_times_as_much_holds_2000_and_needs_its_research(): void
    {
        $costs = new ShipCostConfig();
        foreach ($costs->getResourceCost(ShipType::SALVAGE) as $resource => $amount) {
            self::assertSame(3 * $amount, $costs->getResourceCost(ShipType::SALVAGE_LARGE)[$resource]);
        }
        self::assertSame(3 * $costs->getPopulationCost(ShipType::SALVAGE), $costs->getPopulationCost(ShipType::SALVAGE_LARGE));
        self::assertSame(3 * $costs->getDurationSeconds(ShipType::SALVAGE), $costs->getDurationSeconds(ShipType::SALVAGE_LARGE));

        $home = $this->home();
        $home->addBuilding(Building::createNewBuilding(BuildingType::SHIPYARD));
        $home->getPopulation()->grow(200);
        foreach ($costs->getResourceCost(ShipType::SALVAGE_LARGE) as $resource => $amount) {
            $home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
        try {
            $this->bus->dispatch(new BuildShipCommand($this->homeId, ShipType::SALVAGE_LARGE));
            self::fail('Ohne Forschung baubar.');
        } catch (ShipTypeResearchNotMetException $e) {
            self::assertSame('Für den Bau (Großes Bergungsschiff) fehlt die Forschung Schwere Bergung.', self::getContainer()->get(RefusalText::class)->for($e));
        }
        self::assertSame(750, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
        self::assertNotInstanceOf(ShipTypeResearchNotMetException::class, self::getContainer()->get(BuildShipCommandService::class)->findBlocker($this->home(), ShipType::SALVAGE));

        $this->em->persist(PlayerResearch::generate($this->player(), 'heavy_salvage', 1));
        $this->em->flush();
        $ship = $this->bus->dispatch(new BuildShipCommand($this->homeId, ShipType::SALVAGE_LARGE));

        self::assertSame(2000, $ship->getCargoVolumeCapacity());
        self::assertSame(0, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
        self::assertTrue($ship->getType()->isSalvage());
    }

    /** @return iterable<string, array{ShipType, int, int}> */
    public static function sizes(): iterable
    {
        yield 'klein' => [ShipType::SALVAGE, 500, 3];
        yield 'groß' => [ShipType::SALVAGE_LARGE, 2000, 1];
    }

    #[DataProvider('sizes')]
    public function test_a_shuttle_clears_a_field_onto_the_target_planet(ShipType $type, int $hold, int $trips): void
    {
        $field = $this->farField($this->player(), self::CONTENTS);
        $ship = $this->shuttle($field, $type, $hold);

        $landings = 0;
        $before = 0;
        for ($tick = 0; $tick < 600 && $this->reload($ship)->isShuttling(); ++$tick) {
            $this->advance(self::TICK);
            $stock = $this->stock();
            $landings += $stock > $before ? 1 : 0;
            $before = $stock;
            if ($tick % 20 === 0) {
                $this->setSupplies(1000);
            }
        }

        self::assertFalse($this->reload($ship)->isShuttling(), 'Das Feld ist nach 600 Ticks nicht leer.');
        self::assertSame($trips, $landings);
        self::assertSame(600, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
        self::assertSame(300, $this->home()->getResourceAmount(ResourceType::STEEL));
        self::assertNull($this->em->find(DebrisField::class, $field->getId()));
        $ship = $this->reload($ship);
        self::assertSame($this->homeId->__toString(), (string) $ship->getPlanet()?->getId());
        self::assertTrue($ship->getCargo()->isEmpty());
        self::assertNull($ship->getFleet());
        self::assertSame([], $this->em->getRepository(Fleet::class)->findAll());
    }

    public function test_at_a_field_in_the_target_system_the_ship_works_without_flying(): void
    {
        $field = new AsteroidField(PoiId::generate(), $this->home()->getSolarSystem(), null, ['copper_ore' => 100, 'iron_ore' => 100]);
        $this->em->persist($field);
        $ship = $this->shuttle($field, hold: 100);

        for ($tick = 0; $tick < 12; ++$tick) {
            $this->advance(self::TICK);
            self::assertNotNull($this->reload($ship)->getPlanet());
        }

        self::assertFalse($this->reload($ship)->isShuttling());
        self::assertNull($this->em->find(AsteroidField::class, $field->getId()));
        self::assertGreaterThanOrEqual(100, $this->home()->getResourceAmount(ResourceType::COPPER_ORE));
    }

    public function test_without_supplies_it_waits_with_the_reason_and_goes_on_later(): void
    {
        $this->setSupplies(20);
        $ship = $this->shuttle($this->farField($this->player(), self::CONTENTS));
        $this->advance(2 * self::TICK);

        $ship = $this->reload($ship);
        self::assertTrue($ship->isShuttling());
        self::assertSame($this->homeId->__toString(), (string) $ship->getPlanet()?->getId());
        self::assertSame(0, $ship->getTankTicks());
        self::assertStringContainsString('Wasser', (string) $this->reason($ship));

        $this->setSupplies(1000);
        self::assertNull($this->reason($ship));
        $this->advance(self::TICK);
        self::assertTrue($this->reload($ship)->getFleet()?->isInTransit());
    }

    public function test_without_the_drive_it_waits_with_the_reason(): void
    {
        $ship = $this->shuttle($this->farField($this->player(), self::CONTENTS, ftl: false));
        $this->advance(self::TICK);

        self::assertTrue($this->reload($ship)->isShuttling());
        self::assertStringContainsString('Hyperraum-Antrieb', (string) $this->reason($ship));
    }

    public function test_at_a_full_target_it_waits_with_its_cargo_and_goes_on_later(): void
    {
        $ship = $this->shuttle($this->farField($this->player(), self::CONTENTS));
        $home = $this->home();
        $room = 40;
        $bars = $home->maxAddableQuantity(ResourceType::IRON_BAR, PHP_INT_MAX, $this->clock->now()) - $room;
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount($bars);
        $this->em->flush();
        for ($tick = 0; $tick < 300 && $this->reason($ship) === null; ++$tick) {
            $this->advance(self::TICK);
        }

        self::assertStringContainsString('Nicht genug Platz im Lager für Eisenbarren', (string) $this->reason($ship));
        $aboard = $this->reload($ship)->getCargo()->getResource(ResourceType::IRON_BAR);
        // 500 m³ fassen 333 Barren, 40 passten ins Lager.
        self::assertSame(333 - $room, $aboard);
        $this->setSupplies(1000);
        // Länger als der Tag, nach dem ein Notheimflug die Fracht verlöre.
        $this->advance(100 * self::TICK);
        self::assertSame($aboard, $this->reload($ship)->getCargo()->getResource(ResourceType::IRON_BAR));

        $this->setSupplies(1000);
        $this->home()->ensureResource(ResourceType::IRON_BAR)->setAmount(0);
        $this->em->flush();
        $this->advance(self::TICK);
        self::assertSame($aboard, $this->home()->getResourceAmount(ResourceType::IRON_BAR));
        self::assertTrue($this->reload($ship)->getFleet()?->isInTransit());
    }

    /** Ohne Vorrat an einer fernen Kolonie greift sonst nach einem Tag der Notheimflug, der die Fracht abwirft. */
    public function test_a_waiting_shuttle_never_makes_an_emergency_flight(): void
    {
        $field = $this->farField($this->player(), self::CONTENTS);
        $colony = $field->getSolarSystem()->getPlanets()->first();
        $this->player()->claimPlanet($colony);
        $colony->getPopulation()->grow(20);
        $ship = $this->salvager($colony);
        $ship->loadResourceCargo(ResourceType::STEEL, 500);
        $this->em->flush();
        $this->start($ship, $field);
        for ($tick = 0; $tick < 110; ++$tick) {
            $this->setSupplies(1000);
            foreach (Ship::TANK_RESOURCES as $type) {
                $this->em->find(Planet::class, $colony->getId())->ensureResource($type)->setAmount(1);
            }
            $this->em->flush();
            $this->advance(self::TICK);
        }

        self::assertSame(500, $this->reload($ship)->getCargo()->getResource(ResourceType::STEEL));
        self::assertNotNull($this->reason($ship));
    }

    public function test_without_a_spaceport_the_cargo_stays_on_board(): void
    {
        $field = new DebrisField(PoiId::generate(), $this->home()->getSolarSystem(), null, ['steel' => 50]);
        $this->em->persist($field);
        $colony = Planet::generatePlanet(PlanetId::generate());
        $this->player()->claimPlanet($colony);
        $this->home()->getSolarSystem()->addPlanet($colony);
        $colony->getPopulation()->grow(20);
        foreach (Ship::TANK_RESOURCES as $type) {
            $colony->ensureResource($type)->setAmount(200);
        }
        $this->em->persist($colony);
        $ship = $this->salvager($colony);
        $this->start($ship, $field, $colony);
        $this->advance(4 * self::TICK);

        self::assertSame(50, $this->reload($ship)->getCargo()->getResource(ResourceType::STEEL));
        self::assertStringContainsString('Ohne fertigen Raumhafen', (string) $this->reason($ship));
    }

    public function test_cancelling_in_every_phase_keeps_ship_and_cargo(): void
    {
        $field = $this->farField($this->player(), self::CONTENTS);
        $ship = $this->shuttle($field);
        $phases = [];
        for ($tick = 0; $tick < 120; ++$tick) {
            $save = $this->dump();
            $now = $this->clock->now();
            $before = $this->reload($ship);
            $phase = match (true) {
                $before->isSalvaging() => 'birgt',
                $before->getFleet()?->isInTransit() === true => $before->getCargo()->isEmpty() ? 'hin' : 'zurück',
                default => 'wartet',
            };
            if (!isset($phases[$phase])) {
                $phases[$phase] = true;
                $cargo = $before->getCargo()->getResources();
                $this->bus->dispatch(new StopShuttleCommand($this->playerId, $ship->getId()));
                $this->em->clear();
                $after = $this->reload($ship);
                self::assertFalse($after->isShuttling(), $phase);
                self::assertFalse($after->isSalvaging(), $phase);
                self::assertSame($cargo, $after->getCargo()->getResources(), $phase);
                $this->advance(60 * self::TICK);
                $later = $this->reload($ship);
                self::assertNotNull($later->getPlanet(), $phase);
                self::assertFalse($later->isSalvaging(), $phase);
                self::assertSame($cargo, $later->getCargo()->getResources(), $phase);
                $this->restore($save, $now);
            }
            $this->advance(self::TICK);
        }

        ksort($phases);
        self::assertSame(['birgt', 'hin', 'wartet', 'zurück'], array_keys($phases));
    }

    /** @return iterable<string, array{list<int>}> */
    public static function splits(): iterable
    {
        yield 'einzelne Ticks' => [array_fill(0, 200, self::TICK)];
        yield 'ungleiche Schritte neben der Tick-Grenze' => [[60, 840, 1, 899, 7200, 13, 5000, 20_000, 1987, 72_000, 72_000]];
    }

    /** @param list<int> $steps */
    #[DataProvider('splits')]
    public function test_one_long_jump_equals_many_short_ones(array $steps): void
    {
        self::assertSame(200 * self::TICK, array_sum($steps));
        $field = $this->farField($this->player(), ['iron_bar' => 3000, 'steel' => 900]);
        // Zwei Schiffe am selben Feld.
        $ships = [$this->shuttle($field), $this->shuttle($field, hold: 300)];
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(array_sum($steps));
        $atOnce = $this->comparable($this->dump());
        $this->restore($save, $start);
        foreach ($steps as $seconds) {
            $this->advance($seconds);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
        self::assertGreaterThan(0, $this->stock());
        self::assertTrue($this->reload($ships[0])->isShuttling());
    }

    public function test_steering_by_hand_ends_the_shuttle(): void
    {
        $near = new AsteroidField(PoiId::generate(), $this->home()->getSolarSystem(), null, ['iron_ore' => 5000]);
        $this->em->persist($near);
        $ship = $this->shuttle($near);
        $shipId = $ship->getId();
        $other = Planet::generatePlanet(PlanetId::generate());
        $this->home()->getSolarSystem()->addPlanet($other);
        $this->em->persist($other);
        $this->em->flush();
        $by = [
            'Bergung starten' => fn () => $this->bus->dispatch(new StartSalvageCommand($shipId, $near->getId(), ResourceType::IRON_ORE)),
            'Bergung beenden' => fn () => $this->bus->dispatch(new StopSalvageCommand($shipId)),
            'Flug' => fn () => $this->bus->dispatch(new MoveFleetCommand($this->reload($ship)->getFleet()->getId(), $other->getId())),
        ];
        $save = $this->dump();
        foreach ($by as $name => $command) {
            $command();
            $this->em->clear();
            self::assertFalse($this->reload($ship)->isShuttling(), $name);
            $this->restore($save, $this->clock->now());
        }
        $this->bus->dispatch(new DisbandFleetCommand($this->reload($ship)->getFleet()->getId()));
        $this->em->clear();
        self::assertFalse($this->reload($ship)->isShuttling());
    }

    public function test_refusals_change_nothing(): void
    {
        $field = $this->farField($this->player(), self::CONTENTS);
        $foreign = $field->getSolarSystem()->getPlanets()->first();
        $ship = $this->salvager($this->home());
        $freighter = $this->salvager($this->home(), ShipType::TRANSPORT_SMALL, 200);
        $pair = [$this->salvager($this->home()), $this->salvager($this->home())];
        $this->bus->dispatch(new CreateFleetCommand($this->playerId, array_map(static fn (Ship $s) => $s->getId(), $pair)));
        $empty = new DebrisField(PoiId::generate(), $this->home()->getSolarSystem());
        $this->em->persist($empty);
        $this->em->flush();
        $save = $this->dump();

        foreach ([
            [ShuttleRefusedException::class, new StartShuttleCommand($this->playerId, $ship->getId(), $field->getId(), $foreign->getId())],
            [ShuttleRefusedException::class, new StartShuttleCommand($this->playerId, $pair[0]->getId(), $field->getId(), $this->homeId)],
            [NotASalvageShipException::class, new StartShuttleCommand($this->playerId, $freighter->getId(), $field->getId(), $this->homeId)],
            [InvalidSalvageTargetException::class, new StartShuttleCommand($this->playerId, $ship->getId(), $empty->getId(), $this->homeId)],
            [ShipNotFoundException::class, new StopShuttleCommand(PlayerId::generate(), $ship->getId())],
        ] as [$expected, $command]) {
            try {
                $this->bus->dispatch($command);
                self::fail('Nicht abgelehnt: ' . $expected);
            } catch (\DomainException $e) {
                self::assertInstanceOf($expected, $e);
            }
            self::assertSame($save, $this->dump());
        }
    }

    public function test_a_save_without_the_new_columns_still_loads(): void
    {
        $id = $this->salvager($this->home())->getId();
        $this->em->clear();
        foreach (['shuttle_field_id', 'shuttle_planet_id'] as $column) {
            $this->em->getConnection()->executeStatement('ALTER TABLE ships DROP COLUMN ' . $column);
        }

        self::assertNotNull(self::getContainer()->get(DemoSession::class)->findPlayer());
        self::assertFalse($this->em->find(Ship::class, $id)->isShuttling());
    }

    private function shuttle(AsteroidField|DebrisField $field, ShipType $type = ShipType::SALVAGE, int $hold = 500): Ship
    {
        $ship = $this->salvager($this->home(), $type, $hold);
        $this->start($ship, $field);

        return $ship;
    }

    private function start(Ship $ship, AsteroidField|DebrisField $field, ?Planet $target = null): void
    {
        $this->bus->dispatch(new StartShuttleCommand($this->playerId, $ship->getId(), $field->getId(), $target?->getId() ?? $this->homeId));
    }

    private function reason(Ship $ship): ?string
    {
        return self::getContainer()->get(ShuttleOverviewService::class)->statusOf($this->reload($ship))?->reason;
    }

    private function stock(): int
    {
        return $this->home()->getResourceAmount(ResourceType::IRON_BAR) + $this->home()->getResourceAmount(ResourceType::STEEL);
    }

    private function setSupplies(int $amount): void
    {
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home()->ensureResource($type)->setAmount($amount);
        }
        $this->em->flush();
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function player(): Player
    {
        return $this->em->find(Player::class, $this->playerId);
    }

    private function reload(Ship $ship): Ship
    {
        return $this->em->find(Ship::class, $ship->getId());
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
    }
}
