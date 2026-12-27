<?php

declare(strict_types=1);

namespace App\Planet\ValueObject;

use App\Resource\ValueObject\ResourceType;

/**
 * T-320, T-337: Eine Menge, die im Lager ihrer Art nie zugleich liegt, weil es zu klein ist oder die Bevölkerung jeden Tick davon
 * verbraucht. Mehr sammeln hilft nicht, nur ein Depot.
 */
final readonly class StorageTooSmall
{
    public function __construct(
        public ResourceType $resource,
        public int $required,
        /** So viel fasst das leere Lager der Art. */
        public int $storable,
        /** T-337: Verbrauch der Bevölkerung je Tick. */
        public int $consumption = 0,
    ) {
    }

    /** T-337: Die Menge passte hinein, nur der Verbrauch hält den Bestand darunter. */
    public function isDueToConsumption(): bool
    {
        return $this->storable >= $this->required;
    }

    /**
     * Englischer Zusatz für die Meldungen der Exceptions, leer ohne Einträge. Fürs Web übersetzt `RefusalText`.
     *
     * @param list<self> $tooSmall
     */
    public static function describe(array $tooSmall): string
    {
        return implode('', array_map(
            static fn (self $storage): string => sprintf(
                '. Storage too small: %s holds at most %d %s%s, %d needed, expand it with a depot',
                $storage->resource->getStorageKind()->getLabel(),
                $storage->storable,
                $storage->resource->value,
                $storage->isDueToConsumption() ? sprintf(' and the population consumes %d of it every tick', $storage->consumption) : '',
                $storage->required,
            ),
            $tooSmall,
        ));
    }
}
