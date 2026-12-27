<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\GameState\Service\RefusalText;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Planet\ValueObject\StorageTooSmall;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-320: Vorräte für 2 Tage: zu kleines Lager beim Start, Ankunft über der Lagergrenze, 1,5 Tage ohne Besuch.
 */
final class ColonySuppliesTwoDaysTest extends IntegrationTestCase
{
    private const TICK = 900;

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    private PlayerId $playerId;
    private PlanetId $homeId;
    private ShipId $shipId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->playerId = PlayerId::generate();
        $this->homeId = PlanetId::generate();
        // Echter Start: Grundlager ohne Depot.
        $this->bus->dispatch(new ClaimStartPlanetCommand($this->playerId, $this->homeId));

        $home = $this->planet($this->homeId);
        // Freie Einwohner für Besatzung und Depot.
        (new StockLedger())->growPopulation($home, 100);
        $home->getPopulation()->assign(50);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 50);
        $ship->setPlanet($home);
        $ship->setFinishedAt($this->clock->now()->modify('-1 hour'));
        $this->shipId = $ship->getId();
        $this->em->persist($ship);
        foreach (['oxygen' => 2500, 'iron_ore' => 2000, 'coal' => 500] as $resource => $amount) {
            $this->stock($this->homeId, ResourceType::from($resource), $amount);
        }
    }

    /** AC4: Desert braucht 2880 + 3 im Tank, Wassertank und Kühllager fassen je 2100. */
    public function test_refusal_names_too_small_storage_until_a_finished_depot_makes_room(): void
    {
        $this->provisions(1000);
        $target = $this->target(PlanetType::DESERT);

        $this->assertTooSmall($target, [[ResourceType::WATER, 2883, 2100], [ResourceType::FOOD, 2883, 2100]]);

        $this->bus->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::DEPOT, StorageKind::WATER_TANK));
        // Ein Depot im Bau fasst noch nichts.
        $this->assertTooSmall($target, [[ResourceType::WATER, 2883, 2100], [ResourceType::FOOD, 2883, 2100]]);

        $this->clock->advanceSeconds(86_400);
        // Eine Stufe (+1000 m³) reicht für das Wasser (3100), beim Kühllager (1,2 m³ je Nahrung) noch nicht.
        $text = $this->assertTooSmall($target, [[ResourceType::FOOD, 2883, 2100]]);
        self::assertStringNotContainsString('Wassertank', $text);

        $this->upgradeDepot(StorageKind::COLD_STORAGE);

        // Lager reicht, nur der Bestand fehlt: Ablehnung ohne Lagersatz.
        $this->assertTooSmall($target, []);
    }

    /**
     * T-337: Der Wassertank fasst 3100, nach dem Verbrauch eines Ticks bleiben mit 2300 Einwohnern höchstens 2870. Der Bedarf
     * von 2883 wäre nie da. Mit 2170 Einwohnern bleiben genau 2883, dann hilft Warten.
     */
    public function test_refusal_names_the_storage_when_only_the_consumption_keeps_the_stock_below_the_need(): void
    {
        $this->provisions(1000);
        $target = $this->target(PlanetType::DESERT);
        $this->bus->dispatch(new BuildBuildingCommand($this->homeId, BuildingType::DEPOT, StorageKind::WATER_TANK));
        $this->clock->advanceSeconds(86_400);
        $this->upgradeDepot(StorageKind::COLD_STORAGE);
        $this->upgradeDepot(StorageKind::COLD_STORAGE);

        $this->people(2170);
        $this->assertTooSmall($target, []);
        $this->people(2171);
        $this->assertTooSmall($target, [[ResourceType::WATER, 2883, 3100]]);
        $this->people(2300);
        $this->stock($this->homeId, ResourceType::WATER, 2870);
        $text = $this->assertTooSmall($target, [[ResourceType::WATER, 2883, 3100]]);
        self::assertStringContainsString('fasst höchstens 3100 Wasser, davon verbraucht die Bevölkerung je Tick 230, nötig sind 2883. Baue dort ein Depot', $text);

        $this->stock($this->homeId, ResourceType::WATER, 2883);
        self::assertStringNotContainsString('Wassertank', $this->assertTooSmall($target, []), 'es liegt genug da');
    }

    private function people(int $total): void
    {
        $population = $this->planet($this->homeId)->getPopulation();
        $population->setCap(2500);
        (new StockLedger())->growPopulation($this->planet($this->homeId), $total - $population->getTotal());
        self::assertSame($total, $population->getTotal());
        $this->em->flush();
    }

    private function upgradeDepot(StorageKind $kind): void
    {
        // Frisches Baumaterial, die Kosten steigen je Stufe.
        foreach ([ResourceType::IRON_ORE, ResourceType::COAL] as $type) {
            $this->stock($this->homeId, $type, 5000);
        }
        $depot = $this->planet($this->homeId)->getBuildings()->filter(
            static fn ($b): bool => $b->getType() === BuildingType::DEPOT,
        )->first();
        $this->bus->dispatch(new UpgradeBuildingCommand($this->homeId, $depot->getId(), $kind));
        $this->clock->advanceSeconds(86_400);
    }

    /** AC4: 1923 passen ins Grundlager (2100), dann ist nur der Bestand zu klein. */
    public function test_refusal_has_no_storage_sentence_when_the_amount_fits(): void
    {
        $this->provisions(1000);

        $this->assertTooSmall($this->target(PlanetType::TERRAN), []);
    }

    /** @return iterable<string, array{PlanetType, list<ResourceType>}> */
    public static function overfull(): iterable
    {
        // Ödland: nur Nahrung (2880) über dem Grundlager, Wasser (1920) passt. Wüste: beides.
        yield 'barren' => [PlanetType::BARREN, [ResourceType::FOOD]];
        yield 'desert' => [PlanetType::DESERT, [ResourceType::WATER, ResourceType::FOOD]];
    }

    /**
     * AC2
     *
     * @param list<ResourceType> $over
     */
    #[DataProvider('overfull')]
    public function test_arrival_loses_nothing_and_production_resumes_below_the_limit(PlanetType $type, array $over): void
    {
        $this->provisions(4000);
        $target = $this->target($type);
        $preview = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($this->shipId, $target);
        self::assertNull($preview->blocker);

        $fleet = $this->colonize($target);
        $this->clock->reset($fleet->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();

        self::assertSame([], self::getContainer()->get(StockLedger::class)->pullOverflow());
        $colony = $this->planet($target);
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $resource) {
            self::assertSame($preview->provisions[$resource->value], $colony->getResourceAmount($resource));
        }
        foreach ($over as $resource) {
            self::assertGreaterThan($colony->getStorageCapacityQuantity($resource), $colony->getResourceAmount($resource));
        }

        $this->buildSupply($target);
        $config = self::getContainer()->get(PopulationConsumptionConfig::class);
        $paused = [];
        $resumed = [];
        for ($tick = 1; $tick <= 250; $tick++) {
            $colony = $this->planet($target);
            $pop = $colony->getPopulation()->getTotal();
            $ready = count(array_filter(
                $colony->getBuildings()->toArray(),
                fn ($b): bool => $b->isReady($this->clock->now()),
            )) === 3;
            $before = [];
            foreach ($over as $resource) {
                $before[$resource->value] = $colony->getResourceAmount($resource);
            }
            $this->tick(1);
            $colony = $this->planet($target);
            foreach ($over as $resource) {
                $capacity = $colony->getStorageCapacityQuantity($resource, $this->clock->now());
                $used = $before[$resource->value] - $colony->getResourceAmount($resource);
                $demand = $config->getDemandPerTick($resource, $type, $pop);
                if ($before[$resource->value] > $capacity) {
                    // Über der Grenze: nur Verbrauch, nichts wird gekappt.
                    self::assertSame($demand, $used, $resource->value . ' tick ' . $tick);
                    if ($ready) {
                        $paused[$resource->value] = true;
                    }
                } elseif ($ready && $before[$resource->value] < $capacity) {
                    self::assertLessThan($demand, $used, $resource->value . ' tick ' . $tick . ': no production');
                    $resumed[$resource->value] = true;
                }
            }
        }

        foreach ($over as $resource) {
            self::assertArrayHasKey($resource->value, $paused);
            self::assertArrayHasKey($resource->value, $resumed);
        }
    }

    /** @return iterable<string, array{PlanetType, PlanetSize}> */
    public static function everyType(): iterable
    {
        foreach (PlanetType::cases() as $type) {
            foreach ([PlanetSize::TINY, PlanetSize::MEDIUM, PlanetSize::HUGE] as $size) {
                yield $type->value . ' ' . $size->value => [$type, $size];
            }
        }
    }

    /**
     * T-320: echte Spielschleife, bei Ankunft bauen, dann 144 Ticks ohne Besuch. T-338: ohne Atemluft tragen die eigenen Versorger
     * weniger, dort hält der Vorrat 110 Ticks: ein Besuch am Tag (96) kommt weiter rechtzeitig.
     */
    #[DataProvider('everyType')]
    public function test_colony_has_no_shortage_for_more_than_a_day_without_a_visit(PlanetType $type, PlanetSize $size): void
    {
        $this->provisions(4000);
        $target = $this->target($type, $size);
        $fleet = $this->colonize($target);
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($this->playerId, $fleet->getArrivedAt()->getTimestamp() - $this->clock->now()->getTimestamp());
        self::assertNotNull($this->planet($target)->getPlayer(), 'angekommen');

        $this->buildSupply($target);
        if (!$type->hasBreathableAir()) {
            // Die Bauschlange fasst drei: nach dem ersten fertigen Bau der vierte.
            $this->tick(4);
            $this->bus->dispatch(new BuildBuildingCommand($target, BuildingType::ATMOSPHERIC_PROCESSOR));
        }
        $population = $this->planet($target)->getPopulation()->getTotal();
        for ($tick = 1; $tick <= ($type->hasBreathableAir() ? 144 : 110); $tick++) {
            $this->tick(1);
            $colony = $this->planet($target);
            // Nach dem Verbrauch ist noch etwas da: der Tick hatte genug.
            self::assertGreaterThan(0, $colony->getResourceAmount(ResourceType::WATER), 'water, tick ' . $tick);
            self::assertGreaterThan(0, $colony->getResourceAmount(ResourceType::FOOD), 'food, tick ' . $tick);
            if (!$type->hasBreathableAir()) {
                self::assertGreaterThan(0, $colony->getResourceAmount(ResourceType::OXYGEN), 'oxygen, tick ' . $tick);
            }
            self::assertGreaterThanOrEqual($population, $colony->getPopulation()->getTotal(), 'tick ' . $tick);
            $population = $colony->getPopulation()->getTotal();
        }

        $colony = $this->planet($target);
        self::assertCount($type->hasBreathableAir() ? 3 : 4, $colony->getBuildings());
        foreach ($colony->getBuildings() as $building) {
            self::assertTrue($building->isReady($this->clock->now()), $building->getType()->value);
        }
    }

    /**
     * @param list<array{ResourceType, int, int}> $expected
     *
     * @return string Text der Ablehnung im Web
     */
    private function assertTooSmall(PlanetId $target, array $expected): string
    {
        $cause = self::getContainer()->get(ColonizePlanetCommandService::class)->preview($this->shipId, $target)->cause;

        self::assertInstanceOf(InsufficientColonyProvisionsException::class, $cause);
        self::assertSame($expected, array_map(
            static fn (StorageTooSmall $s): array => [$s->resource, $s->required, $s->storable],
            $cause->tooSmall,
        ));
        $text = self::getContainer()->get(RefusalText::class)->for($cause);
        self::assertSame(count($expected), substr_count($text, 'Das Lager ist zu klein'), $text);
        self::assertSame(count($expected), substr_count($cause->getMessage(), 'Storage too small'), $cause->getMessage());

        return $text;
    }

    private function buildSupply(PlanetId $target): void
    {
        foreach ([BuildingType::HUB, BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME] as $type) {
            $this->bus->dispatch(new BuildBuildingCommand($target, $type));
        }
    }

    private function provisions(int $amount): void
    {
        $this->stock($this->homeId, ResourceType::WATER, $amount);
        $this->stock($this->homeId, ResourceType::FOOD, $amount);
    }

    /** Direkt gesetzt, auch über das Grundlager hinaus. */
    private function stock(PlanetId $planetId, ResourceType $type, int $amount): void
    {
        $this->planet($planetId)->ensureResource($type)->setAmount($amount);
        $this->em->flush();
    }

    private function target(PlanetType $type, PlanetSize $size = PlanetSize::MEDIUM): PlanetId
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), $type, $size);
        $this->planet($this->homeId)->getSolarSystem()->addPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet->getId();
    }

    private function colonize(PlanetId $target): Fleet
    {
        return $this->bus->dispatch(new ColonizePlanetCommand($this->shipId, $target));
    }

    private function planet(PlanetId $id): Planet
    {
        // Ein Tick lädt alles neu (T-209).
        self::getContainer()->get(PlayerRepository::class)->find($this->playerId);

        return $this->em->find(Planet::class, $id);
    }

    private function tick(int $ticks): void
    {
        for ($i = 0; $i < $ticks; $i++) {
            self::getContainer()->get(TimeAdvanceService::class)->advance($this->playerId, self::TICK);
            if (self::getContainer()->has('doctrine.debug_data_holder')) {
                self::getContainer()->get('doctrine.debug_data_holder')->reset();
            }
        }
    }
}
