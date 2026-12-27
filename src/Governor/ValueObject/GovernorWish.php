<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348: Etwas, das der Kolonie fehlt, mit den Bauten, die es beheben, der liebste zuerst. */
final readonly class GovernorWish
{
    /**
     * @param non-empty-list<GovernorProject> $projects
     * @param bool                            $forTask  T-349: dient seiner Aufgabe, dafür darf er alles über dem Nötigen ausgeben
     */
    public function __construct(
        public GovernorNeed $need,
        public array $projects,
        public bool $forTask = false,
    ) {
    }
}
