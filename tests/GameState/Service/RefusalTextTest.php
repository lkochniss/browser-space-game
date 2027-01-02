<?php

declare(strict_types=1);

namespace App\Tests\GameState\Service;

use App\Battle\Exception as Battle;
use App\Battle\Exception\NestAttackRefusedException;
use App\Battle\ValueObject\NestAttackRefusal;
use App\Building\Exception as Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Building\ValueObject\IndustrialComplexRefusal;
use App\Common\Exception\InvalidTimeAdvanceException;
use App\Crew\Exception as Crew;
use App\Crew\ValueObject\CrewId;
use App\Faction\Exception\HostileFactionRepLockedException;
use App\Discovery\Exception as Discovery;
use App\Fleet\Exception as Fleet;
use App\Fleet\ValueObject\FleetId;
use App\Fleet\ValueObject\FleetRefusal;
use App\GameState\Service\RefusalText;
use App\GameState\ValueObject\ObjectLabel;
use App\Governor\Exception\GovernorPostRefusedException;
use App\Governor\Exception\GovernorTaskRefusedException;
use App\Governor\ValueObject\GovernorBlocker;
use App\Governor\ValueObject\GovernorBlockerReason;
use App\Governor\ValueObject\GovernorNeed;
use App\Governor\ValueObject\GovernorPostRefusal;
use App\Governor\ValueObject\GovernorProject;
use App\Governor\ValueObject\GovernorTaskRefusal;
use App\Planet\Exception as Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\StorageTooSmall;
use App\Player\Exception as Player;
use App\Player\ValueObject\PlayerBackground;
use App\Player\ValueObject\PlayerId;
use App\POI\Exception\StationConstructionDeprecatedException;
use App\POI\ValueObject\PoiId;
use App\Probe\Exception as Probe;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Research\Exception as Research;
use App\Research\Model\Prerequisite\BuildingLevelPrerequisite;
use App\Research\Model\Prerequisite\ResearchLevelPrerequisite;
use App\Research\Service\ResearchTree;
use App\Research\ValueObject\ResearchId;
use App\Resource\Exception as Stock;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Exception as Ship;
use App\Ship\Model\Ship as ShipModel;
use App\Ship\ValueObject\PropulsionType;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Ship\ValueObject\ShuttleRefusal;
use App\SolarSystem\Exception\SolarSystemNotFoundException;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use App\Trade\Exception as Trade;
use App\Trade\ValueObject\TradeRouteId;
use App\Stargate\Exception\StargateRefusedException;
use App\Stargate\ValueObject\StargateRefusal;
use App\Trade\ValueObject\TradeRouteRefusal;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * T-324: Jede Ablehnung, die Web oder Konsole erreichen kann, hat einen deutschen Text mit lesbaren Namen.
 */
final class RefusalTextTest extends IntegrationTestCase
{
    /**
     * Exceptions, die weder das Web noch die Konsole erreicht, mit allen Dateien, die sie werfen. Wirft sie eine weitere
     * Datei oder bekommt Web oder Konsole die Aktion, gehört ein Text in `RefusalText` und der Eintrag hier weg.
     *
     * @var array<class-string, list<string>>
     */
    private const UNREACHABLE = [
        Battle\InvalidBattleTargetException::class => ['src/Battle/Service/StartBattleCommandService.php'],
        Crew\InsufficientSkillPointsException::class => ['src/Crew/Command/AllocateSkillPointCommandHandler.php'],
        Crew\TierLockViolationException::class => ['src/Crew/Command/AllocateSkillPointCommandHandler.php'],
        HostileFactionRepLockedException::class => ['src/Faction/Service/ReputationService.php'],
        StationConstructionDeprecatedException::class => ['src/POI/Service/BuildSpaceStationCommandService.php'],
        Ship\ShipBlueprintNotFoundException::class => ['src/Ship/Service/ShipBlueprintRegistry.php'],
        Ship\NotATransportShipException::class => [],
        // Ohne eigene Klasse geworfen: hat nie einen Text.
        DomainException::class => ['src/Battle/Service/StartBattleCommandService.php'],
    ];

    public function test_every_reason_that_holds_a_governor_up_has_its_own_text(): void
    {
        $project = new GovernorProject(BuildingType::DEPOT, storageKind: StorageKind::BULK);
        $texts = self::getContainer()->get(RefusalText::class);
        $seen = array_map(static fn (GovernorBlockerReason $reason): string => $texts->forGovernor(new GovernorBlocker(
            GovernorNeed::STORAGE, $reason, $project, ResourceType::IRON_ORE, 200, 150, new Crew\MissingAcademyException(),
        )), GovernorBlockerReason::cases());

        self::assertSame($seen, array_unique($seen));
        self::assertSame('Lager: Depot Stufe 1 (Schüttgutlager) wartet auf Eisenerz: 150 von 200.', $seen[0]);
        self::assertSame('Lager: Depot Stufe 1 (Schüttgutlager): Dafür fehlt eine fertige Akademie.', end($seen));
        foreach ($seen as $text) {
            self::assertStringEndsWith('.', $text);
        }
    }

    public function test_every_domain_exception_has_a_text_or_is_unreachable(): void
    {
        $covered = array_map(static fn (array $case): string => $case[0]::class, $this->cases());
        $classes = self::domainExceptions();
        self::assertGreaterThan(60, count($classes));

        self::assertSame(
            [],
            array_values(array_diff($classes, $covered, array_keys(self::UNREACHABLE))),
            'Neue Domain-Exception: Text in RefusalText ergänzen und hier einen Fall in cases().',
        );
        self::assertSame([], array_values(array_intersect($covered, array_keys(self::UNREACHABLE))));
    }

