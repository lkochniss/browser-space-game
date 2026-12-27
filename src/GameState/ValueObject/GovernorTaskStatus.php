<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-349: Die Aufgabe eines Gouverneurs für die Anzeige, alle Texte fertig. */
final readonly class GovernorTaskStatus
{
    /**
     * @param string       $resource  ResourceType-Wert
     * @param string       $target    Name des Zielplaneten
     * @param int          $today     am laufenden Spieltag angekommen
     * @param int          $yesterday am Spieltag davor angekommen
     * @param bool         $isReached heute oder gestern so viel, wie von der Menge ankommen kann
     * @param list<string> $reasons   warum das Ziel verfehlt wird, das Wichtigste zuerst
     */
    public function __construct(
        public string $resource,
        public string $resourceLabel,
        public string $targetId,
        public string $target,
        public int $perDay,
        public int $today,
        public int $yesterday,
        public bool $isReached,
        public array $reasons,
    ) {
    }
}
