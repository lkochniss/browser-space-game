<?php

declare(strict_types=1);

namespace App\Common\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * T-199: Die eine Zeile der Weltuhr. Die Entity legt nur das Schema fest,
 * gelesen und geschrieben wird über StoredClock.
 */
#[ORM\Entity]
#[ORM\Table(name: 'world_clock')]
class WorldClock
{
    public const ID = 1;

    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer')]
    private int $id = self::ID;

    #[ORM\Column(name: 'offset_seconds', type: 'bigint', options: ['default' => 0])]
    private int $offsetSeconds = 0;
}
