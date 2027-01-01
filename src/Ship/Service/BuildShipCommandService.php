<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Crew\Model\Crew;
use App\Crew\Repository\CrewRepository;
use App\Planet\Model\Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Research\Repository\PlayerResearchRepository;
use App\Ship\Exception\InsufficientPopulationException;
use App\Ship\Exception\InsufficientResourcesException;
use App\Ship\Exception\MissingCaptainException;
use App\Ship\Exception\MissingShipyardException;
use App\Ship\Exception\MissingShipyardLevelException;
use App\Ship\Exception\PlanetNotFoundException;
use App\Ship\Exception\ShipClassResearchNotMetException;
use App\Ship\Exception\ShipTypeResearchNotMetException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Stargate\Service\StargateBonuses;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use DomainException;

/**
 * T-012 Build-Service. Mit T-014 refactored: Cost+Duration+Pop pro ShipType
 * via ShipCostConfig.
 *
 * Voraussetzung: Planet hat fertige SHIPYARD (T-011) auf Level >= 1.
 * Wallclock-Bauzeit analog T-062.
 */
readonly class BuildShipCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlanetRepository $planetRepository,
        private ShipCostConfig $costConfig,
        private ShipCargoVolumeConfig $cargoVolumeConfig,
        private ClockInterface $clock,
        private PlayerResearchRepository $playerResearchRepository,
        private ShipBlueprintRegistry $blueprintRegistry,
        private CrewRepository $crewRepository,
        private StockLedger $stock,
        private StargateBonuses $stargate,
    ) {
    }

    public function __invoke(
        PlanetId $planetId,
        ShipType $type = ShipType::GENERIC,
        ?ShipClass $shipClass = null,
    ): Ship {
        $planet = $this->planetRepository->find($planetId);
        if ($planet === null) {
            throw new PlanetNotFoundException($planetId);
        }

        $now = $this->clock->now();

        if ($shipClass !== null) {
            $this->assertShipyard($planet, $now);

            return $this->buildCombatShip($planet, $shipClass, $now);
        }

        $this->assertBuildable($planet, $type, $now);
        $resourceCost = $this->costConfig->getResourceCost($type);
        $popCost = $this->costConfig->getPopulationCost($type);

        $this->debitResources($planet, $resourceCost);
        $this->stock->bindPopulation($planet, $popCost);

        $ship = new Ship(
            id: ShipId::generate(),
            type: $type,
            populationAssigned: $popCost,
            cargoVolumeCapacity: $this->stargate->cargoVolume($planet->getPlayer(), $type),
        );
        $ship->setPlanet($planet);

        $duration = $this->costConfig->getDurationSeconds($type);
        $ship->setFinishedAt($now->add(new DateInterval(sprintf('PT%dS', $duration))));

        // T-096: Lifetime-Counter (Build = neues Schiff; Replace/Upgrade gibt's nicht).
        $owner = $planet->getPlayer();
        if ($owner !== null) {
            $owner->recordShipBuilt();
        }

        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /**
     * T-315: Warum sich dieses Schiff gerade nicht bauen lässt, mit denselben Prüfungen wie der Bau. Ändert nichts.
     */
    public function findBlocker(Planet $planet, ShipType|ShipClass $type): ?DomainException
    {
        $now = $this->clock->now();
        try {
            if ($type instanceof ShipClass) {
                $this->assertShipyard($planet, $now);
                $this->assertCombatShipBuildable($planet, $type, $now);
            } else {
                $this->assertBuildable($planet, $type, $now);
            }
        } catch (DomainException $e) {
            return $e;
        }

        return null;
    }

    private function assertBuildable(Planet $planet, ShipType $type, DateTimeImmutable $now): void
    {
        $this->assertShipyard($planet, $now);
        $slug = $type->getRequiredResearchSlug();
        if ($slug !== null && $this->researchLevel($planet, $slug) < 1) {
            throw new ShipTypeResearchNotMetException($type, $slug);
        }
        $this->checkResources($planet, $this->costConfig->getResourceCost($type));
        $this->checkPopulation($planet, $this->costConfig->getPopulationCost($type));
    }

    private function researchLevel(Planet $planet, string $slug): int
    {
        $owner = $planet->getPlayer();

        return $owner === null ? 0 : $this->playerResearchRepository->findOneByPlayerAndSlug($owner, $slug)?->getLevel() ?? 0;
    }

    private function assertShipyard(Planet $planet, DateTimeImmutable $now): void
    {
        if (!$planet->hasShipyard($now)) {
            throw new MissingShipyardException($planet->getId());
        }
    }

    /**
     * T-102: Shipyard-Level + Mark-Research (Q5) + Captain-Availability (Q2) zusätzlich zu Resources + Pop.
     *
     * @return Crew|null der freie Captain für das neue Schiff
     */
    private function assertCombatShipBuildable(Planet $planet, ShipClass $shipClass, DateTimeImmutable $now): ?Crew
    {
        $shipyardLevel = $planet->getShipyardLevel($now);
        $requiredShipyardLevel = $shipClass->getRequiredShipyardLevel();
        if ($shipyardLevel < $requiredShipyardLevel) {
            throw new MissingShipyardLevelException($shipClass, $requiredShipyardLevel, $shipyardLevel);
        }

        $owner = $planet->getPlayer();
        $markSlug = $shipClass->getRequiredResearchSlug();
        if ($markSlug !== null && $this->researchLevel($planet, $markSlug) < 1) {
            throw new ShipClassResearchNotMetException($shipClass, $markSlug);
        }

        // T-104a Captain-Gate: alle Combat-Klassen brauchen einen IDLE-Captain.
        $captain = null;
        if ($shipClass->requiresCaptain()) {
            $captain = $owner === null ? null : $this->crewRepository->findIdleCaptain($owner);
            if ($captain === null) {
                throw new MissingCaptainException($shipClass);
            }
        }

        $bp = $this->blueprintRegistry->get($shipClass);

        $this->checkResources($planet, $bp->buildCost);
        $this->checkPopulation($planet, $bp->populationCost);

        return $captain;
    }

    /** T-102 Combat-Schiff-Bau via Blueprint-Registry. */
    private function buildCombatShip(
        Planet $planet,
        ShipClass $shipClass,
        DateTimeImmutable $now,
    ): Ship {
        $captain = $this->assertCombatShipBuildable($planet, $shipClass, $now);
        $owner = $planet->getPlayer();
        $bp = $this->blueprintRegistry->get($shipClass);

        $this->debitResources($planet, $bp->buildCost);
        $this->stock->bindPopulation($planet, $bp->populationCost);

        $ship = new Ship(
            id: ShipId::generate(),
            type: ShipType::GENERIC,
            populationAssigned: $bp->populationCost,
            cargoVolumeCapacity: $this->cargoVolumeConfig->getCargoVolume(ShipType::GENERIC, $shipClass),
        );
        $ship->setShipClass($shipClass);
        $ship->setPlanet($planet);

        $ship->setFinishedAt($now->add(new DateInterval(sprintf('PT%dS', $bp->buildDurationSeconds))));
        // T-238: Schon beim Bau gebunden, sonst reicht ein Captain für beliebig viele Kampfschiffe.
        $captain?->assignToShip($ship);

        if ($owner !== null) {
            $owner->recordShipBuilt();
        }

        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    /**
     * @param array<string,int> $cost
     */
    private function checkResources(Planet $planet, array $cost): void
    {
        foreach ($cost as $resourceTypeValue => $required) {
            $resourceType = ResourceType::from($resourceTypeValue);
            $available = $this->getResourceAmount($planet, $resourceType);
            if ($available < $required) {
                throw new InsufficientResourcesException($resourceType, $required, $available);
            }
        }
    }

    private function checkPopulation(Planet $planet, int $required): void
    {
        $free = $planet->getPopulation()->getFree();
        if ($free < $required) {
            throw new InsufficientPopulationException($required, $free);
        }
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
