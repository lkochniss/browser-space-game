<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Common\Interface\ClockInterface;
use App\Discovery\Service\SystemExplorationService;
use App\GameState\ValueObject\HomeDistance;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\ShuttleOptions;
use App\GameState\ValueObject\ShuttleStatus;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\SalvageShuttleProcessor;

/** T-397: Pendelaufträge und die Auswahl dafür, für Web und Konsole. Nur lesend. */
readonly class ShuttleOverviewService
{
    public function __construct(
        private ShipRepository $ships,
        private PoiRepository $pois,
        private PlanetRepository $planets,
        private SystemExplorationService $exploration,
        private SalvageOverviewService $salvage,
        private SalvageShuttleProcessor $processor,
        private RefusalText $refusals,
        private ClockInterface $clock,
    ) {
    }

    public function statusOf(Ship $ship): ?ShuttleStatus
    {
        if (!$ship->isShuttling()) {
            return null;
        }
        $field = $this->pois->find(new PoiId((string) $ship->getShuttleFieldId()));
        $target = $this->planets->find(new PlanetId((string) $ship->getShuttlePlanetId()));
        $wait = $this->processor->waiting($ship, $this->clock->now());
        $fleet = $ship->getFleet();

        return new ShuttleStatus(
            (string) $ship->getId(),
            ObjectLabel::ship($ship),
            $field === null ? 'dem abgeräumten Feld' : ObjectLabel::poi($field),
            $target === null ? 'einem unbekannten Planeten' : ObjectLabel::planet($target),
            match (true) {
                $ship->isSalvaging() => sprintf('birgt %s', $ship->getSalvageResourceType()?->getLabel() ?? 'Rohstoffe'),
                $fleet?->isInTransit() === true && $fleet->getDestination() !== null => sprintf('fliegt %s', ObjectLabel::toPlace($fleet->getDestination())),
                default => 'macht mit dem nächsten Tick weiter',
            },
            $wait === null ? null : $this->refusals->forWaitingShuttle($wait),
        );
    }

    /** @return list<ShuttleStatus> */
    public function running(Player $player): array
    {
        return array_values(array_filter(array_map($this->statusOf(...), $this->ships->findOwnedBy($player))));
    }

    public function options(Player $player): ShuttleOptions
    {
        $now = $this->clock->now();
        $ships = [];
        foreach ($this->ships->findOwnedBy($player) as $ship) {
            if ($ship->getType()->isSalvage() && !$ship->isShuttling() && $ship->isReady($now) && !$ship->isUnderRepair($now)
                && $ship->getPlanet() !== null && ($ship->getFleet()?->shipCount() ?? 1) === 1
            ) {
                $ships[(string) $ship->getId()] = sprintf('%s auf %s', ObjectLabel::ship($ship), ObjectLabel::planet($ship->getPlanet()));
            }
        }

        $distance = HomeDistance::of($player);
        $systems = array_values($this->exploration->exploredSystems($player));
        usort($systems, static fn ($a, $b): int => [$distance->steps($a) ?? PHP_INT_MAX, $a->getName()] <=> [$distance->steps($b) ?? PHP_INT_MAX, $b->getName()]);
        $fields = [];
        foreach ($systems as $system) {
            foreach ($this->salvage->fieldsOf($system) as $field) {
                $contents = array_map(static fn (array $item): string => sprintf('%d %s', $item['amount'], $item['label']), $field->contents);
                $fields[$field->id] = sprintf('%s in %s (Inhalt %s)', $field->label, $system->getName(), implode(', ', $contents));
            }
        }

        $targets = [];
        foreach ($player->getPlanets() as $planet) {
            if ($planet->isOwnedBy($player)) {
                $targets[(string) $planet->getId()] = ObjectLabel::planet($planet);
            }
        }

        return new ShuttleOptions($ships, $fields, $targets);
    }
}
