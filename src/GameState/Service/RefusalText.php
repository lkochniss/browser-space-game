<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\Battle\Exception\NestAttackRefusedException;
use App\Battle\ValueObject\NestAttackRefusal;
use App\Building\Exception as Building;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\IndustrialComplexRefusal;
use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\ValueObject\Rounding;
use App\Crew\Exception as Crew;
use App\Discovery\Exception as Discovery;
use App\Fleet\Exception as Fleet;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetRefusal;
use App\GameState\ValueObject\DurationLabel;
use App\GameState\ValueObject\ObjectLabel;
use App\Governor\Exception\GovernorPostRefusedException;
use App\Governor\Exception\GovernorTaskRefusedException;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorPostRefusal;
use App\Governor\ValueObject\GovernorTask;
use App\Governor\ValueObject\GovernorTaskRefusal;
use App\Planet\Exception as Planet;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\StorageTooSmall;
use App\Player\Exception\BackgroundAlreadySetException;
use App\Player\Exception\PlayerNotFoundException;
use App\Probe\Exception as Probe;
use App\Research\Exception as Research;
use App\Research\Model\Prerequisite\BuildingLevelPrerequisite;
use App\Research\Model\Prerequisite\ResearchLevelPrerequisite;
use App\Research\Model\Prerequisite\ResearchPrerequisite;
use App\Research\Service\ResearchTree;
use App\Research\ValueObject\LabRefusal;
use App\Resource\Exception as Stock;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Exception as Ship;
use App\Ship\Repository\ShipRepository;
use App\Ship\ValueObject\ShipRepairRefusal;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShuttleRefusal;
use App\Ship\ValueObject\ShuttleWait;
use App\Ship\ValueObject\ShuttleWaitReason;
use App\SolarSystem\Exception\SolarSystemNotFoundException;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Stargate\Exception\StargateRefusedException;
use App\Stargate\ValueObject\StargateRefusal;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\Exception\ShipAlreadyBoundException;
use App\Trade\Exception\TradeRouteNotFoundException;
use App\Trade\Service\CreateTradeRouteCommandService;
use App\Trade\ValueObject\RouteGoodBlocker;
use App\Trade\ValueObject\RouteLoad;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteRefusal;
use App\Trade\ValueObject\TradeRouteWait;
use App\Trade\ValueObject\TradeRouteWaitReason;
use DomainException;
use Psr\Log\LoggerInterface;

/**
 * T-324, T-280: Einzige Stelle, die Ablehnungen, Sperr- und Wartegründe für Web und Konsole in deutsche Sätze
 * übersetzt. Die Exception-Meldungen bleiben technisch und stehen nur in den Logs.
 *
 * Eine neue Domain-Exception bekommt hier ihren Text, sonst schlägt `RefusalTextTest` fehl.
 */
