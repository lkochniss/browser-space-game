<?php

declare(strict_types=1);

namespace App\Tests\Probe\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Exception\SystemAlreadyExploredException;
use App\Discovery\Exception\SystemNotDiscoveredException;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Discovery\Service\SystemExplorationService;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Probe\Command\LaunchProbeCommand;
use App\Probe\Exception\ProbeAlreadyLaunchedException;
use App\Probe\Exception\ProbeAlreadyUnderwayException;
use App\Probe\Exception\ProbeNotFoundException;
use App\Probe\Exception\ProbeNotReadyException;
use App\Probe\Exception\ProbeTypeNotAvailableException;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\WorldTickService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

/** T-363: Startzustand, Ablehnungen, Flugzeit und Ankunft der Systemsonde, vom echten Spielstart aus. */
final class ProbeExplorationRulesTest extends IntegrationTestCase
{
    private AdjustableClock $clock;
    private CommandBusInterface $bus;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->home->getSolarSystem()->placeAt(1000, 1000);
        $this->em->flush();
    }

    public function test_after_the_claim_exactly_the_home_system_is_explored(): void
    {
        $exploration = self::getContainer()->get(SystemExplorationService::class);
        $home = $this->home->getSolarSystem();
        $all = $this->em->getRepository(SolarSystem::class)->findAll();
        self::assertGreaterThan(1, count($all));

        foreach ($all as $system) {
            self::assertSame($system === $home, $exploration->isExplored($this->player, $system), $system->getName());
        }
        self::assertSame([(string) $home->getId()], array_keys($exploration->exploredSystems($this->player)));
        $discoveries = $this->em->getRepository(PlayerSystemDiscovery::class)->findAll();
        self::assertCount(1, $discoveries);
        self::assertSame($home, $discoveries[0]->getSolarSystem());
        self::assertTrue($discoveries[0]->isExplored());
    }

    /** @return iterable<string, array{string, class-string<\Throwable>}> */
    public static function refusals(): iterable
    {
        yield 'foreign probe' => ['foreign', ProbeNotFoundException::class];
        yield 'unknown probe' => ['unknown', ProbeNotFoundException::class];
        yield 'unfinished probe' => ['unfinished', ProbeNotReadyException::class];
        yield 'undiscovered system' => ['undiscovered', SystemNotDiscoveredException::class];
        yield 'home is already explored' => ['home', SystemAlreadyExploredException::class];
        yield 'explored by an earlier probe' => ['explored', SystemAlreadyExploredException::class];
        yield 'another probe is underway' => ['underway', ProbeAlreadyUnderwayException::class];
        yield 'probe is already underway' => ['relaunch', ProbeAlreadyLaunchedException::class];
        yield 'orbital probe of an old save' => ['orbital', ProbeTypeNotAvailableException::class];
        yield 'deep scan probe of an old save' => ['deep', ProbeTypeNotAvailableException::class];
    }

    /** @param class-string<\Throwable> $expected */
    #[DataProvider('refusals')]
    public function test_a_refused_launch_changes_nothing(string $case, string $expected): void
    {
        $target = $this->system(1002, discovered: $case !== 'undiscovered');
        $probe = $this->probe($this->home, match ($case) {
            'orbital' => ProbeType::ORBITAL,
            'deep' => ProbeType::DEEP_SCAN,
            default => ProbeType::SYSTEM,
        });
        $probeId = $probe->getId();
        $systemId = $target->getId();
        switch ($case) {
            case 'foreign':
                $probeId = $this->probe($this->strangersPlanet())->getId();
                break;
            case 'unknown':
                $probeId = ProbeId::generate();
                break;
            case 'unfinished':
                $probe->setFinishedAt(new DateTimeImmutable('2030-01-01 12:00:01'));
                break;
            case 'home':
                $systemId = $this->home->getSolarSystem()->getId();
                break;
            case 'explored':
                $this->explore($this->player, $target);
                break;
            case 'underway':
                $this->launch($this->probe($this->home)->getId(), $systemId);
                break;
            case 'relaunch':
                $this->launch($probeId, $systemId);
                $systemId = $this->system(1003)->getId();
                break;
        }
        $this->em->flush();
        $before = $this->state();

        try {
            $this->launch($probeId, $systemId);
            self::fail($expected . ' expected');
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e, $e->getMessage());
        }

        self::assertSame($before, $this->state());
    }

    /** Heimat bei x=1000, Kolonie bei 1010, Ziel bei 1012: 12 Schritte von der Heimat, 2 vom Bauplaneten. */
    public function test_the_flight_time_counts_from_the_planet_that_built_the_probe(): void
    {
        $colony = $this->colony(1010);
        $target = $this->system(1012);
        $probe = $this->probe($colony);

        $probe = $this->launch($probe->getId(), $target->getId());

        self::assertEquals(new DateTimeImmutable('2030-01-01 12:20:00'), $probe->getArrivesAt());
    }

    #[TestWith([1000, '12:10:00'])]
    #[TestWith([1001, '12:10:00'])]
    #[TestWith([1005, '12:50:00'])]
    public function test_every_step_costs_600_seconds_and_at_least_one_step_counts(int $x, string $arrival): void
    {
        $probe = $this->launch($this->probe($this->home)->getId(), $this->system($x)->getId());

        self::assertEquals(new DateTimeImmutable('2030-01-01 ' . $arrival), $probe->getArrivesAt());
    }

    public function test_the_probe_still_explores_when_its_planet_is_lost_on_the_way(): void
    {
        $colony = $this->colony(1010);
        $target = $this->system(1012);
        $this->launch($this->probe($colony)->getId(), $target->getId());
        $stranger = $this->strangersPlanet()->getPlayer();
        $this->em->getConnection()->executeStatement('UPDATE planets SET player_id = ? WHERE id = ?', [(string) $stranger->getId(), (string) $colony->getId()]);
        $this->em->clear();

        $result = self::getContainer()->get(WorldTickService::class)->advanceTo(new DateTimeImmutable('2030-01-01 12:20:00'));

        $exploration = self::getContainer()->get(SystemExplorationService::class);
        self::assertGreaterThanOrEqual(1, $result->systemsExplored);
        self::assertTrue($exploration->isExplored($this->fresh($this->player), $this->fresh($target)));
        self::assertFalse($exploration->isExplored($this->fresh($stranger), $this->fresh($target)));
        self::assertSame([], $this->em->getRepository(Probe::class)->findAll());
    }

    private function launch(ProbeId $probe, SolarSystemId $system): Probe
    {
        return $this->bus->dispatch(new LaunchProbeCommand($this->player->getId(), $probe, $system));
    }

    private function system(int $x, bool $discovered = true): SolarSystem
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $system->placeAt($x, 1000);
        $this->em->persist($system);
        if ($discovered) {
            $this->em->persist(PlayerSystemDiscovery::generate($this->player, $system, $this->clock->now()));
        }
        $this->em->flush();

        return $system;
    }

    private function colony(int $x): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $this->system($x, discovered: false)->addPlanet($planet);
        $this->player->claimPlanet($planet);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function strangersPlanet(): Planet
    {
        $stranger = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $this->system(1020, discovered: false)->addPlanet($planet);
        $stranger->claimPlanet($planet);
        $this->em->persist($stranger);
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function probe(Planet $planet, ProbeType $type = ProbeType::SYSTEM): Probe
    {
        $probe = new Probe(ProbeId::generate(), $type);
        $probe->setPlanet($planet);
        $this->em->persist($probe);
        $this->em->flush();

        return $probe;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function state(): array
    {
        $db = $this->em->getConnection();

        return [
            'probes' => $db->fetchAllAssociative('SELECT * FROM probes ORDER BY id'),
            'discoveries' => $db->fetchAllAssociative('SELECT * FROM player_system_discoveries ORDER BY id'),
        ];
    }
}
