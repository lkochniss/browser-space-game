<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

use App\Common\ValueObject\Rounding;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

/**
 * T-178 Ship-Cargo (volume-based).
 *
 * Embeddable analog T-177 `Planet`-Storage-API. Items belegen Volume via
 * `ResourceVolumeConfig`. Volume-Cap-Check macht das `Ship`-Aggregate
 * (`cargoVolumeCapacity` lebt dort).
 *
 * - `resources`: Map<ResourceType-value, int> (json column)
 * - `popCount`: Pop-Slot (Volume via `ResourceVolumeConfig::getPopMulti`)
 * - `popOrigins` (T-213): Map<Heimatplanet-ID, int>. Diese Passagiere sind dort noch
 *   gebunden. Der Rest von `popCount` (von Stationen) ist nirgends gebunden.
 */
#[ORM\Embeddable]
class ShipCargo
{
    public function __construct(
        /** @var array<string, int> */
        #[ORM\Column(type: 'json')]
        private array $resources = [],

        #[ORM\Column(name: 'pop_count', type: 'integer')]
        private int $popCount = 0,

        /** @var array<string, int>|null */
        #[ORM\Column(name: 'pop_origins', type: 'json', nullable: true)]
        private ?array $popOrigins = null,
    ) {
    }

    public static function empty(): self
    {
        return new self([], 0);
    }

    public function getResource(ResourceType $type): int
    {
        return $this->resources[$type->value] ?? 0;
    }

    /**
     * @return array<string, int>
     */
    public function getResources(): array
    {
        return $this->resources;
    }

    public function getPopCount(): int
    {
        return $this->popCount;
    }

    /**
     * @return array<string, int> Map<Heimatplanet-ID, Personen>
     */
    public function getPopOrigins(): array
    {
        return $this->popOrigins ?? [];
    }

    public function getTotalUnits(): int
    {
        return array_sum($this->resources) + $this->popCount;
    }

    public function isEmpty(): bool
    {
        return $this->getTotalUnits() === 0;
    }

    /**
     * Live-Sum Items × m³-Multi + Pop × Pop-Multi.
     */
    public function usedVolume(): int
    {
        $volume = 0.0;
        foreach ($this->resources as $resourceVal => $amount) {
            if ($amount <= 0) {
                continue;
            }
            $type = ResourceType::from($resourceVal);
            $volume += $amount * ResourceVolumeConfig::getMultiForResource($type);
        }
        $volume += $this->popCount * ResourceVolumeConfig::getPopMulti();

        return (int) Rounding::ceil($volume);
    }

    public function loadResource(ResourceType $type, int $amount): void
    {
        $this->requirePositive($amount, 'loadResource');
        $current = $this->resources[$type->value] ?? 0;
        $this->resources[$type->value] = $current + $amount;
    }

    public function unloadResource(ResourceType $type, int $amount): void
    {
        $this->requirePositive($amount, 'unloadResource');
        $current = $this->resources[$type->value] ?? 0;
        if ($current < $amount) {
            throw new InvalidArgumentException(sprintf(
                'Cannot unload %d %s: only %d in cargo',
                $amount,
                $type->value,
                $current,
            ));
        }
        $this->resources[$type->value] = $current - $amount;
        if ($this->resources[$type->value] === 0) {
            unset($this->resources[$type->value]);
        }
    }

    /**
     * @param string|null $originId Planet, an dem die Passagiere gebunden sind
     */
    public function loadPop(int $amount, ?string $originId = null): void
    {
        $this->requirePositive($amount, 'loadPop');
        $this->popCount += $amount;
        if ($originId !== null) {
            $this->popOrigins = [
                ...$this->getPopOrigins(),
                $originId => ($this->getPopOrigins()[$originId] ?? 0) + $amount,
            ];
        }
    }

    /**
     * Reihenfolge: Passagiere von $firstOriginId, dann die übrigen gebundenen, zuletzt ungebundene.
     *
     * @return array<string, int> die ausgestiegenen gebundenen Passagiere je Heimatplanet
     */
    public function unloadPop(int $amount, ?string $firstOriginId = null): array
    {
        $this->requirePositive($amount, 'unloadPop');
        if ($amount > $this->popCount) {
            throw new InvalidArgumentException(sprintf(
                'Cannot unload %d pop: only %d in cargo',
                $amount,
                $this->popCount,
            ));
        }
        $this->popCount -= $amount;

        $origins = $this->getPopOrigins();
        $order = array_keys($origins);
        if ($firstOriginId !== null && isset($origins[$firstOriginId])) {
            $order = [$firstOriginId, ...array_diff($order, [$firstOriginId])];
        }
        $left = [];
        foreach ($order as $originId) {
            $taken = min($amount, $origins[$originId]);
            if ($taken === 0) {
                break;
            }
            $left[$originId] = $taken;
            $amount -= $taken;
            $origins[$originId] -= $taken;
        }
        $this->popOrigins = array_filter($origins) ?: null;

        return $left;
    }

    /** T-361: Der Heimatplanet dieser Passagiere ist ausgestorben, sie sind nirgends mehr gebunden. */
    public function forgetPopOrigin(string $originId): void
    {
        $this->popOrigins = array_diff_key($this->getPopOrigins(), [$originId => 0]) ?: null;
    }

    private function requirePositive(int $amount, string $op): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException(sprintf('%s amount must be > 0, got %d', $op, $amount));
        }
    }
}
