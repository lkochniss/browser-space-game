<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-348: Der Gouverneur eines Planeten für die Anzeige, alle Texte fertig. */
final readonly class GovernorStatus
{
    /**
     * @param string|null                        $running  sein laufender Bau, z. B. "Agrarkuppel Stufe 2"
     * @param list<array{at: string, text: string}> $report   das Neueste zuerst
     * @param list<string>                       $blockers was ihn aufhält, das Wichtigste zuerst
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $running,
        public ?int $remainingSeconds,
        public array $report,
        public array $blockers,
    ) {
    }

    public function getRemainingLabel(): string
    {
        return DurationLabel::fromSeconds($this->remainingSeconds ?? 0);
    }
}
