<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;
use App\Stargate\ValueObject\StargateStageState;

/** T-279: Eine Stufe des Sternentors für Web und Konsole. */
final readonly class StargateStageView
{
    /**
     * @param list<array{resource: ResourceType, amount: int, delivered: int, forecast: string|null}> $goods T-386: forecast nur
     *        bei der laufenden oder pausierten Stufe und noch offenen Gütern
     * @param string|null                                                      $blocker warum sie sich nicht beginnen lässt, nur bei LOCKED
     */
    public function __construct(
        public int $number,
        public string $name,
        public array $goods,
        public string $reward,
        public StargateStageState $state,
        public ?string $blocker,
    ) {
    }

    public function canStart(): bool
    {
        return $this->state === StargateStageState::AVAILABLE;
    }

    public function canPause(): bool
    {
        return $this->state === StargateStageState::RUNNING;
    }

    public function canResume(): bool
    {
        return $this->state === StargateStageState::PAUSED;
    }
}
