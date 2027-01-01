<?php

declare(strict_types=1);

namespace App\Battle\Service;

use App\Battle\Model\Battle;
use App\Battle\ValueObject\BattleLoss;
use App\Battle\ValueObject\BattleStatus;
use App\Common\Interface\ClockInterface;
use App\Common\ValueObject\Rounding;
use App\Crew\Repository\CrewRepository;
use App\Fleet\Model\Fleet;
use App\Planet\Model\Planet;
use App\POI\Model\DebrisField;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\ValueObject\ShipClass;
use App\Trade\Repository\TradeRouteRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-103 Battle-Resolution-Engine (Foundation). Synchroner Round-by-Round
 * Resolver. Out-of-Scope: Tactic-RPS (T-103b), NPC-AI (T-103c), Replay-Log
 * (T-103d), Loot-Trigger (T-103e).
 *
 * Damage-Modell:
 *  - Pro Schiff: HP-Pool + Damage-Stat (T-102 Blueprint, mit Captain-Boost
 *    via Crew T-104a)
 *  - Round = Σ Side-Damage, gleichmäßig auf Gegner-Schiffe verteilt
 *  - Planet-Defense (T-068): Shield-HP absorbiert vor Schiff-Damage;
 *    Turret + AA-Damage zählt zu Defender-Side
 *  - Piratennest (T-074): eigene Hülle und eigener Schaden, keine Schiffe
 *  - Schiff stirbt bei HP <= 0 → `em->remove()` samt Handelsrouten, Besatzung und Passagieren; Captain-Permadeath-Roll
 *  - Zerstörte Schiffe beider Seiten hinterlassen Schrott, ein besiegtes Nest Beute und Schrott: höchstens ein Feld je Schlacht (T-396)
 *  - Nach dem Kampf: Überlebende behalten ihren Schaden (T-392), leere Flotten werden aufgelöst
 *
 * Round-Limit: 10. Draw wenn beide Seiten leben nach Limit.
 */
