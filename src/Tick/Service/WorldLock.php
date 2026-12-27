<?php

declare(strict_types=1);

namespace App\Tick\Service;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-044: Eine Spieleraktion am Stück, während der Hintergrundlauf tickt. Sperrt den Stand der Welt-Ticks
 * (WorldTickStore::lock()), bevor die Aktion lädt. Sonst schriebe sie Bestände zurück, die sie vor einem
 * Tick gelesen hat, und dessen Buchungen gingen verloren.
 *
 * Gespeichert wird auch nach einem Fehler: was die Aktion bis dahin mit flush() gebucht hat, blieb schon ohne
 * die Sperre stehen, zum Beispiel ein fälliger Bauabschluss vor einer Ablehnung (T-313).
 */
final class WorldLock
{
    private bool $held = false;

    public function __construct(
        private readonly Connection $connection,
        private readonly WorldTickStore $store,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Führt die Aktion auf dem aktuellen Stand aus. Vorher geladene Entities sind danach nicht mehr verwaltet.
     *
     * @template T
     * @param callable(): T $action
     * @return T
     */
    public function run(callable $action): mixed
    {
        if ($this->held) {
            return $action();
        }
        $this->acquire();
        try {
            $this->em->clear();

            return $action();
        } finally {
            $this->unlock();
        }
    }

    /** Wartet, bis kein anderer Prozess bucht. Der Aufrufer darf erst danach laden. */
    public function acquire(): void
    {
        if ($this->held) {
            return;
        }
        $this->connection->beginTransaction();
        $this->held = true;
        try {
            $this->store->lock();
        } catch (TableNotFoundException) {
            // Kein oder ein alter Spielstand: DemoSession legt die Tabelle an.
        } catch (\Throwable $e) {
            $this->held = false;
            $this->connection->rollBack();

            throw $e;
        }
    }

    public function unlock(): void
    {
        if (!$this->held) {
            return;
        }
        $this->held = false;
        if ($this->connection->isRollbackOnly()) {
            $this->connection->rollBack();

            return;
        }
        $this->connection->commit();
    }
}
