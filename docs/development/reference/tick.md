---
title: "Tick-System"
date: 2026-12-27
description: "Ist-Stand: Tick-System"
---

# Tick-System

## TickEngine

`TickEngine::process(Player, DateTimeImmutable $now)` ruft jeden Processor für alle Planeten des
Spielers auf, dann den nächsten (`_instanceof`-Tag, `tagged_iterator app.tick_processor`), ohne eigene Transaktion.
`TickEngine::run(GameState)` ist ein einzelner Tick ohne Nummer in eigener Transaktion, für Tests und Simulation.
Das Spiel tickt über die [Welt-Ticks](#welt-ticks-t-209).

## Weltuhr (T-199)

Spielzeit = echte Zeit + gespeicherter Offset. Sie läuft weiter, während das Spiel geschlossen ist.

| Klasse | Umgebung | Verhalten |
|--------|----------|-----------|
| `StoredClock` | demo, dev, prod | `SystemClock` plus Offset aus Tabelle `world_clock` (eine Zeile, `id = 1`, `offset_seconds`) |
| `AdjustableClock` | test, Simulation | steht im Speicher still, bis sie vorgespult wird |
| `SystemClock` | nur innerhalb von `StoredClock` | echte Zeit |

- Services lesen die Zeit über `ClockInterface`. Vorspulen geht über `AdvanceableClockInterface`, nur
  `TimeAdvanceService` nutzt es. Beide Aliase in `config/services.yaml` müssen auf dasselbe Objekt zeigen.
- Models holen keine Zeit, sie bekommen `$now` übergeben. Ausnahme vom Prinzip Spielzeit: Zeitstempel im
  Action-Log (`DemoActionLogger`) sind bewusst echte Zeit.
- Der Offset wird bei jedem `now()` gelesen und per `UPDATE ... offset + n` atomar erhöht, weil Konsole und
  Web denselben Spielstand nutzen. Zwei `now()`-Aufrufe können deshalb verschiedene Werte liefern: innerhalb
  einer Berechnung `$now` einmal holen und weiterreichen.
- Keine Zeile oder keine Tabelle bedeutet Offset 0. Die Zeile entsteht beim ersten Vorspulen.
- Vorspulen über das Jahr 9000 hinaus wird abgelehnt, weil die Datenbank nur vierstellige Jahre speichert.
- Der Offset wird vor den Ticks gespeichert. Bricht ein Tick ab, bleibt die Uhr trotzdem vorgespult, der
  nächste Aufruf holt ihn nach.

## Welt-Ticks (T-209)

Tick `n` ist bei `Start + n × 900 s` Spielzeit fällig, gilt für alle Spieler und läuft genau einmal. Der Stand liegt in
der Tabelle `world_ticks` (eine Zeile, `id = 1`): `started_at` (Unix-Zeit), `last_tick`, `seed`. Zugriff nur über
`WorldTickStore`, die Entity `WorldTicks` legt nur das Schema fest.

`WorldTickService::advanceTo($now, $reportFor)` holt alle fälligen Ticks chronologisch nach. Jeder Tick ist eine
eigene Transaktion:

1. Tick belegen (`WorldTickStore::claim()`, atomares `UPDATE`). Hat ein anderer Prozess ihn schon verarbeitet:
   `TickAlreadyProcessedException`, nichts wird gebucht. Danach alles neu laden (`EntityManager::clear()`), damit
   kein Tick auf Beständen rechnet, die ein anderer Prozess inzwischen geändert hat.
2. Aufträge in Echtzeit, die bis zur Tick-Zeit fällig sind: Flottenankunft, Forschung, Training.
3. Bergung (`SalvageProcessor`).
4. Fälliger [Bauabschluss](#bauabschluss-ohne-tick-t-313) aller Planeten, damit Erstattung und Lagerverlust vor den Routen gebucht sind (T-290), dann [Handelsrouten](trade.md#state-machine-traderouteprocessor) (`TradeRouteProcessor`, T-290).
5. Je Spieler: Processors, dann Teleskop.

Nach dem letzten Tick laufen die Aufträge aus Schritt 2 noch bis `$now`, ebenfalls unter Sperre und neu geladen. Danach
verbucht der Lauf den [Bauabschluss](#bauabschluss-ohne-tick-t-313) jedes Planeten, sofern keine Ticks offen bleiben.
Vorher geholte Entities sind nach dem Aufruf nicht mehr verwaltet: neu laden, Ungespeichertes geht verloren. Handelsrouten laufen **nur** im Tick, Bergung und Teleskop auch, außer beim
[Stoppen, Zielwechsel oder Abflug einer Bergung](ships.md#salvage-t-016): das rechnet das Schiff sofort ab (T-281, T-342).

- **Gleichheit:** `1 × 24 h` ergibt denselben Zustand wie `96 × 15 min` oder ungleiche Schritte. Zweimal dieselbe
  Zeit oder eine frühere ändert nichts. Neue globale Services müssen `$now` als Parameter nehmen und nicht
  die Uhr lesen, sonst gilt das nicht mehr.
- **Keine Teil-Ticks:** Ein bis zur Tick-Grenze (einschließlich) fertiges Gebäude liefert den vollen Ertrag dieses Ticks.
  Die Tick-Zeit ist das Ende der Sekunde (`.999999`), weil die Datenbank keine Sekundenbruchteile speichert.
- **Abbruch:** Frühere Ticks bleiben gespeichert, der abgebrochene wird zurückgerollt und beim nächsten Aufruf
  nachgeholt.
- **Obergrenzen:** Ein Sprung geht über höchstens 7 Tage (`TimeAdvanceService::MAX_SECONDS`). Ein Aufruf verarbeitet
  höchstens 768 Ticks (`MAX_TICKS_PER_CALL`, 8 Tage), etwa nach langer Abwesenheit. Der Rest steht in
  `TimeAdvanceResult::$ticksPending` und läuft beim nächsten Vorspulen.
- **Dauer** (gemessen 2026-12-24, SQLite-Datei): rund 10 ms je Tick, vor allem das Schreiben der Transaktion.
  +1 Tag etwa 1 bis 1,5 s, +7 Tage etwa 7 bis 10 s (1 bis 5 Planeten). Das Query-Protokoll von Doctrine ist
  abgeschaltet (`profiling: false`), sonst reicht der Speicher im Debug-Modus nicht für 7 Tage.
- **Zufall:** `Randomizer::useSeed()` bekommt vor jedem Tick `<Welt-Seed>:<Tick-Nummer>`, danach gilt wieder echter
  Zufall. `useScope()` gibt jedem Planeten (Recycling) und Spieler (Teleskop) eine eigene Folge. Kampf und Galaxie-Erzeugung laufen außerhalb der Ticks und nutzen den Seed nicht.
- **Beginn:** beim Anlegen des Spielstands. Ältere Demo-Spielstände bekommen die Tabelle beim ersten Laden, gezählt
  wird ab dann (keine Ticks für die Zeit davor). Sonst beginnt die Zählung beim ersten Vorspulen.
- **Auslöser** ist zurzeit nur das Vorspulen. Es holt auch die Ticks nach, die durch die echte Zeit fällig wurden.
  Seitenaufrufe und Spielaktionen holen keine überfälligen Ticks nach. Sie verbuchen nur den
  [Bauabschluss](#bauabschluss-ohne-tick-t-313).

## Bauabschluss ohne Tick (T-313)

`ConstructionCompletionService::complete(iterable $planets)` verbucht fällige Abrisse (Gebäude weg, Einwohner frei,
Erstattung, Lagerverlust) und die Einwohnergrenze, ohne dass ein Tick läuft. Aufrufer:

| Auslöser | Aufruf |
|----------|--------|
| Laden des Spielstands (Web und Konsole) | `DemoSession::getOrCreatePlayer()` |
| Vor jeder Bauaktion | Bau, Ausbau, Abbruch, Abriss, Reparatur (`*CommandService`) |
| Vor jedem Menüpunkt der Konsole | `InteractiveDemoCommand` |
| Nach dem letzten fälligen Tick | `WorldTickService::advanceTo()`, siehe [Welt-Ticks](#welt-ticks-t-209) |

1. Ohne Sperre prüft `ConstructionCompletionProcessor::isDue()` je Planet, ob etwas fällig ist. Wenn nicht, passiert nichts.
2. Ist etwas fällig, eigene Transaktion: `WorldTickStore::lock()` (dieselbe Sperre wie der Tick), danach jeden fälligen
   Planeten neu laden und `process()` rufen. Gebucht bleibt es auch, wenn die folgende Aktion abgelehnt wird.
3. Produktion, Verbrauch, Strom und Bestände bleiben bis zum nächsten Tick unverändert. Nur der Bauabschluss wird gerechnet.

- **Nicht doppelt:** Nach dem Buchen ist das Gebäude entfernt. Weiteres Laden, eine Aktion oder der Tick erstatten nichts
  noch einmal. Der Tick läuft weiter über `ConstructionCompletionProcessor` (Priorität 70).
- **Überfällige Ticks** laufen beim Laden nicht. Das Laden verbucht nur den Bauabschluss.
- **Verlust-Hinweis:** Verfallene Rohstoffe erscheinen im Web als Meldung auf jeder Seite (`DemoSession`), in der
  Konsole als Warnung vor dem Menüpunkt.
- **Zukunft:** Der Bauabschluss ist noch kein Auftrag mit eigener Fälligkeit im Tick-Lauf (siehe [Geplant](#geplant)).

## Vorschau des nächsten Ticks (T-310)

`TickPreviewService::preview(Player, $now)` liefert je Planet, was der nächste Tick an jedem Rohstoff ändert.
Die Statusseite zeigt das in der Spalte „je Tick“ ([demo.md](demo.md#web-startseite-t-034-t-045)).

| Schritt | Umsetzung |
|---------|-----------|
| Tick wählen | erster Tick nach `$now` (`WorldTickState::lastDueTick() + 1`). Ohne Zählung beginnt sie jetzt |
| Zeit | `WorldTickState::timeOf()`, Ende der Tick-Sekunde (`.999999`) wie beim echten Tick |
| Zufall | `Randomizer::useSeed(seedFor($tick))` wie beim echten Tick, danach wieder echter Zufall. Recycling stimmt so mit dem Tick überein |
| Rechnen | `TickEngine::processPlanets()` auf Kopien (`Planet::detachedCopy()`) unter `StockLedger::trial()` ([resources.md](resources.md#probelauf-t-310)) |
| Vergleich | Differenz je Rohstoff zwischen Original und Kopie. Ohne Änderung, aber mit Anschlag, steht der Grund dabei |

- **Gleich wie der Tick:** Es laufen dieselben Processors. Mining, Verarbeitung, Verbrauch, Recycling, Bauabschluss
  mit Abriss-Erstattung und Siedler-Versorgung zählen mit. Strommangel, Arbeiterquote und Grenze sind eingerechnet.
- **Erstattung nur bis zur Buchung:** Eine fällige Abriss-Erstattung zählt die Vorschau nur, solange das Gebäude noch da ist.
  Nach dem Laden oder einer Bauaktion ist sie gebucht und fließt nicht mehr ein.
- **Nicht gezählt:** Aufträge in Echtzeit, die vor dem Tick fertig werden (Flug, Forschung, Training). Ebenso der Start einer
  eingereihten Forschung im Tick (mit Kosten) und das Entladen ankommender Flotten. Auch Bergung, Handelsrouten
  und Teleskop fehlen, weil sie nur im Tick laufen.
- **Ohne Wirkung:** Nichts wird geändert oder gespeichert. Die Kopien sind danach verworfen, die Anzeige ändert
  keinen Zustand. Ältere offene Ticks (`ticksPending`) rechnet die Vorschau nicht nach, sie zeigt den nächsten
  Tick nach `$now`.
- Ergebnis: `PlanetTickPreview` mit `changeOf()` (Änderung, `0` ohne Eintrag) und `pauseOf()` (`ProductionPause` oder `null`).

## Tick-Reihenfolge (Ist-Stand)

Die Reihenfolge ist explizit gesetzt: jeder Processor trägt `#[AsTaggedItem(priority: N)]`, die höhere
Priorität läuft früher. Die Engine lässt einen Processor für alle Planeten laufen, dann
den nächsten. Das Ergebnis hängt deshalb nicht von der Reihenfolge der Planeten ab. Schiffe im Hafen verbrauchen
nichts, Flüge und Bergungen zahlen aus dem [Tank](ships.md#tank-und-reichweite-t-287) (T-287).

| Priorität | Processor | Aufgabe |
|-----------|-----------|---------|
| 70 | `ConstructionCompletionProcessor` | Abriss abschließen, Pop-Cap neu berechnen, fertige Gebäude wirken im selben Tick ([Bauabschluss](#bauabschluss-ohne-tick-t-313)) |
| 60 | `RenewableProductionProcessor` | Wasser, Nahrung, Sauerstoff |
| 50 | `ResourceProductionProcessor` | Mining |
| 40 | `RefinementProductionProcessor` | alle Refinery-Rezepte |
| 30 | `PopulationConsumptionProcessor` | Verbrauch Wasser und Nahrung, Wachstum |
| 15 | `ResettlementProcessor` | Neue Siedler auf der Heimat mit 0 Einwohnern ([population.md](population.md#neue-siedler-auf-der-heimat-t-260)) |
| 10 | `RecyclingProcessor` | DEBRIS zu Rohstoffen |

Folgen:

- Was in diesem Tick produziert wird, kann im selben Tick verbraucht werden (Wasser, Nahrung) bzw. verarbeitet
  werden (Erze). Erzeugnisse aus diesem Tick bleiben für die nächste Stufe gesperrt (Snapshot, T-067).
- Die Produktion bucht vor dem Verbrauch. Ist das Lager ihrer Art voll oder die Grenze des Rohstoffs erreicht (T-257), pausiert sie (Vorkommen und Zutaten bleiben),
  der Bestand liegt nach dem Tick um den Verbrauch unter voll. Nur beim Recycling verfällt Überschuss, ihn
  liefert `StockLedger::pullOverflow()` ([resources.md](resources.md#bestandsänderungen-t-213)).
- Recycling läuft zuletzt: seine Erträge sind erst im nächsten Tick nutzbar.
- Mining, Verarbeitung und Recycling laufen mit der [Arbeiterquote](population.md#arbeiterquote-t-271) (T-271). Ohne Einwohner
  stehen sie still, Versorger und Strom nicht.
- Ein neuer Processor braucht eine Priorität, sonst läuft er mit Priorität 0 nach Recycling.
  `tests/Tick/Engine/TickProcessorOrderTest.php` prüft die Liste aus dem echten Container.

`PlayerStartUpScenario` (Simulation) baut eine eigene `TickEngine` mit nur vier Processors in derselben
relativen Reihenfolge und stellt die Uhr vor jedem Tick vor.

Offen bleiben aus dem Zielmodell: Bauabschluss als Auftrag mit eigener Fälligkeit (heute beim Laden und vor Bauaktionen,
siehe [oben](#bauabschluss-ohne-tick-t-313)), Nachholen vor Spieleraktionen und Scheduler. Das Zielmodell steht im
[Architektur-Review](../architecture-review-2026-12-24.md#zeitmodell-ziel-noch-nicht-gebaut).

## Einstieg: TimeAdvanceService

`TimeAdvanceService::advance(PlayerId, int $seconds): TimeAdvanceResult` ist der
einzige Einstieg, um die Zeit vorzuspulen. Demo-CLI (Tick Forward) und Web rufen
ihn gleich auf, das Web mit [vier festen Sprüngen](demo.md#web-zeit-vorspulen-t-201). Er führt in fester Reihenfolge aus:

1. `WorldTickStore::start()`, falls die Zählung noch nicht läuft
2. `AdvanceableClockInterface::advanceSeconds()`
3. `WorldTickService::advanceTo()` ([Welt-Ticks](#welt-ticks-t-209))
4. liefert `TimeAdvanceResult` (Uhrzeit, Zähler je Service, verarbeitete und offene Ticks)

Je 15 Minuten läuft ein Tick. Ein Sprung unter 15 Minuten kann ohne Tick bleiben. Flotten, Bergungen und Crew
zählen für die ganze Welt, Entdeckungen und Forschungen für den angegebenen Spieler.
Der Spieler wird per ID geladen (`PlayerNotFoundException`, wenn er fehlt).
0, negative und mehr als 604.800 Sekunden (7 Tage) lehnt der Service mit `InvalidTimeAdvanceException` ab, bevor sich etwas ändert.

## Globale Tick-Services (NICHT TickProcessorInterface)

Alle Services laufen im `WorldTickService`, nicht im Command, und bekommen die Stichzeit als Parameter:

| Service | Aufruf in `WorldTickService` |
|---------|------------------------------|
| `FleetArrivalService::resolveArrivedFleets()` | ja |
| `SalvageProcessor::runTick()` | ja, nur im Tick (einzelne Schiffe: `settle()`, T-281, T-342) |
| `TelescopeDiscoveryService::runTickForPlayer()` | ja, nur im Tick |
| `ResearchCompletionService::runTickForPlayer()` | ja, startet auch die [vorgemerkten Forschungen](research.md#warteschlange-t-303) |
| `ResearchQueueService::startNext()` | ja, nach dem Tick: ein wartender Eintrag wird neu versucht (T-303) |
| `CrewTrainingCompletionService::runTick()` | ja |
| `TradeRouteProcessor::runTick()` | ja, nur im Tick, nach Ankünften, Bergung und fälligen Bauten (T-290) |

## SoftCap-Hooks (T-151)

`SoftCapConfig` zentral verwaltet Diminishing-Returns:
- `popGrowthMultiplier(popTotal)` — clamp 0.1 ab 1M Pop
- `buildingCostMultiplier(level)` — 1.05^(level-20) ab Level 20+
- `miningMultiplier(stockpile)` — clamp 0.5 ab 100k

## Files

- `src/Tick/Service/TimeAdvanceService.php` (Einstieg)
- `src/Tick/Service/WorldTickService.php` (Nachholen, Reihenfolge), `WorldTickStore.php` (Tabelle `world_ticks`)
- `src/Tick/Service/ConstructionCompletionService.php` (T-313: Bauabschluss ohne Tick, Sperre, Neuladen)
- `src/Tick/Service/TickPreviewService.php` (Vorschau, T-310), `src/Tick/ValueObject/PlanetTickPreview.php`
- `src/Tick/Model/WorldTicks.php` (nur Schema), `src/Tick/ValueObject/WorldTickState.php`
- `src/Tick/ValueObject/TickLength.php` (Länge eines Ticks, Dauer in Ticks; `unitsInTick()` für ganze Einheiten je Tick, T-302, T-271)
- `src/Tick/ValueObject/TimeAdvanceResult.php` (Ergebnis eines Aufrufs)
- `src/Tick/Engine/TickEngine.php` (`tagged_iterator`)
- `src/Tick/Interface/TickProcessorInterface.php`
- `src/Tick/Processor/*Processor.php` (7 Processors, Priorität als Attribut)
- `src/Tick/Policy/BasicResourceExtractionPolicy.php` (Mining-Hook für T-151)
- `src/Common/Service/{SoftCapConfig,Randomizer,StoredClock,AdjustableClock,SystemClock}.php`
- `src/Common/Interface/{ClockInterface,AdvanceableClockInterface}.php`
- `src/Common/Model/WorldClock.php` (nur Schema der Tabelle `world_clock`)
- `src/GameState/Model/GameState.php` (Player + Clock-Wrapper)

## Cross-Domain

Jeder Processor wirkt auf `Planet` als Aggregat-Wurzel: Buildings, Resources,
Population, Ships am Planet werden mutiert. Cross-Aggregat (Fleet, Salvage,
Discovery) läuft über die globalen Services oben.

## Geplant

- T-044 Tick-Scheduler (Cron/Messenger) als Wecker für `advanceTo()`
