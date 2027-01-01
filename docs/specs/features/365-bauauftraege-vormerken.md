---
title: "Bauaufträge vormerken"
date: 2026-12-28
description: "Je Planet baut eins, weitere warten: am Anfang 2, per Forschung 5, zuletzt 2 gleichzeitig."
---

# 365 — Bauaufträge vormerken

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Je Planet baut immer nur ein Gebäude, weitere Aufträge warten in einer Bauschlange und starten von selbst. Forschung
verlängert die Schlange, die letzte sehr teure Stufe erlaubt zwei Bauten gleichzeitig.

## Context

Die heutige Bauschlange sind gleichzeitig laufende Aufträge (3, bis 8 durch HQ und Forschung, [buildings.md](../../development/reference/buildings.md#bau-queue-t-365)). Warten lassen sich nur Forschungen ([research.md](../../development/reference/research.md#warteschlange-t-303)).
Anlass: Im Testskript braucht ein täglicher Spieler 25 Tage zum Hyperantrieb, ein Spieler mit 8-Stunden-Takt 9, bei etwa gleich vielen Besuchen.

## Decisions

### Umfang (2026-12-28, User)

Zuerst ein vorgemerkter Bauauftrag, durch Forschung bis 5; wenig später auf 2 Plätze am Anfang geändert (siehe unten).

### Nur ein Bau gleichzeitig (2026-12-28, User)

Die heutige Bauschlange (3 bis 8 gleichzeitig) entfällt. Es baut immer nur ein Gebäude, weitere warten in der Warteschlange. Die Warteschlange hat am Anfang 2 Plätze, Forschung erweitert sie bis höchstens 5. Eine sehr teure letzte Stufe erlaubt zwei Gebäude gleichzeitig.

### Bestätigt beim Spieltest (2027-01-01, User)

Drei gleichzeitige Bauten fühlen sich nicht wie eine Bauschlange an und entwerten die spätere Forschung für zwei parallele Bauten. Erwartet: am Anfang 3 Aufträge hintereinander, per Forschung höchstens 6, als letzte, sehr teure Stufe 2 gleichzeitig.
(PO-Lesart) Das sind 1 laufender plus 2 wartende Aufträge, höchstens 1 plus 5.

### Länge und Geltung (2027-01-01, User)

Je Planet, nicht je Spieler. Am Anfang 1 laufender und 2 wartende Aufträge, per Forschung bis 1 und 5. Die letzte
Stufe erlaubt 2 laufende, dann insgesamt höchstens 6 (2 und 4). Verworfen: 7 (2 und 5). Ersetzt "Warteschlange bis 5"
vom 2026-12-28 nur für die letzte Stufe.

### Bezahlt beim Einreihen (2027-01-01, User)

Rohstoffe eines Bau- oder Ausbauauftrags werden beim Einreihen abgezogen. Verworfen: beim Start wie bei der Forschung.

### Blockierter erster Auftrag (2027-01-01, User)

Kann der erste wartende Auftrag nicht starten, warten alle dahinter. Verworfen: der nächste rückt vor.

### HQ und Logistik (2027-01-01, User)

Wartende Plätze kommen nur aus eigener Forschung. Das HQ gibt je 5 Stufen 5 % mehr Bautempo auf seinem Planeten,
`logistics_1` gibt keine Bauplätze mehr (die Planetenplätze regelt 373). Verworfen: Logistik gibt die Plätze; HQ gibt
Warteplätze.

### Abriss (2027-01-01, User)

Ein Abriss ist ein Auftrag der Schlange wie Bau und Ausbau. Verworfen: Abriss läuft nebenher.

### Regeln im Einzelnen (2027-01-01, PO)

- Zwei Forschungen: `build_planning` "Bauleitung", 3 Stufen, je +1 wartender Platz, Kosten wie `logistics_1` mit
  Grundwert 300 Eisenbarren und 200 Kupfererz. `parallel_construction` "Parallelbau", 1 Stufe, braucht `build_planning`
  3, 24 Stunden, 4000 Eisenbarren und 2000 Silizium. Voraussetzungen der ersten: wie `construction_speed_1`.
- Ist ein Bauplatz frei und die Schlange leer, startet der Auftrag sofort; alle heutigen Ablehnungen gelten unverändert.
- Hinter anderen Aufträgen prüft das Einreihen Forschung, Rohstoffe, Bauplätze des Planeten und Einzigartigkeit.
  Rohstoffe und Bauplätze sind damit belegt. Einwohner werden erst beim Start geprüft und gebunden.
- Bauzeit berechnet sich beim Start mit den dann gültigen Boni.
- Wartenden Auftrag entfernen: volle Erstattung, er lief noch nicht. Spätere Ausbauten desselben Gebäudes fallen mit weg.
  Den laufenden Bau abbrechen bleibt bei 50 %, auch seine wartenden Ausbauten fallen weg (voll erstattet).
- Ausbauen lässt sich nur ein vorhandenes (fertiges oder laufendes) Gebäude, auch mehrfach hintereinander; jede Stufe
  kostet ihren eigenen Preis. Für ein Gebäude mit wartendem Ausbau wird kein Abriss angenommen, und umgekehrt.
- Der Gouverneur reiht nie ein. Er baut nur, wenn ein Bauplatz frei und die Schlange leer ist.
- Verliert der Spieler den Planeten, verfällt die Schlange ohne Erstattung.
- Alte Spielstände mit mehreren laufenden Bauten: sie laufen aus, neue starten erst unter dem Limit.

### Startzeitpunkt (2027-01-01, PO)

Der nächste Auftrag beginnt, sobald der vorige fertig ist, wie bei der Forschung. Verworfen: Start erst im nächsten
Welt-Tick, dann bräuchten drei Bauten von je 30 Sekunden rund 30 Minuten und Vormerken wäre langsamer als von Hand.

### Dev-Modell

opus: neue Entität mit Migration, Start im Welt-Tick, Erstattungen (Rohstoffe, Einwohner) an mehreren Stellen.

### Dev-Hinweise

- `BuildQueueCapCalculator`, `Planet::getEffectiveBuildQueueCap()`, `countActiveBuildJobs()`; Aufrufer: Build, Upgrade, Demolish.
- `ResearchQueueService` zeigt, wie ein Auftrag zum richtigen Tick startet; `buildAt()` braucht dort die Tick-Zeit und feste IDs.
- Nie Fertigstellung nach Tick-Nummer raten: kurze Bauzeiten enden vor dem nächsten Tick, in Tests `finishedAt` setzen.
- Gebundene Einwohner immer nur in der Höhe freigeben, die wirklich gebunden wurde (T-361).
- Geänderte Auswahltexte lassen Konsolentests endlos laufen: `tests/Demo/Command` einzeln ausführen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Ohne neue Forschung läuft je Planet genau 1 Bau, 2 weitere lassen sich einreihen, der 4. Auftrag wird mit dem Grund "Bauschlange voll" abgelehnt; ein zweiter Planet hat eine eigene Schlange (Test)
- [x] Wartende Aufträge starten in ihrer Reihenfolge zum Fertigstellungszeitpunkt des vorigen, ohne auf den nächsten Tick zu warten, auch innerhalb eines langen Zeitsprungs: ein Sprung und viele kurze ergeben denselben Stand (Test)
- [x] Rohstoffe werden beim Einreihen abgezogen und beim Start nicht erneut (Test)
- [x] Fehlen dem ersten wartenden Auftrag Einwohner, startet auch kein späterer; Konsole und Web nennen den Grund; mit genug Einwohnern startet er im nächsten Tick (Test)
- [x] Entfernen eines wartenden Auftrags erstattet 100 % und entfernt spätere Ausbauten desselben Gebäudes samt Erstattung; Abbruch des laufenden Baus erstattet 50 % und die wartenden Ausbauten dieses Gebäudes voll (Test)
- [x] Bau, Ausbau und Abriss teilen sich Bauplatz und Schlange; ein eingereihter Neubau belegt seine Bauplätze und gilt für Einzigartigkeit als vorhanden (Test)
- [x] `build_planning` 1/2/3 erlaubt 3/4/5 wartende Aufträge (Test)
- [x] Mit `parallel_construction` laufen 2 Bauten gleichzeitig und höchstens 4 warten, der 7. Auftrag wird abgelehnt (Test)
- [x] `parallel_construction` ist vom echten Start aus erforschbar: die Kosten passen mit ausgebautem Lager in die Lagergrenzen (Test)
- [x] HQ Stufe 0-4/5-9/10-14 gibt Bautempo ×1,00/×1,05/×1,10 auf seinem Planeten; HQ und `logistics_1` ändern die Zahl der Bauten nicht; die Beschreibung von `logistics_1` nennt keine Bauplätze (Test)
- [x] Der Gouverneur beginnt keinen Bau, solange ein Auftrag wartet oder kein Bauplatz frei ist (Test)
- [x] Web-Demo und Konsole zeigen je Planet laufende und wartende Aufträge in Reihenfolge und können einreihen und entfernen (Test)
- [x] Ein Spielstand mit 3 laufenden Bauten lädt, alle 3 werden fertig, ein neuer Auftrag wartet bis dahin (Test)
- [x] `buildings.md`, `research.md`, `governor.md` und die Wiki-Seiten Gebäude und Forschung beschreiben die Schlange; die alten Regeln (3 bis 8 gleichzeitig) stehen nirgends mehr (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Reihenfolge der Schlange ändern | nicht verlangt; Entfernen und neu einreihen reicht |
| Schlange für Schiffe, Sonden oder Forschung | eigene Mechaniken |
| Planetenlimit aus eigener Forschung | 373 |
| Gouverneur nutzt die Schlange | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| `BuildQueueTest`, `BuildQueueCapCalculatorTest`, `PlanetBuildQueueCapTest` | neue Limits statt 3 bis 8 |
| `DemolishBuildingCommandServiceTest`, `UpgradeUnfinishedBuildingTest` | Aufträge warten statt parallel |
| `GovernorPlannerTest`, `StatusPageTest`, `PlayerStatusServiceTest`, `RefusalTextTest` | Schlange in Status und Ablehnung |
| `InteractiveDemoCommandTest`, `GermanConsoleTest` | neue Menüpunkte |
| `StartPlanetPlayableTest`, `ColonySuppliesTwoDaysTest` und Testspiele | Aufbau mit nur einem Bau gleichzeitig |

## Fixtures Needed

Planet mit genug Bauplätzen und Rohstoffen für 7 Aufträge; Planet mit zu wenig freien Einwohnern für den zweiten Auftrag.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · changed console texts make tests/Demo/Command loop until memory runs out, paratest then aborts without result list; run that folder file by file first
- 2027-01-01 · dev · pitfall · deleting or renaming a test file while paratest runs crashes the whole run
- 2027-01-01 · dev · pitfall · getDurationSeconds() for upgrades counts waiting upgrades for display; at start pass the current level
- 2027-01-01 · dev · aha · using the order ID as building ID gives stable IDs across long and short time jumps
- 2027-01-01 · dev · aha · a OneToMany order collection on Planet lets slot, uniqueness and mine checks see waiting builds without changing callers
- 2027-01-01 · dev · gap · ticket did not say that early builds are much shorter than a tick, so a tick-based start rule costs real time
- 2027-01-01 · dev · fit · right: many places, decisions complete
- 2027-01-01 · dev · pitfall · DueOrderService::nextDue() loops while a due time exists: an order that cannot start must drop out (BuildOrder::blocked)
- 2027-01-01 · dev · pitfall · ConstructionCompletionService removes a finished demolition on load and loses its end time; handle anything starting from that end first
- 2027-01-01 · doc · gap · docs/wiki/Planet.md and reference/research.md may still say logistics_1 adds planets (373 changed it); check
- 2027-01-01 · doc · fit · right: about ten pages, no decision missing
- 2027-01-01 · tester · pitfall · refunds above the storage limit are discarded: keep stocks low in refund tests
- 2027-01-01 · tester · pitfall · HUB needs no workers and never blocks in a no-population fixture; use a mine as blocked head
- 2027-01-01 · tester · gap · AC9 did not say that bulk shares must be shifted besides expanding the warehouse (silicon >70 % of base store)
- 2027-01-01 · tester · fit · right: helpers covered most
- 2027-01-01 · qa · pitfall · queued orders are checked against today's planet state: rules like spaceport/industrial complex must also count waiting demolitions
- 2027-01-01 · po · gap · ticket listed the enqueue checks but not site rules between buildings
- 2027-01-01 · qa · fit · right: one cross-rule interaction missed
- 2027-01-01 · dev · pitfall · Planet::hasSpaceport() is the current state; checks that accept orders need hasLastingSpaceport(), a demolition may be waiting
- 2027-01-01 · po · aha · start rule for queued work: exactly at the end of the previous job, as research does; state it in the ticket

## Progress Log

- 2026-12-28 11:22 · created as Draft
- 2027-01-01 · Spieltest: User vermisst die Bauschlange, Entscheidung von 2026-12-28 bestätigt.
- 2027-01-01 07:48 · Draft → Ready · user decided all product questions 2027-01-01
- 2027-01-01 07:58 · base dc09538
- 2027-01-01 07:58 · Ready → In Progress · delivery started
- 2027-01-01 08:55 · dev done: queue per planet, starts at end of previous, 3104 green
- 2027-01-01 09:09 · tests: AC1-13 mapped in BuildQueueAcceptanceTest/PageTest/ConsoleTest, 3119 green; AC14 code review
- 2027-01-01 09:09 · In Progress → In QA
- 2027-01-01 11:04 · REJECTED by qa (1/2) · queue bypasses T-340: spaceport demolition queued, then industrial complex accepted and built without spaceport (BuildBuildingCommandService:172, DemolishBuildingCommandService:107)
- 2027-01-01 11:04 · In QA → In Progress · rework loop 1/2
- 2027-01-01 11:14 · rework done: waiting spaceport demolition blocks complex and last iron mine, 3122 green
- 2027-01-01 11:14 · In Progress → In QA
- 2027-01-01 11:15 · In QA → In Acceptance · QA pass after rework
- 2027-01-01 11:15 · In Acceptance → Done · PO accepted, all 14 ACs