readonly class RefusalText
{
    /** Exception ohne eigenen Text. Die Meldung steht dann im Log. */
    public const FALLBACK = 'Das geht gerade nicht.';

    private const LOGISTICS = 'logistics_1';

    public function __construct(
        private ResearchTree $tree,
        private PlanetRepository $planets,
        private ShipRepository $ships,
        private FleetRepository $fleets,
        private SolarSystemRepository $systems,
        private LoggerInterface $logger,
    ) {
    }

    public function for(DomainException $e): string
    {
        $text = $this->building($e) ?? $this->research($e) ?? $this->ship($e) ?? $this->flight($e) ?? $this->colony($e) ?? $this->crew($e) ?? $this->probeAndSalvage($e) ?? $this->trade($e) ?? $this->governor($e) ?? $this->stargate($e) ?? $this->nestAttack($e) ?? $this->common($e);
        if ($text === null) {
            $this->logger->warning('No refusal text for {class}: {message}', ['class' => $e::class, 'message' => $e->getMessage(), 'exception' => $e]);
        }

        return $text ?? self::FALLBACK;
    }

    /** T-290: Warum eine Handelsroute pausiert und was hilft. NULL steht für Pausen aus alten Spielständen. */
    public function forPausedRoute(?TradeRoutePauseReason $reason): string
    {
        return match ($reason) {
            TradeRoutePauseReason::PLAYER => 'Du hast die Route pausiert.',
            TradeRoutePauseReason::FLEET_ELSEWHERE => 'Die Flotte liegt nicht dort, wo die Route sie braucht. Setz die Route fort, dann fliegt sie dorthin.',
            TradeRoutePauseReason::PLANET_LOST => 'Der Planet gehört dir nicht mehr. Dort wird nichts geladen und nichts entladen.',
            TradeRoutePauseReason::DRIVE_MISSING => 'Für diesen Flug fehlt dir ein Antrieb für Reisen in andere Systeme.',
            TradeRoutePauseReason::OUT_OF_RANGE => 'Das Ziel ist zu weit entfernt, und kein Zwischenstopp schließt die Lücke.',
            TradeRoutePauseReason::HOLD_TOO_SMALL => 'Der Laderaum ist zu klein für den Vorrat für den Rückflug.',
            TradeRoutePauseReason::GOVERNOR => 'Am Start werden Wasser, Nahrung oder Sauerstoff knapp, und jeder Flug verbraucht davon. Der Gouverneur setzt die Route fort, sobald der Vorrat reicht. Hast du ihn abberufen, setz sie selbst fort.',
            TradeRoutePauseReason::ERROR => 'Die Route konnte nicht weiterfahren. Setz sie fort, um es noch einmal zu versuchen.',
            null => 'Die Route ist pausiert.',
        };
    }

    /** T-348: Was einen Gouverneur aufhält und was hilft. */
    public function forGovernor(GovernorBlocker $blocker): string
    {
        $resource = $blocker->resource?->getLabel() ?? '';
        $project = $blocker->project;
        $name = $project === null ? '' : sprintf(
            '%s Stufe %d%s',
            $project->type->getLabel(),
            $project->level(),
            $project->storageKind === null ? '' : sprintf(' (%s)', $project->storageKind->getLabel()),
        );
        $text = match ($blocker->reason) {
            GovernorBlockerReason::SAVING => sprintf(
                '%s wartet auf %s: %d von %d.',
                $name, $resource, $blocker->limit, $blocker->required,
            ),
            GovernorBlockerReason::STORAGE_TOO_SMALL => sprintf(
                '%s braucht %d %s im Lager, es sammelt höchstens %d. Baue selbst oder vergrößere das %s.%s',
                $name, $blocker->required, $resource, $blocker->limit, $blocker->resource?->getStorageKind()->getLabel() ?? 'Lager',
                $blocker->resource === null ? '' : self::reshareHint($blocker->resource),
            ),
            GovernorBlockerReason::RESERVED => sprintf('%s wartet: Er legt %s für Wichtigeres zurück, zum Beispiel für Versorger.', $name, $resource),
            GovernorBlockerReason::NO_WORKERS => sprintf(
                '%s wartet auf freie Einwohner: %d von %d.',
                $name, $blocker->limit, $blocker->required,
            ),
            GovernorBlockerReason::NO_TRANSPORTER => sprintf('%s wird auf einem anderen Planeten gebraucht, aber hier liegt kein leerer Transporter ohne Flotte und Route.', $resource),
            GovernorBlockerReason::NO_DEPOSIT => sprintf('%s hat hier kein Vorkommen, das noch einen Tag länger reicht, und lässt sich hier nicht herstellen. Er liefert nur, was im Lager liegt.', $resource),
            GovernorBlockerReason::MISSING_INPUT => sprintf('Rohstoffmangel: %s fehlt für die Verarbeitung und hat hier kein ergiebiges Vorkommen. Bring es mit einer Handelsroute her.', $resource),
            GovernorBlockerReason::NO_SPACEPORT => sprintf('%s landet nur auf Planeten mit fertigem %s, am Ziel fehlt er.', $resource, BuildingType::SPACEPORT->getLabel()),
            GovernorBlockerReason::ROUTE_ENDED => sprintf('Du hast seine Route für %s beendet. Stell ihm einen anderen Transporter hin oder lösch die Aufgabe und gib sie neu.', $resource),
            GovernorBlockerReason::TARGET_LOST => 'Der Zielplanet gehört dir nicht mehr. Wähle ein anderes Ziel.',
            GovernorBlockerReason::SOURCE_LOW => sprintf('Über dem Mindestbestand liegt hier zu wenig %s für volle Fahrten. Er liefert, was nachkommt.', $resource),
            GovernorBlockerReason::TARGET_FULL => sprintf('Am Ziel ist im Lager kaum Platz für %s. Bau dort ein Depot oder verringere die Menge.', $resource),
            GovernorBlockerReason::REST_TOO_SMALL => sprintf('Bis auf einen kleinen Rest kommt alles an. Für weniger als 10 %% des Laderaums startet die Route höchstens einmal am Tag. Ein kleinerer Transporter bringt auch den Rest %s.', $resource),
            GovernorBlockerReason::SHIP_TOO_SLOW => sprintf('Das Schiff bringt nicht mehr %s an einem Tag ans Ziel. Beende seine Route auf der Seite Handel und stell ihm einen größeren Transporter hin.', $resource),
            GovernorBlockerReason::REFUSED => trim(sprintf('%s: %s', $name === '' ? $resource : $name, $blocker->cause === null ? self::FALLBACK : $this->for($blocker->cause))),
        };

        return sprintf('%s: %s', $blocker->need->getLabel(), $text);
    }

    private function governor(DomainException $e): ?string
    {
        if ($e instanceof GovernorTaskRefusedException) {
            return match ($e->refusal) {
                GovernorTaskRefusal::SAME_PLANET => 'Das Ziel muss ein anderer Planet sein als der des Gouverneurs.',
                GovernorTaskRefusal::INVALID_AMOUNT => sprintf('Die Menge je Tag muss eine ganze Zahl von %d bis %d sein.', GovernorTask::MIN_PER_DAY, GovernorTask::MAX_PER_DAY),
                GovernorTaskRefusal::NOT_PRODUCIBLE => 'Trümmer lassen sich nicht erzeugen. Wähle einen anderen Rohstoff.',
            };
        }
        if (!$e instanceof GovernorPostRefusedException) {
            return null;
        }

        return match ($e->refusal) {
            GovernorPostRefusal::NOT_A_GOVERNOR => 'Nur ein Gouverneur kann einen Planeten führen.',
            GovernorPostRefusal::HOME_PLANET => 'Deine Heimat führst du selbst. Gouverneure gibt es nur auf Kolonien.',
            GovernorPostRefusal::PLANET_TAKEN => 'Dieser Planet hat schon einen Gouverneur.',
            GovernorPostRefusal::NOT_IN_OFFICE => 'Dieser Gouverneur führt gerade keinen Planeten.',
        };
    }

    private function stargate(DomainException $e): ?string
    {
        if (!$e instanceof StargateRefusedException) {
            return null;
        }

        return match ($e->refusal) {
            StargateRefusal::UNKNOWN_STAGE => 'Diese Stufe hat das Sternentor nicht.',
            StargateRefusal::ALREADY_DONE => sprintf('Stufe %d des Sternentors ist schon fertig.', $e->stage),
            StargateRefusal::ALREADY_STARTED => sprintf('Stufe %d des Sternentors ist schon begonnen.', $e->stage),
            StargateRefusal::PREVIOUS_STAGE_OPEN => sprintf('Zuerst muss Stufe %d des Sternentors fertig sein.', $e->stage - 1),
            StargateRefusal::NOT_ENOUGH_PLANETS => sprintf('Stufe %d des Sternentors braucht mindestens %d eigene Planeten, du hast %d.', $e->stage, $e->requiredPlanets, $e->planets),
            StargateRefusal::NOTHING_STARTED => 'Am Sternentor ist keine Stufe begonnen.',
        };
    }

    private function nestAttack(DomainException $e): ?string
    {
        if (!$e instanceof NestAttackRefusedException) {
            return null;
        }

        return match ($e->refusal) {
            NestAttackRefusal::UNKNOWN_NEST => 'Dieses Piratennest gibt es nicht.',
            NestAttackRefusal::NOT_STANDING => 'Dieses Piratennest ist zerstört und noch nicht zurück.',
            NestAttackRefusal::NO_FLEET_IN_SYSTEM => 'Keine deiner Flotten liegt im System dieses Piratennests.',
            NestAttackRefusal::IN_TRANSIT => 'Diese Flotte ist im Flug. Angreifen kann sie erst nach der Ankunft.',
            NestAttackRefusal::NO_WARSHIP => 'Diese Flotte hat kein Kampfschiff.',
            NestAttackRefusal::REPAIRING => 'Ein Schiff dieser Flotte wird gerade repariert.',
        };
    }

    /** T-341: Warum eine laufende Handelsroute wartet und was hilft. */
    public function forWaitingRoute(TradeRouteWait $wait): string
    {
        $resources = implode(', ', array_map(static fn (ResourceType $type): string => $type->getLabel(), $wait->resources));

        return match ($wait->reason) {
            TradeRouteWaitReason::FLEET_AWAY => sprintf(
                'Die Flotte liegt nicht am Start der Route. Schick sie auf der Seite Schiffe nach %s, dann läuft die Route weiter.',
                $wait->planet === null ? 'dort' : ObjectLabel::planet($wait->planet),
            ),
            TradeRouteWaitReason::FLEET_UNDERWAY => 'Die Flotte ist noch unterwegs. Die Route macht weiter, sobald sie am richtigen Planeten liegt.',
            TradeRouteWaitReason::SUPPLIES => $wait->cause === null ? 'Der Flotte fehlt Vorrat für den Flug.' : $this->for($wait->cause),
            TradeRouteWaitReason::NOTHING_TO_LOAD => $this->blockedGoods($wait->load),
            TradeRouteWaitReason::TOO_LITTLE => sprintf(
                'Die Fahrt lohnt sich noch nicht: %d m³ sind lieferbar, die Route startet ab %d m³ oder einen Tag nach dem letzten Abflug mit dem, was da ist. %s',
                (int) Rounding::floor($wait->load?->volume ?? 0.0),
                (int) Rounding::ceil($wait->load?->minimum ?? 0.0),
                $this->blockedGoods($wait->load),
            ),
            TradeRouteWaitReason::HOLD_FULL => $this->fullHold($wait->load),
            TradeRouteWaitReason::UNLOAD_STORAGE_FULL => sprintf('Nicht genug Platz im Lager für %s. Das Schiff wartet mit dem Rest an Bord.%s', $resources, implode('', array_unique(array_map(self::reshareHint(...), $wait->resources)))),
            TradeRouteWaitReason::UNLOAD_NEEDS_SPACEPORT => sprintf(
                'Ohne fertigen %s lässt sich hier nicht entladen: %s. Das Schiff wartet mit der Fracht an Bord.',
                BuildingType::SPACEPORT->getLabel(),
                $resources,
            ),
        };
    }

    /** T-397 */
    public function forWaitingShuttle(ShuttleWait $wait): string
    {
        $resources = implode(', ', array_map(static fn (ResourceType $type): string => $type->getLabel(), $wait->resources));

        return match ($wait->reason) {
            ShuttleWaitReason::FLIGHT => $wait->cause === null ? 'Der Flug ist gerade nicht möglich.' : $this->for($wait->cause),
            ShuttleWaitReason::STORAGE_FULL => sprintf('Nicht genug Platz im Lager für %s. Das Schiff wartet mit dem Rest an Bord.%s', $resources, implode('', array_unique(array_map(self::reshareHint(...), $wait->resources)))),
            ShuttleWaitReason::NEEDS_SPACEPORT => sprintf(
                'Ohne fertigen %s lässt sich hier nicht entladen: %s. Das Schiff wartet mit der Fracht an Bord.',
                BuildingType::SPACEPORT->getLabel(),
                $resources,
            ),
            ShuttleWaitReason::HOLD_FULL => 'Der Laderaum hat keinen Platz für die Rohstoffe des Felds.',
            ShuttleWaitReason::TARGET_LOST => 'Der Zielplanet gehört dir nicht mehr. Beende das Pendeln und wähle ein neues Ziel.',
            ShuttleWaitReason::NO_PORT => 'Im System des Felds gibt es keinen Planeten, an dem das Schiff anlegen kann.',
        };
    }

    private function fullHold(?RouteLoad $load): string
    {
        $stuck = [];
        foreach ($load->stuck ?? [] as $resource => $amount) {
            $stuck[] = sprintf('%d %s', $amount, self::resourceName($resource));
        }

        return $stuck === []
            ? 'Der Laderaum ist mit anderer Fracht belegt. Entlade sie auf der Seite Schiffe oder wirf sie dort ab.'
            : sprintf(
                'Fracht an Bord blockiert den Laderaum: %s. Am Ziel ist dafür kein Bedarf oder kein Platz, und am Start lässt sie sich nicht entladen, weil das Lager voll ist oder ein Raumhafen fehlt. Schaff dort Platz oder wirf die Fracht ab, dann geht es weiter.',
                implode(', ', $stuck),
            );
    }

    private function blockedGoods(?RouteLoad $load): string
    {
        $lines = [];
        foreach ($load?->blockers ?? [] as $resource => $blocker) {
            $lines[] = sprintf('%s: %s.', self::resourceName($resource), match ($blocker) {
                RouteGoodBlocker::TARGET_FILLED => 'Zielmenge erreicht',
                RouteGoodBlocker::DAY_DONE => 'für heute ist die Tagesmenge geliefert',
                RouteGoodBlocker::TARGET_STORAGE_FULL => ResourceType::from($resource)->getStorageKind() === StorageKind::BULK
                    ? 'kein Platz im Lager am Ziel, prüfe dort den Anteil im Schüttgutlager'
                    : 'kein Platz im Lager am Ziel',
                RouteGoodBlocker::NEEDS_SPACEPORT => sprintf('am Ziel fehlt ein fertiger %s', BuildingType::SPACEPORT->getLabel()),
                RouteGoodBlocker::LESS_THAN_A_LOT => 'es sind weniger als 5 Stück zu liefern, und ohne fertigen Raumhafen am Ziel landen nur ganze Fünfer',
                RouteGoodBlocker::SOURCE_EMPTY => 'am Start liegt nicht mehr als der Mindestbestand und der Vorrat für den Flug',
            });
        }

        return implode(' ', $lines);
    }

    private function trade(DomainException $e): ?string
    {
        if ($e instanceof TradeRouteNotFoundException) {
            return 'Diese Handelsroute gibt es nicht.';
        }
        if (!$e instanceof InvalidTradeRouteException) {
            return null;
        }
        $good = $e->resource?->getLabel() ?? 'Die Ware';

        return match ($e->refusal) {
            TradeRouteRefusal::SAME_PLANET => 'Quelle und Ziel müssen verschiedene Planeten sein.',
            TradeRouteRefusal::PLANET_NOT_OWNED => 'Eine Handelsroute verbindet nur deine eigenen Planeten.',
            TradeRouteRefusal::SHIP_NOT_DOCKED => 'Das Schiff liegt nicht an der Quelle der Route.',
            TradeRouteRefusal::NOT_A_TRANSPORT => 'Handelsrouten fahren nur Transporter.',
            TradeRouteRefusal::CARGO_TOO_SMALL => 'Der Laderaum des Schiffs ist zu klein für diese Menge.',
            TradeRouteRefusal::NO_GOODS => 'Wähle mindestens eine Ware für die Hinfahrt.',
            TradeRouteRefusal::GOOD_MISSING => 'Wähle zu jeder Menge eine Ware.',
            TradeRouteRefusal::TOO_MANY_GOODS => sprintf('Eine Route trägt höchstens %d Waren je Richtung.', CreateTradeRouteCommandService::MAX_GOODS),
            TradeRouteRefusal::DUPLICATE_GOOD => sprintf('%s steht in derselben Richtung doppelt.', $good),
            TradeRouteRefusal::SAME_GOOD_BOTH_WAYS => sprintf('%s kann nicht hin und zurück fahren. Wähle eine Richtung.', $good),
            TradeRouteRefusal::INVALID_TARGET => sprintf('%s: Die Zielmenge muss eine ganze Zahl ab 1 sein.', $good),
            TradeRouteRefusal::INVALID_RESERVE => sprintf('%s: Der Mindestbestand muss eine ganze Zahl ab 0 sein.', $good),
        };
    }

    private function building(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Building\InsufficientResourcesException => self::tooFew($e->resourceType, $e->required, $e->available),
            $e instanceof Building\InsufficientPopulationException => self::tooFewPeople($e->required, $e->availableFree),
            $e instanceof Building\BuildingLockedException => sprintf(
                '%s braucht die Forschung %s auf Stufe %d.',
                $e->type->getLabel(),
                $this->researchName($e->requiredSlug),
                $e->requiredLevel,
            ),
            $e instanceof Building\BuildingAlreadyExistsException => sprintf(
                '%s gibt es auf jedem Planeten nur einmal.%s',
                $e->type->getLabel(),
                $e->type->isMaxLevel(1) ? '' : ' Bau das vorhandene Gebäude aus.',
            ),
            $e instanceof Building\BuildingMaxLevelReachedException => sprintf(
                '%s ist schon auf der höchsten Stufe %d.',
                $e->type->getLabel(),
                $e->maxLevel,
            ),
            $e instanceof Building\BuildingWithoutEffectException => sprintf(
                $e->noDeposit
                    ? '%s geht hier nicht: Auf diesem Planeten gibt es kein Vorkommen.'
                    : '%s hat noch keine Wirkung und lässt sich deshalb nicht bauen oder ausbauen.',
                $e->type->getLabel(),
            ),
            $e instanceof Building\SpaceportNotNeededException => 'Dein Heimatplanet hat schon einen Raumhafen, du brauchst dort keinen zu bauen.',
            $e instanceof Building\IndustrialComplexSiteException => match ($e->refusal) {
                IndustrialComplexRefusal::HOME_PLANET => 'Der Industriekomplex geht nur auf einer Kolonie, nicht auf deinem Heimatplaneten.',
                IndustrialComplexRefusal::NEEDS_SPACEPORT => 'Der Industriekomplex braucht einen fertigen Raumhafen auf dem Planeten.',
                IndustrialComplexRefusal::HAS_MINES => 'Neben dem Industriekomplex gibt es keine Minen. Reiß erst alle Minen auf dem Planeten ab.',
            },
            $e instanceof Building\MineOnIndustrialWorldException => sprintf(
                '%s geht hier nicht: Auf einem Planeten mit Industriekomplex gibt es keine Minen.',
                $e->type->getLabel(),
            ),
            $e instanceof Building\PlanetSlotsFullException => sprintf(
                'Zu wenig Bauplätze: %d von %d belegt, der Bau braucht %d. Bau vorhandene Gebäude aus oder besiedle einen größeren Planeten.',
                $e->used,
                $e->cap,
                $e->needed,
            ),
            $e instanceof Building\BuildQueueFullException => sprintf(
                'Bauschlange voll: %d von %d Warteplätzen belegt. Warte, bis der nächste Auftrag startet, oder entferne einen.',
                $e->waiting,
                $e->places,
            ),
            $e instanceof Building\ConstructionBusyException => 'Auf dem Planeten wird gerade gebaut, oder ein Auftrag wartet. Der Gouverneur beginnt erst, wenn die Bauschlange leer und ein Bau frei ist.',
            $e instanceof Building\BuildOrderNotFoundException => 'Dieser Auftrag wartet nicht mehr: Er läuft schon oder wurde entfernt.',
            $e instanceof Building\BuildingOrderWaitingException => sprintf(
                'Für %s wartet schon ein %s in der Bauschlange. Entferne ihn zuerst.',
                $e->type->getLabel(),
                $e->waiting->getLabel(),
            ),
            $e instanceof Building\InvalidStorageKindException => $e->missing
                ? sprintf('%s: Wähle eine Lagerart, die vergrößert wird.', $e->type->getLabel())
                : sprintf('%s hat keine wählbare Lagerart.', $e->type->getLabel()),
            $e instanceof Building\BuildingUnderConstructionException => sprintf(
                '%s ist noch im Bau. Das geht erst, wenn der laufende Bau fertig ist.',
                $e->type->getLabel(),
            ),
            $e instanceof Building\BuildingNotDamagedException => 'Das Gebäude ist nicht beschädigt, es gibt nichts zu reparieren.',
            $e instanceof Building\RepairCooldownActiveException => sprintf(
                'Das Gebäude wurde gerade erst repariert. Die nächste Reparatur geht in %s.',
                DurationLabel::fromSeconds($e->remainingSeconds),
            ),
            $e instanceof Building\BuildingBeingDemolishedException => sprintf('%s wird gerade abgerissen.', $e->type->getLabel()),
            $e instanceof Building\BuildingNotDemolishableException => match ($e->type) {
                BuildingType::HQ => sprintf('%s lässt sich nicht abreißen.', $e->type->getLabel()),
                BuildingType::SPACEPORT => 'Raumhafen lässt sich nicht abreißen, solange auf dem Planeten ein Industriekomplex steht.',
                BuildingType::IRON_MINE => 'Eisenmine lässt sich nicht abreißen: Es ist die letzte wirkende. Nur eine Kolonie mit fertigem Raumhafen kommt ohne aus.',
                default => sprintf('%s lässt sich nicht abreißen: Ein Planet braucht mindestens ein wirkendes Gebäude dieser Art.', $e->type->getLabel()),
            },
            $e instanceof Building\BuildingNotInProgressException => 'Das Gebäude ist schon fertig. Abbrechen geht nur, solange ein Bau oder Ausbau läuft.',
            $e instanceof Building\BuildingNotFoundException => 'Dieses Gebäude gibt es auf dem Planeten nicht.',
            default => null,
        };
    }

    private function research(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Research\InsufficientResearchResourcesException => sprintf(
                'Zu wenig %s für die Forschung: %d nötig, %d vorhanden (auf allen deinen Planeten zusammen).',
                self::resourceName($e->resourceVal),
                $e->needed,
                $e->available,
            ),
            $e instanceof Research\ResearchLabMissingException => sprintf(
                'Dafür fehlt ein fertiges %s auf einem deiner Planeten.',
                BuildingType::RESEARCH_LAB->getLabel(),
            ),
            $e instanceof Research\AlreadyResearchingException => sprintf(
                'Es läuft schon die Forschung %s. Mehr als eine gleichzeitig geht nicht.',
                $this->researchName($e->activeNodeSlug),
            ),
            $e instanceof Research\MaxLevelReachedException => sprintf(
                '%s ist schon auf der höchsten Stufe %d.',
                $this->researchName($e->nodeSlug),
                $e->maxLevel,
            ),
            $e instanceof Research\PrerequisiteNotMetException => sprintf(
                '%s braucht zuerst %s.',
                $this->researchName($e->nodeSlug),
                $this->prerequisite($e->missing),
            ),
            $e instanceof Research\LabLevelTooLowException => sprintf(
                '%s braucht Labor-Stufe %d, wirksam ist Stufe %s. Bau ein %s aus.',
                $this->researchName($e->nodeSlug),
                $e->requiredLabLevel,
                number_format($e->effectiveLabLevel, 2, ',', ''),
                BuildingType::RESEARCH_LAB->getLabel(),
            ),
            $e instanceof Research\InvalidLabSelectionException => $this->labSelection($e),
            $e instanceof Research\ResearchQueueFullException => sprintf('Die Forschungs-Warteschlange ist voll (%d Plätze).', $e->places),
            $e instanceof Research\ResearchNotQueuedException => 'Diese Forschung steht nicht in deiner Warteschlange.',
            $e instanceof Research\ResearchNodeNotFoundException => 'Diese Forschung gibt es nicht.',
            default => null,
        };
    }

    private function ship(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Ship\MissingShipyardException => sprintf(
                'Auf dem Planeten %s fehlt eine fertige %s.',
                $this->planet($e->planetId),
                BuildingType::SHIPYARD->getLabel(),
            ),
            $e instanceof Ship\MissingCaptainException => sprintf('Für den Bau (%s) brauchst du einen freien Captain.', $e->class->getLabel()),
            $e instanceof Ship\MissingShipyardLevelException => sprintf(
                'Für den Bau (%s) braucht die %s Stufe %d, sie hat Stufe %d.',
                $e->class->getLabel(),
                BuildingType::SHIPYARD->getLabel(),
                $e->requiredLevel,
                $e->actualLevel,
            ),
            $e instanceof Ship\ShipClassResearchNotMetException => sprintf(
                'Für den Bau (%s) fehlt die Forschung %s.',
                $e->class->getLabel(),
                $this->tree->has($e->requiredSlug) ? $this->tree->get($e->requiredSlug)->name : 'dazu',
            ),
            $e instanceof Ship\ShipTypeResearchNotMetException => sprintf(
                'Für den Bau (%s) fehlt die Forschung %s.',
                $e->type->getLabel(),
                $this->researchName($e->requiredSlug),
            ),
            $e instanceof Ship\InsufficientResourcesException => self::tooFew($e->resourceType, $e->required, $e->available),
            $e instanceof Ship\InsufficientPopulationException => self::tooFewPeople($e->required, $e->free),
            $e instanceof Ship\InsufficientCargoException => sprintf(
                'Zu wenig %s an Bord: %d nötig, %d vorhanden.',
                self::resourceName($e->what === 'pop' ? 'population' : $e->what),
                $e->requested,
                $e->available,
            ),
            $e instanceof Ship\ShipCargoOverflowException => sprintf(
                'Der Laderaum ist zu klein: %d m³ nötig, %d m³ frei.',
                $e->requestedVolume,
                $e->freeVolume,
            ),
            $e instanceof Ship\PlanetStorageFullException => sprintf(
                'Das Lager ist zu voll: Von %d %s passen nur %d hinein. Es wurde nichts entladen.%s',
                $e->requested,
                $e->resourceType->getLabel(),
                $e->fits,
                self::reshareHint($e->resourceType),
            ),
            $e instanceof Ship\CargoCapacityExceededException => sprintf(
                'Das Lager der Raumstation ist voll: %d Einheiten nötig, %d frei.',
                $e->requested,
                $e->free,
            ),
            $e instanceof Ship\ShipUnderRepairException => sprintf('%s wird gerade repariert.', $this->shipName($e->shipId)),
            $e instanceof Ship\ShipRepairRefusedException => match ($e->reason) {
                ShipRepairRefusal::NOT_DAMAGED => 'Dieses Schiff ist nicht beschädigt.',
                ShipRepairRefusal::ALREADY_REPAIRING => 'Dieses Schiff wird schon repariert.',
                ShipRepairRefusal::IN_FLIGHT => 'Dieses Schiff ist im Flug. Repariert wird an einem deiner Planeten mit Werft.',
                ShipRepairRefusal::NOT_AT_PLANET => 'Dieses Schiff liegt an keinem Planeten, sondern zum Beispiel am Rand eines Systems. Repariert wird an einem deiner Planeten mit Werft.',
                ShipRepairRefusal::NOT_OWN_PLANET => 'Dieses Schiff liegt auf keinem deiner Planeten.',
                ShipRepairRefusal::NO_SHIPYARD => 'Auf diesem Planeten steht keine fertige Raumwerft.',
                ShipRepairRefusal::ON_ROUTE => 'Die Flotte dieses Schiffs fliegt eine Handelsroute oder einen anderen Auftrag. Beende ihn zuerst.',
                ShipRepairRefusal::SALVAGING => 'Dieses Schiff birgt gerade. Beende die Bergung zuerst.',
            },
            $e instanceof Ship\ShipNotFoundException => 'Dieses Schiff gibt es nicht.',
            $e instanceof Ship\InvalidJettisonAmountException => 'Die Menge muss mindestens 1 sein.',
            $e instanceof Ship\CargoNeededForFlightException => sprintf(
                'Die Flotte braucht %s noch für den Flug oder den Heimweg. Höchstens %d lassen sich abwerfen.',
                $e->resource->getLabel(),
                $e->allowed,
            ),
            $e instanceof Ship\ShipNotReadyException => sprintf('%s ist noch im Bau.', $this->shipName($e->shipId)),
            $e instanceof Ship\ShipNotDockedException => sprintf('%s liegt an keinem Planeten.', $this->shipName($e->shipId)),
            $e instanceof Ship\LoadNotAtOwnStockException => sprintf(
                '%s liegt an keinem deiner Planeten und an keiner deiner Raumstationen. Laden geht nur dort.',
                $this->shipName($e->shipId),
            ),
            $e instanceof Ship\UnloadNotAtOwnPlanetException => sprintf('%s liegt auf keinem deiner Planeten. Entladen geht nur dort.', $this->shipName($e->shipId)),
            $e instanceof Ship\SpaceportRequiredException => sprintf(
                '%s bleibt an Bord: Ohne fertigen %s lassen sich hier nur Wasser, Nahrung, Sauerstoff, Erze, Kohle und andere geförderte Rohstoffe entladen.',
                $e->resourceType->getLabel(),
                BuildingType::SPACEPORT->getLabel(),
            ),
            $e instanceof Fleet\EmptyFleetException => 'Wähle mindestens ein Schiff für die Flotte.',
            $e instanceof Fleet\InvalidFleetCompositionException => $this->fleetSelection($e),
            default => null,
        };
    }

    private function flight(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Ship\InsufficientShipSuppliesException => sprintf(
                'Die Vorräte der Schiffe reichen nicht. Nötig sind je %d Wasser, Nahrung und Sauerstoff%s. Es fehlt: %s.%s',
                $e->supplies,
                $e->reserve > 0 ? sprintf(', davon %d für den Rückweg%s', $e->reserve, $e->ownTarget ? '' : ' zu deinem nächsten Planeten') : '',
                self::amounts($e->missing),
                match (true) {
                    $e->ownTarget => $e->canRefuel ? '' : ' Hier wird nicht getankt.',
                    $e->canRefuel && $e->reserve === 0 => '',
                    default => ' Schiffe tanken nur auf deinen eigenen Planeten.',
                },
            ) . self::tooSmall($e->tooSmall),
            $e instanceof Fleet\StopoverSuppliesMissingException => sprintf(
                'Auf dem Zwischenstopp %s kann das Schiff nicht genug tanken. Es fehlt: %s. Bring zuerst Vorräte dorthin, keine andere Route hat genug.',
                ObjectLabel::planet($e->planet),
                self::amounts($e->missing),
            ) . self::tooSmall($e->tooSmall),
            $e instanceof Ship\FlightOutOfRangeException && $e->holdRoom !== null => sprintf(
                'Der Laderaum (%s) ist zu klein für den Vorrat für den Rückflug: je %d Wasser, Nahrung und Sauerstoff müssten darin mitfliegen, neben der Ware passen nur je %d hinein.',
                $e->type->getLabel(),
                $e->holdSupplies,
                $e->holdRoom,
            ),
            $e instanceof Ship\FlightOutOfRangeException => sprintf(
                'Der Flug braucht je %d Wasser, Nahrung und Sauerstoff%s, der Tank (%s) fasst aber nur je %d, und keiner deiner Planeten passt als Zwischenstopp.%s',
                $e->supplies,
                $e->reserve > 0 ? sprintf(', davon %d für den Rückweg%s', $e->reserve, $e->ownTarget ? '' : ', denn Schiffe tanken nur auf deinen eigenen Planeten') : '',
                $e->type->getLabel(),
                $e->capacity,
                $e->missing === [] ? '' : sprintf(' Auch mit der Fracht der Transporter fehlt der Flotte: %s.', self::amounts($e->missing)),
            ),
            $e instanceof Fleet\JumpRangeExceededException => sprintf(
                'Das Ziel ist %d Schritte entfernt, dein %s schafft nur %d je Sprung, und kein System dazwischen schließt die Lücke. '
                . 'Erforsche einen besseren Antrieb.',
                $e->steps,
                $this->researchName((string) $e->drive->getRequiredResearchSlug()),
                $e->drive->getMaxSystemRange(),
            ),
            $e instanceof Fleet\InterSystemTravelLockedException => sprintf(
                'Flüge in andere Systeme brauchen die Forschung %s auf Stufe %d.',
                $this->researchName($e->requiredSlug),
                $e->requiredLevel,
            ),
            $e instanceof Fleet\SameOriginAndTargetException => sprintf('Start und Ziel sind gleich: %s.', $e->placeId instanceof SolarSystemId ? $this->rim($e->placeId) : $this->planet($e->placeId)),
            $e instanceof Fleet\FleetAlreadyInTransitException => sprintf('%s ist gerade unterwegs. Warte, bis sie ankommt.', $this->fleet($e->fleetId)),
            $e instanceof Fleet\FleetAtRimException => sprintf('%s liegt am Rand eines Systems. Auflösen geht nur auf einem deiner Planeten.', $this->fleet($e->fleetId)),
            $e instanceof Fleet\FleetNotAtOwnPlanetException => sprintf(
                '%s liegt auf keinem deiner Planeten. Auflösen geht nur dort, sonst säßen die Schiffe fest.',
                $this->fleet($e->fleetId),
            ),
            $e instanceof SolarSystemNotFoundException => 'Dieses Sonnensystem gibt es nicht.',
            $e instanceof Fleet\RouteUnavailableException => 'Die gewählte Route geht nicht mehr. Öffne die Vorschau neu und wähle eine andere.',
            $e instanceof Fleet\NoFlightToAbortException => 'Diese Flotte ist auf keinem Flug, der sich jetzt abbrechen lässt.',
            $e instanceof Fleet\FleetNotFoundException => 'Diese Flotte gibt es nicht.',
            default => null,
        };
    }

    private function colony(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Planet\InsufficientColonyProvisionsException => (count($e->shortages) > 1
                ? sprintf('Der Kolonie fehlt vom Abflugplaneten (Tankfüllung mitgezählt): %s.', implode(', ', array_map(
                    static fn (array $short): string => sprintf('%s %d nötig, %d vorhanden', $short[0]->getLabel(), $short[1], $short[2]),
                    $e->shortages,
                )))
                : sprintf(
                    'Die Kolonie braucht %d %s vom Abflugplaneten (Tankfüllung mitgezählt), vorhanden sind nur %d.',
                    $e->required,
                    $e->resource->getLabel(),
                    $e->available,
                )) . self::tooSmall($e->tooSmall),
            $e instanceof Planet\PlanetCapReachedException => sprintf(
                'Dein Planeten-Limit ist erreicht (%d von %d). Die Forschung %s und das Sternentor erhöhen es.',
                $e->current,
                $e->cap,
                $this->researchName(self::LOGISTICS),
            ),
            $e instanceof Planet\PlanetAlreadyClaimedException => sprintf('Der Planet %s gehört schon einem Spieler.', $this->planet($e->planetId)),
            $e instanceof Planet\ColonyFlightAlreadyUnderwayException => 'Zu diesem Planeten ist schon ein Kolonieschiff von dir unterwegs.',
            $e instanceof Planet\NoColonyFlightException => 'Diese Flotte ist nicht unterwegs, um eine Kolonie zu gründen.',
            $e instanceof Planet\InvalidBulkSharesException => $e->sum === null
                ? 'Jeder Anteil im Schüttgutlager ist eine ganze Zahl von 0 bis 100 %.'
                : sprintf('Die Anteile im Schüttgutlager ergeben zusammen %d %%, es müssen genau 100 %% sein.', $e->sum),
            $e instanceof Planet\BulkStorageLimitException => sprintf('%s liegt im Schüttgutlager: Dort setzt du alle Anteile zusammen (Schüttgut aufteilen).', $e->resource->getLabel()),
            $e instanceof Planet\InvalidDiscardAmountException => 'Die Menge muss mindestens 1 sein.',
            $e instanceof Planet\InvalidStorageLimitException => 'Eine Lagergrenze liegt zwischen 0 und 100 %.',
            $e instanceof Planet\ColonyShipNotDockedException => sprintf(
                '%s liegt auf keinem deiner Planeten. Nur dort lädt es die Vorräte für eine Kolonie.',
                $this->shipName($e->shipId),
            ),
            $e instanceof Planet\NotAColonyShipException => sprintf('%s kann keine Kolonie gründen, das kann nur ein Kolonieschiff.', $this->shipName($e->shipId)),
            $e instanceof Planet\ShipNotReadyException => sprintf('%s ist noch im Bau.', $this->shipName($e->shipId)),
            $e instanceof ShipAlreadyBoundException => 'Dieses Schiff gehört schon zu einer Handelsroute oder Flotte.',
            default => null,
        };
    }

    private function crew(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Crew\CrewNotFoundException => 'Dieses Mitglied des Kaders gibt es nicht.',
            $e instanceof Crew\CrewNotIdleException => sprintf('Dieser %s ist gerade nicht frei.', $e->crew->getType()->getLabel()),
            $e instanceof Crew\CrewCapReachedException => sprintf(
                'Dein Kader ist voll (%d von %d). Ein %s schafft mehr Plätze.',
                $e->current,
                $e->cap,
                BuildingType::OFFICER_QUARTERS->getLabel(),
            ),
            $e instanceof Crew\NotACaptainException => 'Das geht nur mit einem Captain.',
            $e instanceof Crew\MissingAcademyException => sprintf('Dafür fehlt eine fertige %s.', BuildingType::ACADEMY->getLabel()),
            $e instanceof Crew\ShipAlreadyHasCaptainException => sprintf('%s hat schon einen Captain.', $this->shipName($e->shipId)),
            $e instanceof Crew\BoostCooldownActiveException => sprintf('Der Boost für diesen Captain ist noch %d Sekunden gesperrt.', $e->secondsLeft),
            $e instanceof BackgroundAlreadySetException => sprintf(
                'Dein Hintergrund ist schon gewählt (%s) und bleibt dauerhaft.',
                $e->current->getDisplayName(),
            ),
            default => null,
        };
    }

    private function probeAndSalvage(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Probe\InsufficientResourcesException => self::tooFew($e->resourceType, $e->required, $e->available),
            $e instanceof Probe\MissingProbeLabException => sprintf(
                'Auf dem Planeten %s fehlt ein fertiges %s.',
                $this->planet($e->planetId),
                BuildingType::PROBE_LAB->getLabel(),
            ),
            $e instanceof Probe\ProbeTypeNotAvailableException => sprintf('Die %s hat noch keine Wirkung und lässt sich nicht nutzen.', $e->type->getLabel()),
            $e instanceof Probe\ProbeNotFoundException => 'Diese Sonde gibt es nicht.',
            $e instanceof Probe\ProbeNotReadyException => 'Diese Sonde ist noch im Bau.',
            $e instanceof Probe\ProbeAlreadyLaunchedException => 'Diese Sonde ist schon unterwegs.',
            $e instanceof Probe\ProbeAlreadyUnderwayException => 'In dieses System ist schon eine Sonde von dir unterwegs.',
            $e instanceof Discovery\SystemNotExploredException => 'Dieses System ist noch nicht erkundet. Schick zuerst eine Systemsonde hin.',
            $e instanceof Discovery\SystemNotDiscoveredException => 'Dieses System ist dir noch unbekannt. Ein Teleskop deckt weitere Systeme auf.',
            $e instanceof Discovery\SystemAlreadyExploredException => 'Dieses System ist schon erkundet.',
            $e instanceof Ship\NotASalvageShipException => sprintf('%s kann nicht bergen, das kann nur ein Bergungsschiff.', $this->shipName($e->shipId)),
            $e instanceof Ship\InvalidSalvageTargetException => $e->emptyOf === null
                ? 'Bergen geht nur bei Asteroidenfeldern und Trümmerfeldern.'
                : sprintf('In diesem Feld gibt es nichts mehr zu bergen: %s ist aufgebraucht.', $e->emptyOf->getLabel()),
            $e instanceof Ship\PoiNotFoundException => 'Dieses Bergungsziel gibt es nicht.',
            $e instanceof Ship\InvalidSalvageLimitException => sprintf('Die Grenze der Bergung muss eine ganze Zahl von 1 bis %d sein.', $e->max),
            $e instanceof Ship\ShuttleRefusedException => match ($e->reason) {
                ShuttleRefusal::TARGET_NOT_OWNED => 'Der Zielplanet gehört dir nicht.',
                ShuttleRefusal::FLEET_NOT_ALONE => 'Dieses Schiff fliegt mit anderen in einer Flotte. Löse sie auf, pendeln kann es nur allein.',
            },
            $e instanceof Ship\SalvageTargetNotInSystemException => sprintf('%s ist nicht im selben System wie das Bergungsziel.', $this->shipName($e->shipId)),
            default => null,
        };
    }

    private function common(DomainException $e): ?string
    {
        return match (true) {
            $e instanceof Building\PlanetNotFoundException,
            $e instanceof Planet\PlanetNotFoundException,
            $e instanceof Ship\PlanetNotFoundException,
            $e instanceof Probe\PlanetNotFoundException => 'Diesen Planeten gibt es nicht.',
            $e instanceof Planet\ShipNotFoundException => 'Dieses Schiff gibt es nicht.',
            $e instanceof PlayerNotFoundException => 'Diesen Spieler gibt es nicht.',
            $e instanceof Stock\InsufficientPlayerResourcesException => sprintf(
                'Zu wenig %s: %d nötig, %d vorhanden (auf allen deinen Planeten zusammen).',
                $e->resource->getLabel(),
                $e->required,
                $e->available,
            ),
            $e instanceof Stock\InsufficientStockException => sprintf(
                'Zu wenig %s: %d nötig, %d vorhanden.',
                self::resourceName($e->stock),
                $e->required,
                $e->available,
            ),
            $e instanceof Stock\UnknownResourceVolumeException => sprintf('Für %s ist kein Lagervolumen festgelegt.', $e->type->getLabel()),
            // Schon deutsch, ohne IDs und interne Namen.
            $e instanceof InvalidTimeAdvanceException => $e->getMessage(),
            default => null,
        };
    }

    private function labSelection(Research\InvalidLabSelectionException $e): string
    {
        $planet = $this->planet($e->planetId);
        $lab = BuildingType::RESEARCH_LAB->getLabel();

        return match ($e->reason) {
            LabRefusal::PRIMARY_NOT_OWNED => sprintf('Der Planet %s mit dem Hauptlabor gehört dir nicht.', $planet),
            LabRefusal::PRIMARY_NOT_READY => sprintf('Auf dem Planeten %s fehlt ein fertiges %s als Hauptlabor.', $planet, $lab),
            LabRefusal::BOOSTER_NOT_OWNED => sprintf('Der Planet %s mit dem Zusatzlabor gehört dir nicht.', $planet),
            LabRefusal::BOOSTER_NOT_READY => sprintf('Auf dem Planeten %s fehlt ein fertiges %s als Zusatzlabor.', $planet, $lab),
            LabRefusal::PRIMARY_IN_BOOSTERS => sprintf('Das Labor auf %s kann nicht zugleich Haupt- und Zusatzlabor sein.', $planet),
            LabRefusal::DUPLICATE_BOOSTER => sprintf('Das Zusatzlabor auf %s ist mehrfach gewählt.', $planet),
        };
    }

    private function fleetSelection(Fleet\InvalidFleetCompositionException $e): string
    {
        $ship = $this->shipName($e->shipId);

        return match ($e->refusal) {
            FleetRefusal::PLAYER_NOT_FOUND => 'Diesen Spieler gibt es nicht.',
            FleetRefusal::SHIP_NOT_FOUND => 'Dieses Schiff gibt es nicht.',
            FleetRefusal::SHIP_NOT_READY => sprintf('%s ist noch im Bau.', $ship),
            FleetRefusal::SHIP_IN_FLEET => sprintf('%s gehört schon zu einer Flotte.', $ship),
            FleetRefusal::SHIP_NOT_DOCKED => sprintf('%s liegt an keinem Planeten.', $ship),
            FleetRefusal::SHIP_NOT_AT_OWN_PLANET => sprintf('%s liegt nicht auf einem deiner Planeten.', $ship),
            FleetRefusal::NOT_A_TRANSPORT => sprintf('%s kann kein Kolonieschiff begleiten, das können nur Transporter.', $ship),
            FleetRefusal::DIFFERENT_PLANETS => 'Alle Schiffe einer Flotte müssen auf demselben Planeten liegen.',
        };
    }

    private function prerequisite(ResearchPrerequisite $missing): string
    {
        return match (true) {
            $missing instanceof BuildingLevelPrerequisite => sprintf('das Gebäude %s auf Stufe %d', $missing->buildingType->getLabel(), $missing->level),
            $missing instanceof ResearchLevelPrerequisite => sprintf('die Forschung %s auf Stufe %d', $this->researchName($missing->slug), $missing->level),
            default => 'eine weitere Voraussetzung',
        };
    }

    private function researchName(string $slug): string
    {
        return $this->tree->has($slug) ? $this->tree->get($slug)->name : 'Unbekannte Forschung';
    }

    private function planet(PlanetId $id): string
    {
        $planet = $this->planets->find($id);

        return $planet === null ? '(unbekannt)' : ObjectLabel::planet($planet);
    }

    private function rim(SolarSystemId $id): string
    {
        $system = $this->systems->find($id);

        return $system === null ? '(unbekannt)' : ObjectLabel::place($system);
    }

    private function shipName(?ShipId $id): string
    {
        $ship = $id === null ? null : $this->ships->find($id);

        return $ship === null ? 'Das Schiff' : ObjectLabel::ship($ship);
    }

    private function fleet(FleetId $id): string
    {
        $fleet = $this->fleets->find($id);

        return $fleet === null ? 'Die Flotte' : ObjectLabel::fleet($fleet);
    }

    private static function tooFew(ResourceType $type, int $required, int $available): string
    {
        return sprintf('Zu wenig %s: %d nötig, %d vorhanden.', $type->getLabel(), $required, $available);
    }

    private static function tooFewPeople(int $required, int $free): string
    {
        return sprintf('Zu wenig freie Bevölkerung: %d nötig, %d frei.', $required, $free);
    }

    /**
     * T-320, T-337: Warten hilft nicht, nur ein Depot, bei Schüttgut auch ein größerer Anteil (T-357).
     *
     * @param list<StorageTooSmall> $tooSmall
     */
    private static function tooSmall(array $tooSmall): string
    {
        return implode('', array_map(
            static fn (StorageTooSmall $storage): string => $storage->reshareSuffices ? sprintf(
                ' Der Anteil im %s ist zu klein: Er fasst höchstens %d %s, nötig sind %d. Verteile dort die Anteile neu (Schüttgut aufteilen).',
                $storage->resource->getStorageKind()->getLabel(),
                $storage->storable,
                $storage->resource->getLabel(),
                $storage->required,
            ) : sprintf(
                ' Das Lager ist zu klein: %s fasst höchstens %d %s%s, nötig sind %d. Baue dort ein Depot dieser Art oder baue es aus.',
                $storage->resource->getStorageKind()->getLabel(),
                $storage->storable,
                $storage->resource->getLabel(),
                $storage->isDueToConsumption() ? sprintf(', davon verbraucht die Bevölkerung je Tick %d', $storage->consumption) : '',
                $storage->required,
            ),
            $tooSmall,
        ));
    }

    /** T-357: Bei Schüttgut kann auch der Anteil fehlen, nicht nur Platz. */
    private static function reshareHint(ResourceType $resource): string
    {
        return $resource->getStorageKind() === StorageKind::BULK ? ' Oder verteile die Anteile im Schüttgutlager neu.' : '';
    }

    /** @param array<string, int> $missing ResourceType-Wert => Menge */
    private static function amounts(array $missing): string
    {
        $parts = [];
        foreach ($missing as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, self::resourceName($resource));
        }

        return implode(', ', $parts);
    }

    /** Der StockLedger nennt auch die Bevölkerung einen Bestand. */
    private static function resourceName(string $stock): string
    {
        return ResourceType::tryFrom($stock)?->getLabel() ?? ($stock === 'population' ? 'Bevölkerung' : 'Rohstoffe');
    }
}
