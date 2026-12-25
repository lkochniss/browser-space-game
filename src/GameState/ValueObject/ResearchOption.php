<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-314: Eine Forschung, wie sie gerade angeboten wird.
 */
final readonly class ResearchOption
{
    public function __construct(
        public string $slug,
        public string $name,
        public string $description,
        /** Erforschte Stufe. */
        public int $level,
        /** Sofort starten, `null` auf der höchsten Stufe. */
        public ?ResearchPlan $start,
        /** Vormerken, `null` wenn keine weitere Stufe mehr vorgemerkt werden kann. */
        public ?ResearchPlan $queue,
        /** Warum Starten gerade nicht geht. */
        public ?string $blocker,
        /** Warum Vormerken gerade nicht geht. */
        public ?string $queueBlocker,
        /** Stufe der laufenden Forschung, `null` wenn sie nicht läuft. */
        public ?int $runningLevel,
        /** Restzeit in Sekunden, 0 wenn fällig und noch nicht verbucht, `null` wenn sie nicht läuft. */
        public ?int $remainingSeconds,
        /** @var list<int> vorgemerkte Stufen */
        public array $queuedLevels,
    ) {
    }

    /** Leer, wenn die Forschung fällig ist. */
    public function getRemainingLabel(): ?string
    {
        return $this->remainingSeconds === null ? null : DurationLabel::fromSeconds($this->remainingSeconds);
    }

    /** `running`, `queued`, `max`, `locked` oder `available`. */
    public function getState(): string
    {
        return match (true) {
            $this->runningLevel !== null => 'running',
            $this->queuedLevels !== [] => 'queued',
            $this->start === null => 'max',
            $this->blocker !== null => 'locked',
            default => 'available',
        };
    }
}
