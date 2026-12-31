<?php

declare(strict_types=1);

namespace App\Tests\Planet\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\AdjustableClock;
use App\Discovery\Exception\SystemNotExploredException;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Exception\InvalidFleetCompositionException;
use App\Fleet\Exception\JumpRangeExceededException;
use App\Fleet\Exception\RouteUnavailableException;
use App\Fleet\Exception\StopoverSuppliesMissingException;
use App\Fleet\Model\Fleet;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Exception\ColonyFlightAlreadyUnderwayException;
use App\Planet\Exception\ColonyShipNotDockedException;
use App\Planet\Exception\InsufficientColonyProvisionsException;
use App\Planet\Exception\NotAColonyShipException;
use App\Planet\Exception\PlanetAlreadyClaimedException;
use App\Planet\Exception\PlanetCapReachedException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Exception\ShipNotFoundException;
use App\Planet\Exception\ShipNotReadyException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Planet\BulkShares;
use App\Tests\Tick\WorldSnapshots;
use App\Tests\Trade\BindsRoutes;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\ValueObject\RouteGood;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-230: Kolonisiert wird am Ort des Schiffs. Von zu Hause aus startet nur ein Flug, gegründet wird bei Ankunft am Ziel,
 * und jede Ablehnung lässt den ganzen Spielstand unverändert.
 */
final class ColonyLocationTest extends IntegrationTestCase
{
    use BindsRoutes;
    use WorldSnapshots;

    private CommandBusInterface $bus;
    private AdjustableClock $clock;
    /** @var array<int, SolarSystem> */
    private array $systems = [];
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->em->persist($this->player);
        $this->home = $this->planet(0, $this->player);
        BulkShares::set($this->home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        foreach (['water' => 2000, 'food' => 2000, 'oxygen' => 500, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        (new StockLedger())->growPopulation($this->home, 100);
        $this->em->flush();
    }

    /** Regression: früher entstand die Kolonie sofort, egal wo das Schiff lag. */
    public function test_colonising_another_system_from_home_only_starts_a_flight(): void
    {
        $this->researchHyperdrive();
        $target = $this->planet(1);
        $ship = $this->colonyShip($this->home);

        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));

        self::assertNull($target->getPlayer());
        self::assertTrue($fleet->isInTransit());
        self::assertNull($ship->getPlanet());

        $arrivals = self::getContainer()->get(FleetArrivalService::class);
        $arrivals->resolveArrivedFleets($fleet->getArrivedAt()->modify('-1 second'));
        self::assertNull($target->getPlayer(), 'vor der Ankunft');
        $arrivals->resolveArrivedFleets($fleet->getArrivedAt());
        self::assertSame($this->player, $target->getPlayer());
    }