    public function test_exceptions_without_a_text_are_thrown_only_where_web_and_console_do_not_go(): void
    {
        $throwers = self::throwers();
        foreach (self::UNREACHABLE as $class => $files) {
            self::assertSame($files, $throwers[$class] ?? [], $class . ': erreicht Web oder Konsole sie jetzt? Dann braucht sie einen Text.');
        }
    }

    public function test_texts_are_german_with_readable_names_and_the_same_numbers(): void
    {
        $texts = self::getContainer()->get(RefusalText::class);
        foreach ($this->cases() as [$exception, $expected]) {
            $text = $texts->for($exception);

            self::assertSame($expected, $text, $exception::class);
            self::assertNoInternalNames($text);
        }
    }

    public function test_every_prerequisite_of_the_tree_is_named(): void
    {
        $texts = self::getContainer()->get(RefusalText::class);
        foreach (self::getContainer()->get(ResearchTree::class)->all() as $node) {
            foreach ($node->prerequisites as $missing) {
                $text = $texts->for(new Research\PrerequisiteNotMetException($node->slug, $missing));

                self::assertMatchesRegularExpression('/braucht zuerst (das Gebäude|die Forschung) .+ auf Stufe \d+\.$/', $text);
                self::assertStringNotContainsString('Unbekannte Forschung', $text);
                self::assertNoInternalNames($text);
            }
        }
    }

    public function test_an_exception_without_a_text_hides_its_message(): void
    {
        self::assertSame(RefusalText::FALLBACK, self::getContainer()->get(RefusalText::class)->for(new DomainException('iron_bar')));
    }

