<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\ShipOption;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Service\BuildShipCommandService;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\Service\ShipCargoVolumeConfig;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\Stargate\Service\StargateBonuses;

/**
 * T-315: Kosten, Bauzeit und Sperrgrund je Schiffstyp. Werte und Regeln kommen aus den Schiffs-Services. Nur lesend.
 */
readonly class ShipOptionService
{
    public function __construct(
        private BuildShipCommandService $buildService,
        private ShipCostConfig $costConfig,
        private StargateBonuses $stargate,
        private StorageShortfallService $shortfalls,
        private RefusalText $refusals,
        private ClockInterface $clock,
        private ShipBlueprintRegistry $blueprints,
        private ShipCargoVolumeConfig $cargoVolumes,
    ) {
    }

    /** @return list<ShipOption> */
    public function forPlanet(Planet $planet): array
    {
        $options = [];
        foreach ([...ShipType::cases(), ...ShipClass::cases()] as $type) {
            $blocker = $this->buildService->findBlocker($planet, $type);
            $resources = [];
            $blueprint = $type instanceof ShipClass ? $this->blueprints->get($type) : null;
            foreach ($this->costOf($type) as $value => $amount) {
                $resources[] = ['resource' => ResourceType::from($value), 'amount' => $amount];
            }
            $options[] = new ShipOption(
                $type,
                $resources,
                $blueprint?->populationCost ?? $this->costConfig->getPopulationCost($type),
                $blueprint?->buildDurationSeconds ?? $this->costConfig->getDurationSeconds($type),
                $type instanceof ShipClass ? $this->cargoVolumes->getCargoVolume(ShipType::GENERIC, $type) : $this->stargate->cargoVolume($planet->getPlayer(), $type),
                $blocker === null ? null : $this->refusals->for($blocker),
                $this->storageHints($planet, $type),
            );
        }

        return $options;
    }

    /**
     * Hinweise, wenn die Kosten an der Lagergrenze scheitern.
     *
     * @return list<string>
     */
    public function storageHints(Planet $planet, ShipType|ShipClass $type): array
    {
        return array_map(
            static fn ($shortfall): string => $shortfall->hint($shortfall->resource->getLabel()),
            $this->shortfalls->find([$planet], $this->costOf($type), $this->clock->now(), onlyMissing: true),
        );
    }

    /** @return array<string, int> */
    public function costOf(ShipType|ShipClass $type): array
    {
        return $type instanceof ShipClass ? $this->blueprints->get($type)->buildCost : $this->costConfig->getResourceCost($type);
    }
}
