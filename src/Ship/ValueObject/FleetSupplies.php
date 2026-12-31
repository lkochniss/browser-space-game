<?php

declare(strict_types=1);

namespace App\Ship\ValueObject;

use App\Fleet\ValueObject\Drives;
use App\Ship\Model\Ship;
use App\Ship\Service\ShipTankService;
use DateTimeImmutable;

/**
 * T-328: Wasser, Nahrung und Sauerstoff einer Flotte: die Tanks aller Schiffe und die Fracht der Transporter.
 * Die einzige Stelle, die beides zusammen rechnet. Regel: jedes Schiff leert erst seinen Tank, den Rest des Verbrauchs deckt die
 * Fracht für alle. In die Tanks umgefüllt wird sie nicht, darum sinkt sie nur um das, was die Tanks nicht decken.
 *
 * Rechnet nur, ändert keine Schiffe: gebucht wird in `StockLedger::burnSupplies()`.
 */
final readonly class FleetSupplies
{
    /**
     * @param list<array<string, int>> $tanks      je Schiff ResourceType-Wert => Menge
     * @param list<int>                $capacities Tankgröße je Schiff
     * @param array<string, int>       $cargo      negativ: was der Flotte fehlt
     * @param list<int>                $work       was je Schiff für die Arbeit am Ziel über `$level` hinaus in den Tank soll
     */
    private function __construct(private array $tanks, private array $capacities, private array $cargo, private array $work)
    {
    }

    /** @param iterable<Ship> $ships */
    public static function of(iterable $ships, Drives $drives): self
    {
        $tanks = [];
        $capacities = [];
        $cargo = [];
        $work = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $cargo[$type->value] = 0;
        }
        foreach ($ships as $ship) {
            $tank = [];
            foreach (Ship::TANK_RESOURCES as $type) {
                $tank[$type->value] = $ship->getSupply($type);
                $cargo[$type->value] += $ship->isTransport() ? $ship->getCargo()->getResource($type) : 0;
            }
            $tanks[] = $tank;
            $capacities[] = $drives->tankTicks($ship->getType());
            $work[] = $ship->getType()->isSalvage() ? ShipTankService::SALVAGE_TICKS : 0;
        }

        return new self($tanks, $capacities, $cargo, $work);
    }

    /**
     * Was ein Verbrauch je Schiff den Transportern aus der Fracht nimmt, der Reihe nach.
     *
     * @param iterable<Ship> $ships
     *
     * @return array<string, array<string, int>> Schiff-ID => ResourceType-Wert => Menge, nur was größer als 0 ist
     */
    public static function cargoUse(iterable $ships, int $supplies): array
    {
        $use = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $gap = 0;
            foreach ($ships as $ship) {
                $gap += max(0, $supplies - $ship->getSupply($type));
            }
            foreach ($ships as $ship) {
                $taken = $ship->isTransport() ? min($gap, $ship->getCargo()->getResource($type)) : 0;
                if ($taken > 0) {
                    $use[(string) $ship->getId()][$type->value] = $taken;
                    $gap -= $taken;
                }
            }
        }

        return $use;
    }

    /** Die Fracht eines Schiffs in der Anzeige: gebucht wird bei der Ankunft, im Flug ist der bisherige Verbrauch schon abgezogen. */
    public static function cargoAt(Ship $ship, DateTimeImmutable $now): ShipCargo
    {
        $fleet = $ship->getFleet();
        if ($fleet?->isInTransit() !== true) {
            return $ship->getCargo();
        }
        $resources = $ship->getCargo()->getResources();
        foreach (self::cargoUse($fleet->getShips(), $fleet->getUsedSupplies($now))[(string) $ship->getId()] ?? [] as $resource => $amount) {
            $resources[$resource] -= $amount;
        }

        return new ShipCargo(array_filter($resources), $ship->getCargo()->getPopCount(), $ship->getCargo()->getPopOrigins());
    }

    /**
     * Tankt: zuerst bekommt jedes Schiff $needed, dann der Reihe nach bis $level (Bergungsschiffe dazu die Arbeit
     * am Ziel), wie `ShipTankService::fillForDeparture()`. Überfüllte Tanks (alte Spielstände) bleiben.
     *
     * @param array<string, int>|null $stock Bestand des Planeten, NULL: unbegrenzt
     */
    public function refuel(?array $stock, int $needed, int $level = PHP_INT_MAX): self
    {
        $tanks = $this->tanks;
        foreach ([$needed, $level] as $round => $goal) {
            foreach ($tanks as $key => $tank) {
                $capacity = $this->capacities[$key];
                $fill = $round === 0 || $goal >= $capacity ? min($capacity, $goal) : min($capacity, $goal + $this->work[$key]);
                foreach ($tank as $resource => $amount) {
                    $room = max(0, $fill - $amount);
                    $taken = $stock === null ? $room : min($room, $stock[$resource] ?? 0);
                    $tanks[$key][$resource] += $taken;
                    if ($stock !== null) {
                        $stock[$resource] = ($stock[$resource] ?? 0) - $taken;
                    }
                }
            }
        }

        return new self($tanks, $this->capacities, $this->cargo, $this->work);
    }

    /** Verbraucht je Schiff so viel, aus dem Tank und dann aus der Fracht. */
    public function fly(int $supplies): self
    {
        $tanks = $this->tanks;
        $cargo = $this->cargo;
        foreach ($tanks as $key => $tank) {
            foreach ($tank as $resource => $amount) {
                $tanks[$key][$resource] = max(0, $amount - $supplies);
                $cargo[$resource] -= max(0, $supplies - $amount);
            }
        }

        return new self($tanks, $this->capacities, $cargo, $this->work);
    }

    /** Hält so viel Fracht je Rohstoff für spätere Etappen zurück. */
    public function withoutCargo(int $kept): self
    {
        return new self($this->tanks, $this->capacities, array_map(static fn (int $amount): int => $amount - $kept, $this->cargo), $this->work);
    }

    /** T-379: Mit genau so viel Fracht je Rohstoff, was an Bord ist, zählt nicht. */
    public function withCargo(int $amount): self
    {
        return new self($this->tanks, $this->capacities, array_map(static fn (): int => $amount, $this->cargo), $this->work);
    }

    /** Vergisst, was fehlt. */
    public function withoutDebt(): self
    {
        return new self($this->tanks, $this->capacities, array_map(static fn (int $amount): int => max(0, $amount), $this->cargo), $this->work);
    }

    /** @return array<string, int> T-332: ResourceType-Wert => wie viel mehr als in $before in allen Tanks zusammen ist, auch 0 */
    public function refueledSince(self $before): array
    {
        $refueled = [];
        foreach (Ship::TANK_RESOURCES as $type) {
            $refueled[$type->value] = array_sum(array_column($this->tanks, $type->value)) - array_sum(array_column($before->tanks, $type->value));
        }

        return $refueled;
    }

    /** @return array<string, int> ResourceType-Wert => fehlende Menge, leer wenn alles reichte */
    public function missing(): array
    {
        return array_map(abs(...), array_filter($this->cargo, static fn (int $amount): bool => $amount < 0));
    }

    public function hasCargo(): bool
    {
        return max($this->cargo) > 0;
    }

    /**
     * @return array<string, int> ResourceType-Wert => wie viel Fracht seit $before verbraucht ist, nur was größer als 0 ist
     */
    public function cargoUsedSince(self $before): array
    {
        $used = [];
        foreach ($before->cargo as $resource => $amount) {
            $used[$resource] = max(0, $amount) - max(0, $this->cargo[$resource]);
        }

        return array_filter($used, static fn (int $amount): bool => $amount > 0);
    }

    /** Ob nirgends weniger ist als in $other, für dieselben Schiffe. */
    public function holdsAtLeast(self $other): bool
    {
        foreach ([$this->cargo, ...$this->tanks] as $key => $amounts) {
            $others = $key === 0 ? $other->cargo : $other->tanks[$key - 1];
            foreach ($amounts as $resource => $amount) {
                if ($amount < $others[$resource]) {
                    return false;
                }
            }
        }

        return true;
    }
}
