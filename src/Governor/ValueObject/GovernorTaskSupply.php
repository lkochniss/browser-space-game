<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

use App\Building\ValueObject\BuildingType;

/** T-349: Was auf einem Planeten fehlt, damit er genug für eine Aufgabe erzeugt. */
final readonly class GovernorTaskSupply
{
    /**
     * @param list<BuildingType>    $lacking  Anlagen, die er bauen oder ausbauen soll, der Einsatz vor der Verarbeitung
     * @param list<GovernorBlocker> $blockers was kein Bau hier behebt
     */
    public function __construct(
        public array $lacking = [],
        public array $blockers = [],
    ) {
    }
}
