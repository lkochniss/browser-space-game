<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\POI\Model\AsteroidField;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use Closure;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-280: Die Konsole zeigt Ablehnungen auf Deutsch, das Log behält die technische Meldung.
 */
final class RefusalConsoleTest extends IntegrationTestCase
{
    private const NOW = '2030-01-01 12:00:00';

    private string $tmpDir;
    private Player $player;
    private Planet $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/refusal-console-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable(self::NOW));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->planet = $this->player->getPlanets()->first();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_a_boost_without_resources_is_refused_in_german_and_the_log_keeps_the_technical_message(): void
    {
        $captain = $this->captain(CrewStatus::IDLE);

        $output = $this->play(['Captain fördern', (string) $captain->getId(), 'Beenden']);

        self::assertStringContainsString(
            'Fehler: Zu wenig Eisenbarren: 500 nötig, 100 vorhanden (auf allen deinen Planeten zusammen).',
            $output,
        );
        self::assertStringNotContainsString('iron_bar', $output);
        self::assertStringContainsString('iron_bar', (string) file_get_contents($this->tmpDir . '/var/demo-log.jsonl'));
    }

    public function test_a_boost_during_the_cooldown_names_the_remaining_seconds(): void
    {
        $captain = $this->captain(CrewStatus::IDLE);
        $captain->recordBoost(new DateTimeImmutable(self::NOW . ' -1 hour'));
        $this->em->flush();

        $output = $this->play(['Captain fördern', (string) $captain->getId(), 'Beenden']);

        self::assertStringContainsString('Fehler: Der Boost für diesen Captain ist noch 82800 Sekunden gesperrt.', $output);
        self::assertStringNotContainsString('Crew ' . $captain->getId(), $output);
    }

    public function test_a_second_captain_for_a_ship_is_refused_with_the_ship_name(): void
    {
        $ship = $this->ship(ShipType::TRANSPORT_SMALL);
        $this->captain(CrewStatus::IDLE)->assignToShip($ship);
        $second = $this->captain(CrewStatus::IDLE);

        $output = $this->play(['Captain zuweisen', (string) $second->getId(), (string) $ship->getId(), 'Beenden']);

        self::assertStringContainsString(sprintf('Fehler: %s hat schon einen Captain.', ObjectLabel::ship($ship)), $output);
    }

    public function test_salvaging_a_field_emptied_meanwhile_is_refused_in_german(): void
    {
        $ship = $this->ship(ShipType::SALVAGE);
        $field = new AsteroidField(PoiId::generate(), $this->planet->getSolarSystem(), 'Testfeld', [
            ResourceType::IRON_ORE->value => 100,
            ResourceType::COPPER_ORE->value => 100,
        ]);
        $this->em->persist($field);
        $this->em->flush();
        // Ein anderes Schiff räumt das Erz zwischen Auswahl und Start ab.
        $empty = function (CommandInterface $command) use ($field): void {
            if ($command instanceof StartSalvageCommand) {
                $this->em->find(AsteroidField::class, $field->getId())->setAmount(ResourceType::IRON_ORE, 0);
            }
        };

        $output = $this->play(['Bergung starten', (string) $ship->getId(), (string) $field->getId(), 'Eisenerz', 'Ohne Grenze', 'Beenden'], $empty);

        self::assertStringContainsString('Fehler: In diesem Feld gibt es nichts mehr zu bergen: Eisenerz ist aufgebraucht.', $output);
        self::assertStringNotContainsString('not a valid salvage target', $output);
    }

    public function test_building_a_probe_without_a_probe_lab_is_refused_in_german(): void
    {
        $output = $this->play(['Sonde bauen', 'Beenden']);

        self::assertStringContainsString(' fehlt ein fertiges Sondenlabor.', $output);
        self::assertStringNotContainsString((string) $this->planet->getId() . ' fehlt', $output);
        self::assertStringNotContainsString('Probe-Lab. Build', $output);
    }

    public function test_building_a_probe_without_bars_is_refused_in_german(): void
    {
        $lab = Building::createNewBuilding(BuildingType::PROBE_LAB);
        $lab->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->planet->addBuilding($lab);
        $this->em->persist($lab);
        $this->planet->getResource(ResourceType::IRON_BAR)->setAmount(3);
        $this->em->flush();

        $output = $this->play(['Sonde bauen', 'Systemsonde', 'Beenden']);

        self::assertStringContainsString('Fehler: Zu wenig Eisenbarren: 30 nötig, 3 vorhanden.', $output);
        self::assertStringNotContainsString('Insufficient', $output);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function amountsBelowOne(): iterable
    {
        yield 'load nothing' => ['Fracht laden', 0];
        yield 'load a negative amount' => ['Fracht laden', -5];
        yield 'unload nothing' => ['Fracht entladen', 0];
        yield 'unload a negative amount' => ['Fracht entladen', -5];
    }

    #[DataProvider('amountsBelowOne')]
    public function test_a_cargo_amount_below_one_is_refused_before_anything_is_booked(string $action, int $amount): void
    {
        $ship = $this->ship(ShipType::TRANSPORT_SMALL);
        $ship->loadResourceCargo(ResourceType::IRON_ORE, 10);
        $this->em->flush();
        $stock = $this->planet->getResourceAmount(ResourceType::IRON_ORE);

        $output = $this->play([$action, (string) $ship->getId(), 'Eisenerz', (string) $amount, 'Beenden']);

        // T-383: 0 führt ohne Meldung zurück ins Hauptmenü.
        self::assertSame($amount !== 0, str_contains($output, 'Die Menge muss mindestens 1 sein.'));
        self::assertStringNotContainsString('[ERROR]', $output);
        self::assertStringNotContainsString('Eisenerz geladen auf', $output);
        self::assertStringNotContainsString('Eisenerz entladen', $output);
        $this->em->clear();
        self::assertSame(10, $this->em->find(Ship::class, new ShipId((string) $ship->getId()))->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame($stock, $this->em->find(Planet::class, $this->planet->getId())->getResourceAmount(ResourceType::IRON_ORE));
    }

    private function captain(CrewStatus $status): Crew
    {
        $captain = new Crew(CrewId::generate(), $this->player, CrewType::CAPTAIN, $status);
        $this->em->persist($captain);
        $this->em->flush();

        return $captain;
    }

    private function ship(ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, 25, cargoVolumeCapacity: 3000);
        $ship->setPlanet($this->planet);
        $ship->setSupplies(96, 96, 96);
        $ship->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /**
     * @param list<string> $inputs
     * @param ?Closure(CommandInterface): void $beforeDispatch
     */
    private function play(array $inputs, ?Closure $beforeDispatch = null): string
    {
        $bus = new class (self::getContainer()->get(CommandBusInterface::class), $beforeDispatch) implements CommandBusInterface {
            public function __construct(private CommandBusInterface $real, private ?Closure $beforeDispatch)
            {
            }

            public function dispatch(CommandInterface $command): mixed
            {
                if ($this->beforeDispatch !== null) {
                    ($this->beforeDispatch)($command);
                }

                return $this->real->dispatch($command);
            }
        };
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                'bus' => $bus,
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
