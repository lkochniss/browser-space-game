<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/**
 * T-204: Ein Asteroiden- oder Trümmerfeld, in dem noch etwas liegt.
 */
final readonly class SalvageField
{
    /** @param array<string, array{label: string, amount: int}> $contents ResourceType-Wert => Name und Menge */
    public function __construct(
        public string $id,
        public string $label,
        public array $contents,
    ) {
    }
}
