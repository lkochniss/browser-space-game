<?php

declare(strict_types=1);

namespace App\Planet\Exception;

use DomainException;

/** T-357: Die Anteile im Schüttgutlager sind ganze Prozente von 0 bis 100 für Schüttgut-Stoffe, zusammen genau 100. */
final class InvalidBulkSharesException extends DomainException
{
    /** @param int|null $sum gesetzt, wenn nur die Summe falsch ist */
    private function __construct(string $message, public readonly ?int $sum)
    {
        parent::__construct($message);
    }

    public static function forSum(int $sum): self
    {
        return new self(sprintf('Bulk shares must add up to 100, got %d', $sum), $sum);
    }

    public static function forEntry(string $resource, string|int $percent): self
    {
        return new self(sprintf('Invalid bulk share "%s" for "%s"', $percent, $resource), null);
    }
}
