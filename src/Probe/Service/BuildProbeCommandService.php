<?php

declare(strict_types=1);

namespace App\Probe\Service;

use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Probe\Exception\InsufficientResourcesException;
use App\Probe\Exception\MissingProbeLabException;
use App\Probe\Exception\PlanetNotFoundException;
use App\Probe\Exception\ProbeTypeNotAvailableException;
use App\Probe\Model\Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use DateInterval;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-013: Baut eine Sonde.
 * - Cost + Bauzeit pro ProbeType (siehe ProbeCostConfig)
 * - Voraussetzung: Planet hat fertige PROBE_LAB (T-013 Building) auf Level >= 1
 * - Wallclock-Build analog T-062
 * - Kein Pop-Cost (Sonden sind unbemannte Geräte, Doc-konform)
 *
 * T-363: Nur Typen mit einer Wirkung. Losgeschickt wird die fertige Sonde mit `LaunchProbeCommandService`.
 */
readonly class BuildProbeCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private ProbeCostConfig $costConfig,
        private ClockInterface $clock,
        private StockLedger $stock,
    ) {
    }

    public function __invoke(PlanetId $planetId, ProbeType $type): Probe
    {
        $planet = $this->planetRepository->find($planetId);
        if ($planet === null) {
            throw new PlanetNotFoundException($planetId);
        }

        $blocker = $this->findBlocker($planet, $type);
        if ($blocker !== null) {
            throw $blocker;
        }

        $now = $this->clock->now();
        $this->debitResources($planet, $this->costConfig->getResourceCost($type));

        $probe = new Probe(
            id: ProbeId::generate(),
            type: $type,
        );
        $probe->setPlanet($planet);

        $duration = $this->costConfig->getDurationSeconds($type);
        $probe->setFinishedAt($now->add(new DateInterval(sprintf('PT%dS', $duration))));

        $this->em->persist($probe);
        $this->em->flush();

        return $probe;
    }

    /** Warum der Bau jetzt nicht geht, NULL: er geht. Ändert nichts. */
    public function findBlocker(Planet $planet, ProbeType $type): ?DomainException
    {
        if (!$type->isAvailable()) {
            return new ProbeTypeNotAvailableException($type);
        }
        if (!$planet->hasProbeLab($this->clock->now())) {
            return new MissingProbeLabException($planet->getId());
        }
        foreach ($this->costConfig->getResourceCost($type) as $resourceTypeValue => $required) {
            $resourceType = ResourceType::from($resourceTypeValue);
            $available = $this->getResourceAmount($planet, $resourceType);
            if ($available < $required) {
                return new InsufficientResourcesException($resourceType, $required, $available);
            }
        }

        return null;
    }

    /**
     * @param array<string,int> $cost
     */
    private function debitResources(Planet $planet, array $cost): void
    {
        foreach ($cost as $resourceTypeValue => $amount) {
            $resourceType = ResourceType::from($resourceTypeValue);
            $this->stock->debit($planet, $resourceType, $amount);
        }
    }

    private function getResourceAmount(Planet $planet, ResourceType $type): int
    {
        foreach ($planet->getResources() as $resource) {
            if ($resource->getType() === $type) {
                return $resource->getAmount();
            }
        }

        return 0;
    }
}
