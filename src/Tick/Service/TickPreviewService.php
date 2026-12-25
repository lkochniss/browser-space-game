<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Common\Service\Randomizer;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ProductionPause;
use App\Resource\ValueObject\ResourceType;
use App\Tick\Engine\TickEngine;
use App\Tick\ValueObject\PlanetTickPreview;
use App\Tick\ValueObject\WorldTickState;
use DateTimeImmutable;

/**
 * T-310: Lässt den nächsten Tick mit der echten TickEngine auf Kopien der Planeten laufen und
 * vergleicht die Bestände. Keine eigene Rechenregel, nichts wird geändert oder gespeichert.
 *
 * Aufträge in Echtzeit (Flug, Forschung), die bis dahin fertig werden, zählen noch nicht mit.
 */
readonly class TickPreviewService
{
    public function __construct(
        private TickEngine $tickEngine,
        private WorldTickStore $store,
        private StockLedger $stock,
        private Randomizer $randomizer,
    ) {
    }

    /** @return array<string, PlanetTickPreview> Planet-ID => Vorschau */
    public function preview(Player $player, DateTimeImmutable $now): array
    {
        $interval = $this->tickEngine->getIntervalSeconds();
        // Ohne laufende Zählung beginnt sie beim ersten Vorspulen, also jetzt.
        $state = $this->store->find() ?? new WorldTickState($now->getTimestamp(), 0, '');
        // Der erste Tick nach jetzt, auch wenn ältere noch offen sind: die Seite zeigt Gebäude und Lager von jetzt.
        $tick = $state->lastDueTick($now->getTimestamp(), $interval) + 1;
        $at = $state->timeOf($tick, $interval, $now);

        $planets = $player->getPlanets()->toArray();
        $copies = array_map(static fn (Planet $planet): Planet => $planet->detachedCopy(), $planets);

        $this->randomizer->useSeed($state->seedFor($tick));
        try {
            $pauses = $this->stock->trial(fn () => $this->tickEngine->processPlanets($copies, $at));
        } finally {
            $this->randomizer->useSeed(null);
        }

        $previews = [];
        foreach ($planets as $key => $planet) {
            $id = (string) $planet->getId();
            $previews[$id] = $this->compare($planet, $copies[$key], $pauses[$id] ?? [], $at);
        }

        return $previews;
    }

    /** @param array<string, ProductionPause> $pauses */
    private function compare(Planet $before, Planet $after, array $pauses, DateTimeImmutable $at): PlanetTickPreview
    {
        $changes = [];
        foreach (ResourceType::cases() as $type) {
            $change = $after->getResourceAmount($type) - $before->getResourceAmount($type);
            $changes[$type->value] = $change;
            // Auch ohne Erzeuger: am Anschlag käme nichts dazu.
            if ($change === 0 && !isset($pauses[$type->value]) && $after->maxProducibleQuantity($type, 1, $at) === 0) {
                $pauses[$type->value] = $after->getProductionPause($type, $at);
            }
        }

        return new PlanetTickPreview($changes, $pauses);
    }
}
