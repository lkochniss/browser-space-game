<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;

/** T-349: Aufgabe eines Gouverneurs: so viel von einem Rohstoff soll je Spieltag auf einem anderen eigenen Planeten ankommen. */
final readonly class GovernorTask
{
    /** Ohne Raumhafen am Ziel kommt weniger nie an (`CargoLanding`). */
    public const MIN_PER_DAY = 4;

    public const MAX_PER_DAY = 1_000_000;

    /** @param string $id neu mit jedem Rohstoff und Ziel, daraus entsteht die ID der Route */
    public function __construct(
        public string $id,
        public ResourceType $resource,
        public string $targetPlanetId,
        public int $perDay,
    ) {
    }

    /** NULL, wenn das Ziel dem Spieler nicht mehr gehört. */
    public function targetOf(Player $player): ?Planet
    {
        foreach ($player->getPlanets() as $planet) {
            if ((string) $planet->getId() === $this->targetPlanetId && $planet->isOwnedBy($player)) {
                return $planet;
            }
        }

        return null;
    }

    /** So viel der Tagesmenge kann dort genau ankommen: ohne Raumhafen nur Vielfache von 4. */
    public function reachablePerDay(Planet $target, \DateTimeImmutable $now): int
    {
        $landing = $target->getCargoLanding($now);

        return $landing->accepts($this->resource) ? $landing->landed($this->resource, $landing->wholeLots($landing->cargoFor($this->perDay))) : $this->perDay;
    }

    /** @param array{id: string, resource: string, target: string, per_day: int} $data */
    public static function fromArray(array $data): self
    {
        return new self($data['id'], ResourceType::from($data['resource']), $data['target'], $data['per_day']);
    }

    /** @return array{id: string, resource: string, target: string, per_day: int} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'resource' => $this->resource->value, 'target' => $this->targetPlanetId, 'per_day' => $this->perDay];
    }
}
