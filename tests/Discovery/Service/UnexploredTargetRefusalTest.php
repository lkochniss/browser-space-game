<?php

declare(strict_types=1);

namespace App\Tests\Discovery\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Discovery\Exception\SystemNotExploredException;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\Service\ColonizePlanetCommandService;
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
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-363: Flug und Kolonie in ein nicht erkundetes System. Jeder Fall macht die Gegenprobe: nach dem Erkunden gelingt derselbe Aufruf,
 * also war die fehlende Erkundung der einzige Grund.
 */
final class UnexploredTargetRefusalTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;
    private Player $player;
    private Planet $home;
    private SolarSystem $targetSystem;
    private Planet $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = new Player(PlayerId::generate());
        $this->home = $this->planet($this->system(0));
        $this->player->claimPlanet($this->home);
        $this->em->persist($this->player);
        $this->em->persist(PlayerResearch::generate($this->player, 'ftl_hyperdrive', 1));
        BulkShares::set($this->home, [ResourceType::IRON_ORE->value => 50, ResourceType::COAL->value => 50]);
        foreach (['water' => 2000, 'food' => 2000, 'oxygen' => 500, 'iron_ore' => 700, 'coal' => 100] as $resource => $amount) {
            $this->home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        (new StockLedger())->growPopulation($this->home, 100);
        $this->targetSystem = $this->system(1);
        $this->target = $this->planet($this->targetSystem);
        $this->em->flush();
    }

    /** @return iterable<string, array{string, bool}> */
    public static function flights(): iterable
    {
        yield 'planet of a discovered system' => ['planet', true];
        yield 'rim of a discovered system' => ['rim', true];
        yield 'planet of an undiscovered system' => ['planet', false];
        yield 'rim of an undiscovered system' => ['rim', false];
    }

    #[DataProvider('flights')]
    public function test_a_flight_into_an_unexplored_system_is_refused(string $kind, bool $discovered): void
    {
        if ($discovered) {
            $this->em->persist(PlayerSystemDiscovery::generate($this->player, $this->targetSystem, new DateTimeImmutable()));
        }
        $ship = $this->ship(ShipType::TRANSPORT_LARGE);
        $fleet = new Fleet(FleetId::generate(), $this->player, FleetStatus::DOCKED, $this->home);
        $fleet->attachShip($ship);
        $this->em->persist($fleet);
        $this->em->flush();
        $targetId = $kind === 'planet' ? $this->target->getId() : $this->targetSystem->getId();
        $before = $this->state();

        try {
            $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $targetId));
            self::fail('The system is not explored.');
        } catch (SystemNotExploredException $e) {
            self::assertTrue($e->systemId->equals($this->targetSystem->getId()));
        }
        self::assertSame($before, $this->state());

        // Der abgelehnte Aufruf darf den EntityManager leeren.
        $this->explore($this->fresh($this->player), $this->fresh($this->targetSystem));
        $this->bus->dispatch(new MoveFleetCommand($fleet->getId(), $targetId));
        self::assertTrue($this->fresh($fleet)->isInTransit());
    }

    public function test_colonising_a_planet_in_an_unexplored_system_is_refused_in_action_preview_and_suggestions(): void
    {
        $this->em->persist(PlayerSystemDiscovery::generate($this->player, $this->targetSystem, new DateTimeImmutable()));
        $this->home->getPopulation()->assign(50);
        $ship = $this->ship(ShipType::COLONY_SHIP);
        $service = self::getContainer()->get(ColonizePlanetCommandService::class);
        $before = $this->state();

        foreach ([
            'action' => fn () => $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $this->target->getId())),
            'suggestions' => fn () => $service->suggestions($ship->getId(), $this->target->getId()),
        ] as $case => $call) {
            try {
                $call();
                self::fail($case . ' accepted an unexplored target');
            } catch (SystemNotExploredException $e) {
                self::assertTrue($e->systemId->equals($this->targetSystem->getId()), $case);
            }
        }
        self::assertInstanceOf(SystemNotExploredException::class, $service->preview($ship->getId(), $this->target->getId())->cause);
        self::assertSame($before, $this->state());

        $this->explore($this->fresh($this->player), $this->fresh($this->targetSystem));
        $fleet = $this->bus->dispatch(new ColonizePlanetCommand($ship->getId(), $this->target->getId()));
        self::assertTrue($fleet->isInTransit());
    }

    private function system(int $x): SolarSystem
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 0);
        $this->em->persist($system);

        return $system;
    }

    private function planet(SolarSystem $system): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($planet);
        $this->em->persist($planet);

        return $planet;
    }

    private function ship(ShipType $type): Ship
    {
        $ship = new Ship(ShipId::generate(), $type, $type === ShipType::COLONY_SHIP ? 50 : 0, cargoVolumeCapacity: 300);
        $ship->setPlanet($this->home);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function state(): array
    {
        $db = $this->em->getConnection();
        $state = [];
        foreach ($db->createSchemaManager()->listTableNames() as $table) {
            $rows = array_map(serialize(...), $db->fetchAllAssociative(sprintf('SELECT * FROM "%s"', $table)));
            sort($rows);
            $state[$table] = $rows;
        }

        return $state;
    }
}
