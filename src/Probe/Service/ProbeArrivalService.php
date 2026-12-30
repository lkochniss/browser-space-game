<?php

declare(strict_types=1);

namespace App\Probe\Service;

use App\Discovery\Service\SystemExplorationService;
use App\Player\ValueObject\PlayerId;
use App\Probe\Repository\ProbeRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-363: Angekommene Sonden erkunden ihr System zur Ankunftszeit und sind damit verbraucht.
 */
readonly class ProbeArrivalService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ProbeRepository $probes,
        private SystemExplorationService $exploration,
    ) {
    }

    /**
     * @param PlayerId|null $reportFor nur seine Systeme zählen, sonst alle
     *
     * @return int Zahl der erkundeten Systeme
     */
    public function resolveArrivedProbes(DateTimeImmutable $now, ?PlayerId $reportFor = null): int
    {
        $arrived = $this->probes->findArrived($now);
        if ($arrived === []) {
            return 0;
        }
        $count = 0;
        foreach ($arrived as $probe) {
            $player = $probe->getLaunchedBy();
            $system = $probe->getTargetSystem();
            if ($player !== null && $system !== null) {
                $this->exploration->markExplored($player, $system, $probe->getArrivesAt() ?? $now);
                $count += $reportFor === null || $player->getId()->equals($reportFor) ? 1 : 0;
            }
            $this->em->remove($probe);
        }
        $this->em->flush();

        return $count;
    }
}
