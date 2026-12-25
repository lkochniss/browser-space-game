<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\GameState\ValueObject\ShipOption;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Service\BuildShipCommandService;
use App\Ship\Service\ShipCargoVolumeConfig;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\ShipType;

/**
 * T-315: Kosten, Bauzeit und Sperrgrund je Schiffstyp. Werte und Regeln kommen aus den Schiffs-Services. Nur lesend.
 */
readonly class ShipOptionService
{
    public function __construct(
        private BuildShipCommandService $buildService,
        private ShipCostConfig $costConfig,
        private ShipCargoVolumeConfig $cargoVolumeConfig,
        private StorageShortfallService $shortfalls,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    /** @return list<ShipOption> */
    public function forPlanet(Planet $planet): array
    {
        $options = [];
        foreach (ShipType::cases() as $type) {
            $blocker = $this->buildService->findBlocker($planet, $type);
            $resources = [];
            foreach ($this->costConfig->getResourceCost($type) as $value => $amount) {
                $resources[] = ['resource' => ResourceType::from($value), 'amount' => $amount];
            }
            $options[] = new ShipOption(
                $type,
                $resources,
                $this->costConfig->getPopulationCost($type),
                $this->costConfig->getDurationSeconds($type),
                $this->cargoVolumeConfig->getCargoVolume($type),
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
    public function storageHints(Planet $planet, ShipType $type): array
    {
        return array_map(
            static fn ($shortfall): string => $shortfall->hint($shortfall->resource->getLabel()),
            $this->shortfalls->find([$planet], $this->costConfig->getResourceCost($type), $this->clock->now(), onlyMissing: true),
        );
    }
}
