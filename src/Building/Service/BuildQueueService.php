<?php

declare(strict_types=1);

namespace App\Building\Service;

use App\Building\Exception\BuildOrderNotFoundException;
use App\Building\Exception\BuildQueueFullException;
use App\Building\Exception\PlanetNotFoundException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tick\Service\ConstructionCompletionService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-365: Die Bauschlange eines Planeten: Plätze, Einreihen und Entfernen. Bezahlt wird beim Einreihen. Gestartet werden
 * wartende Aufträge nur im Welt-Tick (`BuildQueueStarter`).
 */
readonly class BuildQueueService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private BuildQueueCapCalculator $caps,
        private StockLedger $stock,
        private ClockInterface $clock,
        private ConstructionCompletionService $completion,
    ) {
    }

    /** Läuft gerade weniger, als gleichzeitig laufen darf? */
    public function hasFreeCrew(Planet $planet, DateTimeImmutable $now): bool
    {
        return $planet->countActiveBuildJobs($now) < $this->caps->running($planet->getPlayer());
    }

    /** Ein neuer Auftrag startet sofort, statt sich hinten anzustellen. */
    public function startsAtOnce(Planet $planet, DateTimeImmutable $now): bool
    {
        return $planet->getBuildOrders() === [] && $this->hasFreeCrew($planet, $now);
    }

    public function assertPlaceFree(Planet $planet): void
    {
        $waiting = count($planet->getBuildOrders());
        $places = $this->caps->waiting($planet->getPlayer());
        if ($waiting >= $places) {
            throw new BuildQueueFullException($waiting, $places);
        }
    }

    /**
     * Zieht die Rohstoffe ab und stellt den Auftrag hinten an. Geprüft haben muss ihn der Aufrufer.
     *
     * @param array<string, int> $cost ResourceType-Wert => Menge
     */
    public function enqueue(
        Planet $planet,
        BuildJob $job,
        BuildingType $type,
        DateTimeImmutable $now,
        array $cost = [],
        ?Building $building = null,
        ?StorageKind $storageKind = null,
    ): BuildOrder {
        foreach ($cost as $resource => $amount) {
            $this->stock->debit($planet, ResourceType::from($resource), $amount);
        }
        $orders = $planet->getBuildOrders();
        $last = end($orders);
        $order = new BuildOrder(
            BuildingId::generate(),
            $planet,
            $job,
            $type,
            $last === false ? 1 : $last->getPosition() + 1,
            $now,
            $cost,
            $building?->getId(),
            $storageKind,
        );
        $planet->addBuildOrder($order);
        $this->em->flush();

        return $order;
    }

    /** Spielaktion: Nimmt einen wartenden Auftrag heraus, samt späteren Ausbauten desselben Gebäudes. Alles wird voll erstattet. */
    public function remove(PlanetId $planetId, BuildingId $orderId): void
    {
        $planet = $this->planetRepository->find($planetId) ?? throw new PlanetNotFoundException($planetId);
        $this->completion->complete([$planet]);

        $now = $this->clock->now();
        foreach ($planet->getBuildOrders() as $order) {
            if (!$order->getId()->equals($orderId)) {
                continue;
            }
            $building = $order->findBuilding();
            $this->drop($planet, $order, $now);
            if ($building !== null) {
                // Jede Stufe setzt die vorige voraus.
                $this->dropUpgradesOf($planet, $building, $now, $order->getPosition());
            }
            $this->em->flush();

            return;
        }

        throw new BuildOrderNotFoundException($orderId);
    }

    /** Nimmt wartende Ausbauten dieses Gebäudes hinter der Position heraus und erstattet sie voll. Speichert nicht. */
    public function dropUpgradesOf(Planet $planet, Building $building, DateTimeImmutable $now, int $after = 0): void
    {
        foreach ($planet->getBuildOrders() as $order) {
            if ($order->getPosition() > $after && $order->isFor(BuildJob::UPGRADE, $building)) {
                $this->drop($planet, $order, $now);
            }
        }
    }

    /** Was nicht mehr ins Lager passt, verfällt wie bei jeder Gutschrift (T-213). */
    public function drop(Planet $planet, BuildOrder $order, DateTimeImmutable $now): void
    {
        $planet->removeBuildOrder($order);
        foreach ($order->getPaid() as $resource => $amount) {
            $this->stock->credit($planet, ResourceType::from($resource), $amount, $now);
        }
    }
}
