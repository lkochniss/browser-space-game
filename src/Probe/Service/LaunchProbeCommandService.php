<?php

declare(strict_types=1);

namespace App\Probe\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Exception\SystemAlreadyExploredException;
use App\Discovery\Exception\SystemNotDiscoveredException;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Probe\Exception\ProbeAlreadyLaunchedException;
use App\Probe\Exception\ProbeAlreadyUnderwayException;
use App\Probe\Exception\ProbeNotFoundException;
use App\Probe\Exception\ProbeNotReadyException;
use App\Probe\Exception\ProbeTypeNotAvailableException;
use App\Probe\Model\Probe;
use App\Probe\Repository\ProbeRepository;
use App\Probe\ValueObject\ProbeId;
use App\SolarSystem\Exception\SolarSystemNotFoundException;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-363: Eine Sonde je System, sie kommt nicht zurück. Die Ankunft bucht `ProbeArrivalService`.
 */
readonly class LaunchProbeCommandService
{
    public const SECONDS_PER_STEP = 600;

    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $players,
        private ProbeRepository $probes,
        private SolarSystemRepository $systems,
        private PlayerSystemDiscoveryRepository $discoveries,
        private SystemExplorationService $exploration,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(PlayerId $playerId, ProbeId $probeId, SolarSystemId $systemId): Probe
    {
        $player = $this->players->find($playerId) ?? throw new PlayerNotFoundException($playerId);
        $probe = $this->probes->find($probeId);
        if ($probe === null || !($probe->getLaunchedBy() === $player || $probe->getPlanet()?->isOwnedBy($player) === true)) {
            throw new ProbeNotFoundException($probeId);
        }
        if (!$probe->getType()->isAvailable()) {
            throw new ProbeTypeNotAvailableException($probe->getType());
        }
        if ($probe->isLaunched()) {
            throw new ProbeAlreadyLaunchedException($probeId);
        }
        $now = $this->clock->now();
        if (!$probe->isReady($now)) {
            throw new ProbeNotReadyException($probeId);
        }

        $system = $this->systems->find($systemId) ?? throw new SolarSystemNotFoundException($systemId);
        if ($this->exploration->isExplored($player, $system)) {
            throw new SystemAlreadyExploredException($systemId);
        }
        if (!$this->discoveries->isDiscovered($player, $system)) {
            throw new SystemNotDiscoveredException($systemId);
        }
        if ($this->probes->findUnderwayTo($player, $system) !== null) {
            throw new ProbeAlreadyUnderwayException($systemId);
        }

        $probe->launch($player, $system, $now->modify(sprintf('+%d seconds', self::flightSeconds($probe, $system))));
        $this->em->flush();

        return $probe;
    }

    /** Vom Bauplaneten der Sonde, mindestens ein Schritt. */
    public static function flightSeconds(Probe $probe, SolarSystem $target): int
    {
        return self::SECONDS_PER_STEP * max(1, $probe->getPlanet()?->getSolarSystem()?->stepsTo($target) ?? 1);
    }
}
