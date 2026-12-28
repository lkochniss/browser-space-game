<?php

declare(strict_types=1);

namespace App\Tests\Integration;

/**
 * SQLite prüft Fremdschlüssel nur auf Anforderung, MySQL immer.
 *
 * @property \Doctrine\ORM\EntityManagerInterface $em
 */
trait EnforcesForeignKeys
{
    private function enforceForeignKeys(): void
    {
        $connection = $this->em->getConnection();
        $connection->executeStatement('PRAGMA foreign_keys = ON');
        self::assertSame(1, (int) $connection->fetchOne('PRAGMA foreign_keys'));
    }
}
