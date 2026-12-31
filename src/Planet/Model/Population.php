<?php

declare(strict_types=1);

namespace App\Planet\Model;

use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;

#[ORM\Embeddable]
class Population
{
    public function __construct(
        #[ORM\Column(name: 'total', type: 'integer')]
        private int $total,

        /** T-345: die besetzten Stellen. Hunger lässt sie stehen, deshalb dürfen es mehr sein als Einwohner. */
        #[ORM\Column(name: 'assigned', type: 'integer')]
        private int $assigned,

        #[ORM\Column(name: 'cap', type: 'integer')]
        private int $cap,
    ) {
        $this->validateInvariants();
    }

    public static function empty(int $cap = 100): self
    {
        return new self(total: 0, assigned: 0, cap: $cap);
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    /** Einwohner, die gerade eine Stelle haben. */
    public function getAssigned(): int
    {
        return min($this->assigned, $this->total);
    }

    /** T-345: Alle gebundenen Stellen, auch die nach einem Hunger unbesetzten. */
    public function getPositions(): int
    {
        return $this->assigned;
    }

    public function getCap(): int
    {
        return $this->cap;
    }

    /** T-345: Nach einem Hunger sind mehr Stellen gebunden als Einwohner da. */
    public function isStarved(): bool
    {
        return $this->assigned > $this->total;
    }

    public function getFree(): int
    {
        return max(0, $this->total - $this->assigned);
    }

    /** @param bool $keepsAlive T-345: Für Strom und Versorger darf eine verhungerte Kolonie Stellen ohne freie Einwohner binden. */
    public function assign(int $amount, bool $keepsAlive = false): void
    {
        $this->requireNonNegative($amount, 'assign');
        if ($amount > $this->getFree() && !($keepsAlive && $this->isStarved())) {
            throw new InvalidArgumentException(
                sprintf('Cannot assign %d: only %d free', $amount, $this->getFree())
            );
        }
        $this->assigned += $amount;
    }

    public function release(int $amount): void
    {
        $this->requireNonNegative($amount, 'release');
        if ($amount > $this->assigned) {
            throw new InvalidArgumentException(
                sprintf('Cannot release %d: only %d assigned', $amount, $this->assigned)
            );
        }
        $this->assigned -= $amount;
    }

    public function grow(int $amount): void
    {
        $this->requireNonNegative($amount, 'grow');
        // Above a lowered cap growth stops, it never shrinks the population.
        $this->total = max($this->total, min($this->total + $amount, $this->cap));
    }

    /**
     * Kills population. T-345: die Stellen bleiben, Zuwachs besetzt sie zuerst, erst danach ist wieder jemand frei.
     * Ein ausgestorbener Planet vergisst sie: neue Siedler der Heimat sind alle frei und können bauen, was fehlt. Eine Kolonie
     * bekommt die ihrer Gebäude bei der Neubesiedlung zurück (`restorePositions()`).
     */
    public function kill(int $amount): void
    {
        $this->requireNonNegative($amount, 'kill');

        $this->total -= min($amount, $this->total);
        if ($this->total === 0) {
            $this->assigned = 0;
        }
    }

    /**
     * T-361: Neubesiedlung einer Ruine, vor den ersten Siedlern: ihre Gebäude brauchen wieder ihre Arbeiter, wie nach einem Hunger.
     */
    public function restorePositions(int $positions): void
    {
        $this->requireNonNegative($positions, 'restorePositions');
        $this->assigned = $positions;
    }

    /**
     * Lowering the cap (e.g. while a HUB or HQ is being upgraded) keeps the existing
     * population, so `total` may exceed `cap` afterwards.
     */
    public function setCap(int $cap): void
    {
        $this->requireNonNegative($cap, 'setCap');
        $this->cap = $cap;
    }

    private function validateInvariants(): void
    {
        if ($this->total < 0 || $this->assigned < 0 || $this->cap < 0) {
            throw new InvalidArgumentException('total/assigned/cap must be >= 0');
        }
        if ($this->assigned > $this->total) {
            throw new InvalidArgumentException(
                sprintf('assigned (%d) cannot exceed total (%d)', $this->assigned, $this->total)
            );
        }
        if ($this->total > $this->cap) {
            throw new InvalidArgumentException(
                sprintf('total (%d) cannot exceed cap (%d)', $this->total, $this->cap)
            );
        }
    }

    private function requireNonNegative(int $amount, string $op): void
    {
        if ($amount < 0) {
            throw new InvalidArgumentException(sprintf('%s amount must be >= 0, got %d', $op, $amount));
        }
    }
}
