<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-074: Ein Piratennest in einem erkundeten System. */
final readonly class NestStatus
{
    /**
     * @param int|null              $returnsIn Sekunden bis zur Rückkehr, NULL solange das Nest steht
     * @param array<string, string> $fleets    Flotten, die jetzt angreifen können, ID => Name
     * @param string|null           $blocker   warum gerade keine angreifen kann
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $strength,
        public int $hull,
        public int $damage,
        public ?int $returnsIn,
        public array $fleets,
        public ?string $blocker,
    ) {
    }

    public function isStanding(): bool
    {
        return $this->returnsIn === null;
    }

    public function getReturnsInLabel(): string
    {
        return DurationLabel::fromSeconds($this->returnsIn ?? 0);
    }

    public function describe(): string
    {
        return sprintf('%s, Hülle %d, Schaden %d je Runde', $this->strength, $this->hull, $this->damage);
    }
}
