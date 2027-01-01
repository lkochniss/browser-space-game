<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildingNotFoundException;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildJob;
use App\Planet\Model\Planet;
use DateTimeImmutable;
use DomainException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-365: Startet wartende Bauaufträge. Es startet immer der erste; kann er nicht, warten alle dahinter.
 */
readonly class BuildQueueStarter
{
    public function __construct(
        private EntityManagerInterface $em,
        private BuildQueueService $queue,
        private BuildBuildingCommandService $build,
        private UpgradeBuildingCommandService $upgrade,
        private DemolishBuildingCommandService $demolish,
    ) {
    }

    /**
     * Nur im Welt-Tick aufrufen, mit der Zeit des Ticks: so ist ein langer Sprung gleich vielen kurzen. Fällige Bauten müssen
     * verbucht sein.
     */
    public function startWaiting(Planet $planet, DateTimeImmutable $at): void
    {
        foreach ($planet->getBuildOrders() as $order) {
            // Ein nachgeholter Tick startet nichts, was erst nach ihm bestellt wurde.
            if (!$this->queue->hasFreeCrew($planet, $at) || $order->getQueuedAt() > $at) {
                return;
            }
            $blocker = $this->findBlocker($order, $at);
            if ($blocker instanceof BuildingNotFoundException) {
                // Wird nie mehr möglich und würde die Schlange für immer sperren.
                $this->queue->drop($planet, $order, $at);
                $this->em->flush();
                continue;
            }
            if ($blocker !== null) {
                return;
            }
            $this->start($planet, $order, $at);
        }
    }

    /** Warum dieser Auftrag nicht starten könnte, wenn er an der Reihe ist. Ob gerade ein Bau frei ist, zählt hier nicht. */
    public function findBlocker(BuildOrder $order, DateTimeImmutable $now): ?DomainException
    {
        if ($order->getJob() === BuildJob::BUILD) {
            return $this->build->findWorkerBlocker($order->getPlanet(), $order->getType());
        }
        $building = $order->findBuilding();
        if ($building === null) {
            return new BuildingNotFoundException($order->getPlanet()->getId(), $order->getId());
        }

        return $order->getJob() === BuildJob::UPGRADE
            ? $this->upgrade->findStartBlocker($order->getPlanet(), $building, $now)
            : null;
    }

    private function start(Planet $planet, BuildOrder $order, DateTimeImmutable $at): void
    {
        $planet->removeBuildOrder($order);
        $building = $order->findBuilding();
        // Jeder Start speichert auch das Entfernen.
        match ($order->getJob()) {
            BuildJob::BUILD => $this->build->start($planet, $order->getType(), $order->getStorageKind(), $at, $order->getId()),
            BuildJob::UPGRADE => $this->upgrade->start($planet, $building, $order->getStorageKind(), $at),
            BuildJob::DEMOLISH => $this->demolish->start($planet, $building, $at),
        };
    }
}
