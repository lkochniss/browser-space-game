<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Battle\Exception\NestAttackRefusedException;
use App\Battle\Service\AttackNestCommandService;
use App\Battle\ValueObject\NestAttackRefusal;
use App\Common\Interface\ClockInterface;
use App\Fleet\Repository\FleetRepository;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\NestStatus;
use App\GameState\ValueObject\ObjectLabel;
use App\Player\Model\Player;
use App\POI\Model\PirateNest;
use App\POI\Repository\PoiRepository;
use App\Ship\Model\Ship;
use App\SolarSystem\Model\SolarSystem;

/** T-074: Piratennester für Konsole und Web. Nur lesend. Ob ein System erkundet ist, prüft der Aufrufer. */
readonly class NestOverviewService
{
    public function __construct(
        private PoiRepository $pois,
        private FleetRepository $fleets,
        private AttackNestCommandService $attack,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    /** @return list<NestStatus> */
    public function nestsOf(Player $player, SolarSystem $system): array
    {
        $nests = [];
        foreach ($this->pois->findBySolarSystem($system) as $poi) {
            if ($poi instanceof PirateNest) {
                $nests[] = $this->statusOf($player, $poi);
            }
        }

        return $nests;
    }

    public function statusOf(Player $player, PirateNest $nest): NestStatus
    {
        $now = $this->clock->now();
        $standing = $nest->isStanding($now);
        $choices = [];
        $reason = NestAttackRefusal::NO_FLEET_IN_SYSTEM;
        foreach ($standing ? $this->fleets->findBy(['player' => $player], ['id' => 'ASC']) : [] as $fleet) {
            $refusal = $this->attack->findRefusal($fleet, $nest);
            if ($refusal === null) {
                $origin = $fleet->getOrigin();
                $warships = $fleet->getShips()->filter(static fn (Ship $ship): bool => $ship->getShipClass() !== null)->count();
                $choices[(string) $fleet->getId()] = sprintf(
                    '%s, %s (Kampfschiffe: %d, Schiffe: %d)',
                    ObjectLabel::fleet($fleet),
                    $origin === null ? '-' : ObjectLabel::place($origin),
                    $warships,
                    $fleet->getShips()->count(),
                );
            } elseif ($refusal === NestAttackRefusal::NO_WARSHIP) {
                $reason = $refusal;
            }
        }

        return new NestStatus(
            id: (string) $nest->getId(),
            label: ObjectLabel::poi($nest),
            strength: $nest->getStrength()->getLabel(),
            hull: $nest->getStrength()->getHull(),
            damage: $nest->getStrength()->getDamage(),
            returnsIn: $standing ? null : DurationLabel::secondsUntil($nest->getReturnsAt(), $now),
            fleets: $choices,
            blocker: $standing && $choices === [] ? $this->refusals->for(new NestAttackRefusedException($reason)) : null,
        );
    }
}
