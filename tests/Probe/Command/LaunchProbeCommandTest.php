<?php

declare(strict_types=1);

namespace App\Tests\Probe\Command;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Discovery\Exception\SystemNotExploredException;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Discovery\Service\SystemExplorationService;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetStatus;
use App\Player\Model\Player;
use App\Probe\Command\LaunchProbeCommand;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\WorldTickService;
use DateTimeImmutable;
use Doctrine\DBAL\Exception as DatabaseException;

/** T-363: Von der Entdeckung über die Sonde zum erkundeten System, vom echten Spielstart aus. */
final class LaunchProbeCommandTest extends IntegrationTestCase
{
    private AdjustableClock $clock;
    private Player $player;
    private SolarSystem $home;
    private SolarSystem $target;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first()->getSolarSystem();
        foreach ($this->em->getRepository(SolarSystem::class)->findAll() as $system) {
            if ($this->home->stepsTo($system) === 2) {
                $this->target = $system;
            }
        }
    }

    public function test_a_probe_explores_a_discovered_system_in_the_world_run_and_is_used_up(): void
    {
        $this->em->persist(PlayerSystemDiscovery::generate($this->player, $this->target, $this->clock->now()));
        $probe = $this->readyProbe();

        $probe = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new LaunchProbeCommand($this->player->getId(), $probe->getId(), $this->target->getId()));

        self::assertEquals(new DateTimeImmutable('2030-01-01 12:20:00'), $probe->getArrivesAt());
        $world = self::getContainer()->get(WorldTickService::class);
        self::assertSame(0, $world->advanceTo(new DateTimeImmutable('2030-01-01 12:19:59'))->systemsExplored);
        self::assertFalse($this->isExplored());
        self::assertSame(1, $world->advanceTo(new DateTimeImmutable('2030-01-01 12:20:00'))->systemsExplored);
        self::assertTrue($this->isExplored());
        self::assertSame([], $this->em->getRepository(Probe::class)->findAll());
    }

    public function test_an_old_save_keeps_flights_and_marks_their_targets_explored(): void
    {
        $fleet = new Fleet(FleetId::generate(), $this->player, FleetStatus::DOCKED, $this->player->getPlanets()->first());
        $this->em->persist($fleet);
        $this->em->flush();
        try {
            self::getContainer()->get(CommandBusInterface::class)->dispatch(new MoveFleetCommand($fleet->getId(), $this->target->getId()));
            self::fail('The target is not explored.');
        } catch (SystemNotExploredException $e) {
            self::assertTrue($e->systemId->equals($this->target->getId()));
        }
        $fleet->setStatus(FleetStatus::IN_TRANSIT);
        $fleet->setTarget($this->target);
        $this->em->flush();
        $this->em->clear();
        $connection = $this->em->getConnection();
        $connection->executeStatement('ALTER TABLE player_system_discoveries DROP COLUMN explored_at');
        foreach (['target_system_id', 'launched_by_id', 'arrives_at'] as $column) {
            foreach ($connection->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'probes' AND sql LIKE '%$column%'") as $index) {
                $connection->executeStatement("DROP INDEX $index");
            }
            try {
                $connection->executeStatement("ALTER TABLE probes DROP COLUMN $column");
            } catch (DatabaseException) {
                // SQLite behält Spalten mit Fremdschlüssel.
            }
        }

        $player = self::getContainer()->get(DemoSession::class)->findPlayer();

        $explored = self::getContainer()->get(SystemExplorationService::class)->exploredSystems($player);
        $expected = [(string) $this->home->getId(), (string) $this->target->getId()];
        self::assertEqualsCanonicalizing($expected, array_keys($explored));
        self::assertCount(2, $this->em->getRepository(PlayerSystemDiscovery::class)->findAll());
    }

    private function readyProbe(): Probe
    {
        $probe = new Probe(ProbeId::generate(), ProbeType::SYSTEM);
        $probe->setPlanet($this->player->getPlanets()->first());
        $this->em->persist($probe);
        $this->em->flush();

        return $probe;
    }

    private function isExplored(): bool
    {
        return self::getContainer()->get(SystemExplorationService::class)->isExplored($this->fresh($this->player), $this->fresh($this->target));
    }
}
