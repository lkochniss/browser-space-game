<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Battle\Model\Battle;
use App\Battle\ValueObject\BattleLoss;
use App\Battle\ValueObject\BattleStatus;
use App\POI\Model\PirateNest;
use App\Resource\ValueObject\ResourceType;

/** T-074: Ausgang eines Angriffs auf ein Piratennest als Text, gleich in Konsole und Web. */
final class BattleReport
{
    public static function isWon(Battle $battle): bool
    {
        return $battle->getStatus() === BattleStatus::ENDED_ATTACKER_WIN;
    }

    public static function forNest(Battle $battle, PirateNest $nest): string
    {
        $name = ObjectLabel::poi($nest);
        $loot = [];
        foreach ($nest->getStrength()->getLoot() as $value => $amount) {
            $loot[] = sprintf('%d %s', $amount, ResourceType::from($value)->getLabel());
        }
        $outcome = match ($battle->getStatus()) {
            BattleStatus::ENDED_ATTACKER_WIN => sprintf('Sieg: %s ist zerstört. Übrig bleibt ein Trümmerfeld mit %s.', $name, implode(' und ', $loot)),
            BattleStatus::ENDED_DEFENDER_WIN => sprintf('Niederlage: %s steht noch, deine Flotte ist zerstört.', $name),
            default => sprintf('Unentschieden: Nach %d Runden steht %s noch und repariert seine Hülle.', $battle->getRounds(), $name),
        };
        $losses = array_map(self::loss(...), $battle->getAttackerLosses());

        return $outcome . ' ' . ($losses === [] ? 'Keine Verluste.' : sprintf('Verloren: %s.', implode(', ', $losses)));
    }

    private static function loss(BattleLoss $loss): string
    {
        $ship = ObjectLabel::ship($loss->ship);

        return $loss->captain === null ? $ship : sprintf(
            '%s (%s %s)',
            $ship,
            ObjectLabel::crew($loss->captain),
            $loss->captainSurvived ? 'hat überlebt und ist wieder frei' : 'ist tot',
        );
    }
}
