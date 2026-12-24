<?php

declare(strict_types=1);

namespace App\Tick\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * T-209: Die eine Zeile mit Beginn, letztem verarbeiteten Tick und Seed der Welt. Die Entity
 * legt nur das Schema fest, gelesen und geschrieben wird über WorldTickStore.
 */
#[ORM\Entity]
#[ORM\Table(name: 'world_ticks')]
class WorldTicks
{
    public const ID = 1;

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id = self::ID;

    /** Unix-Zeit (Spielzeit), zu der Tick 0 wäre. */
    #[ORM\Column(name: 'started_at', type: 'bigint')]
    private int $startedAt = 0;

    #[ORM\Column(name: 'last_tick', type: 'integer', options: ['default' => 0])]
    private int $lastTick = 0;

    #[ORM\Column(name: 'seed', type: 'string', length: 32)]
    private string $seed = '';
}
