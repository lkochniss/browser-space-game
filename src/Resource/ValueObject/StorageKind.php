<?php

declare(strict_types=1);

namespace App\Resource\ValueObject;

/**
 * T-257: Lagerarten eines Planeten. Jeder Rohstoff gehört genau einer Art an
 * (`ResourceType::getStorageKind()`), jede Art hat ihre eigene Grenze.
 */
enum StorageKind: string
{
    case WATER_TANK = 'water_tank';
    case GAS_TANK = 'gas_tank';
    case COLD_STORAGE = 'cold_storage';
    case BULK = 'bulk';
    case WAREHOUSE = 'warehouse';

    /**
     * Grundlager in m³ ohne Gebäude. Schüttgut behält die 5.000 m³ des früheren gemeinsamen
     * Lagers. Das Lagerhaus fasst die teuersten Baukosten der ersten Stufe (Transporter L:
     * 1.000 Eisenbarren = 1.500 m³), damit nichts ohne Depot unbezahlbar ist. Das Kühllager fasst
     * so viel Nahrung wie der Tank Wasser (2.100), sonst passte der Startvorrat nicht hinein (T-305).
     * 2.100 reichen für die Vorräte und den Tank eines Kolonieschiffs zu einer Erdähnlichen, die 2 Schritte entfernt liegt (T-333).
     */
    public function getBaseVolume(): int
    {
        return match ($this) {
            self::WATER_TANK => 2100,
            self::WAREHOUSE => 2000,
            self::COLD_STORAGE => 2520,
            self::GAS_TANK => 1000,
            self::BULK => 5000,
        };
    }

    /**
     * Vorgabe für die Grenze eines Rohstoffs in Prozent dieser Lagerart: teilen sich mehrere
     * die Art, soll keiner sie allein füllen.
     */
    public function getDefaultLimitPercent(): int
    {
        return count($this->getResources()) > 1 ? 25 : 100;
    }

    /** @return list<ResourceType> in Enum-Reihenfolge */
    public function getResources(): array
    {
        return array_values(array_filter(
            ResourceType::cases(),
            fn (ResourceType $type): bool => $type->getStorageKind() === $this,
        ));
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::WATER_TANK => 'Wassertank',
            self::GAS_TANK => 'Gasbehälter',
            self::COLD_STORAGE => 'Kühllager',
            self::BULK => 'Schüttgutlager',
            self::WAREHOUSE => 'Lagerhaus',
        };
    }
}
