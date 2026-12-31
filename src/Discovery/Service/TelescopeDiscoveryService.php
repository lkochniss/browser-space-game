<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Common\Interface\ClockInterface;
use App\Common\Service\Randomizer;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\GameState\ValueObject\HomeDistance;
use App\Player\Model\Player;
use App\SolarSystem\Repository\SolarSystemRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-018 Teleskop-Discovery (globaler Service, nicht TickProcessor).
 *
 * Pro Tick:
 * - Summiert Telescope-Level über alle Planets des Players
 * - Wählt N=Total-Level unbekannte SolarSystems aus, T-363: die mit den wenigsten Schritten vom Heimatsystem zuerst,
 *   bei Gleichstand zufällig aus Seed und Tick
 * - Persistiert PlayerSystemDiscovery-Einträge
 *
 * T-370: Außencluster findet kein Teleskop, sie öffnet nur das Sternentor.
 *
 * Entdeckt heißt nur: das System existiert. Seine Planeten zeigt erst eine Sonde (`SystemExplorationService`).
 */
readonly class TelescopeDiscoveryService
{
    public function __construct(
        private EntityManagerInterface $em,
        private SolarSystemRepository $solarSystemRepository,
        private PlayerSystemDiscoveryRepository $discoveryRepository,
        private ClockInterface $clock,
        private Randomizer $randomizer,
    ) {
    }

    /**
     * @param DateTimeImmutable|null $now Stichzeit, ohne Angabe die Spielzeit
     *
     * @return int Anzahl neu entdeckter Systeme
     */
    public function runTickForPlayer(Player $player, ?DateTimeImmutable $now = null): int
    {
        $totalLevel = 0;
        $now ??= $this->clock->now();
        foreach ($player->getPlanets() as $planet) {
            $totalLevel += $planet->getTelescopeLevel($now);
        }
        if ($totalLevel === 0) {
            return 0;
        }

        $allSystems = $this->solarSystemRepository->findInStartClusters();
        $known = $this->discoveryRepository->findByPlayer($player);
        $knownIds = [];
        foreach ($known as $d) {
            $knownIds[$d->getSolarSystem()->getId()->__toString()] = true;
        }

        $unknown = [];
        foreach ($allSystems as $sys) {
            if (!isset($knownIds[$sys->getId()->__toString()])) {
                $unknown[] = $sys;
            }
        }
        if ($unknown === []) {
            return 0;
        }

        $reveal = min($totalLevel, count($unknown));
        $this->randomizer->useScope('telescope:' . $player->getId());
        // Random-pick: shuffle via Randomizer-driven Fisher-Yates auf Indexes
        $indexes = range(0, count($unknown) - 1);
        for ($i = count($indexes) - 1; $i > 0; $i--) {
            $j = $this->randomizer->intBetween(0, $i);
            [$indexes[$i], $indexes[$j]] = [$indexes[$j], $indexes[$i]];
        }

        // usort() ist stabil: gleich weit entfernte bleiben in der gemischten Reihenfolge.
        $distance = HomeDistance::of($player);
        usort($indexes, static fn (int $a, int $b): int => ($distance->steps($unknown[$a]) ?? 0) <=> ($distance->steps($unknown[$b]) ?? 0));

        for ($i = 0; $i < $reveal; $i++) {
            $entry = PlayerSystemDiscovery::generate($player, $unknown[$indexes[$i]], $now);
            $this->em->persist($entry);
        }
        $this->em->flush();

        return $reveal;
    }
}
