<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Planet\ValueObject\CargoLanding;
use App\Resource\ValueObject\ResourceType;

/**
 * T-315: Schiffe und Schiffbau eines eigenen Planeten.
 */
final readonly class PlanetShips
{
    /**
     * @param list<ShipStatus> $ships
     * @param list<ShipOption> $options
     * @param array<string, int> $stock    Bestand, ResourceType-Wert => Menge
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $ships,
        public array $options,
        public array $stock,
        public CargoLanding $landing,
        public int $freePopulation = 0,
    ) {
    }

    /**
     * T-327: Rohstoffe, die auf dem Planeten oder an Bord liegen.
     *
     * @return list<CargoItem>
     */
    public function cargoChoices(ShipStatus $ship): array
    {
        $onBoard = [];
        foreach ($ship->cargo as $item) {
            $onBoard[$item->resource->value] = $item->onBoard;
        }

        $choices = [];
        foreach (ResourceType::cases() as $resource) {
            $board = $onBoard[$resource->value] ?? 0;
            $planet = $this->stock[$resource->value] ?? 0;
            if ($board > 0 || $planet > 0) {
                $choices[] = new CargoItem(
                    $resource,
                    $board,
                    $planet,
                    $this->landing->accepts($resource) ? $this->landing->landed($resource, $board) : null,
                );
            }
        }

        return $choices;
    }

    /** Ob es Schiffe für eine neue Flotte gibt. */
    public function hasFreeShips(): bool
    {
        return array_filter($this->ships, static fn (ShipStatus $ship): bool => $ship->isFree()) !== [];
    }
}
