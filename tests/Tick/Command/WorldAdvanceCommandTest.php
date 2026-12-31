<?php

declare(strict_types=1);

namespace App\Tests\Tick\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\ActiveResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Planet\KeepsEmptyColonies;
use App\Tick\Command\WorldAdvanceCommand;
use App\Tick\Service\WorldTickService;
use App\Tick\Service\WorldTickStore;
use App\Trade\Command\CreateFixedRouteCommand;
use App\Trade\ValueObject\RouteGood;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-044: Der Hintergrundlauf. Zeit vergeht hier über AdjustableClock::reset(), also ohne Zeitsprung.
 */
final class WorldAdvanceCommandTest extends IntegrationTestCase
{
    use KeepsEmptyColonies;
    private const START = '2030-01-01 12:00:00';

    private AdjustableClock $clock;
    private PlayerId $playerId;
    private PlanetId $homeId;

    protected function setUp(): void
    {
        parent::setUp();
        self::keepEmptyColonies();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable(self::START));
        $player = self::getContainer()->get(DemoSession::class)->reset();
        $this->playerId = $player->getId();
        $this->homeId = $player->getPlanets()->first()->getId();
    }

    public function test_all_due_ticks_are_booked_and_the_clock_stays(): void
    {
        $this->home()->ensureResource(ResourceType::IRON_ORE)->setAmount(100);
        $this->em->flush();
        $this->timePasses('+1 hour');
        $now = $this->clock->now();

        self::assertStringContainsString('4 Ticks gebucht', $this->advance());

        self::assertEquals($now, $this->clock->now());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COALESCE(SUM(offset_seconds), 0) FROM world_clock'));
        self::assertSame(4, $this->lastTick());
        // Die Start-Mine fördert 75 je Tick.
        self::assertSame(400, $this->home()->getResourceAmount(ResourceType::IRON_ORE));
        self::assertStringContainsString('0 Ticks gebucht', $this->advance());
        self::assertSame(4, $this->lastTick());
    }

    public function test_a_trade_route_delivers_without_any_player_action(): void
    {
        $colony = $this->colony($this->em->find(Player::class, $this->playerId));
        $colony->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        foreach ([$this->home(), $colony] as $planet) {
            foreach (Ship::TANK_RESOURCES as $supply) {
                $planet->ensureResource($supply)->setAmount(500);
            }
        }
        $this->home()->ensureResource(ResourceType::COAL)->setAmount(400);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 90);
        $ship->setPlanet($this->home());
        $this->em->persist($ship);
        $this->em->flush();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new CreateFixedRouteCommand(
            $this->playerId, $ship->getId(), $this->homeId, $colony->getId(), [new RouteGood(ResourceType::COAL, 300, 0)], [],
        ));

        $this->timePasses('+3 hours');
        $this->advance();

        // 90 m³ fassen 50 Kohle, mindestens zwei Fahrten.
        self::assertGreaterThanOrEqual(100, $this->fresh($colony)->getResourceAmount(ResourceType::COAL));
    }

    public function test_research_and_telescope_run_for_every_player(): void
    {
        $other = new Player(PlayerId::generate());
        $this->em->persist($other);
        $colony = $this->colony($other);
        foreach ([$this->home(), $colony] as $planet) {
            $telescope = Building::createNewBuilding(BuildingType::TELESCOPE);
            $telescope->setFinishedAt($this->clock->now());
            $planet->addBuilding($telescope, $this->clock->now());
        }
        $ids = [(string) $this->playerId, (string) $other->getId()];
        foreach ($ids as $id) {
            $this->em->persist(ActiveResearch::generate(
                $this->em->find(Player::class, new PlayerId($id)),
                'basic_mining',
                1,
                $this->clock->now(),
                $this->clock->now()->modify('+10 minutes'),
            ));
        }
        $this->em->flush();
        $before = array_map($this->discoveries(...), $ids);

        $this->timePasses('+15 minutes');
        $this->advance();

        foreach ($ids as $i => $id) {
            self::assertSame(1, $this->discoveries($id) - $before[$i], "Teleskop $i");
            self::assertSame(1, (int) $this->em->getConnection()->fetchOne(
                "SELECT COUNT(*) FROM player_research WHERE player_id = ? AND node_slug = 'basic_mining'",
                [$id],
            ), "Forschung $i");
        }
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM active_research'));
    }

    /** 10 Tage sind 960 Ticks, mehr als ein Aufruf des Services verarbeitet. */
    public function test_a_long_outage_is_caught_up_in_batches_until_nothing_is_due(): void
    {
        $this->timePasses('+10 days +7 minutes');

        self::assertStringContainsString('960 Ticks gebucht', $this->advance());

        self::assertSame(960, $this->lastTick());
        self::assertSame(0, self::getContainer()->get(WorldTickService::class)->advanceTo($this->clock->now())->ticksPending);
    }

    public function test_the_loop_survives_a_failed_run_logs_it_and_catches_up(): void
    {
        $this->timePasses('+30 minutes');
        $this->em->getConnection()->executeStatement('ALTER TABLE resources RENAME TO broken');
        $logger = $this->logger(fn () => $this->em->getConnection()->executeStatement('ALTER TABLE broken RENAME TO resources'));

        $output = $this->advance(['--loop' => '1', '--limit' => '2'], $logger);

        self::assertCount(1, $logger->errors);
        self::assertStringContainsString('Durchlauf fehlgeschlagen', $logger->errors[0]);
        self::assertStringContainsString('resources', $logger->errors[0]);
        self::assertStringContainsString('2 Ticks gebucht', $output);
        self::assertSame(2, $this->lastTick());
    }

    public function test_a_single_run_passes_the_error_on(): void
    {
        $this->timePasses('+30 minutes');
        $this->em->getConnection()->executeStatement('ALTER TABLE resources RENAME TO broken');

        $this->expectExceptionMessageMatches('/resources/');
        $this->advance();
    }

    public function test_an_idle_loop_stays_quiet_and_keeps_no_overflow_notes(): void
    {
        self::assertSame("Hintergrundlauf gestartet, alle 1 s.\n", $this->advance(['--loop' => '1', '--limit' => '1']));

        $this->timePasses('+10 days');
        $this->advance();
        self::assertSame([], self::getContainer()->get(StockLedger::class)->pullOverflow());
    }

    /** @return iterable<string, array{list<string>}> */
    public static function emptyWorlds(): iterable
    {
        yield 'ohne Spieler' => [[
            'PRAGMA foreign_keys = OFF', 'DELETE FROM players', 'DELETE FROM world_ticks',
        ]];
        yield 'ohne Tabellen' => [['PRAGMA foreign_keys = OFF', 'DROP TABLE players', 'DELETE FROM world_ticks']];
    }

    /** @param list<string> $statements */
    #[DataProvider('emptyWorlds')]
    public function test_without_a_game_nothing_happens(array $statements): void
    {
        foreach ($statements as $sql) {
            $this->em->getConnection()->executeStatement($sql);
        }

        self::assertStringContainsString('Kein Spielstand', $this->advance());
        // Die Zählung beginnt erst mit dem Spiel.
        self::assertNull(self::getContainer()->get(WorldTickStore::class)->find());
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function badOptions(): iterable
    {
        yield 'Pause 0' => [['--loop' => '0']];
        yield 'keine Zahl' => [['--loop' => 'oft']];
        yield 'limit negativ' => [['--loop' => '1', '--limit' => '-1']];
        yield 'limit ohne loop' => [['--limit' => '3']];
    }

    /** @param array<string, string> $options */
    #[DataProvider('badOptions')]
    public function test_bad_options_are_refused_before_anything_runs(array $options): void
    {
        $this->timePasses('+1 hour');
        try {
            $this->advance($options);
            self::fail('Die Option muss abgelehnt werden.');
        } catch (InvalidOptionException) {
            self::assertSame(0, $this->lastTick());
        }
    }

    private function timePasses(string $duration): void
    {
        $this->clock->reset($this->clock->now()->modify($duration));
    }

    /** @param array<string, string> $options */
    private function advance(array $options = [], ?AbstractLogger $logger = null): string
    {
        $container = self::getContainer();
        $tester = new CommandTester(new WorldAdvanceCommand(
            $this->clock,
            $container->get(WorldTickService::class),
            $container->get(PlayerRepository::class),
            $container->get(StockLedger::class),
            $container->get(DiscardChanges::class),
            $logger ?? new NullLogger(),
        ));
        self::assertSame(0, $tester->execute($options));

        return $tester->getDisplay(true);
    }

    private function logger(Closure $onError): AbstractLogger
    {
        return new class ($onError) extends AbstractLogger {
            /** @var list<string> */
            public array $errors = [];

            public function __construct(private readonly Closure $onError)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->errors[] = $level . ' ' . $message;
                ($this->onError)();
            }
        };
    }

    private function home(): Planet
    {
        return $this->em->find(Planet::class, $this->homeId);
    }

    private function colony(Player $owner): Planet
    {
        $colony = Planet::generatePlanet(PlanetId::generate());
        BulkShares::set($colony, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        $owner->claimPlanet($colony);
        $this->home()->getSolarSystem()->addPlanet($colony);
        $this->em->persist($colony);
        $this->em->flush();

        return $colony;
    }

    private function lastTick(): int
    {
        return self::getContainer()->get(WorldTickStore::class)->get()->lastTick;
    }

    private function discoveries(string $playerId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM player_system_discoveries WHERE player_id = ?', [$playerId]);
    }
}
