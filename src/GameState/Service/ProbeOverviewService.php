<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\ProbeStatus;
use App\GameState\ValueObject\ProbeYard;
use App\Player\Model\Player;
use App\Probe\Model\Probe;
use App\Probe\Repository\ProbeRepository;
use App\Probe\Service\BuildProbeCommandService;
use App\Probe\Service\LaunchProbeCommandService;
use App\Probe\Service\ProbeCostConfig;
use App\Probe\ValueObject\ProbeType;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;

/**
 * T-363: Systemsonden eines Spielers und wo er welche bauen kann. Nur lesend.
 */
readonly class ProbeOverviewService
{
    public function __construct(
        private ProbeRepository $probes,
        private BuildProbeCommandService $buildService,
        private ProbeCostConfig $costConfig,
        private StorageShortfallService $shortfalls,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    /** @return list<Probe> nur Typen mit einer Wirkung */
    public function probes(Player $player): array
    {
        return array_values(array_filter(
            $this->probes->findOwnedBy($player),
            static fn (Probe $probe): bool => $probe->getType()->isAvailable(),
        ));
    }

    /** @return list<Probe> fertig und noch nicht losgeschickt */
    public function readyProbes(Player $player): array
    {
        return array_values(array_filter(
            $this->probes($player),
            fn (Probe $probe): bool => !$probe->isLaunched() && $probe->isReady($this->clock->now()),
        ));
    }

    public function status(Probe $probe): ProbeStatus
    {
        $now = $this->clock->now();
        $target = $probe->getTargetSystem();
        $planet = $probe->getPlanet();

        return new ProbeStatus(
            (string) $probe->getId(),
            ObjectLabel::probe($probe),
            match (true) {
                $target !== null => DurationLabel::secondsUntil($probe->getArrivesAt(), $now),
                !$probe->isReady($now) => DurationLabel::secondsUntil($probe->getFinishedAt(), $now),
                default => null,
            },
            $target !== null || $planet === null ? null : ObjectLabel::planet($planet),
            $target === null ? null : (string) $target->getId(),
            $target?->getName(),
        );
    }

    /**
     * @param list<Probe> $ready aus `readyProbes()`
     *
     * @return array<string, string> Sonden-ID => Name, Bauplanet und Flugzeit in dieses System, die schnellste zuerst
     */
    public function launchChoices(array $ready, SolarSystem $target): array
    {
        $seconds = [];
        $labels = [];
        foreach ($ready as $probe) {
            $id = (string) $probe->getId();
            $seconds[$id] = LaunchProbeCommandService::flightSeconds($probe, $target);
            $labels[$id] = sprintf(
                '%s, %s, Flugzeit %s',
                ObjectLabel::probe($probe),
                $probe->getPlanet() === null ? 'ohne Planet' : ObjectLabel::planet($probe->getPlanet()),
                DurationLabel::fromSeconds($seconds[$id]),
            );
        }
        asort($seconds);

        return array_replace($seconds, $labels);
    }

    /** @return list<ProbeYard> eigene Planeten mit fertigem Sondenlabor */
    public function yards(Player $player): array
    {
        $now = $this->clock->now();
        $cost = $this->costConfig->getResourceCost(ProbeType::SYSTEM);
        $resources = [];
        foreach ($cost as $value => $amount) {
            $resources[] = ['resource' => ResourceType::from($value), 'amount' => $amount];
        }
        $yards = [];
        foreach ($player->getPlanets() as $planet) {
            if (!$planet->isOwnedBy($player) || !$planet->hasProbeLab($now)) {
                continue;
            }
            $blocker = $this->buildService->findBlocker($planet, ProbeType::SYSTEM);
            $yards[] = new ProbeYard(
                (string) $planet->getId(),
                ObjectLabel::planet($planet),
                $resources,
                $this->costConfig->getDurationSeconds(ProbeType::SYSTEM),
                $blocker === null ? null : $this->refusals->for($blocker),
                array_map(
                    static fn ($shortfall): string => $shortfall->hint($shortfall->resource->getLabel()),
                    $this->shortfalls->find([$planet], $cost, $now, onlyMissing: true),
                ),
            );
        }

        return $yards;
    }
}
