<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348: Was ein Gouverneur als Nächstes baut und was ihn bei Wichtigerem aufhält. */
final readonly class GovernorPlan
{
    /**
     * @param list<GovernorBlocker> $blockers
     * @param array<string, int>    $missing  ResourceType-Wert => Bestand, auf den er wartet
     * @param list<GovernorBlocker> $taskBlockers T-349: was seine Aufgabe aufhält
     * @param array<string, int>    $reserved T-349: ResourceType-Wert => Bestand, der für Überleben und Aufgabe hier bleibt
     */
    public function __construct(
        public array $blockers = [],
        public array $missing = [],
        public ?GovernorNeed $need = null,
        public ?GovernorProject $project = null,
        public array $taskBlockers = [],
        public array $reserved = [],
    ) {
    }

    /** Ihm fehlt etwas für Strom oder Versorger: dieser Planet braucht Hilfe vor allen anderen. */
    public function isSurvivalBlocked(): bool
    {
        foreach ($this->blockers as $blocker) {
            if ($blocker->need->isSurvival()) {
                return true;
            }
        }

        return false;
    }
}
