<?php

declare(strict_types=1);

namespace App\Common\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;

/**
 * T-242: Verwirft nach einem Fehler alles Ungespeicherte, sonst schriebe der nächste Flush die
 * halbe Aktion mit. Nach einem Rollback ist der EntityManager geschlossen und muss neu
 * aufgebaut werden.
 */
final readonly class DiscardChanges
{
    public function __construct(private ManagerRegistry $doctrine)
    {
    }

    public function __invoke(): void
    {
        $em = $this->doctrine->getManager();
        if ($em instanceof EntityManagerInterface && !$em->isOpen()) {
            $this->doctrine->resetManager();

            return;
        }
        $em->clear();
    }
}
