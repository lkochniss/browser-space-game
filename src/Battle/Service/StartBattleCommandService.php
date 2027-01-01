<?php

declare(strict_types=1);

namespace App\Battle\Service;

use App\Ship\Exception\ShipUnderRepairException;
use App\Battle\Exception\InvalidBattleTargetException;
use App\Battle\Model\Battle;
use App\Battle\ValueObject\BattleId;
use App\Common\Interface\ClockInterface;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\SolarSystem\Model\SolarSystem;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-103: Battle starten — Validation (Targets, System-Match, Non-Empty),
 * Battle-Entity erstellen, Resolver synchron ausführen.
 */
readonly class StartBattleCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FleetRepository $fleetRepo,
        private PlanetRepository $planetRepo,
        private BattleResolver $resolver,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        FleetId $attackerFleetId,
        ?FleetId $defenderFleetId,
        ?PlanetId $defenderPlanetId,
    ): Battle {
        if ($defenderFleetId === null && $defenderPlanetId === null) {
            throw InvalidBattleTargetException::bothNull();
        }
        if ($defenderFleetId !== null && $defenderPlanetId !== null) {
            throw InvalidBattleTargetException::bothSet();
        }

        $attacker = $this->fleetRepo->find($attackerFleetId)
            ?? throw new \DomainException(sprintf('Attacker-Fleet %s not found', $attackerFleetId));
        if ($attacker->getShips()->isEmpty()) {
            throw InvalidBattleTargetException::emptyFleet('Attacker');
        }
        if ($attacker->isInTransit()) {
            throw InvalidBattleTargetException::fleetInTransit('Attacker');
        }
        foreach ($attacker->getShips() as $ship) {
            if ($ship->isUnderRepair($this->clock->now())) {
                throw new ShipUnderRepairException($ship->getId());
            }
        }

        $defenderFleet = null;
        $defenderPlanet = null;
        $location = $this->fleetLocation($attacker);

        if ($defenderFleetId !== null) {
            $defenderFleet = $this->fleetRepo->find($defenderFleetId)
                ?? throw new \DomainException(sprintf('Defender-Fleet %s not found', $defenderFleetId));
            if ($defenderFleet->getShips()->isEmpty()) {
                throw InvalidBattleTargetException::emptyFleet('Defender');
            }
            if ($defenderFleet->getPlayer()->getId()->equals($attacker->getPlayer()->getId())) {
                throw InvalidBattleTargetException::ownTarget();
            }
            if ($defenderFleet->isInTransit()) {
                throw InvalidBattleTargetException::fleetInTransit('Defender');
            }
            $defenderLocation = $this->fleetLocation($defenderFleet);
            if ($location?->getId()->equals($defenderLocation?->getId()) !== true) {
                throw InvalidBattleTargetException::notInSameSystem();
            }
        } else {
            $defenderPlanet = $this->planetRepo->find($defenderPlanetId)
                ?? throw new \DomainException(sprintf('Defender-Planet %s not found', $defenderPlanetId));
            if ($defenderPlanet->isOwnedBy($attacker->getPlayer())) {
                throw InvalidBattleTargetException::ownTarget();
            }
            $planetSystem = $defenderPlanet->getSolarSystem();
            if ($location?->getId()->equals($planetSystem?->getId()) !== true) {
                throw InvalidBattleTargetException::notInSameSystem();
            }
        }

        $battle = new Battle(
            id: BattleId::generate(),
            attacker: $attacker->getPlayer(),
            attackerFleet: $attacker,
            startedAt: $this->clock->now(),
            defenderFleet: $defenderFleet,
            defenderPlanet: $defenderPlanet,
            location: $location,
        );
        $this->em->persist($battle);
        $this->em->flush();

        $this->resolver->resolve($battle);

        return $battle;
    }

    /** Nur für Flotten, die liegen: am Planeten oder am Rand eines Systems. */
    private function fleetLocation(Fleet $fleet): ?SolarSystem
    {
        $origin = $fleet->getOrigin();

        return $origin instanceof Planet ? $origin->getSolarSystem() : $origin;
    }
}