    public function test_a_colony_ship_flown_by_hand_to_a_free_planet_founds_nothing(): void
    {
        $target = $this->planet(0);
        $other = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        $fleet = $this->bus->dispatch(new CreateFleetCommand($this->player->getId(), [$ship->getId()]));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $target->getId()));
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets($fleet->getArrivedAt());

        self::assertSame($target, $ship->getPlanet());
        self::assertNull($target->getPlayer());
        // Ein freier Planet gibt keine Vorräte ab: auch von hier aus wird nicht gegründet.
        foreach ([$target, $other] as $planet) {
            $this->assertRefused(ColonyShipNotDockedException::class, new ColonizePlanetCommand($ship->getId(), $planet->getId()));
        }
    }

    /** @return iterable<string, array{string, class-string<\Throwable>}> */
    public static function refusals(): iterable
    {
        yield 'unknown ship' => ['unknown ship', ShipNotFoundException::class];
        yield 'not a colony ship' => ['not a colony ship', NotAColonyShipException::class];
        yield 'under construction' => ['under construction', ShipNotReadyException::class];
        yield 'ship nowhere' => ['ship nowhere', ColonyShipNotDockedException::class];
        yield 'ship at a free planet' => ['ship at a free planet', ColonyShipNotDockedException::class];
        yield 'ship at a foreign planet' => ['ship at a foreign planet', ColonyShipNotDockedException::class];
        yield 'ship on a trade route' => ['ship on a trade route', ShipAlreadyBoundException::class];
        yield 'unknown escort' => ['unknown escort', InvalidFleetCompositionException::class];
        yield 'escort is no transport' => ['escort is no transport', InvalidFleetCompositionException::class];
        yield 'escort elsewhere' => ['escort elsewhere', InvalidFleetCompositionException::class];
        yield 'escort on a trade route' => ['escort on a trade route', ShipAlreadyBoundException::class];
        yield 'unknown target' => ['unknown target', PlanetNotFoundException::class];
        yield 'unexplored system' => ['unexplored system', SystemNotExploredException::class];
        yield 'target taken' => ['target taken', PlanetAlreadyClaimedException::class];
        yield 'own flight to the target' => ['own flight to the target', ColonyFlightAlreadyUnderwayException::class];
        yield 'planet cap' => ['planet cap', PlanetCapReachedException::class];
        yield 'no hyperdrive' => ['no hyperdrive', InterSystemTravelLockedException::class];
        yield 'out of jump range' => ['out of jump range', JumpRangeExceededException::class];
        yield 'unsupplied stopover' => ['unsupplied stopover', StopoverSuppliesMissingException::class];
        yield 'chosen stop is not own' => ['chosen stop is not own', RouteUnavailableException::class];
        // T-384: fehlt auch den Siedlern etwas, nennt eine Ablehnung alles.
        yield 'no fuel' => ['no fuel', InsufficientColonyProvisionsException::class];
        yield 'no building material' => ['no building material', InsufficientColonyProvisionsException::class];
    }

    /** @param class-string<\Throwable> $expected */
    #[DataProvider('refusals')]
    public function test_a_refused_colonisation_changes_nothing(string $case, string $expected): void
    {
        $target = $this->planet(0);
        $ship = $this->colonyShip($this->home);
        $shipId = $ship->getId();
        $targetId = $target->getId();
        $escorts = [];
        $stops = null;

        switch ($case) {
            case 'unknown ship':
                $shipId = ShipId::generate();
                break;
            case 'not a colony ship':
                $shipId = $this->ship(ShipType::TRANSPORT_SMALL)->getId();
                break;
            case 'under construction':
                $ship->setFinishedAt($this->clock->now()->modify('+1 hour'));
                break;
            case 'ship nowhere':
                $ship->setPlanet(null);
                break;
            case 'ship at a free planet':
                $ship->setPlanet($this->planet(0));
                break;
            case 'ship at a foreign planet':
                $ship->setPlanet($this->foreignPlanet());
                break;
            case 'ship on a trade route':
                $this->bindRoute($ship, $this->home, $this->planet(0, $this->player), new RouteGood(ResourceType::COAL, 1, 0));
                break;
            case 'unknown escort':
                $escorts = [ShipId::generate()];
                break;
            case 'escort is no transport':
                $escorts = [$this->colonyShip($this->home)->getId()];
                break;
            case 'escort elsewhere':
                $escort = $this->ship(ShipType::TRANSPORT_SMALL);
                $escort->setPlanet($this->planet(0, $this->player));
                $escorts = [$escort->getId()];
                break;
            case 'escort on a trade route':
                $escort = $this->ship(ShipType::TRANSPORT_SMALL);
                $this->bindRoute($escort, $this->home, $this->planet(0, $this->player), new RouteGood(ResourceType::COAL, 1, 0));
                $escorts = [$escort->getId()];
                break;
            case 'unknown target':
                $targetId = PlanetId::generate();
                break;
            case 'unexplored system':
                $this->researchHyperdrive();
                $targetId = $this->planet(1, explored: false)->getId();
                break;
            case 'target taken':
                $targetId = $this->foreignPlanet()->getId();
                break;
            case 'own flight to the target':
                $this->bus->dispatch(new ColonizePlanetCommand($this->colonyShip($this->home)->getId(), $targetId));
                break;
            case 'planet cap':
                for ($i = 0; $i < 4; $i++) {
                    $this->planet(0, $this->player);
                }
                break;
            case 'no hyperdrive':
                $targetId = $this->planet(1)->getId();
                break;
            case 'out of jump range':
                $this->researchHyperdrive();
                $targetId = $this->planet(3)->getId();
                break;
            case 'unsupplied stopover':
                $this->researchHyperdrive();
                $this->planet(2, $this->player);
                $targetId = $this->planet(4)->getId();
                break;
            case 'chosen stop is not own':
                $stops = [$this->planet(0)->getId()];
                break;
            case 'no fuel':
                $this->home->ensureResource(ResourceType::WATER)->setAmount(0);
                break;
            case 'no building material':
                $this->home->ensureResource(ResourceType::COAL)->setAmount(0);
                break;
        }

        $this->assertRefused($expected, new ColonizePlanetCommand($shipId, $targetId, $escorts, $stops));
    }

    /**
     * @param class-string<\Throwable> $expected
     * @param CommandInterface<Fleet>  $command
     */
    private function assertRefused(string $expected, CommandInterface $command): void
    {
        $this->em->flush();
        $before = $this->dump();
        try {
            $this->bus->dispatch($command);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e, $e->getMessage());
            // Auch nichts, was nur im Speicher geändert wurde, darf beim nächsten Speichern durchrutschen.
            if ($this->em->isOpen()) {
                $this->em->flush();
            }
            self::assertSame($before, $this->dump());

            return;
        }
        self::fail($expected . ' expected');
    }

    private function planet(int $steps, ?Player $owner = null, bool $explored = true): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        if (!isset($this->systems[$steps])) {
            $this->systems[$steps] = SolarSystem::generate(SolarSystemId::generate());
            $this->systems[$steps]->placeAt($steps, 0);
            $this->em->persist($this->systems[$steps]);
        }
        $this->systems[$steps]->addPlanet($planet);
        $owner?->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();
        if ($explored) {
            $this->explore($this->player, $this->systems[$steps]);
        }

        return $planet;
    }

    private function foreignPlanet(): Planet
    {
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);

        return $this->planet(0, $stranger);
    }

    private function ship(ShipType $type, int $population = 0): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, $population, cargoVolumeCapacity: 300);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function colonyShip(Planet $home): Ship
    {
        $home->getPopulation()->assign(50);

        return $this->ship(ShipType::COLONY_SHIP, 50);
    }

    private function researchHyperdrive(): void
    {
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        $this->em->flush();
    }
}
