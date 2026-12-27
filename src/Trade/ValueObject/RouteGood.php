<?php

declare(strict_types=1);

namespace App\Trade\ValueObject;

use App\Resource\ValueObject\ResourceType;

/** T-341: Eine Ware in einer Richtung einer Handelsroute: bis wohin sie das Ziel auffüllt und was am Startplaneten bleibt. */
final readonly class RouteGood
{
    /** @param int|null $reserve Mindestbestand am Startplaneten der Richtung. NULL nur beim Anlegen: dann gilt die Vorgabe */
    public function __construct(
        public ResourceType $resource,
        public int $target,
        public ?int $reserve = null,
    ) {
    }

    public function withReserve(int $reserve): self
    {
        return new self($this->resource, $this->target, $reserve);
    }

    /** @param array{resource: string, target: int, reserve: int} $data */
    public static function fromArray(array $data): self
    {
        return new self(ResourceType::from($data['resource']), $data['target'], $data['reserve']);
    }

    /** @return array{resource: string, target: int, reserve: int} */
    public function toArray(): array
    {
        return ['resource' => $this->resource->value, 'target' => $this->target, 'reserve' => $this->reserve ?? 0];
    }
}
