<?php

declare(strict_types=1);

namespace App\Tests\Planet;

use App\Planet\Service\ColonyRuinService;
use App\Player\Model\Player;
use DateTimeImmutable;

/**
 * T-361: Der Welt-Tick macht eine Kolonie ohne Einwohner zur Ruine. Tests, die Kolonien nur als Lager oder Halt brauchen und jede Einheit
 * zählen, legen sie ohne Einwohner an, weil die sonst mitessen. Sie schalten das Aussterben hier ab, alles andere läuft echt.
 */
trait KeepsEmptyColonies
{
    /** Vor der ersten Nutzung der Welt-Ticks aufrufen, also gleich nach `parent::setUp()`. */
    private static function keepEmptyColonies(): void
    {
        $arguments = array_map(
            static fn (\ReflectionParameter $parameter): object => self::getContainer()->get((string) $parameter->getType()),
            (new \ReflectionClass(ColonyRuinService::class))->getConstructor()?->getParameters() ?? [],
        );
        self::getContainer()->set(ColonyRuinService::class, new readonly class(...$arguments) extends ColonyRuinService {
            public function abandonExtinct(Player $player, DateTimeImmutable $at): void
            {
            }
        });
    }
}
