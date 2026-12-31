<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\AdjustableClock;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Faction\Service\FactionSeedService;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Probe\Model\Probe;
use App\Probe\Repository\ProbeRepository;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\Stargate\Repository\StargateRepository;
use App\Tick\Service\TimeAdvanceService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use DomainException;
use Psr\Container\ContainerInterface;

/**
 * One game in an in-memory database, started like a real one. Changes state only through the command bus and
 * the time service, exactly what console and web use.
 */
final class Game
{
    public const TICK_SECONDS = 900;

    public readonly PlayerId $playerId;
    public readonly EntityManagerInterface $em;
    private readonly ContainerInterface $services;
    private int $seconds = 0;

    /** @param int $seed the same seed gives the same game, see seeded_random.php */
    public function __construct(int $seed)
    {
        mt_srand($seed);
        $kernel = new PlaythroughKernel('test', false);
        $kernel->boot();
        $this->services = $kernel->getContainer()->get('test.service_container');
        $this->em = $this->service(EntityManagerInterface::class);
        if (($this->em->getConnection()->getParams()['memory'] ?? false) !== true) {
            throw new \RuntimeException('Playthroughs only run in an in-memory database (APP_ENV=test).');
        }
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        $this->service(FactionSeedService::class)->seed();
        $this->service(AdjustableClock::class)->reset(new \DateTimeImmutable('2030-01-01 12:00:00'));

        $this->playerId = PlayerId::generate();
        $this->service(CommandBusInterface::class)->dispatch(new ClaimStartPlanetCommand($this->playerId, PlanetId::generate()));
        $this->em->clear();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function service(string $class): object
    {
        return $this->services->get($class);
    }

    /** Loaded entities are stale afterwards, whatever the outcome. */
    public function act(CommandInterface $command): ?DomainException
    {
        try {
            $this->service(CommandBusInterface::class)->dispatch($command);

            return null;
        } catch (DomainException $e) {
            return $e;
        } finally {
            $this->em->clear();
        }
    }

    public function advance(int $seconds): void
    {
        $this->service(TimeAdvanceService::class)->advance($this->playerId, $seconds);
        $this->seconds += $seconds;
        $this->em->clear();
    }

    public function tick(): int
    {
        return intdiv($this->seconds, self::TICK_SECONDS);
    }

    public function secondsToNextTick(): int
    {
        return self::TICK_SECONDS - $this->seconds % self::TICK_SECONDS;
    }

    public function now(): \DateTimeImmutable
    {
        return $this->service(AdjustableClock::class)->now();
    }

    public function player(): Player
    {
        return $this->service(PlayerRepository::class)->find($this->playerId) ?? throw new \LogicException('player lost');
    }

    /** @return list<Planet> home planet first */
    public function planets(): array
    {
        $planets = array_values($this->player()->getPlanets()->toArray());
        usort($planets, static fn (Planet $a, Planet $b): int => $b->isHomePlanet() <=> $a->isHomePlanet());

        return $planets;
    }

    public function home(): Planet
    {
        return $this->planets()[0];
    }

    public function planet(string $id): ?Planet
    {
        foreach ($this->planets() as $planet) {
            if ((string) $planet->getId() === $id) {
                return $planet;
            }
        }

        return null;
    }

    /** @return list<Ship> */
    public function ships(): array
    {
        return array_values($this->service(ShipRepository::class)->findOwnedBy($this->player()));
    }

    /** @return list<Fleet> */
    public function fleets(): array
    {
        return $this->service(FleetRepository::class)->findBy(['player' => $this->player()]);
    }

    public function level(string $slug): int
    {
        return $this->service(PlayerResearchRepository::class)->findOneByPlayerAndSlug($this->player(), $slug)?->getLevel() ?? 0;
    }

    /** @return list<SolarSystem> nearest first */
    public function systems(): array
    {
        $home = $this->home()->getSolarSystem();
        $systems = $this->service(SolarSystemRepository::class)->findAll();
        usort($systems, static fn (SolarSystem $a, SolarSystem $b): int => $home->stepsTo($a) <=> $home->stepsTo($b));

        return $systems;
    }

    public function isDiscovered(SolarSystem $system): bool
    {
        return $this->service(PlayerSystemDiscoveryRepository::class)->isDiscovered($this->player(), $system);
    }

    /** T-363: Only then its planets can be reached. */
    public function isExplored(SolarSystem $system): bool
    {
        return $this->service(SystemExplorationService::class)->isExplored($this->player(), $system);
    }

    /** @return int finished stages of the Stargate */
    public function completedStages(): int
    {
        return $this->service(StargateRepository::class)->findByPlayer($this->player())?->getCompletedStages() ?? 0;
    }

    /** @return list<Probe> */
    public function probes(): array
    {
        return $this->service(ProbeRepository::class)->findOwnedBy($this->player());
    }

    /** S0 is the home system, S1 to S4 the systems 1 to 4 steps away. */
    public function systemLabel(Planet $planet): string
    {
        return 'S' . $this->home()->getSolarSystem()->stepsTo($planet->getSolarSystem());
    }
}
