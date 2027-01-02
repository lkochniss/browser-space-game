<?php

declare(strict_types=1);

namespace App\Tests\POI\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Common\Service\Randomizer;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\FieldRespawn;
use App\POI\Model\SalvageableField;
use App\POI\Service\FieldRespawnService;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\StopSalvageCommand;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvagePreviewService;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\SalvageLimit;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tests\Tick\WorldSnapshots;
use App\Tick\Service\WorldTickService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-406: Tempo je Feldart und Neuentstehen leer geborgener Asteroidenfelder. */
final class FieldRespawnTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    use WorldSnapshots;

    private const NOW = '2030-01-01 12:00:00';
    /** Bewusst nicht die Spielzeit: die Frist zählt ab der Stichzeit des Ticks. */
    private const EMPTIED = '2030-03-05 10:00:00';

    private AdjustableClock $clock;
    private Player $player;
    private SolarSystem $origin;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable(self::NOW));

        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->origin = $this->system(5);
        $this->home = Planet::generatePlanet(PlanetId::generate());
        $this->home->setSolarSystem($this->origin);
        $this->player->claimPlanet($this->home);
        $this->home->markAsHome();
        $this->em->persist($this->home);
    }

    // --- AC1: Tempo --------------------------------------------------------

    public function test_an_asteroid_field_yields_5_and_a_debris_field_50_per_minute(): void
    {
        $asteroid = $this->field($this->origin, ['iron_ore' => 10_000]);
        $debris = $this->field($this->origin, ['debris_low' => 10_000], debris: true);
        $onAsteroid = $this->salvager($asteroid, ResourceType::IRON_ORE, '-10 minutes');
        $onDebris = $this->salvager($debris, ResourceType::DEBRIS_LOW, '-10 minutes');
        $this->em->flush();

        $this->tick(self::EMPTIED);

        self::assertSame(50, $this->fresh($onAsteroid)->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(500, $this->fresh($onDebris)->getCargo()->getResource(ResourceType::DEBRIS_LOW));
    }

    public function test_the_preview_of_a_time_limit_uses_the_rate_of_the_field(): void
    {
        $asteroid = $this->field($this->origin, ['iron_ore' => 100_000]);
        $debris = $this->field($this->origin, ['debris_low' => 100_000], debris: true);
        $ship = $this->ship();
        $this->em->flush();
        $preview = self::getContainer()->get(SalvagePreviewService::class);
        $now = new DateTimeImmutable(self::NOW);

        self::assertSame(300, $preview->preview($ship, $asteroid, ResourceType::IRON_ORE, SalvageLimit::hours(1), $now)?->units);
        self::assertSame(3000, $preview->preview($ship, $debris, ResourceType::DEBRIS_LOW, SalvageLimit::hours(1), $now)?->units);
    }

    // --- AC2: Neuentstehen --------------------------------------------------

    /** @return iterable<string, array{bool, int}> */
    public static function delays(): iterable
    {
        yield 'kürzeste Frist' => [false, 14];
        yield 'längste Frist' => [true, 28];
    }

    #[DataProvider('delays')]
    public function test_an_emptied_field_appears_again_after_the_delay_and_not_a_second_earlier(bool $max, int $days): void
    {
        $this->fixedRandom($max);
        $old = $this->emptyOneField();
        $due = (new DateTimeImmutable(self::EMPTIED))->modify("+$days days");

        self::assertSame([], $this->asteroids($this->origin));
        self::assertEquals($due, $this->respawnOf($old)?->getDueAt());

        $this->respawn($due->modify('-1 second'));
        self::assertSame([], $this->asteroids($this->origin));
        self::assertNotNull($this->respawnOf($old));

        $this->respawn($due);
        $fields = $this->asteroids($this->origin);
        self::assertCount(1, $fields, 'ohne anderes System im selben');
        self::assertNotSame((string) $old, (string) $fields[0]->getId());
        self::assertNull($this->respawnOf($old));

        $this->respawn($due->modify('+60 days'));
        self::assertCount(1, $this->asteroids($this->origin), 'nur einmal');
    }

    /** @return iterable<string, array{bool}> */
    public static function ends(): iterable
    {
        yield 'erster Kandidat' => [false];
        yield 'letzter Kandidat' => [true];
    }

    /**
     * Die ausgeschlossenen Systeme liegen nach ID vor und hinter dem richtigen: wer eines mitzählt, trifft es mit dem ersten
     * oder letzten Wurf.
     */
    #[DataProvider('ends')]
    public function test_the_field_goes_to_another_system_of_the_cluster_with_less_than_two_fields(bool $last): void
    {
        $this->fixedRandom($last);
        $full = [$this->system(1), $this->system(8)];
        $outer = [$this->system(2, gate: $this->origin), $this->system(9, gate: $this->origin)];
        $free = $this->system(6);
        foreach ($full as $system) {
            $this->field($system, ['iron_ore' => 1000]);
            $this->field($system, ['iron_ore' => 1000]);
        }
        $this->field($free, ['iron_ore' => 1000]);
        $this->emptyOneField();

        $this->respawn($this->later());

        self::assertCount(2, $this->asteroids($free));
        self::assertSame([], $this->asteroids($this->origin));
        self::assertSame([2, 2], array_map(fn (SolarSystem $s): int => count($this->asteroids($s)), $full));
        self::assertSame([0, 0], array_map(fn (SolarSystem $s): int => count($this->asteroids($s)), $outer));
        $names = array_map(static fn (AsteroidField $f): ?string => $f->getName(), $this->asteroids($free));
        self::assertSame($names, array_unique($names));
    }

    #[DataProvider('ends')]
    public function test_a_field_of_an_outer_cluster_stays_behind_its_gate(bool $last): void
    {
        $this->fixedRandom($last);
        $gate = $this->system(3);
        $otherGate = $this->system(4);
        $behind = $this->system(7, gate: $gate);
        $neighbour = $this->system(6, gate: $gate);
        $foreign = [$this->system(1, gate: $otherGate), $this->system(9, gate: $otherGate)];
        $this->emptyOneField($behind);

        $this->respawn($this->later());

        self::assertCount(1, $this->asteroids($neighbour));
        foreach ([$this->origin, $gate, $otherGate, $behind, ...$foreign] as $system) {
            self::assertSame([], $this->asteroids($system));
        }
    }

    public function test_without_room_elsewhere_the_field_returns_to_its_own_system(): void
    {
        $this->fixedRandom(false);
        $full = $this->system(1);
        $this->field($full, ['iron_ore' => 1000]);
        $this->field($full, ['iron_ore' => 1000]);
        $outer = $this->system(2, gate: $this->origin);
        $this->emptyOneField();

        $this->respawn($this->later());

        self::assertCount(1, $this->asteroids($this->origin));
        self::assertCount(2, $this->asteroids($full));
        self::assertSame([], $this->asteroids($outer));
    }

    public function test_two_fields_due_together_do_not_overfill_a_system(): void
    {
        $this->fixedRandom(false);
        $free = $this->system(1);
        $this->field($free, ['iron_ore' => 1000]);
        $first = $this->field($this->origin, ['iron_ore' => 20]);
        $second = $this->field($this->origin, ['iron_ore' => 20]);
        $this->salvager($first, ResourceType::IRON_ORE, '-1 hour');
        $this->salvager($second, ResourceType::IRON_ORE, '-1 hour');
        $this->em->flush();
        $this->tick(self::EMPTIED);

        $this->respawn($this->later());

        self::assertCount(2, $this->asteroids($free), 'Platz für genau eines');
        self::assertCount(1, $this->asteroids($this->origin));
    }

    public function test_two_ships_emptying_one_field_schedule_it_once(): void
    {
        $this->fixedRandom(false);
        $field = $this->field($this->origin, ['iron_ore' => 20]);
        $this->salvager($field, ResourceType::IRON_ORE, '-1 hour');
        $this->salvager($field, ResourceType::IRON_ORE, '-1 hour');
        $this->em->flush();

        $this->tick(self::EMPTIED);

        self::assertSame(1, $this->em->getRepository(FieldRespawn::class)->count([]));
    }

    public function test_an_emptied_debris_field_does_not_appear_again(): void
    {
        $debris = $this->field($this->origin, ['debris_low' => 20], debris: true);
        $id = $debris->getId();
        $ship = $this->salvager($debris, ResourceType::DEBRIS_LOW, '-1 hour');
        $this->em->flush();

        $this->tick(self::EMPTIED);

        self::assertSame(20, $this->fresh($ship)->getCargo()->getResource(ResourceType::DEBRIS_LOW));
        self::assertNull($this->em->find(DebrisField::class, $id));
        self::assertSame(0, $this->em->getRepository(FieldRespawn::class)->count([]));
    }

    public function test_stopping_by_hand_that_empties_the_field_schedules_it(): void
    {
        $this->fixedRandom(false);
        $field = $this->field($this->origin, ['iron_ore' => 20]);
        $id = $field->getId();
        $ship = $this->salvager($field, ResourceType::IRON_ORE, self::NOW);
        $this->em->flush();
        $this->clock->advanceSeconds(600);

        self::getContainer()->get(CommandBusInterface::class)->dispatch(new StopSalvageCommand($ship->getId()));
        $this->em->clear();

        self::assertNull($this->em->find(AsteroidField::class, $id));
        self::assertEquals((new DateTimeImmutable(self::NOW))->modify('+600 seconds +14 days'), $this->respawnOf($id)?->getDueAt());
    }

    public function test_a_preview_that_would_empty_the_field_schedules_nothing(): void
    {
        $field = $this->field($this->origin, ['iron_ore' => 20]);
        $id = $field->getId();
        $ship = $this->salvager($field, ResourceType::IRON_ORE, self::NOW);
        $this->em->flush();

        $copies = self::getContainer()->get(SalvageProcessor::class)
            ->settledCopies([$ship], (new DateTimeImmutable(self::NOW))->modify('+10 minutes'));
        $this->em->flush();
        $this->em->clear();

        self::assertSame(20, $copies[0]->getCargo()->getResource(ResourceType::IRON_ORE), 'die Vorschau leert das Feld');
        self::assertSame(20, $this->em->find(AsteroidField::class, $id)?->getAmount(ResourceType::IRON_ORE));
        self::assertSame(0, $this->em->getRepository(FieldRespawn::class)->count([]));
    }

    // --- AC4: Inhalt -------------------------------------------------------

    /** @return iterable<string, array{bool, int, int}> */
    public static function contentEnds(): iterable
    {
        yield 'kleinstes Feld' => [false, 1, 20_000];
        yield 'größtes Feld' => [true, 3, 500_000];
    }

    #[DataProvider('contentEnds')]
    public function test_a_new_field_reaches_both_ends_of_the_content_range(bool $max, int $ores, int $amount): void
    {
        $this->fixedRandom($max);
        $this->emptyOneField();

        $this->respawn($this->later());

        $contents = $this->asteroids($this->origin)[0]->getContents();
        self::assertCount($ores, $contents);
        self::assertSame(array_fill(0, $ores, $amount), array_values($contents));
        foreach (array_keys($contents) as $resource) {
            self::assertSame(ResourceCategory::FINITE, ResourceType::from($resource)->getCategory());
        }
    }

    public function test_random_new_fields_stay_within_the_ranges(): void
    {
        self::getContainer()->get(Randomizer::class)->useSeed('t-406');
        for ($i = 0; $i < 100; ++$i) {
            $this->em->persist(new FieldRespawn(
                new PoiId(sprintf('00000000-0000-4000-8000-%012d', $i)),
                $this->origin,
                new DateTimeImmutable(self::NOW),
            ));
        }
        $this->em->flush();

        $this->respawn(new DateTimeImmutable(self::NOW));

        $fields = $this->asteroids($this->origin);
        self::assertCount(100, $fields);
        $counts = [];
        foreach ($fields as $field) {
            $counts[count($field->getContents())] = true;
            foreach ($field->getContents() as $resource => $amount) {
                self::assertSame(ResourceCategory::FINITE, ResourceType::from($resource)->getCategory());
                self::assertGreaterThanOrEqual(20_000, $amount);
                self::assertLessThanOrEqual(500_000, $amount);
            }
        }
        ksort($counts);
        self::assertSame([1, 2, 3], array_keys($counts));
    }

    // --- AC3: ein Sprung gleich viele --------------------------------------

    public function test_a_long_jump_equals_many_short_ticks_across_two_respawns(): void
    {
        foreach ([1, 2, 3] as $number) {
            $this->system($number);
        }
        // 75 je Tick: das eine Feld ist nach 2 Ticks leer, das andere nach 14.
        foreach ([100, 1000] as $amount) {
            $this->salvager($this->field($this->origin, ['iron_ore' => $amount]), ResourceType::IRON_ORE, self::NOW);
        }
        $this->em->flush();
        $this->advanceTo(new DateTimeImmutable(self::NOW));
        $save = $this->dump();
        $end = (new DateTimeImmutable(self::NOW))->modify('+29 days');

        $this->advanceTo($end);
        $atOnce = $this->comparable($this->dump());

        $this->restore($save, new DateTimeImmutable(self::NOW));
        for ($at = new DateTimeImmutable(self::NOW); $at < $end;) {
            $at = min($at->modify('+1700 seconds'), $end);
            $this->advanceTo($at);
        }

        self::assertSame($atOnce, $this->comparable($this->dump()));
        // Der Vergleich ist nur etwas wert, wenn beide Felder wirklich neu entstanden sind.
        self::assertCount(0, $atOnce['field_respawns']);
        self::assertCount(2, array_filter($atOnce['pois'], static fn (string $row): bool => str_contains($row, 'asteroid_field')));
        self::assertNotSame($this->comparable($save)['pois'], $atOnce['pois']);
    }

    // --- Helfer ------------------------------------------------------------

    private function advanceTo(DateTimeImmutable $at): void
    {
        $this->clock->reset($at);
        do {
            $result = self::getContainer()->get(WorldTickService::class)->advanceTo($at);
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
        } while ($result->ticksPending > 0);
    }

    /** Jeder Wurf ergibt das untere oder obere Ende seines Bereichs. Vor der ersten Nutzung aufrufen. */
    private function fixedRandom(bool $max): void
    {
        self::getContainer()->set(Randomizer::class, new class($max) extends Randomizer {
            public function __construct(private readonly bool $max)
            {
            }

            public function intBetween(int $min, int $max): int
            {
                return $this->max ? $max : $min;
            }
        });
    }

    private function system(int $number, ?SolarSystem $gate = null): SolarSystem
    {
        $system = new SolarSystem(new SolarSystemId(sprintf('%d0000000-0000-4000-8000-000000000000', $number)), "Sol-$number");
        if ($gate !== null) {
            $system->moveBehindGate($gate);
        }
        $this->em->persist($system);

        return $system;
    }

    /** @param array<string, int> $contents */
    private function field(SolarSystem $system, array $contents, bool $debris = false): SalvageableField
    {
        $class = $debris ? DebrisField::class : AsteroidField::class;
        $field = new $class(PoiId::generate(), $system, null, $contents);
        $this->em->persist($field);

        return $field;
    }

    private function ship(): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, cargoVolumeCapacity: 100_000);
        $ship->setPlanet($this->home);
        $ship->setSupplies(96, 96, 96);
        $ship->setFinishedAt(new DateTimeImmutable('2029-01-01'));
        $this->em->persist($ship);

        return $ship;
    }

    /** @param string $since absolut oder relativ zu EMPTIED */
    private function salvager(SalvageableField $field, ResourceType $resource, string $since): Ship
    {
        $ship = $this->ship();
        $start = str_starts_with($since, '-') ? (new DateTimeImmutable(self::EMPTIED))->modify($since) : new DateTimeImmutable($since);
        $ship->startSalvage((string) $field->getId(), $resource, $start);

        return $ship;
    }

    private function emptyOneField(?SolarSystem $system = null): PoiId
    {
        $field = $this->field($system ?? $this->origin, ['iron_ore' => 20]);
        $id = $field->getId();
        $this->salvager($field, ResourceType::IRON_ORE, '-1 hour');
        $this->em->flush();
        $this->tick(self::EMPTIED);

        return $id;
    }

    private function tick(string $at): void
    {
        self::getContainer()->get(SalvageProcessor::class)->runTick(new DateTimeImmutable($at));
    }

    private function later(): DateTimeImmutable
    {
        return (new DateTimeImmutable(self::EMPTIED))->modify('+29 days');
    }

    private function respawn(DateTimeImmutable $at): void
    {
        self::getContainer()->get(FieldRespawnService::class)->runTick($at);
    }

    private function respawnOf(PoiId $id): ?FieldRespawn
    {
        return $this->em->find(FieldRespawn::class, $id);
    }

    /** @return list<AsteroidField> */
    private function asteroids(SolarSystem $system): array
    {
        return $this->em->getRepository(AsteroidField::class)->findBy(['solarSystem' => $system->getId()]);
    }
}
