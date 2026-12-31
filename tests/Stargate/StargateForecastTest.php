<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\GameState\Service\StargateOverviewService;
use App\GameState\ValueObject\DurationLabel;
use App\Planet\Command\SetStorageLimitCommand;
use App\Resource\ValueObject\ResourceType;
use App\Common\Interface\CommandBusInterface;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-386: Zufluss je Tick und Restzeit der laufenden Stufe, geprüft gegen die echten folgenden Ticks.
 */
final class StargateForecastTest extends IntegrationTestCase
{
    use ForecastWorld;

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/forecast-cmd-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_the_shown_inflow_is_what_the_next_tick_delivers(): void
    {
        $this->startStageOne(steelworks: true);
        $forecast = $this->forecast();
        self::assertSame(1, preg_match('/^Zufluss (\d+) je Tick, noch etwa (\d+) Ticks \(/', $forecast, $match), $forecast);
        $inflow = (int) $match[1];
        self::assertGreaterThan(0, $inflow);
        self::assertSame((int) ceil(1000 / $inflow), (int) $match[2]);

        $this->tick();

        self::assertSame($inflow, $this->gate()->getDelivered(ResourceType::STEEL));
    }

    public function test_stock_counts_towards_the_remaining_time_and_the_stage_ends_exactly_then(): void
    {
        $this->startStageOne(steelworks: true);
        $inflow = $this->inflow();
        // Erst den größten Teil liefern: der Rest im Lager bleibt unter der Grenze für Stahl, sonst pausiert das Stahlwerk.
        $this->setSteel(600);
        $this->tick();
        $this->setSteel(1000 - $this->gate()->getDelivered(ResourceType::STEEL) - 3 * $inflow - 1);

        self::assertSame(
            sprintf('Zufluss %d je Tick, noch etwa 4 Ticks (%s)', $inflow, DurationLabel::fromSeconds(3600)),
            $this->forecast(),
        );

        for ($tick = 0; $tick < 3; ++$tick) {
            $this->tick();
        }
        self::assertSame(0, $this->gate()->getCompletedStages());
        $this->tick();
        self::assertSame(1, $this->gate()->getCompletedStages());
    }

    public function test_stock_covering_the_missing_amount_is_one_tick_even_without_production(): void
    {
        $this->startStageOne(steelworks: false);
        $this->setSteel(1000);

        self::assertSame(sprintf('Zufluss 0 je Tick, noch etwa 1 Tick (%s)', DurationLabel::fromSeconds(900)), $this->forecast());
        $this->tick();
        self::assertSame(1, $this->gate()->getCompletedStages());
    }

    public function test_without_inflow_and_with_too_little_stock_it_cannot_keep_up(): void
    {
        $this->startStageOne(steelworks: false);
        $this->setSteel(999);

        self::assertSame('Zufluss 0 je Tick, kommt nicht nach', $this->forecast());
    }

    public function test_a_paused_stage_shows_no_remaining_time(): void
    {
        $this->startStageOne(steelworks: true);
        $inflow = $this->inflow();
        $this->pause();

        self::assertSame(sprintf('Zufluss %d je Tick', $inflow), $this->forecast());
        $this->setSteel(1000);
        self::assertStringNotContainsString('noch etwa', $this->forecast());
    }

    /** Volles Lager: erst nimmt das Tor den Vorrat, ab dem Tick danach kommt der gezeigte Zufluss. */
    public function test_full_storage_still_shows_the_inflow_that_follows_once_the_gate_has_emptied_it(): void
    {
        $this->startStageOne(steelworks: true);
        self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new SetStorageLimitCommand($this->player->getId(), $this->home->getId(), ResourceType::STEEL, 10));
        $capacity = $this->home->maxProducibleQuantity(ResourceType::STEEL, 100000, new DateTimeImmutable('2030-01-01 12:00:00'));
        self::assertGreaterThan(0, $capacity);
        self::assertLessThan(1000, $capacity);
        $this->setSteel($capacity);

        $inflow = $this->inflow();
        self::assertGreaterThan(0, $inflow);
        self::assertStringNotContainsString('kommt nicht nach', $this->forecast());

        $this->tick();
        self::assertSame($capacity, $this->gate()->getDelivered(ResourceType::STEEL));
        $this->tick();
        self::assertSame($capacity + $inflow, $this->gate()->getDelivered(ResourceType::STEEL));
    }

    public function test_every_open_good_of_a_stage_has_its_own_forecast_and_delivered_goods_have_none(): void
    {
        $this->secondPlanet();
        $this->completeUpTo(3);
        $this->start(4);
        $this->grant($this->home, ResourceType::HULL_PLATE, 500);
        $this->tick();
        $this->grant($this->home, ResourceType::SHIELD_MODULE, 400);

        $forecasts = [];
        foreach ($this->views()[3]->goods as $good) {
            $forecasts[$good['resource']->value] = $good['forecast'];
        }

        self::assertNull($forecasts['hull_plate']);
        self::assertStringContainsString('noch etwa 1 Tick', $forecasts['shield_module']);
        self::assertSame('Zufluss 0 je Tick, kommt nicht nach', $forecasts['titanium_bar']);
        foreach (array_slice($this->views(), 0, 3) as $done) {
            self::assertSame([null], array_column($done->goods, 'forecast'));
        }
    }

    public function test_the_console_shows_inflow_and_remaining_time_and_changes_nothing(): void
    {
        $this->startStageOne(steelworks: true);
        $expected = $this->forecast();
        $this->play(['Status', 'Beenden']);
        $before = $this->dump();

        $output = $this->play(['Sternentor', '0', 'Beenden']);

        self::assertStringContainsString('Stahl: 0 von 1000 geliefert ' . $expected, $output);
        self::assertStringContainsString('noch etwa', $expected);
        self::assertSame($before, $this->dump());
    }

    public function test_reading_the_forecast_changes_nothing(): void
    {
        $this->startStageOne(steelworks: true);
        $before = $this->dump();

        $this->views();
        // Ein späterer Flush darf nichts vom Probelauf speichern.
        $this->em->flush();

        self::assertSame($before, $this->dump());
        self::assertSame(300, $this->home->getResourceAmount(ResourceType::IRON_BAR));
    }

    private function views(): array
    {
        return self::getContainer()->get(StargateOverviewService::class)->stages($this->player);
    }

    private function forecast(): string
    {
        return $this->views()[0]->goods[0]['forecast'];
    }

    private function inflow(): int
    {
        preg_match('/^Zufluss (\d+) je Tick/', $this->forecast(), $match);
        self::assertGreaterThan(0, (int) $match[1]);

        return (int) $match[1];
    }

    private function dump(): array
    {
        $connection = $this->em->getConnection();
        $dump = [];
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $rows = array_map(serialize(...), $connection->fetchAllAssociative('SELECT * FROM ' . $table));
            sort($rows);
            $dump[$table] = $rows;
        }

        return $dump;
    }

    /** @param list<string> $inputs */
    private function play(array $inputs): string
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $args[$parameter->getName()] = match ($parameter->getName()) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));
        $this->player = $this->fresh($this->player);
        $this->home = $this->fresh($this->home);

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
