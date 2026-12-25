<?php

declare(strict_types=1);

namespace App\Research\ValueObject;

use DomainException;

/**
 * T-303: Ein Eintrag der Warteschlange für die Anzeige.
 */
final readonly class ResearchQueueItem
{
    /**
     * @param string|null          $blocker Grund, warum der erste Eintrag wartet, obwohl nichts läuft
     * @param DomainException|null $cause   T-324: derselbe Grund mit seinen Daten
     */
    public function __construct(
        public ResearchId $id,
        public string $nodeSlug,
        public int $targetLevel,
        public ?string $blocker,
        public ?DomainException $cause = null,
    ) {
    }
}
