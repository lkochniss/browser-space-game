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
use App\Tick\Processor\StargateProcessor;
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
        return $this->simulate($player->getPlanets()->toArray(), $now);
    }

    /**
     * T-386: Netto-Zuwachs der Güter im nächsten Tick, wenn das Sternentor die Heimat vorher leer genommen hat und in
     * diesem Lauf selbst nichts nimmt.
     *
     * @param array<string, int> $missing ResourceType-Wert => Menge, die dem Sternentor noch fehlt
     *
     * @return array<string, int> ResourceType-Wert => Zuwachs, nie negativ
     */
    public function inflow(Planet $home, array $missing, DateTimeImmutable $now): array
    {
        $key = (string) $home->getId();
        $after = $this->simulate([$home], $now, $missing)[$key];

        $inflow = [];
        foreach (array_keys($missing) as $resource) {
            $inflow[$resource] = max(0, $after->changeOf(ResourceType::from($resource)));
        }

        return $inflow;
    }

    /**
     * @param array<Planet>           $planets
     * @param array<string, int>|null $taken   siehe `inflow()`, NULL: ein gewöhnlicher Tick
     *
     * @return array<string, PlanetTickPreview> Planet-ID => Vorschau
     */
    private function simulate(array $planets, DateTimeImmutable $now, ?array $taken = null): array
    {
        $interval = $this->tickEngine->getIntervalSeconds();
        // Ohne laufende Zählung beginnt sie beim ersten Vorspulen, also jetzt.
        $state = $this->store->find() ?? new WorldTickState($now->getTimestamp(), 0, '');
        // Der erste Tick nach jetzt, auch wenn ältere noch offen sind: die Seite zeigt Gebäude und Lager von jetzt.
        $tick = $state->lastDueTick($now->getTimestamp(), $interval) + 1;
        $at = $state->timeOf($tick, $interval, $now);

        $copies = array_map(static fn (Planet $planet): Planet => $planet->detachedCopy(), $planets);
        $befores = $planets;
        $without = null;
        if ($taken !== null) {
            $without = StargateProcessor::class;
            $this->stock->trial(function () use ($copies, $taken): void {
                foreach ($copies as $copy) {
                    foreach ($taken as $resource => $amount) {
                        $this->stock->consume($copy, ResourceType::from($resource), $amount);
                    }
                }
            });
            $befores = array_map(static fn (Planet $copy): Planet => $copy->detachedCopy(), $copies);
        }

        $this->randomizer->useSeed($state->seedFor($tick));
        try {
            $pauses = $this->stock->trial(fn () => $this->tickEngine->processPlanets($copies, $at, $without));
        } finally {
            $this->randomizer->useSeed(null);
        }

        $previews = [];
        foreach ($befores as $key => $planet) {
            $id = (string) $planets[$key]->getId();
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
