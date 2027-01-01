<?php

declare(strict_types=1);

namespace App\Tick\Service;

use App\Common\Interface\ClockInterface;
use App\Planet\Model\Planet;
use App\Resource\Service\StockLedger;
use App\Tick\Processor\ConstructionCompletionProcessor;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-313: Verbucht fällige Bauabschlüsse (Abriss, Einwohnergrenze) sofort, ohne Tick: beim Laden des
 * Spielstands und vor jeder Bauaktion. Dieselbe Rechnung wie im Tick, sonst läuft nichts mit.
 *
 * T-365: Warten Bauaufträge, bucht den Abriss erst der nächste Zeitschritt (`DueOrderService`): ab seinem Ende läuft der nächste.
 */
readonly class ConstructionCompletionService
{
    public function __construct(
        private EntityManagerInterface $em,
        private WorldTickStore $store,
        private ConstructionCompletionProcessor $processor,
        private ClockInterface $clock,
        private StockLedger $stock,
    ) {
    }

    /**
     * Eigene Transaktion: bleibt gebucht, auch wenn die folgende Aktion abgelehnt wird. Ist etwas
     * fällig, werden diese Planeten neu geladen, Ungespeichertes an ihnen geht verloren.
     *
     * @param iterable<Planet> $planets gespeicherte Planeten
     */
    public function complete(iterable $planets): void
    {
        $now = $this->clock->now();
        $due = [];
        foreach ($planets as $planet) {
            if ($this->processor->isDue($planet, $now, $planet->getBuildOrders() === [])) {
                $due[] = $planet;
            }
        }
        if ($due === []) {
            return;
        }

        $this->em->wrapInTransaction(function () use ($due, $now): void {
            // Dieselbe Sperre wie der Tick. Erst danach neu laden: hat ein anderer Prozess den
            // Abschluss schon gebucht, ist das Gebäude dann weg und nichts wird doppelt erstattet.
            $this->store->lock();
            foreach ($due as $planet) {
                $this->reload($planet);
                $this->processor->process($planet, $now, $planet->getBuildOrders() === []);
            }
        });
        $this->stock->keepOverflow();
    }

    /** Lädt an Ort und Stelle neu, damit der Aufrufer seinen Planeten weiter benutzen kann. */
    private function reload(Planet $planet): void
    {
        // Setzt auch die Sammlungen zurück, gelöschte Gebäude fehlen danach.
        $this->em->refresh($planet);
        foreach ([$planet->getBuildings(), $planet->getResources()] as $children) {
            foreach ($children as $child) {
                $this->em->refresh($child);
            }
        }
    }
}
