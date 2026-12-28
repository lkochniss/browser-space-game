<?php

declare(strict_types=1);

namespace App\Planet\Service;

use App\Planet\Exception\InvalidBulkSharesException;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use Doctrine\ORM\EntityManagerInterface;

/** T-357: Alle Anteile im Schüttgutlager eines eigenen Planeten setzen. */
readonly class SetBulkSharesCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
    ) {
    }

    /**
     * @param array<string, int> $percents ResourceType-Wert => Prozent
     *
     * @throws PlanetNotFoundException auch bei fremden Planeten
     * @throws InvalidBulkSharesException
     */
    public function __invoke(PlayerId $playerId, PlanetId $planetId, array $percents): Planet
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet?->getPlayer()?->getId()->equals($playerId) !== true) {
            throw new PlanetNotFoundException($planetId);
        }

        $planet->setBulkShares($percents);
        $this->em->flush();

        return $planet;
    }
}
