<?php

declare(strict_types=1);

namespace App\Stargate\Service;

use App\Resource\ValueObject\ResourceType;
use App\Stargate\ValueObject\StargateReward;
use App\Stargate\ValueObject\StargateStage;

/** T-279: Die einzige Stelle mit Mengen und Belohnungen des Sternentors. Die Stufen stehen in Baureihenfolge. */
class StargateStageConfig
{
    /** @var array<int, StargateStage> Nummer => Stufe */
    private array $stages = [];

    public function __construct()
    {
        $stages = [
            new StargateStage(1, 'Fundament', [ResourceType::STEEL->value => 1000], StargateReward::PLANET_SLOTS, 1, requiredPlanets: 2),
            new StargateStage(2, 'Rahmen', [ResourceType::HULL_PLATE->value => 200], StargateReward::CARGO_VOLUME, 25),
            new StargateStage(3, 'Energiekern', [ResourceType::SHIELD_MODULE->value => 150], StargateReward::FLIGHT_TIME, 20),
            // T-370
            new StargateStage(4, 'Aktivierung', [
                ResourceType::HULL_PLATE->value => 200,
                ResourceType::SHIELD_MODULE->value => 150,
                ResourceType::TITANIUM_BAR->value => 300,
            ], StargateReward::OUTER_CLUSTER, 3),
        ];
        foreach ($stages as $stage) {
            $this->stages[$stage->number] = $stage;
        }
    }

    public function find(int $number): ?StargateStage
    {
        return $this->stages[$number] ?? null;
    }

    /** @return list<StargateStage> */
    public function all(): array
    {
        return array_values($this->stages);
    }
}
