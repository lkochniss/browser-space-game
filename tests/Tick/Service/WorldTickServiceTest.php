<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Common\Service\DiscardChanges;
use App\Common\Service\Randomizer;
use App\Crew\Model\Crew;
use App\Crew\Service\CrewTrainingCompletionService;
use App\Crew\ValueObject\CrewType;
use App\Demo\Service\DemoSession;
use App\Discovery\Service\TelescopeDiscoveryService;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Research\Model\ActiveResearch;
use App\Research\Service\ResearchCompletionService;
use App\Research\Service\ResearchQueueService;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Engine\TickEngine;
use App\Tick\Exception\TickAlreadyProcessedException;
use App\Tick\Processor\ConstructionCompletionProcessor;
use App\Tick\Service\TimeAdvanceService;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * T-209: Nummerierte Welt-Ticks mit Nachholen, auf einem echten Spielstand.
 */
final class WorldTickServiceTest extends IntegrationTestCase
{
    private const START = '2030-01-01 12:00:00';

    private AdjustableClock $clock;
    private WorldTickStore $store;
    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable(self::START));
        $this->store = self::getContainer()->get(WorldTickStore::class);
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $this->homeId = $player->getPlanets()->first()->getId();
    }

    /** @return iterable<string, array{list<int>}> */
    public static function splits(): iterable
    {
        yield '96 × 15 min' => [array_fill(0, 96, 900)];
        yield 'ungleiche Schritte neben der Tick-Grenze' => [[60, 840, 1, 899, 7200, 13, 5000, 70_000, 2387]];
    }

    /** @param list<int> $steps */
    #[DataProvider('splits')]
    public function test_one_day_at_once_equals_many_small_steps(array $steps): void
    {
        self::assertSame(86_400, array_sum($steps));
        $this->seedBusyWorld();
        // Nicht auf einer Tick-Grenze beginnen, und bevor der Flug (200 s) ankommt
        $this->advance(137);
        $save = $this->dump();
        $start = $this->clock->now();

        $this->advance(86_400);
        $atOnce = $this->comparable($this->dump());

        $this->restore($save, $start);
        foreach ($steps as $seconds) {
            $this->advance($seconds);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
        self::assertSame(96, $this->store->get()->lastTick);
        // Der Vergleich ist nur etwas wert, wenn auch alles passiert ist.
        $before = $this->comparable($save);
        foreach (['resources', 'planets', 'buildings', 'fleets', 'ships', 'player_research', 'active_research', 'player_system_discoveries', 'crew', 'pois'] as $table) {
            self::assertNotSame($before[$table], $atOnce[$table], $table);
        }
    }

    public function test_same_time_twice_changes_nothing(): void
    {
        $this->seedBusyWorld();
        $now = $this->clock->now()->modify('+5000 seconds');
        $first = $this->service()->advanceTo($now, $this->playerId);
        $state = $this->dump();

        $second = $this->service()->advanceTo($now, $this->playerId);

        self::assertSame([5, 0], [$first->ticksProcessed, $second->ticksProcessed]);
        self::assertSame($state, $this->dump());

        // Auch eine frühere Zeit nimmt nichts zurück.
        self::assertSame(0, $this->service()->advanceTo($now->modify('-1 hour'), $this->playerId)->ticksProcessed);
        self::assertSame($state, $this->dump());
    }

    public function test_every_tick_runs_once_in_order_at_its_own_time(): void
    {
        $times = [];
        $service = $this->service($this->engine(static function (Player $player, DateTimeImmutable $at) use (&$times): void {
            $times[] = $at->format('H:i:s');
        }));

        $service->advanceTo($this->at('12:14:59'), $this->playerId);
        self::assertSame([], $times);
        $service->advanceTo($this->at('12:15:00'), $this->playerId);
        self::assertSame(['12:15:00'], $times);
        self::assertSame(1, $this->store->get()->lastTick);
        $service->advanceTo($this->at('13:07:00'), $this->playerId);

        self::assertSame(['12:15:00', '12:30:00', '12:45:00', '13:00:00'], $times);
        self::assertSame(4, $this->store->get()->lastTick);
    }

    public function test_a_world_tick_covers_all_players(): void
    {
        $other = new Player(PlayerId::generate());
        $this->em->persist($other);
        $this->em->flush();
        $seen = [];
        $service = $this->service($this->engine(static function (Player $player) use (&$seen): void {
            $seen[] = (string) $player->getId();
        }));

        $service->advanceTo($this->at('12:15:00'), $this->playerId);

        $expected = [(string) $this->playerId, (string) $other->getId()];
        sort($expected);
        self::assertSame($expected, $seen);
    }

    public function test_an_aborted_tick_is_rolled_back_and_caught_up_later(): void
    {
        $this->seedBusyWorld();
        $save = $this->dump();
        $now = $this->at('13:00:00');
        $this->service()->advanceTo($now, $this->playerId);
        $undisturbed = $this->comparable($this->dump());
        $this->restore($save, $this->at('12:00:00'));
        $this->service()->advanceTo($this->at('12:30:00'), $this->playerId);
        $afterTwo = $this->dump();
        $this->restore($save, $this->at('12:00:00'));

        $real = self::getContainer()->get(TickEngine::class);
        $calls = 0;
        $broken = $this->service($this->engine(static function (Player $player, DateTimeImmutable $at) use ($real, &$calls): void {
            $real->process($player, $at);
            if (++$calls === 3) {
                throw new RuntimeException('Stromausfall');
            }
        }));
        try {
            $broken->advanceTo($now, $this->playerId);
            self::fail('Der Abbruch muss durchgereicht werden.');
        } catch (RuntimeException $e) {
            self::assertSame('Stromausfall', $e->getMessage());
        }
        self::getContainer()->get(DiscardChanges::class)->__invoke();

        // Zwei Ticks sind fertig gespeichert, vom dritten ist nichts übrig.
        self::assertSame(2, $this->store->get()->lastTick);
        self::assertSame($this->comparable($afterTwo), $this->comparable($this->dump()));

        $result = $this->service()->advanceTo($now, $this->playerId);

        self::assertSame(2, $result->ticksProcessed);
        self::assertSame($undisturbed, $this->comparable($this->dump()));
    }

    public function test_a_tick_can_be_claimed_only_once_and_only_as_the_next(): void
    {
        self::assertFalse($this->store->claim(2));
        self::assertTrue($this->store->claim(1));
        self::assertFalse($this->store->claim(1));
        self::assertTrue($this->store->claim(2));
        self::assertSame(2, $this->store->get()->lastTick);
    }

    public function test_a_tick_taken_by_another_process_stops_the_call_and_books_nothing_twice(): void
    {
        $ran = [];
        $service = $this->service($this->engine(function (Player $player, DateTimeImmutable $at) use (&$ran): void {
            $ran[] = $at->format('H:i');
            // Ein anderer Prozess kommt diesem Aufruf beim zweiten Tick zuvor.
            self::assertTrue($this->store->claim(2));
        }));

        try {
            $service->advanceTo($this->at('13:00:00'), $this->playerId);
            self::fail('Der belegte Tick muss den Aufruf beenden.');
        } catch (TickAlreadyProcessedException $e) {
            self::assertSame(2, $e->tick);
        }
        self::getContainer()->get(DiscardChanges::class)->__invoke();

        self::assertSame(['12:15'], $ran);
        self::assertSame(2, $this->store->get()->lastTick);
        // Danach geht es mit dem nächsten offenen Tick weiter.
        self::assertSame(2, $this->service()->advanceTo($this->at('13:00:00'), $this->playerId)->ticksProcessed);
        self::assertSame(4, $this->store->get()->lastTick);
    }

    public function test_stock_changed_by_another_process_after_loading_is_not_overwritten(): void
    {
        $home = $this->em->find(Planet::class, $this->homeId);
        $before = $home->getResourceAmount(ResourceType::IRON_ORE);
        self::assertGreaterThan(100, $before);
        $this->setIronBehindDoctrine(100);

        $this->service()->advanceTo($this->at('12:15:00'), $this->playerId);

        // Die Start-Mine fördert 75 je Tick.
        self::assertSame(175, $this->em->find(Planet::class, $this->homeId)->getResourceAmount(ResourceType::IRON_ORE));
    }

    public function test_every_tick_reads_the_stock_again(): void
    {
        $seen = [];
        $service = $this->service($this->engine(function () use (&$seen): void {
            $seen[] = $this->em->find(Planet::class, $this->homeId)->getResourceAmount(ResourceType::IRON_ORE);
            $this->setIronBehindDoctrine(100 + count($seen));
        }));
        $this->setIronBehindDoctrine(100);

        $service->advanceTo($this->at('12:45:00'), $this->playerId);

        self::assertSame([100, 101, 102], $seen);
    }

    private function setIronBehindDoctrine(int $amount): void
    {
        $changed = $this->em->getConnection()->executeStatement(
            'UPDATE resources SET amount = ? WHERE planet_id = ? AND type = ?',
            [$amount, (string) $this->homeId, ResourceType::IRON_ORE->value],
        );
        self::assertSame(1, $changed);
    }

    public function test_starting_twice_keeps_start_and_seed(): void
    {
        $state = $this->store->get();

        $this->store->start($this->at('18:00:00'));

        self::assertEquals($state, $this->store->get());
        self::assertSame($this->at('12:00:00')->getTimestamp(), $state->startedAt);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $state->seed);
    }

    public function test_a_long_absence_is_caught_up_in_bounded_steps(): void
    {
        $ran = 0;
        $service = $this->service($this->engine(static function () use (&$ran): void {
            ++$ran;
        }));
        $now = $this->clock->now()->modify('+10 days');

        $first = $service->advanceTo($now, $this->playerId);
        self::assertSame([768, 192], [$first->ticksProcessed, $first->ticksPending]);

        $second = $service->advanceTo($now, $this->playerId);
        self::assertSame([192, 0], [$second->ticksProcessed, $second->ticksPending]);
        self::assertSame(960, $ran);
    }

    /** @return iterable<string, array{string, int}> */
    public static function completions(): iterable
    {
        yield '1 s vor der Grenze' => ['12:14:59', 1];
        yield 'auf der Grenze' => ['12:15:00', 1];
        yield '1 s nach der Grenze' => ['12:15:01', 2];
    }

    /** Entscheidung 2026-12-24: keine Teil-Ticks, der volle Ertrag des Ticks zählt. */
    #[DataProvider('completions')]
    public function test_a_building_counts_fully_from_the_first_tick_after_completion(string $finishedAt, int $firstTick): void
    {
        $plant = Building::createNewBuilding(BuildingType::RECYCLING_PLANT);
        $plant->setFinishedAt($this->at($finishedAt));
        $home = $this->em->find(Planet::class, $this->homeId);
        $home->addBuilding($plant);
        $home->ensureResource(ResourceType::DEBRIS_LOW)->setAmount(100);
        $this->em->flush();

        $used = [];
        foreach ([1, 2] as $tick) {
            $this->advance(900);
            $used[$tick] = 100 - $this->em->find(Planet::class, $this->homeId)->getResourceAmount(ResourceType::DEBRIS_LOW);
        }

        self::assertSame($firstTick === 1 ? [1 => 2, 2 => 4] : [1 => 0, 2 => 2], $used);
    }

    public function test_chance_depends_only_on_seed_and_tick(): void
    {
        $this->seedBusyWorld();
        $save = $this->dump();
        $start = $this->clock->now();
        $run = function () use ($save, $start): array {
            $this->advance(86_400);
            $result = $this->comparable($this->dump());
            $this->restore($save, $start);

            return $result['resources'];
        };

        $first = $run();
        self::assertSame($first, $run());

        // T-344: Zwei Seeds können zufällig dasselbe ergeben, darum weicht mindestens einer von mehreren ab.
        $differs = false;
        foreach (['0', '1', '2'] as $digit) {
            foreach ($save['world_ticks'] as &$row) {
                $row['seed'] = str_repeat($digit, 32);
            }
            unset($row);
            $this->restore($save, $start);
            if ($run() !== $first) {
                $differs = true;
                break;
            }
        }
        self::assertTrue($differs, 'Kein anderer Seed ändert das Ergebnis.');
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, $seconds);
        if (self::getContainer()->has('doctrine.debug_data_holder')) {
            self::getContainer()->get('doctrine.debug_data_holder')->reset();
        }
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable('2030-01-01 ' . $time);
    }

    private function service(?TickEngine $engine = null): WorldTickService
    {
        $container = self::getContainer();

        return $engine === null ? $container->get(WorldTickService::class) : new WorldTickService(
            $container->get(EntityManagerInterface::class),
            $this->store,
            $container->get(PlayerRepository::class),
            $engine,
            $container->get(FleetArrivalService::class),
            $container->get(SalvageProcessor::class),
            $container->get(TelescopeDiscoveryService::class),
            $container->get(ResearchCompletionService::class),
            $container->get(CrewTrainingCompletionService::class),
            $container->get(Randomizer::class),
            $container->get(ResearchQueueService::class),
            new ConstructionCompletionProcessor(),
        );
    }

    /** @param \Closure(Player, DateTimeImmutable): void $onProcess */
    private function engine(\Closure $onProcess): TickEngine
    {
        return new class($onProcess, $this->em) extends TickEngine {
            public function __construct(private readonly \Closure $onProcess, EntityManagerInterface $em)
            {
                parent::__construct([], $em);
            }

            public function process(Player $player, DateTimeImmutable $now): void
            {
                ($this->onProcess)($player, $now);
            }
        };
    }

    /**
     * Alles, was an der Zeit hängt: Bau, Produktion, Recycling, Teleskop, Forschung, Training,
     * Flug, Bergung und eine zweite, schlecht versorgte Kolonie.
     */
    private function seedBusyWorld(): void
    {
        $now = $this->clock->now();
        $player = $this->em->find(Player::class, $this->playerId);
        $home = $this->em->find(Planet::class, $this->homeId);
        foreach ([
            [BuildingType::WATER_RECLAIMER, '+20 minutes'],
            [BuildingType::AGRI_DOME, '+3 hours'],
            [BuildingType::ATMOSPHERIC_PROCESSOR, '+1 hour'],
            [BuildingType::TELESCOPE, '+5 hours'],
            [BuildingType::RECYCLING_PLANT, '+0 seconds'],
            [BuildingType::HUB, '+7 hours'],
        ] as [$type, $duration]) {
            $building = Building::createNewBuilding($type);
            $building->setFinishedAt($now->modify($duration));
            $home->addBuilding($building, $now);
        }
        // Abriss mitten im Tag: ändert auch die Gebäude-Tabelle.
        $silo = Building::createNewBuilding(BuildingType::SILICON_MINE);
        $silo->startDemolition($now->modify('+2 hours'));
        $home->addBuilding($silo, $now);
        $home->ensureResource(ResourceType::DEBRIS_LOW)->setAmount(150);

        $colony = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($colony);
        $home->getSolarSystem()->addPlanet($colony);
        $colony->addBuilding(Building::createNewBuilding(BuildingType::HUB));
        $colony->getPopulation()->grow(60);
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $resource) {
            $colony->ensureResource($resource)->setAmount(200);
        }
        $this->em->persist($colony);

        $this->em->persist(ActiveResearch::generate($player, 'basic_mining', 1, $now, $now->modify('+100 minutes')));
        $this->em->persist(Crew::startTraining($player, CrewType::CAPTAIN, $now->modify('+50 minutes')));

        $field = new AsteroidField(
            id: PoiId::generate(),
            solarSystem: $home->getSolarSystem(),
            contents: [ResourceType::IRON_ORE->value => 4000],
        );
        $home->getSolarSystem()->addPoi($field);
        $this->em->persist($field);

        $traveller = $this->ship($home, ShipType::TRANSPORT_SMALL);
        $this->ship($home, ShipType::SALVAGE, cargo: 3000)
            ->startSalvage((string) $field->getId(), ResourceType::IRON_ORE, $now);
        $this->em->flush();

        $bus = self::getContainer()->get(CommandBusInterface::class);
        $fleet = $bus->dispatch(new CreateFleetCommand($this->playerId, [$traveller->getId()]));
        $bus->dispatch(new MoveFleetCommand($fleet->getId(), $colony->getId()));
    }

    private function ship(Planet $home, ShipType $type, int $cargo = 100): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 0, cargoVolumeCapacity: $cargo);
        $ship->setPlanet($home);
        $ship->setSupplies(50, 50, 50);
        $this->em->persist($ship);

        return $ship;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function dump(): array
    {
        $connection = $this->em->getConnection();
        $tables = $connection->createSchemaManager()->listTableNames();
        sort($tables);
        $dump = [];
        foreach ($tables as $table) {
            $dump[$table] = $connection->fetchAllAssociative('SELECT * FROM ' . $table);
        }

        return $dump;
    }

    /** @param array<string, list<array<string, mixed>>> $dump */
    private function restore(array $dump, DateTimeImmutable $now): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('PRAGMA foreign_keys = OFF');
        foreach ($dump as $table => $rows) {
            $connection->executeStatement('DELETE FROM ' . $table);
            foreach ($rows as $row) {
                $connection->insert($table, $row);
            }
        }
        self::getContainer()->get(EntityManagerInterface::class)->clear();
        $this->clock->reset($now);
    }

    /**
     * Ohne die IDs der Zeilen, die ein Tick selbst anlegt: sie sind zufällig und ohne Bedeutung.
     *
     * @param array<string, list<array<string, mixed>>> $dump
     *
     * @return array<string, list<string>>
     */
    private function comparable(array $dump): array
    {
        $result = [];
        foreach ($dump as $table => $rows) {
            $result[$table] = array_map(static function (array $row) use ($table): string {
                if (in_array($table, ['player_research', 'player_system_discoveries', 'pois', 'resources'], true)) {
                    unset($row['id']);
                }

                return json_encode($row, JSON_THROW_ON_ERROR);
            }, $rows);
            sort($result[$table]);
        }

        return $result;
    }
}
