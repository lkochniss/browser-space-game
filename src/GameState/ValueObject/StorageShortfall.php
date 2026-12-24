<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;

/**
 * T-263: Ein Rohstoff, dessen Kosten über der Lagergrenze liegen.
 */
final readonly class StorageShortfall
{
    public function __construct(
        public ResourceType $resource,
        public StorageKind $kind,
        public int $required,
        public int $limit,
        /** true: 100 % der Lagerart fassen die Kosten. false: die Lagerart ist zu klein. */
        public bool $raiseLimitSuffices,
    ) {
    }

    /** T-263, T-200: Was zu tun ist. Gleicher Text in Konsole und Web. */
    public function hint(string $resourceName): string
    {
        return sprintf(
            'Lagerplatz fehlt: %s kostet %d, die Grenze ist %d. %s',
            $resourceName,
            $this->required,
            $this->limit,
            $this->raiseLimitSuffices
                ? 'Grenze anheben (Lagergrenzen).'
                : sprintf('Depot der Art %s ausbauen.', $this->kind->getLabel()),
        );
    }
}
