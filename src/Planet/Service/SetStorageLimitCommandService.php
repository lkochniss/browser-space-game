<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Planet\Exception\BulkStorageLimitException;
use App\Planet\Exception\InvalidStorageLimitException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-257: Lagergrenze eines Rohstoffs auf einem eigenen Planeten setzen.
 */
readonly class SetStorageLimitCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
    ) {
    }

    /**
     * @throws PlanetNotFoundException auch bei fremden Planeten
     * @throws InvalidStorageLimitException
     * @throws BulkStorageLimitException Schüttgut verteilt `SetBulkSharesCommandService`
     */
    public function __invoke(PlayerId $playerId, PlanetId $planetId, ResourceType $resource, int $percent): Planet
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet?->getPlayer()?->getId()->equals($playerId) !== true) {
            throw new PlanetNotFoundException($planetId);
        }

        $planet->setStorageLimitPercent($resource, $percent);
        $this->em->flush();

        return $planet;
    }
}
