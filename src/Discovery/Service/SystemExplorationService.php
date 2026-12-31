<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Discovery\Exception\SystemNotExploredException;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-363: Welche Systeme ein Spieler erkundet hat. Nur dort kennt er die Planeten, und nur dorthin fliegt er.
 *
 * Ein System mit einem eigenen Planeten gilt immer als erkundet: sonst käme ein Schiff nicht mehr dorthin.
 */
readonly class SystemExplorationService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayerSystemDiscoveryRepository $discoveries,
    ) {
    }

    public function isExplored(Player $player, SolarSystem $system): bool
    {
        return $this->hasOwnPlanet($player, $system) || $this->discoveries->findOneFor($player, $system)?->isExplored() === true;
    }

    /** T-368: Ob der Spieler das System beim Namen kennt: entdeckt oder mit eigenem Planeten. */
    public function isKnown(Player $player, SolarSystem $system): bool
    {
        return $this->hasOwnPlanet($player, $system) || $this->discoveries->isDiscovered($player, $system);
    }

    /**
     * Ein System steht für seinen Rand. Ein Planet ohne System lässt sich nicht erkunden und bleibt erreichbar.
     *
     * @throws SystemNotExploredException
     */
    public function assertExplored(Player $player, Planet|SolarSystem $target): void
    {
        $system = $target instanceof Planet ? $target->getSolarSystem() : $target;
        if ($system !== null && !$this->isExplored($player, $system)) {
            throw new SystemNotExploredException($system->getId());
        }
    }

    /** @return array<string, SolarSystem> System-ID => System */
    public function exploredSystems(Player $player): array
    {
        $systems = [];
        foreach ($this->discoveries->findByPlayer($player) as $discovery) {
            if ($discovery->isExplored()) {
                $systems[(string) $discovery->getSolarSystem()->getId()] = $discovery->getSolarSystem();
            }
        }
        foreach ($player->getPlanets() as $planet) {
            $system = $planet->getSolarSystem();
            if ($system !== null && $planet->isOwnedBy($player)) {
                $systems[(string) $system->getId()] = $system;
            }
        }

        return $systems;
    }

    /** Entdeckt das System auch, falls es das noch nicht ist. Speichert nicht selbst. */
    public function markExplored(Player $player, SolarSystem $system, DateTimeImmutable $at): void
    {
        $discovery = $this->discoveries->findOneFor($player, $system);
        if ($discovery === null) {
            $discovery = PlayerSystemDiscovery::generate($player, $system, $at);
            $this->em->persist($discovery);
        }
        $discovery->markExplored($at);
    }

    private function hasOwnPlanet(Player $player, SolarSystem $system): bool
    {
        // Eine verlorene Kolonie kann noch in der geladenen Liste stehen.
        return $player->getPlanets()->exists(
            static fn (int|string $key, Planet $planet): bool => $planet->getSolarSystem() === $system && $planet->isOwnedBy($player),
        );
    }
}
