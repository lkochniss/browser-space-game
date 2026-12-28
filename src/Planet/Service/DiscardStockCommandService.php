<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Planet\Exception\InvalidDiscardAmountException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\Exception\InsufficientStockException;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\EntityManagerInterface;

/** T-357: Bestand eines eigenen Planeten abwerfen, jede Lagerart. Nichts kommt dafür zurück. */
readonly class DiscardStockCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private StockLedger $stock,
    ) {
    }

    /**
     * @throws PlanetNotFoundException auch bei fremden Planeten
     * @throws InvalidDiscardAmountException
     * @throws InsufficientStockException
     */
    public function __invoke(PlayerId $playerId, PlanetId $planetId, ResourceType $resource, int $amount): Planet
    {
        $planet = $this->check($playerId, $planetId, $resource, $amount);
        $this->stock->discard($planet, $resource, $amount);
        $this->em->flush();

        return $planet;
    }

    /** Prüft wie das Abwerfen, ohne etwas zu ändern: für die Rückfrage. */
    public function check(PlayerId $playerId, PlanetId $planetId, ResourceType $resource, int $amount): Planet
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet?->getPlayer()?->getId()->equals($playerId) !== true) {
            throw new PlanetNotFoundException($planetId);
        }
        if ($amount <= 0) {
            throw new InvalidDiscardAmountException($amount);
        }
        $available = $planet->getResourceAmount($resource);
        if ($amount > $available) {
            throw new InsufficientStockException($resource->value, $amount, $available);
        }

        return $planet;
    }
}
