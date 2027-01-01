<?php

declare(strict_types=1);

namespace App\Battle\EventListener;

use App\Battle\Repository\BattleRepository;
use App\Fleet\Model\Fleet;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/** T-074: Egal wer eine Flotte löscht, vergangene Kämpfe zeigen danach nicht mehr auf sie. */
#[AsEntityListener(event: Events::preRemove, method: 'preRemove', entity: Fleet::class)]
final readonly class ForgetRemovedFleet
{
    public function __construct(private BattleRepository $battles)
    {
    }

    public function preRemove(Fleet $fleet): void
    {
        $this->battles->forgetFleet($fleet);
    }
}
