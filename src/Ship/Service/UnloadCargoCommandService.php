<?php

declare(strict_types=1);

namespace App\Ship\Service;

use App\Common\Interface\ClockInterface;
use App\Planet\Service\ColonyRuinService;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Exception\InsufficientCargoException;
use App\Ship\Exception\ShipNotDockedException;
use App\Ship\Exception\ShipNotFoundException;
use App\Ship\Exception\ShipNotReadyException;
use App\Ship\Exception\SpaceportRequiredException;
use App\Ship\Exception\UnloadNotAtOwnPlanetException;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipId;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-015 Cargo-Unload.
 *
 * Lädt Resources + Pop vom Schiff am dockedAt-Planet aus. Hard-Reject wenn
 * Cargo-Inhalt nicht reicht. Auf einem Planeten verfällt, was nicht ins Lager passt;
 * Passagiere ohne Platz bleiben an Bord (T-213).
 * T-335: Planeten müssen dem Besitzer des Schiffs gehören, sonst ließe sich der Vorrat für den Heimweg abladen.
 * T-361: Ausnahme: Steigen Passagiere an einer Ruine aus, besiedeln sie sie neu, sie gehört dann dem Besitzer des Schiffs.
 * T-331: Ohne Raumhafen landen nur Grundstoffe, mit Verlust (`CargoLanding`).
 */
readonly class UnloadCargoCommandService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ShipRepository $shipRepository,
        private ClockInterface $clock,
        private StockLedger $stock,
        private ColonyRuinService $ruins,
    ) {
    }

    /**
     * @param array<string, int> $resources
     */
    public function __invoke(ShipId $shipId, array $resources, int $popCount): Ship
    {
        $ship = $this->shipRepository->find($shipId);
        if ($ship === null) {
            throw new ShipNotFoundException($shipId);
        }

        $now = $this->clock->now();
        if (!$ship->isReady($now)) {
            throw new ShipNotReadyException($shipId);
        }

        $planet = $ship->getPlanet();
        $station = $ship->getStation();
        if ($planet === null && $station === null) {
            throw new ShipNotDockedException($shipId);
        }
        $owner = $ship->getOwner() ?? $planet?->getPlayer();
        $resettles = $popCount > 0 && $owner !== null && $planet?->isRuin() === true;
        if ($resettles) {
            $this->ruins->assertMayResettle($owner, $planet);
        } elseif ($planet !== null && ($owner === null || !$planet->isOwnedBy($owner))) {
            throw new UnloadNotAtOwnPlanetException($shipId);
        }

        // Validierung: genug Cargo vorhanden
        $cargo = $ship->getCargo();
        foreach ($resources as $resourceTypeValue => $amount) {
            if ($amount <= 0) {
                continue;
            }
            $type = ResourceType::from($resourceTypeValue);
            $inCargo = $cargo->getResource($type);
            if ($inCargo < $amount) {
                throw new InsufficientCargoException($shipId, $type->value, $amount, $inCargo);
            }
        }
        if ($popCount > 0 && $cargo->getPopCount() < $popCount) {
            throw new InsufficientCargoException($shipId, 'pop', $popCount, $cargo->getPopCount());
        }

        if ($station !== null) {
            // T-015b/T-015c: Target = Station. Resources in station.storage,
            // Pop in station.populationOnStation (Cap-Check = T-023b Folge).
            $needed = array_sum(array_filter($resources, static fn (int $amount): bool => $amount > 0));
            if ($needed > $station->getStorageFreeUnits()) {
                throw new \App\Ship\Exception\CargoCapacityExceededException(
                    $shipId,
                    $needed,
                    $station->getStorageFreeUnits(),
                );
            }
            foreach ($resources as $resourceTypeValue => $amount) {
                if ($amount <= 0) {
                    continue;
                }
                $type = ResourceType::from($resourceTypeValue);
                $this->stock->unloadToStation($ship, $station, $type, $amount);
            }
            if ($popCount > 0) {
                $this->stock->unloadPopulationToStation($ship, $station, $popCount);
            }
            $this->em->flush();

            return $ship;
        }

        // Target = Planet (T-015 default-Pfad)
        $landing = $planet->getCargoLanding($now);
        foreach ($resources as $resourceTypeValue => $amount) {
            $type = ResourceType::from($resourceTypeValue);
            if ($amount > 0 && !$landing->accepts($type)) {
                throw new SpaceportRequiredException($type);
            }
        }

        // Mutationen
        if ($resettles) {
            $this->ruins->settle($owner, $planet);
        }
        foreach ($resources as $resourceTypeValue => $amount) {
            if ($amount <= 0) {
                continue;
            }
            $type = ResourceType::from($resourceTypeValue);
            $this->stock->unloadToPlanet($ship, $planet, $type, $amount, $now);
        }

        if ($popCount > 0) {
            // Wer keinen Platz findet, bleibt an Bord.
            $this->stock->unloadPopulationToPlanet($ship, $planet, $popCount);
        }

        $this->em->flush();

        return $ship;
    }
}