readonly class BattleResolver
{
    public const MAX_ROUNDS = 10;
    public const NON_COMBAT_FALLBACK_HP = ShipBlueprintRegistry::NON_COMBAT_HULL;
    public const NON_COMBAT_FALLBACK_DAMAGE = 50;

    public function __construct(
        private EntityManagerInterface $em,
        private ShipBlueprintRegistry $blueprints,
        private CrewRepository $crewRepo,
        private ClockInterface $clock,
        private TradeRouteRepository $tradeRoutes,
        private StockLedger $stock,
        private BattleRandomizer $randomizer = new BattleRandomizer(),
    ) {
    }

    public function resolve(Battle $battle): void
    {
        $attackerShips = $this->ships($battle->getAttackerFleet());
        $defenderShips = $this->ships($battle->getDefenderFleet());
        $defenderPlanet = $battle->getDefenderPlanet();

        $nest = $battle->getDefenderNest()?->getStrength();
        $nestHull = $nest?->getHull() ?? 0;

        /** @var list<BattleLoss> $destroyed beider Seiten */
        $destroyed = [];

        $this->initBattleHp($attackerShips);
        $this->initBattleHp($defenderShips);

        // Defender-Shield-Pool (T-068) — Snapshot to mutate during Battle.
        $shieldHp = 0;
        if ($defenderPlanet !== null) {
            $shieldHp = $defenderPlanet->getDefenseStats($this->clock->now())->shieldHp;
        }

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            if ($this->allDead($attackerShips) || ($this->allDead($defenderShips) && $defenderPlanet === null && $nestHull <= 0)) {
                break;
            }

            $attackerDamage = $this->totalDamage($attackerShips);
            $defenderDamage = $this->totalDamage($defenderShips) + ($nest?->getDamage() ?? 0);
            if ($defenderPlanet !== null) {
                $stats = $defenderPlanet->getDefenseStats($this->clock->now());
                $defenderDamage += $stats->turretDamage + $stats->aaDamage;
            }

            // Damage gegen Defender-Side
            if ($attackerDamage > 0) {
                $effective = $attackerDamage;
                if ($shieldHp > 0) {
                    $absorbed = min($shieldHp, $effective);
                    $shieldHp -= $absorbed;
                    $effective -= $absorbed;
                }
                if ($nest !== null) {
                    $nestHull -= $effective;
                } elseif ($effective > 0) {
                    $this->distributeDamage($defenderShips, $effective);
                }
            }

            // Damage gegen Attacker-Side (kein Shield für Attacker — Planet-Defense
            // ist asymmetrisch zugunsten Defender)
            if ($defenderDamage > 0) {
                $this->distributeDamage($attackerShips, $defenderDamage);
            }

            $attackerLosses = $this->killDead($attackerShips);
            $battle->addAttackerLosses($attackerLosses);
            $destroyed = [...$destroyed, ...$attackerLosses, ...$this->killDead($defenderShips)];

            $battle->incrementRound();

            if ($this->allDead($attackerShips)) {
                $this->finishBattle($battle, BattleStatus::ENDED_DEFENDER_WIN, $destroyed);

                return;
            }
            if ($this->allDead($defenderShips) && $defenderPlanet === null && $nestHull <= 0) {
                $this->finishBattle($battle, BattleStatus::ENDED_ATTACKER_WIN, $destroyed);

                return;
            }
        }

        // Round-Limit erreicht → DRAW.
        $this->finishBattle($battle, BattleStatus::DRAW, $destroyed);
    }

    /**
     * @return list<Ship>
     */
    private function ships(?Fleet $fleet): array
    {
        if ($fleet === null) {
            return [];
        }

        // T-392: Schiffe in der Werft kämpfen nicht.
        $now = $this->clock->now();

        return array_values(array_filter($fleet->getShips()->toArray(), static fn (Ship $ship): bool => !$ship->isUnderRepair($now)));
    }

    /**
     * @param list<Ship> $ships
     */
    private function initBattleHp(array $ships): void
    {
        foreach ($ships as $ship) {
            $ship->setBattleCurrentHp($ship->getHullDamagedTo($this->clock->now()) ?? $this->blueprints->hullOf($ship));
        }
    }

    /**
     * @param list<Ship> $ships
     */
    private function totalDamage(array $ships): int
    {
        $sum = 0;
        foreach ($ships as $ship) {
            if (($ship->getBattleCurrentHp() ?? 0) <= 0) {
                continue;
            }
            $sum += $this->effectiveDamage($ship);
        }

        return $sum;
    }

    /**
     * @param list<Ship> $defenders
     */
    private function distributeDamage(array $defenders, int $totalDamage): void
    {
        $alive = array_values(array_filter(
            $defenders,
            fn (Ship $s) => ($s->getBattleCurrentHp() ?? 0) > 0,
        ));
        $n = count($alive);
        if ($n === 0) {
            return;
        }
        $perShip = intdiv($totalDamage, $n);
        if ($perShip <= 0) {
            return;
        }
        foreach ($alive as $ship) {
            $hp = $ship->getBattleCurrentHp() ?? 0;
            $ship->setBattleCurrentHp(max(0, $hp - $perShip));
        }
    }

    /**
     * Zerstörte Schiffe fallen aus der Liste, damit sie nur einmal sterben.
     *
     * @param list<Ship> $ships
     *
     * @return list<BattleLoss>
     */
    private function killDead(array &$ships): array
    {
        $alive = [];
        $losses = [];
        foreach ($ships as $ship) {
            if (($ship->getBattleCurrentHp() ?? 1) > 0) {
                $alive[] = $ship;
                continue;
            }
            $losses[] = $this->captainPermadeathRoll($ship);
            // T-347: auch aktive Routen, die Zeilen zeigen auf das Schiff.
            $this->tradeRoutes->removeOf($ship);
            // Besatzung und Passagiere sterben mit dem Schiff.
            $this->stock->loseShipPopulation($ship);
            $ship->getFleet()?->detachShip($ship);
            $this->em->remove($ship);
        }
        $ships = $alive;

        return $losses;
    }

    /**
     * T-104a × T-102 Permadeath-Roll. Wenn Captain assigned: per Pod-Chance
     * survived (IDLE auf Heimat-Planet, assignedShip=null) oder DEAD.
     */
    private function captainPermadeathRoll(Ship $ship): BattleLoss
    {
        $captain = $this->crewRepo->findByAssignedShip($ship);
        if ($captain === null) {
            return new BattleLoss($ship, null, false);
        }

        $podChance = $ship->getEscapePodSurvivalChance();
        $roll = $this->randomizer->roll();
        if ($roll < $podChance) {
            $captain->unassign();

            return new BattleLoss($ship, $captain, true);
        }
        $captain->markDead();

        return new BattleLoss($ship, $captain, false);
    }

    /**
     * @param list<Ship> $ships
     */
    private function allDead(array $ships): bool
    {
        foreach ($ships as $ship) {
            if (($ship->getBattleCurrentHp() ?? 1) > 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * T-103: Captain-Stats-Boost (T-104a `1 + 0.03 × level`) multiplikativ.
     */
    private function effectiveDamage(Ship $ship): int
    {
        $class = $ship->getShipClass();
        $base = $class instanceof ShipClass
            ? $this->blueprints->get($class)->damage
            : self::NON_COMBAT_FALLBACK_DAMAGE;
        $captain = $this->crewRepo->findByAssignedShip($ship);
        $multi = $captain?->getStatsMultiplier() ?? 1.0;

        return (int) Rounding::floor($base * $multi);
    }

    /** Nur Schaden wird gespeichert. Eine Flotte ohne Schiffe gibt es nicht mehr. */
    private function afterBattle(Fleet $fleet): void
    {
        foreach ($fleet->getShips() as $ship) {
            $hp = $ship->getBattleCurrentHp();
            if ($hp !== null && $hp >= $this->blueprints->hullOf($ship)) {
                $ship->setBattleCurrentHp(null);
            }
        }
        if ($fleet->getShips()->isEmpty()) {
            $this->em->remove($fleet);
        }
    }

    /**
     * T-396: Ein Feld mit allem, was von der Schlacht übrig ist, ohne Reste keins.
     *
     * @param list<BattleLoss> $destroyed
     */
    private function leaveDebris(Battle $battle, array $destroyed): void
    {
        $system = $battle->getLocation();
        $nest = $battle->getStatus() === BattleStatus::ENDED_ATTACKER_WIN ? $battle->getDefenderNest()?->getStrength() : null;
        $contents = $nest === null ? [] : [...$nest->getLoot(), ...$nest->getScrap()];
        foreach ($destroyed as $loss) {
            foreach (WreckConfig::scrapOf($loss->ship->getShipClass()) as $value => $amount) {
                $contents[$value] = ($contents[$value] ?? 0) + $amount;
            }
        }
        if ($system === null || $contents === []) {
            return;
        }

        $field = new DebrisField(PoiId::generate(), $system, $nest === null ? 'Trümmer einer Schlacht' : 'Trümmer eines Piratennests', $contents);
        $system->addPoi($field);
        $this->em->persist($field);
        $battle->leaveDebris($field);
    }

    /** @param list<BattleLoss> $destroyed */
    private function finishBattle(Battle $battle, BattleStatus $status, array $destroyed): void
    {
        $battle->endWith($status, $this->clock->now());
        $this->leaveDebris($battle, $destroyed);
        foreach ([$battle->getAttackerFleet(), $battle->getDefenderFleet()] as $fleet) {
            if ($fleet !== null) {
                $this->afterBattle($fleet);
            }
        }
        $this->em->flush();
    }
}
