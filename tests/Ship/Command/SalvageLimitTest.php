<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\SalvageableField;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Exception\InvalidSalvageLimitException;
use App\Ship\Exception\InvalidSalvageTargetException;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvagePreviewService;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\SalvageLimit;
use App\Ship\ValueObject\SalvagePreview;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\KeepsEmptyColonies;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-405: Höchstbelegung vor dem Start und Bergung mit Mengen- oder Zeitgrenze. An Asteroiden holt das Bergungsschiff
 * 5 Einheiten je Minute, Eisenerz belegt 2 m³ je Einheit.
 */
final class SalvageLimitTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;

    private const NOW = '2030-01-01 12:00:00';

    private Player $player;
    private SolarSystem $system;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));

        $this->player = new Player(PlayerId::generate());
        $this->system = new SolarSystem(SolarSystemId::generate(), 'Sol-Test');
        $this->home = $this->planet();
        $this->home->markAsHome();
        $this->em->persist($this->player);
        $this->em->persist($this->system);
    }

    // --- AC1, AC2: Vorschau ------------------------------------------------

    public function test_the_preview_is_capped_by_the_hold_and_measured_against_the_bulk_share(): void
    {
        // Laderaum 3000 m³ = 1500 Einheiten, Feld 10000, Anteil 10 % von 5000 m³ = 500 m³ = 250 Einheiten.
        $this->home->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);
        $ship = $this->ship(3000);
        $field = $this->field(['iron_ore' => 10_000]);

        $preview = $this->preview($ship, $field);

        self::assertSame(1500, $preview->units);
        self::assertSame(3000, $preview->volume());
        self::assertSame(500, $preview->freeVolume);
        self::assertSame(1250, $preview->missing());
        self::assertSame(250, $preview->suggestion());
        self::assertStringContainsString('fehlt Lagerplatz für 1250 Eisenerz', (string) $preview->warning());
    }

    public function test_the_preview_is_capped_by_the_field_and_silent_when_everything_fits(): void
    {
        $this->home->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);

        $preview = $this->preview($this->ship(3000), $this->field(['iron_ore' => 40]));

        self::assertSame(40, $preview->units);
        self::assertSame(80, $preview->volume());
        self::assertSame(0, $preview->missing());
        self::assertNull($preview->warning());
    }

    /** @return iterable<string, array{SalvageLimit, int, int}> */
    public static function previewLimits(): iterable
    {
        yield 'Menge' => [SalvageLimit::amount(200), 200, 400];
        yield 'Dauer' => [SalvageLimit::hours(1), 300, 600];
        yield 'Menge über dem Laderaum' => [SalvageLimit::amount(9000), 5000, 10_000];
    }

    #[DataProvider('previewLimits')]
    public function test_the_limit_caps_the_previewed_volume(SalvageLimit $limit, int $units, int $volume): void
    {
        $preview = $this->preview($this->ship(10_000), $this->field(['iron_ore' => 100_000]), limit: $limit);

        self::assertSame($units, $preview->units);
        self::assertSame($volume, $preview->volume());
    }

    public function test_cargo_of_the_same_resource_on_board_counts_as_missing(): void
    {
        $this->home->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);
        $ship = $this->ship(3000);
        $ship->loadResourceCargo(ResourceType::IRON_ORE, 100);

        // Nur 200 passen noch in den Laderaum (Feld) und 250 ins Lager: ohne die Fracht an Bord fehlte nichts.
        $preview = $this->preview($ship, $this->field(['iron_ore' => 200]));

        self::assertSame(50, $preview->missing());
        self::assertSame(150, $preview->suggestion());
    }

    public function test_a_used_up_bulk_share_warns_for_everything_and_the_start_still_works(): void
    {
        // Freies Schüttgutlager, aber kein Anteil für Eisenerz.
        $this->home->setBulkShares(['copper_ore' => 100]);
        $ship = $this->ship(3000);
        $field = $this->field(['iron_ore' => 400]);
        $this->em->flush();

        $preview = $this->preview($ship, $field);

        self::assertSame(0, $preview->freeVolume);
        self::assertSame(400, $preview->missing());
        self::assertSame(0, $preview->suggestion());
        $this->start($ship, $field);
        self::assertTrue($this->fresh($ship)->isSalvaging());
    }

    public function test_debris_without_a_spaceport_names_the_spaceport(): void
    {
        $colony = $this->planet();
        self::assertFalse($colony->hasSpaceport());
        $ship = $this->ship(3000, $colony);
        $field = $this->field(['debris_low' => 300], debris: true);

        $preview = $this->preview($ship, $field, ResourceType::DEBRIS_LOW);

        self::assertFalse($preview->landable);
        self::assertSame(300, $preview->missing());
        self::assertStringContainsString('fehlt ein Raumhafen', (string) $preview->warning());
        self::assertStringContainsString('300 ' . ResourceType::DEBRIS_LOW->getLabel(), (string) $preview->warning());
    }

    public function test_the_preview_measures_the_home_planet_not_the_planet_the_ship_is_at(): void
    {
        $this->home->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);
        $colony = $this->planet();
        $colony->setBulkShares(['iron_ore' => 60, 'copper_ore' => 40]);
        $ship = $this->ship(3000);
        $ship->setPlanet($colony);

        self::assertSame(500, $this->preview($ship, $this->field(['iron_ore' => 900]))->freeVolume);
    }

    public function test_without_a_spaceport_the_entry_loss_needs_no_storage(): void
    {
        $colony = $this->planet();
        $colony->setBulkShares(['iron_ore' => 10, 'copper_ore' => 90]);
        $ship = $this->ship(3000, $colony);

        // 250 passen ins Lager, von 5 entladenen kommen 4 an: 313 Einheiten Fracht.
        self::assertSame(1500 - 313, $this->preview($ship, $this->field(['iron_ore' => 10_000]))->missing());
    }

    // --- AC3: Mengengrenze -------------------------------------------------

    public function test_an_amount_limit_stops_at_exactly_that_amount_across_ticks(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::amount(170));

        $this->tickAt('+20 minutes');
        self::assertSame(100, $this->iron($ship));
        self::assertTrue($this->fresh($ship)->isSalvaging());
        self::assertSame(70, $this->fresh($ship)->getSalvageAmountLeft());

        $this->tickAt('+40 minutes');

        self::assertSame(170, $this->iron($ship));
        self::assertSame(99_830, $this->fresh($field)->getAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->fresh($ship)->isSalvaging());
        self::assertNull($this->fresh($ship)->getSalvageAmountLeft());
    }

    public function test_an_amount_limit_holds_across_a_long_jump(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::amount(170));

        $this->tickAt('+10 hours');

        self::assertSame(170, $this->iron($ship));
        self::assertSame(99_830, $this->fresh($field)->getAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->fresh($ship)->isSalvaging());
    }

    // --- AC4: Zeitgrenze ---------------------------------------------------

    public function test_a_time_limit_stops_after_that_duration_on_a_long_jump(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::hours(1));

        $this->tickAt('+10 hours');

        // 60 Minuten je 5, ohne Grenze wären es 3000.
        self::assertSame(300, $this->iron($ship));
        self::assertSame(99_700, $this->fresh($field)->getAmount(ResourceType::IRON_ORE));
        self::assertFalse($this->fresh($ship)->isSalvaging());
        self::assertNull($this->fresh($ship)->getSalvageUntil());
    }

    public function test_a_time_limit_ending_between_two_ticks_counts_only_up_to_the_limit(): void
    {
        [$ship] = $this->running(SalvageLimit::hours(1));

        foreach (['+10 minutes', '+25 minutes', '+40 minutes', '+50 minutes'] as $at) {
            $this->tickAt($at);
        }
        self::assertSame(250, $this->iron($ship));
        self::assertTrue($this->fresh($ship)->isSalvaging());

        $this->tickAt('+70 minutes');

        self::assertSame(300, $this->iron($ship));
        self::assertFalse($this->fresh($ship)->isSalvaging());
    }

    public function test_a_tick_exactly_at_the_limit_ends_the_salvage(): void
    {
        [$ship] = $this->running(SalvageLimit::hours(1));

        $this->tickAt('+1 hour');

        self::assertSame(300, $this->iron($ship));
        self::assertFalse($this->fresh($ship)->isSalvaging());
    }

    // --- Grenze ändern, Ablehnungen ---------------------------------------

    public function test_a_new_limit_on_a_running_salvage_books_the_work_first_and_replaces_the_old_one(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::amount(500));
        $this->advance(1200);

        $this->start($this->fresh($ship), $this->fresh($field), SalvageLimit::amount(30));

        self::assertSame(100, $this->iron($ship));
        self::assertSame(30, $this->fresh($ship)->getSalvageAmountLeft());
        $this->tickAt('+1 hour');
        self::assertSame(130, $this->iron($ship));
        self::assertFalse($this->fresh($ship)->isSalvaging());
    }

    public function test_switching_from_a_time_to_an_amount_limit_drops_the_time_limit(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::hours(1));

        $this->start($this->fresh($ship), $this->fresh($field), SalvageLimit::amount(400));

        self::assertNull($this->fresh($ship)->getSalvageUntil());
        $this->tickAt('+2 hours');
        self::assertSame(400, $this->iron($ship));
    }

    public function test_starting_the_running_target_without_a_limit_keeps_the_limit(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::amount(170));
        $this->advance(120);

        $this->start($this->fresh($ship), $this->fresh($field));

        self::assertSame(170, $this->fresh($ship)->getSalvageAmountLeft());
        self::assertSame(0, $this->iron($ship));
    }

    public function test_a_refused_start_leaves_the_running_limit_untouched(): void
    {
        [$ship, $field] = $this->running(SalvageLimit::amount(170));
        $this->advance(120);

        try {
            self::getContainer()->get(CommandBusInterface::class)->dispatch(
                new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::COPPER_ORE, SalvageLimit::amount(5)),
            );
            self::fail('Kupfer gibt es im Feld nicht.');
        } catch (InvalidSalvageTargetException) {
        }

        $this->em->clear();
        self::assertSame(170, $this->fresh($ship)->getSalvageAmountLeft());
        self::assertSame(ResourceType::IRON_ORE, $this->fresh($ship)->getSalvageResourceType());
        self::assertSame(0, $this->iron($ship));
    }

    /** @return iterable<string, array{'amount'|'hours', int}> */
    public static function invalidLimits(): iterable
    {
        yield 'Menge 0' => ['amount', 0];
        yield 'Menge negativ' => ['amount', -1];
        yield 'Menge zu groß' => ['amount', 1_000_000_001];
        yield 'Stunden 0' => ['hours', 0];
        yield 'Stunden zu groß' => ['hours', 10_001];
    }

    #[DataProvider('invalidLimits')]
    public function test_a_limit_outside_the_range_is_refused(string $kind, int $value): void
    {
        $this->expectException(InvalidSalvageLimitException::class);

        SalvageLimit::{$kind}($value);
    }

    public function test_the_range_ends_are_valid_limits(): void
    {
        self::assertSame(1, SalvageLimit::amount(1)->amount);
        self::assertSame(1_000_000_000, SalvageLimit::amount(1_000_000_000)->amount);
        self::assertSame(1, SalvageLimit::hours(1)->hours);
        self::assertSame(10_000, SalvageLimit::hours(10_000)->hours);
    }

    // --- Helfer ------------------------------------------------------------

    private function planet(): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setSolarSystem($this->system);
        $this->player->claimPlanet($planet);
        $this->em->persist($planet);

        return $planet;
    }

    private function ship(int $cargo, ?Planet $planet = null): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::SALVAGE, 25, cargoVolumeCapacity: $cargo);
        $ship->setPlanet($planet ?? $this->home);
        $ship->setSupplies(96, 96, 96);
        $ship->setFinishedAt(new DateTimeImmutable('2029-01-01'));
        $this->em->persist($ship);

        return $ship;
    }

    /** @param array<string, int> $contents */
    private function field(array $contents, bool $debris = false): SalvageableField
    {
        $class = $debris ? DebrisField::class : AsteroidField::class;
        $field = new $class(id: PoiId::generate(), solarSystem: $this->system, contents: $contents);
        $this->em->persist($field);

        return $field;
    }

    private function preview(Ship $ship, SalvageableField $field, ResourceType $resource = ResourceType::IRON_ORE, ?SalvageLimit $limit = null): SalvagePreview
    {
        $preview = self::getContainer()->get(SalvagePreviewService::class)->preview($ship, $field, $resource, $limit, new DateTimeImmutable(self::NOW));
        self::assertNotNull($preview);

        return $preview;
    }

    private function start(Ship $ship, SalvageableField $field, ?SalvageLimit $limit = null): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch(
            new StartSalvageCommand($ship->getId(), $field->getId(), ResourceType::IRON_ORE, $limit),
        );
    }

    /** @return array{Ship, SalvageableField} Laderaum und Feld sind so groß, dass nur die Grenze stoppt. */
    private function running(SalvageLimit $limit): array
    {
        $ship = $this->ship(100_000);
        $field = $this->field(['iron_ore' => 100_000]);
        $this->em->flush();
        $this->start($ship, $field, $limit);

        return [$ship, $field];
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(AdjustableClock::class)->advanceSeconds($seconds);
    }

    private function tickAt(string $offset): void
    {
        self::getContainer()->get(SalvageProcessor::class)->runTick((new DateTimeImmutable(self::NOW))->modify($offset));
    }

    private function iron(Ship $ship): int
    {
        return $this->fresh($ship)->getCargo()->getResource(ResourceType::IRON_ORE);
    }
}