    public function test_exception_messages_stay_as_they_were_for_the_log(): void
    {
        $id = PlanetId::generate();
        $lab = Research\InvalidLabSelectionException::class;

        self::assertSame(
            [
                "Primary-Lab-Planet $id gehört nicht dem Player.",
                "Primary-Lab-Planet $id hat kein fertiges RESEARCH_LAB.",
                "Booster-Lab-Planet $id gehört nicht dem Player.",
                "Booster-Lab-Planet $id hat kein fertiges RESEARCH_LAB.",
                "Primary-Planet $id darf nicht gleichzeitig Booster sein.",
                "Booster-Planet $id ist mehrfach angegeben.",
                'depot braucht eine Lagerart, die vergrößert wird.',
                'hub hat keine wählbare Lagerart.',
            ],
            array_map(static fn (DomainException $e): string => $e->getMessage(), [
                $lab::primaryNotOwned($id),
                $lab::primaryLabNotReady($id),
                $lab::boosterNotOwned($id),
                $lab::boosterLabNotReady($id),
                $lab::primaryInBoosters($id),
                $lab::duplicateBooster($id),
                Building\InvalidStorageKindException::missing(BuildingType::DEPOT),
                Building\InvalidStorageKindException::notSupported(BuildingType::HUB),
            ]),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function internalNames(): iterable
    {
        yield 'UUID' => ['Planet 26eca819-0000-4000-8000-000000000001 fehlt'];
        yield 'Rohstoff' => ['Zu wenig iron_bar: 5'];
        yield 'Rohstoff ohne Unterstrich' => ['Es fehlt: 5 water'];
        yield 'Gebäude' => ['braucht hq L2'];
        yield 'Konstante' => ['kein fertiges RESEARCH_LAB'];
        yield 'Konstante ohne Unterstrich' => ['needs a finished SHIPYARD'];
    }

    #[DataProvider('internalNames')]
    public function test_the_check_recognizes_internal_names(string $text): void
    {
        self::assertNotSame([], self::internalNamesIn($text));
    }

    /**
     * Mindestens ein Fall je Exception mit Text, dazu jede Variante.
     *
     * @return list<array{DomainException, string}>
     */
    private function cases(): array
    {
        $system = SolarSystem::generate(SolarSystemId::generate());
        $planet = \App\Planet\Model\Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($planet);
        $ship = new ShipModel(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $ship->setPlanet($planet);
        foreach ([$system, $planet, $ship] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();

        $planetId = $planet->getId();
        $shipId = $ship->getId();
        $on = ObjectLabel::planet($planet);
        $name = ObjectLabel::ship($ship);
        self::assertStringStartsWith('Kolonieschiff #', $name);
        $building = BuildingId::generate();
        $fleet = FleetId::generate();
        $missing = ['water' => 3, 'oxygen' => 1];
        $captain = \App\Crew\Model\Crew::startTraining(new \App\Player\Model\Player(PlayerId::generate()), \App\Crew\ValueObject\CrewType::CAPTAIN, new \DateTimeImmutable());

        return [
            [new Building\InsufficientResourcesException(ResourceType::IRON_ORE, 50, 1), 'Zu wenig Eisenerz: 50 nötig, 1 vorhanden.'],
            [new Building\InsufficientPopulationException(5, 2), 'Zu wenig freie Bevölkerung: 5 nötig, 2 frei.'],
            [new Building\BuildingLockedException(BuildingType::SHIPYARD, 'shipbuilding', 1), 'Raumwerft braucht die Forschung Schiffbau auf Stufe 1.'],
            [new Building\BuildingAlreadyExistsException(BuildingType::HQ), 'Hauptquartier gibt es auf jedem Planeten nur einmal. Bau das vorhandene Gebäude aus.'],
            [new Building\BuildingAlreadyExistsException(BuildingType::SPACEPORT), 'Raumhafen gibt es auf jedem Planeten nur einmal.'],
            [new Building\BuildingMaxLevelReachedException(BuildingType::SPACEPORT, 1), 'Raumhafen ist schon auf der höchsten Stufe 1.'],
            [new Building\BuildingWithoutEffectException(BuildingType::TEMPLE, false), 'Tempel hat noch keine Wirkung und lässt sich deshalb nicht bauen oder ausbauen.'],
            [new Building\BuildingWithoutEffectException(BuildingType::TRITIUM_MINE, true), 'Tritiummine geht hier nicht: Auf diesem Planeten gibt es kein Vorkommen.'],
            [new Building\SpaceportNotNeededException(), 'Dein Heimatplanet hat schon einen Raumhafen, du brauchst dort keinen zu bauen.'],
            [new Building\PlanetSlotsFullException(9, 10, 2), 'Zu wenig Bauplätze: 9 von 10 belegt, der Bau braucht 2. Bau vorhandene Gebäude aus oder besiedle einen größeren Planeten.'],
            [new Building\BuildQueueFullException(4, 3), 'Bauschlange voll: 4 von 3 Warteplätzen belegt. Warte, bis der nächste Auftrag startet, oder entferne einen.'],
            [new Building\ConstructionBusyException(), 'Auf dem Planeten wird gerade gebaut, oder ein Auftrag wartet. Der Gouverneur beginnt erst, wenn die Bauschlange leer und ein Bau frei ist.'],
            [new Building\BuildOrderNotFoundException($building), 'Dieser Auftrag wartet nicht mehr: Er läuft schon oder wurde entfernt.'],
            [new Building\BuildingOrderWaitingException(BuildingType::HUB, $building, BuildJob::UPGRADE), 'Für Hub wartet schon ein Ausbau in der Bauschlange. Entferne ihn zuerst.'],
            [Building\InvalidStorageKindException::missing(BuildingType::DEPOT), 'Depot: Wähle eine Lagerart, die vergrößert wird.'],
            [Building\InvalidStorageKindException::notSupported(BuildingType::HUB), 'Hub hat keine wählbare Lagerart.'],
            [new Building\BuildingNotDamagedException($building), 'Das Gebäude ist nicht beschädigt, es gibt nichts zu reparieren.'],
            [new Building\RepairCooldownActiveException($building, 3660), 'Das Gebäude wurde gerade erst repariert. Die nächste Reparatur geht in 1 h 1 min.'],
            [new Building\BuildingUnderConstructionException(BuildingType::HUB, $building), 'Hub ist noch im Bau. Das geht erst, wenn der laufende Bau fertig ist.'],
            [new Building\BuildingBeingDemolishedException(BuildingType::HUB, $building), 'Hub wird gerade abgerissen.'],
            [new Building\BuildingNotDemolishableException(BuildingType::HQ), 'Hauptquartier lässt sich nicht abreißen.'],
            [new Building\BuildingNotDemolishableException(BuildingType::HUB), 'Hub lässt sich nicht abreißen: Ein Planet braucht mindestens ein wirkendes Gebäude dieser Art.'],
            [new Building\BuildingNotDemolishableException(BuildingType::IRON_MINE), 'Eisenmine lässt sich nicht abreißen: Es ist die letzte wirkende. Nur eine Kolonie mit fertigem Raumhafen kommt ohne aus.'],
            [new Building\BuildingNotDemolishableException(BuildingType::SPACEPORT), 'Raumhafen lässt sich nicht abreißen, solange auf dem Planeten ein Industriekomplex steht.'],
            [new Building\IndustrialComplexSiteException(IndustrialComplexRefusal::HOME_PLANET), 'Der Industriekomplex geht nur auf einer Kolonie, nicht auf deinem Heimatplaneten.'],
            [new Building\IndustrialComplexSiteException(IndustrialComplexRefusal::NEEDS_SPACEPORT), 'Der Industriekomplex braucht einen fertigen Raumhafen auf dem Planeten.'],
            [new Building\IndustrialComplexSiteException(IndustrialComplexRefusal::HAS_MINES), 'Neben dem Industriekomplex gibt es keine Minen. Reiß erst alle Minen auf dem Planeten ab.'],
            [new Building\MineOnIndustrialWorldException(BuildingType::COAL_MINE), 'Kohlemine geht hier nicht: Auf einem Planeten mit Industriekomplex gibt es keine Minen.'],
            [new Planet\InvalidStorageLimitException(101), 'Eine Lagergrenze liegt zwischen 0 und 100 %.'],
            [Planet\InvalidBulkSharesException::forSum(99), 'Die Anteile im Schüttgutlager ergeben zusammen 99 %, es müssen genau 100 % sein.'],
            [Planet\InvalidBulkSharesException::forEntry('coal', -1), 'Jeder Anteil im Schüttgutlager ist eine ganze Zahl von 0 bis 100 %.'],
            [new Planet\BulkStorageLimitException(ResourceType::COAL), 'Kohle liegt im Schüttgutlager: Dort setzt du alle Anteile zusammen (Schüttgut aufteilen).'],
            [new Planet\InvalidDiscardAmountException(0), 'Die Menge muss mindestens 1 sein.'],
            [new Building\BuildingNotInProgressException($building), 'Das Gebäude ist schon fertig. Abbrechen geht nur, solange ein Bau oder Ausbau läuft.'],
            [new Building\BuildingNotFoundException($planetId, $building), 'Dieses Gebäude gibt es auf dem Planeten nicht.'],
            [new Building\PlanetNotFoundException($planetId), 'Diesen Planeten gibt es nicht.'],

            [new Research\InsufficientResearchResourcesException('iron_ore', 100, 99), 'Zu wenig Eisenerz für die Forschung: 100 nötig, 99 vorhanden (auf allen deinen Planeten zusammen).'],
            [new Research\ResearchLabMissingException(), 'Dafür fehlt ein fertiges Forschungslabor auf einem deiner Planeten.'],
            [new Research\AlreadyResearchingException('metallurgy'), 'Es läuft schon die Forschung Metallurgie. Mehr als eine gleichzeitig geht nicht.'],
            [new Research\MaxLevelReachedException('basic_mining', 1), 'Grundlagen-Bergbau ist schon auf der höchsten Stufe 1.'],
            [new Research\PrerequisiteNotMetException('astronomy', new BuildingLevelPrerequisite(BuildingType::HQ, 2)), 'Astronomie braucht zuerst das Gebäude Hauptquartier auf Stufe 2.'],
            [new Research\PrerequisiteNotMetException('metallurgy', new ResearchLevelPrerequisite('basic_mining', 1)), 'Metallurgie braucht zuerst die Forschung Grundlagen-Bergbau auf Stufe 1.'],
            [new Research\LabLevelTooLowException('ftl_warp', 6, 4.5), 'Warp-Antrieb (FTL Tier-2) braucht Labor-Stufe 6, wirksam ist Stufe 4,50. Bau ein Forschungslabor aus.'],
            [Research\InvalidLabSelectionException::primaryNotOwned($planetId), "Der Planet $on mit dem Hauptlabor gehört dir nicht."],
            [Research\InvalidLabSelectionException::primaryLabNotReady($planetId), "Auf dem Planeten $on fehlt ein fertiges Forschungslabor als Hauptlabor."],
            [Research\InvalidLabSelectionException::boosterNotOwned($planetId), "Der Planet $on mit dem Zusatzlabor gehört dir nicht."],
            [Research\InvalidLabSelectionException::boosterLabNotReady($planetId), "Auf dem Planeten $on fehlt ein fertiges Forschungslabor als Zusatzlabor."],
            [Research\InvalidLabSelectionException::primaryInBoosters($planetId), "Das Labor auf $on kann nicht zugleich Haupt- und Zusatzlabor sein."],
            [Research\InvalidLabSelectionException::duplicateBooster($planetId), "Das Zusatzlabor auf $on ist mehrfach gewählt."],
            [new Research\ResearchQueueFullException(3), 'Die Forschungs-Warteschlange ist voll (3 Plätze).'],
            [new Research\ResearchNotQueuedException(ResearchId::generate()), 'Diese Forschung steht nicht in deiner Warteschlange.'],
            [new Research\ResearchNodeNotFoundException('mining_efficiency_1'), 'Diese Forschung gibt es nicht.'],

            [new Ship\MissingCaptainException(ShipClass::FRIGATE_MK1), 'Für den Bau (Fregatte Mk I) brauchst du einen freien Captain.'],
            [new Ship\MissingShipyardLevelException(ShipClass::DESTROYER_MK1, 3, 1), 'Für den Bau (Zerstörer Mk I) braucht die Raumwerft Stufe 3, sie hat Stufe 1.'],
            [new Ship\ShipClassResearchNotMetException(ShipClass::FRIGATE_MK2, 'frigate_mk2'), 'Für den Bau (Fregatte Mk II) fehlt die Forschung Frigate Mk II.'],
            [new Ship\MissingShipyardException($planetId), "Auf dem Planeten $on fehlt eine fertige Raumwerft."],
            [new Ship\InsufficientResourcesException(ResourceType::IRON_BAR, 150, 120), 'Zu wenig Eisenbarren: 150 nötig, 120 vorhanden.'],
            [new Ship\InsufficientPopulationException(20, 7), 'Zu wenig freie Bevölkerung: 20 nötig, 7 frei.'],
            [new Ship\PlanetNotFoundException($planetId), 'Diesen Planeten gibt es nicht.'],
            [new Ship\InsufficientCargoException($shipId, 'iron_ore', 30, 20), 'Zu wenig Eisenerz an Bord: 30 nötig, 20 vorhanden.'],
            [new Ship\InsufficientCargoException($shipId, 'pop', 3, 1), 'Zu wenig Bevölkerung an Bord: 3 nötig, 1 vorhanden.'],
            [new Ship\ShipCargoOverflowException($shipId, 400, 300), 'Der Laderaum ist zu klein: 400 m³ nötig, 300 m³ frei.'],
            [new Ship\CargoCapacityExceededException($shipId, 50, 10), 'Das Lager der Raumstation ist voll: 50 Einheiten nötig, 10 frei.'],
            [new Ship\PlanetStorageFullException(ResourceType::WATER, 10, 5), 'Das Lager ist zu voll: Von 10 Wasser passen nur 5 hinein. Es wurde nichts entladen.'],
            [new Ship\ShipNotFoundException($shipId), 'Dieses Schiff gibt es nicht.'],
            [new Ship\InvalidJettisonAmountException(0), 'Die Menge muss mindestens 1 sein.'],
            [new Ship\CargoNeededForFlightException(ResourceType::WATER, 5), 'Die Flotte braucht Wasser noch für den Flug oder den Heimweg. Höchstens 5 lassen sich abwerfen.'],
            [new Ship\ShipNotReadyException($shipId), "$name ist noch im Bau."],
            [new Ship\ShipUnderRepairException($shipId), "$name wird gerade repariert."],
            [new Ship\ShipRepairRefusedException(\App\Ship\ValueObject\ShipRepairRefusal::NO_SHIPYARD), 'Auf diesem Planeten steht keine fertige Raumwerft.'],
            [new Ship\ShipNotDockedException($shipId), "$name liegt an keinem Planeten."],
            [new Ship\SpaceportRequiredException(ResourceType::IRON_BAR), 'Eisenbarren bleibt an Bord: Ohne fertigen Raumhafen lassen sich hier nur Wasser, Nahrung, Sauerstoff, Erze, Kohle und andere geförderte Rohstoffe entladen.'],
            [new Ship\LoadNotAtOwnStockException($shipId), "$name liegt an keinem deiner Planeten und an keiner deiner Raumstationen. Laden geht nur dort."],
            [new Ship\UnloadNotAtOwnPlanetException($shipId), "$name liegt auf keinem deiner Planeten. Entladen geht nur dort."],
            [new Fleet\EmptyFleetException(), 'Wähle mindestens ein Schiff für die Flotte.'],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::PLAYER_NOT_FOUND), 'Diesen Spieler gibt es nicht.'],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::SHIP_NOT_FOUND, $shipId), 'Dieses Schiff gibt es nicht.'],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::SHIP_NOT_READY, $shipId), "$name ist noch im Bau."],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::SHIP_IN_FLEET, $shipId), "$name gehört schon zu einer Flotte."],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::SHIP_NOT_DOCKED, $shipId), "$name liegt an keinem Planeten."],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::SHIP_NOT_AT_OWN_PLANET, $shipId), "$name liegt nicht auf einem deiner Planeten."],
            [new Fleet\InvalidFleetCompositionException('x', FleetRefusal::DIFFERENT_PLANETS), 'Alle Schiffe einer Flotte müssen auf demselben Planeten liegen.'],

            [new Ship\InsufficientShipSuppliesException($missing, 80, true), 'Die Vorräte der Schiffe reichen nicht. Nötig sind je 80 Wasser, Nahrung und Sauerstoff. Es fehlt: 3 Wasser, 1 Sauerstoff.'],
            [new Ship\InsufficientShipSuppliesException($missing, 1, false), 'Die Vorräte der Schiffe reichen nicht. Nötig sind je 1 Wasser, Nahrung und Sauerstoff. Es fehlt: 3 Wasser, 1 Sauerstoff. Schiffe tanken nur auf deinen eigenen Planeten.'],
            [new Ship\InsufficientShipSuppliesException($missing, 80, true, 40), 'Die Vorräte der Schiffe reichen nicht. Nötig sind je 80 Wasser, Nahrung und Sauerstoff, davon 40 für den Rückweg zu deinem nächsten Planeten. Es fehlt: 3 Wasser, 1 Sauerstoff. Schiffe tanken nur auf deinen eigenen Planeten.'],
            [new Fleet\StopoverSuppliesMissingException($planet, $missing), "Auf dem Zwischenstopp $on kann das Schiff nicht genug tanken. Es fehlt: 3 Wasser, 1 Sauerstoff. Bring zuerst Vorräte dorthin, keine andere Route hat genug."],
            [new Ship\FlightOutOfRangeException(ShipType::TRANSPORT_SMALL, 90, 48), 'Der Flug braucht je 90 Wasser, Nahrung und Sauerstoff, der Tank (Kleiner Transporter) fasst aber nur je 48, und keiner deiner Planeten passt als Zwischenstopp.'],
            [new Ship\FlightOutOfRangeException(ShipType::TRANSPORT_SMALL, 90, 48, 45), 'Der Flug braucht je 90 Wasser, Nahrung und Sauerstoff, davon 45 für den Rückweg, denn Schiffe tanken nur auf deinen eigenen Planeten, der Tank (Kleiner Transporter) fasst aber nur je 48, und keiner deiner Planeten passt als Zwischenstopp.'],
            // T-366: Zum eigenen Planeten fällt der Hinweis aufs Tanken weg.
            [(new Ship\InsufficientShipSuppliesException($missing, 80, false))->forOwnTarget(), 'Die Vorräte der Schiffe reichen nicht. Nötig sind je 80 Wasser, Nahrung und Sauerstoff. Es fehlt: 3 Wasser, 1 Sauerstoff. Hier wird nicht getankt.'],
            [(new Ship\InsufficientShipSuppliesException($missing, 80, true, 40))->forOwnTarget(), 'Die Vorräte der Schiffe reichen nicht. Nötig sind je 80 Wasser, Nahrung und Sauerstoff, davon 40 für den Rückweg. Es fehlt: 3 Wasser, 1 Sauerstoff.'],
            [(new Ship\FlightOutOfRangeException(ShipType::TRANSPORT_SMALL, 90, 48, 45))->forOwnTarget(), 'Der Flug braucht je 90 Wasser, Nahrung und Sauerstoff, davon 45 für den Rückweg, der Tank (Kleiner Transporter) fasst aber nur je 48, und keiner deiner Planeten passt als Zwischenstopp.'],
            [new Fleet\JumpRangeExceededException(5, PropulsionType::HYPERDRIVE), 'Das Ziel ist 5 Schritte entfernt, dein Hyperraum-Antrieb (FTL Tier-1) schafft nur 2 je Sprung, und kein System dazwischen schließt die Lücke. Erforsche einen besseren Antrieb.'],
            [new Fleet\RouteUnavailableException(), 'Die gewählte Route geht nicht mehr. Öffne die Vorschau neu und wähle eine andere.'],
            [new Fleet\InterSystemTravelLockedException(), 'Flüge in andere Systeme brauchen die Forschung Hyperraum-Antrieb (FTL Tier-1) auf Stufe 1.'],
            [new Fleet\SameOriginAndTargetException($planetId), "Start und Ziel sind gleich: $on."],
            [new Fleet\SameOriginAndTargetException($system->getId()), 'Start und Ziel sind gleich: ' . ObjectLabel::place($system) . '.'],
            [new Fleet\FleetAtRimException($fleet), 'Die Flotte liegt am Rand eines Systems. Auflösen geht nur auf einem deiner Planeten.'],
            [new Fleet\FleetNotAtOwnPlanetException($fleet), 'Die Flotte liegt auf keinem deiner Planeten. Auflösen geht nur dort, sonst säßen die Schiffe fest.'],
            [new SolarSystemNotFoundException($system->getId()), 'Dieses Sonnensystem gibt es nicht.'],
            [new Fleet\FleetAlreadyInTransitException($fleet), 'Die Flotte ist gerade unterwegs. Warte, bis sie ankommt.'],
            [new Fleet\NoFlightToAbortException($fleet), 'Diese Flotte ist auf keinem Flug, der sich jetzt abbrechen lässt.'],
            [new Fleet\FleetNotFoundException($fleet), 'Diese Flotte gibt es nicht.'],

            [new Planet\InsufficientColonyProvisionsException(ResourceType::COAL, 25, 4), 'Die Kolonie braucht 25 Kohle vom Abflugplaneten (Tankfüllung mitgezählt), vorhanden sind nur 4.'],
            [new Planet\InsufficientColonyProvisionsException(ResourceType::WATER, 3075, 1000, [
                new StorageTooSmall(ResourceType::WATER, 3075, 2000),
                new StorageTooSmall(ResourceType::FOOD, 3075, 2000),
            ]), 'Die Kolonie braucht 3075 Wasser vom Abflugplaneten (Tankfüllung mitgezählt), vorhanden sind nur 1000.'
                . ' Das Lager ist zu klein: Wassertank fasst höchstens 2000 Wasser, nötig sind 3075. Baue dort ein Depot dieser Art oder baue es aus.'
                . ' Das Lager ist zu klein: Kühllager fasst höchstens 2000 Nahrung, nötig sind 3075. Baue dort ein Depot dieser Art oder baue es aus.'],
            // T-337: Die Menge passt ins Lager, nur der Verbrauch hält den Bestand darunter.
            [new Planet\InsufficientColonyProvisionsException(ResourceType::WATER, 3075, 3062, [new StorageTooSmall(ResourceType::WATER, 3075, 3100, 38)]),
                'Die Kolonie braucht 3075 Wasser vom Abflugplaneten (Tankfüllung mitgezählt), vorhanden sind nur 3062.'
                . ' Das Lager ist zu klein: Wassertank fasst höchstens 3100 Wasser, davon verbraucht die Bevölkerung je Tick 38, nötig sind 3075. Baue dort ein Depot dieser Art oder baue es aus.'],
            [new Ship\InsufficientShipSuppliesException($missing, 80, true, 0, [new StorageTooSmall(ResourceType::WATER, 2034, 2100, 67)]),
                'Die Vorräte der Schiffe reichen nicht. Nötig sind je 80 Wasser, Nahrung und Sauerstoff. Es fehlt: 3 Wasser, 1 Sauerstoff.'
                . ' Das Lager ist zu klein: Wassertank fasst höchstens 2100 Wasser, davon verbraucht die Bevölkerung je Tick 67, nötig sind 2034. Baue dort ein Depot dieser Art oder baue es aus.'],
            [new Fleet\StopoverSuppliesMissingException($planet, $missing, [new StorageTooSmall(ResourceType::FOOD, 2052, 2100, 49)]),
                "Auf dem Zwischenstopp $on kann das Schiff nicht genug tanken. Es fehlt: 3 Wasser, 1 Sauerstoff. Bring zuerst Vorräte dorthin, keine andere Route hat genug."
                . ' Das Lager ist zu klein: Kühllager fasst höchstens 2100 Nahrung, davon verbraucht die Bevölkerung je Tick 49, nötig sind 2052. Baue dort ein Depot dieser Art oder baue es aus.'],
            [new Planet\PlanetCapReachedException(5, 6), 'Dein Planeten-Limit ist erreicht (5 von 6). Die Forschung Logistik-Optimierung und das Sternentor erhöhen es.'],
            [new Planet\PlanetAlreadyClaimedException($planetId), "Der Planet $on gehört schon einem Spieler."],
            [new Planet\ColonyFlightAlreadyUnderwayException($planetId), 'Zu diesem Planeten ist schon ein Kolonieschiff von dir unterwegs.'],
            [new Planet\NoColonyFlightException($fleet), 'Diese Flotte ist nicht unterwegs, um eine Kolonie zu gründen.'],
            [new Planet\ColonyShipNotDockedException($shipId), "$name liegt auf keinem deiner Planeten. Nur dort lädt es die Vorräte für eine Kolonie."],
            [new Planet\NotAColonyShipException(ShipId::generate(), ShipType::SALVAGE), 'Das Schiff kann keine Kolonie gründen, das kann nur ein Kolonieschiff.'],
            [new Planet\ShipNotReadyException($shipId), "$name ist noch im Bau."],
            [new Planet\ShipNotFoundException($shipId), 'Dieses Schiff gibt es nicht.'],
            [new Planet\PlanetNotFoundException($planetId), 'Diesen Planeten gibt es nicht.'],
            [new Trade\ShipAlreadyBoundException($shipId), 'Dieses Schiff gehört schon zu einer Handelsroute oder Flotte.'],
            [new Trade\TradeRouteNotFoundException(TradeRouteId::generate()), 'Diese Handelsroute gibt es nicht.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::SAME_PLANET), 'Quelle und Ziel müssen verschiedene Planeten sein.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::PLANET_NOT_OWNED), 'Eine Handelsroute verbindet nur deine eigenen Planeten.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::SHIP_NOT_DOCKED), 'Das Schiff liegt nicht an der Quelle der Route.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::NOT_A_TRANSPORT), 'Handelsrouten fahren nur Transporter.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::CARGO_TOO_SMALL), 'Der Laderaum des Schiffs ist zu klein für diese Menge.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::NO_GOODS), 'Wähle mindestens eine Ware für die Hinfahrt.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::GOOD_MISSING), 'Wähle zu jeder Menge eine Ware.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::TOO_MANY_GOODS), 'Eine Route trägt höchstens 3 Waren je Richtung.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::DUPLICATE_GOOD, ResourceType::WATER), 'Wasser steht in derselben Richtung doppelt.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::SAME_GOOD_BOTH_WAYS, ResourceType::WATER), 'Wasser kann nicht hin und zurück fahren. Wähle eine Richtung.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::INVALID_TARGET, ResourceType::WATER), 'Wasser: Die Zielmenge muss eine ganze Zahl ab 1 sein.'],
            [new Trade\InvalidTradeRouteException(TradeRouteRefusal::INVALID_RESERVE, ResourceType::WATER), 'Wasser: Der Mindestbestand muss eine ganze Zahl ab 0 sein.'],

            [new Player\PlayerNotFoundException(PlayerId::generate()), 'Diesen Spieler gibt es nicht.'],
            [new Stock\InsufficientStockException('iron_bar', 5, 3), 'Zu wenig Eisenbarren: 5 nötig, 3 vorhanden.'],
            [new Stock\InsufficientStockException('population', 5, 3), 'Zu wenig Bevölkerung: 5 nötig, 3 vorhanden.'],
            [new Stock\UnknownResourceVolumeException(ResourceType::WATER), 'Für Wasser ist kein Lagervolumen festgelegt.'],
            [new Crew\CrewNotFoundException(CrewId::generate()), 'Dieses Mitglied des Kaders gibt es nicht.'],
            [new Crew\CrewNotIdleException($captain), 'Dieser Captain ist gerade nicht frei.'],
            [new Crew\CrewCapReachedException(2, 3), 'Dein Kader ist voll (2 von 3). Ein Offiziersquartier schafft mehr Plätze.'],
            [new GovernorPostRefusedException(GovernorPostRefusal::NOT_A_GOVERNOR), 'Nur ein Gouverneur kann einen Planeten führen.'],
            [new GovernorPostRefusedException(GovernorPostRefusal::HOME_PLANET), 'Deine Heimat führst du selbst. Gouverneure gibt es nur auf Kolonien.'],
            [new GovernorPostRefusedException(GovernorPostRefusal::PLANET_TAKEN), 'Dieser Planet hat schon einen Gouverneur.'],
            [new GovernorPostRefusedException(GovernorPostRefusal::NOT_IN_OFFICE), 'Dieser Gouverneur führt gerade keinen Planeten.'],
            [new GovernorTaskRefusedException(GovernorTaskRefusal::SAME_PLANET), 'Das Ziel muss ein anderer Planet sein als der des Gouverneurs.'],
            [new GovernorTaskRefusedException(GovernorTaskRefusal::INVALID_AMOUNT), 'Die Menge je Tag muss eine ganze Zahl von 4 bis 1000000 sein.'],
            [new GovernorTaskRefusedException(GovernorTaskRefusal::NOT_PRODUCIBLE), 'Trümmer lassen sich nicht erzeugen. Wähle einen anderen Rohstoff.'],
            [new NestAttackRefusedException(NestAttackRefusal::UNKNOWN_NEST), 'Dieses Piratennest gibt es nicht.'],
            [new NestAttackRefusedException(NestAttackRefusal::NOT_STANDING), 'Dieses Piratennest ist zerstört und noch nicht zurück.'],
            [new NestAttackRefusedException(NestAttackRefusal::NO_FLEET_IN_SYSTEM), 'Keine deiner Flotten liegt im System dieses Piratennests.'],
            [new NestAttackRefusedException(NestAttackRefusal::IN_TRANSIT), 'Diese Flotte ist im Flug. Angreifen kann sie erst nach der Ankunft.'],
            [new NestAttackRefusedException(NestAttackRefusal::NO_WARSHIP), 'Diese Flotte hat kein Kampfschiff.'],
            [new StargateRefusedException(StargateRefusal::UNKNOWN_STAGE, 9), 'Diese Stufe hat das Sternentor nicht.'],
            [new StargateRefusedException(StargateRefusal::ALREADY_DONE, 1), 'Stufe 1 des Sternentors ist schon fertig.'],
            [new StargateRefusedException(StargateRefusal::ALREADY_STARTED, 1), 'Stufe 1 des Sternentors ist schon begonnen.'],
            [new StargateRefusedException(StargateRefusal::PREVIOUS_STAGE_OPEN, 2), 'Zuerst muss Stufe 1 des Sternentors fertig sein.'],
            [new StargateRefusedException(StargateRefusal::NOT_ENOUGH_PLANETS, 1, 2, 1), 'Stufe 1 des Sternentors braucht mindestens 2 eigene Planeten, du hast 1.'],
            [new StargateRefusedException(StargateRefusal::NOTHING_STARTED), 'Am Sternentor ist keine Stufe begonnen.'],
            [new Crew\NotACaptainException($captain), 'Das geht nur mit einem Captain.'],
            [new Crew\MissingAcademyException(), 'Dafür fehlt eine fertige Akademie.'],
            [new Crew\ShipAlreadyHasCaptainException($shipId), "$name hat schon einen Captain."],
            [new Crew\BoostCooldownActiveException($captain, 3600), 'Der Boost für diesen Captain ist noch 3600 Sekunden gesperrt.'],
            [new Player\BackgroundAlreadySetException(PlayerBackground::TECH_ADEPT), 'Dein Hintergrund ist schon gewählt (Tech-Adept) und bleibt dauerhaft.'],
            [new Stock\InsufficientPlayerResourcesException(ResourceType::IRON_BAR, 500, 3), 'Zu wenig Eisenbarren: 500 nötig, 3 vorhanden (auf allen deinen Planeten zusammen).'],
            [new Probe\InsufficientResourcesException(ResourceType::IRON_BAR, 50, 3), 'Zu wenig Eisenbarren: 50 nötig, 3 vorhanden.'],
            [new Probe\MissingProbeLabException($planetId), "Auf dem Planeten $on fehlt ein fertiges Sondenlabor."],
            [new Probe\ProbeTypeNotAvailableException(ProbeType::ORBITAL), 'Die Orbitalsonde hat noch keine Wirkung und lässt sich nicht nutzen.'],
            [new Probe\ProbeNotFoundException(ProbeId::generate()), 'Diese Sonde gibt es nicht.'],
            [new Probe\ProbeNotReadyException(ProbeId::generate()), 'Diese Sonde ist noch im Bau.'],
            [new Probe\ProbeAlreadyLaunchedException(ProbeId::generate()), 'Diese Sonde ist schon unterwegs.'],
            [new Probe\ProbeAlreadyUnderwayException(SolarSystemId::generate()), 'In dieses System ist schon eine Sonde von dir unterwegs.'],
            [new Discovery\SystemNotExploredException(SolarSystemId::generate()), 'Dieses System ist noch nicht erkundet. Schick zuerst eine Systemsonde hin.'],
            [new Discovery\SystemNotDiscoveredException(SolarSystemId::generate()), 'Dieses System ist dir noch unbekannt. Ein Teleskop deckt weitere Systeme auf.'],
            [new Discovery\SystemAlreadyExploredException(SolarSystemId::generate()), 'Dieses System ist schon erkundet.'],
            [new Probe\PlanetNotFoundException($planetId), 'Diesen Planeten gibt es nicht.'],
            [new Ship\NotASalvageShipException($shipId, ShipType::COLONY_SHIP), "$name kann nicht bergen, das kann nur ein Bergungsschiff."],
            [new Ship\InvalidSalvageTargetException(PoiId::generate(), 'x'), 'Bergen geht nur bei Asteroidenfeldern und Trümmerfeldern.'],
            [new Ship\InvalidSalvageTargetException(PoiId::generate(), 'x', ResourceType::IRON_ORE), 'In diesem Feld gibt es nichts mehr zu bergen: Eisenerz ist aufgebraucht.'],
            [new Ship\PoiNotFoundException(PoiId::generate()), 'Dieses Bergungsziel gibt es nicht.'],
            [new Ship\InvalidSalvageLimitException(10), 'Die Grenze der Bergung muss eine ganze Zahl von 1 bis 10 sein.'],
            [new Ship\ShuttleRefusedException(ShuttleRefusal::TARGET_NOT_OWNED), 'Der Zielplanet gehört dir nicht.'],
            [new Ship\ShuttleRefusedException(ShuttleRefusal::FLEET_NOT_ALONE), 'Dieses Schiff fliegt mit anderen in einer Flotte. Löse sie auf, pendeln kann es nur allein.'],
            [new Ship\ShipTypeResearchNotMetException(ShipType::SALVAGE_LARGE, 'heavy_salvage'), 'Für den Bau (Großes Bergungsschiff) fehlt die Forschung Schwere Bergung.'],
            [new Ship\SalvageTargetNotInSystemException($shipId), "$name ist nicht im selben System wie das Bergungsziel."],

            [InvalidTimeAdvanceException::notPositive(0), 'Vorspulen braucht mindestens 1 Sekunde, angegeben: 0.'],
            [InvalidTimeAdvanceException::tooLong(700_000, 604_800), 'Vorspulen geht um höchstens 7 Tage auf einmal (604800 Sekunden), angegeben: 700000.'],
            [InvalidTimeAdvanceException::tooFar(900), 'Vorspulen um 900 Sekunden geht nicht: zu weit in der Zukunft.'],
        ];
    }

    private static function assertNoInternalNames(string $text): void
    {
        self::assertSame([], self::internalNamesIn($text), $text);
    }

    /** @return list<string> UUIDs, Enum-Werte, Enum-Namen und Slugs im Text */
    private static function internalNamesIn(string $text): array
    {
        $names = [];
        foreach ([...BuildingType::cases(), ...ResourceType::cases(), ...ShipType::cases(), ...PropulsionType::cases()] as $case) {
            array_push($names, $case->value, $case->name);
        }
        preg_match_all('/[0-9a-f]{8}-[0-9a-f]{4}-|\b[a-z]+_\w+|\b[A-Z]+_\w+|\b(?:' . implode('|', $names) . ')\b/', $text, $matches);

        return $matches[0];
    }

    /** @return list<class-string> */
    private static function domainExceptions(): array
    {
        $classes = [];
        foreach (self::sources() as $path => $code) {
            $class = 'App\\' . str_replace('/', '\\', substr($path, 4, -4));
            if (!str_contains($path, 'Exception')
                || !class_exists($class)
                || !is_subclass_of($class, DomainException::class)
                || (new ReflectionClass($class))->isAbstract()
            ) {
                continue;
            }
            $classes[] = $class;
        }

        return $classes;
    }

    /** @return array<class-string, list<string>> Exception => Dateien, die sie erzeugen */
    private static function throwers(): array
    {
        $found = [];
        foreach (self::sources() as $path => $code) {
            if (str_contains($path, '/Exception/')) {
                continue;
            }
            preg_match_all('/^use ([\w\\\\]+?)(?: as (\w+))?;/m', $code, $uses, PREG_SET_ORDER);
            $imports = [];
            foreach ($uses as $use) {
                $imports[$use[2] ?? substr((string) strrchr('\\' . $use[1], '\\'), 1)] = $use[1];
            }
            preg_match_all('/\bnew ([\w\\\\]*Exception)\b|([\w\\\\]*Exception)::(?!class\b)/', $code, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $name = $match[1] !== '' ? $match[1] : $match[2];
                [$first, $rest] = explode('\\', $name, 2) + [1 => null];
                $class = $first === '' ? $rest : ($imports[$first] ?? $first) . ($rest === null ? '' : '\\' . $rest);
                $found[$class][$path] = $path;
            }
        }

        return array_map(static function (array $files): array {
            sort($files);

            return $files;
        }, $found);
    }

    /** @return iterable<string, string> Pfad ab dem Repo-Root => Code */
    private static function sources(): iterable
    {
        $root = dirname(__DIR__, 3);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src')) as $file) {
            if ($file->getExtension() === 'php') {
                yield substr($file->getPathname(), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
