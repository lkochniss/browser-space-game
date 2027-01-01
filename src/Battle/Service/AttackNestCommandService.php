<?php

declare(strict_types=1);

namespace App\Battle\Service;

use App\Battle\Exception\NestAttackRefusedException;
use App\Battle\Model\Battle;
use App\Battle\ValueObject\BattleId;
use App\Battle\ValueObject\BattleStatus;
use App\Battle\ValueObject\NestAttackRefusal;
use App\Common\Interface\ClockInterface;
use App\Fleet\Exception\FleetNotFoundException;
use App\Fleet\Model\Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\Planet\Model\Planet;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\DebrisField;
use App\POI\Model\PirateNest;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Ship\Model\Ship;
use App\SolarSystem\Model\SolarSystem;
use Doctrine\ORM\EntityManagerInterface;

/** T-074: Angriff auf ein Piratennest. Ein Sieg hinterlässt ein Trümmerfeld, das Nest kommt nach drei Tagen wieder. */
readonly class AttackNestCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private FleetRepository $fleets,
        private PoiRepository $pois,
        private BattleResolver $resolver,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(PlayerId $playerId, FleetId $fleetId, PoiId $nestId): Battle
    {
        $fleet = $this->fleets->find($fleetId);
        if ($fleet?->getPlayer()->getId()->equals($playerId) !== true) {
            throw new FleetNotFoundException($fleetId);
        }
        $nest = $this->pois->find($nestId);
        if (!$nest instanceof PirateNest) {
            throw new NestAttackRefusedException(NestAttackRefusal::UNKNOWN_NEST);
        }
        $refusal = $this->findRefusal($fleet, $nest);
        if ($refusal !== null) {
            throw new NestAttackRefusedException($refusal);
        }

        $now = $this->clock->now();
        $system = $nest->getSolarSystem();
        $battle = new Battle(
            id: BattleId::generate(),
            attacker: $fleet->getPlayer(),
            attackerFleet: $fleet,
            startedAt: $now,
            location: $system,
            defenderNest: $nest,
        );

        return $this->em->getConnection()->transactional(function () use ($battle, $nest, $system, $now): Battle {
            $this->em->persist($battle);
            $this->em->flush();
            $this->resolver->resolve($battle);
            if ($battle->getStatus() === BattleStatus::ENDED_ATTACKER_WIN) {
                $nest->defeat($now);
                $field = new DebrisField(PoiId::generate(), $system, 'Trümmer eines Piratennests', $nest->getStrength()->getLoot());
                $system->addPoi($field);
                $this->em->persist($field);
                $this->em->flush();
            }

            return $battle;
        });
    }

    /** Ob diese Flotte das Nest jetzt angreifen kann, mit denselben Prüfungen wie der Angriff. Ändert nichts. */
    public function findRefusal(Fleet $fleet, PirateNest $nest): ?NestAttackRefusal
    {
        return match (true) {
            !$nest->isStanding($this->clock->now()) => NestAttackRefusal::NOT_STANDING,
            $fleet->isInTransit() => NestAttackRefusal::IN_TRANSIT,
            self::systemOf($fleet)?->getId()->equals($nest->getSolarSystem()->getId()) !== true => NestAttackRefusal::NO_FLEET_IN_SYSTEM,
            !$fleet->getShips()->exists(static fn (int $key, Ship $ship): bool => $ship->getShipClass() !== null) => NestAttackRefusal::NO_WARSHIP,
            $fleet->getShips()->exists(fn (int $key, Ship $ship): bool => $ship->isUnderRepair($this->clock->now())) => NestAttackRefusal::REPAIRING,
            default => null,
        };
    }

    /** Nur für Flotten, die liegen: am Planeten oder am Rand eines Systems. */
    private static function systemOf(Fleet $fleet): ?SolarSystem
    {
        $origin = $fleet->getOrigin();

        return $origin instanceof Planet ? $origin->getSolarSystem() : $origin;
    }
}
