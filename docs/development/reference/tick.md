---
title: "Tick-System"
date: 2026-12-24
description: "Ist-Stand: Tick-System"
---

# Tick-System

## TickEngine

`TickEngine::run(GameState)` iteriert `iterable<TickProcessorInterface>` (autowired
via `_instanceof`-Tag + `tagged_iterator app.tick_processor`) und ruft pro Player-
Planet `processor->process(planet, $now)`.

`$now = gameState.getClock()->now()`. Welche Uhr das ist, steht unter [Weltuhr](#weltuhr-t-199).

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
- Der Offset wird vor dem Tick gespeichert. Bricht der Tick ab, bleibt die Uhr trotzdem vorgespult.

## Tick-Reihenfolge (Ist-Stand)

Die Reihenfolge ist explizit gesetzt: jeder Processor trägt `#[AsTaggedItem(priority: N)]`, die höhere
Priorität läuft früher. Die Engine arbeitet alle Processors für einen Planeten ab, dann den nächsten.

| Priorität | Processor | Aufgabe |
|-----------|-----------|---------|
| 70 | `ConstructionCompletionProcessor` | Pop-Cap neu berechnen, fertige Gebäude wirken im selben Tick |
| 60 | `RenewableProductionProcessor` | Wasser, Nahrung, Sauerstoff |
| 50 | `ResourceProductionProcessor` | Mining |
| 40 | `RefinementProductionProcessor` | alle Refinery-Rezepte |
| 30 | `PopulationConsumptionProcessor` | Verbrauch Wasser und Nahrung, Wachstum |
| 20 | `ShipSupplyProcessor` | Versorgung der Schiffe |
| 15 | `ResettlementProcessor` | Neue Siedler auf der Heimat mit 0 Einwohnern ([population.md](population.md#neue-siedler-auf-der-heimat-t-260)) |
| 10 | `RecyclingProcessor` | DEBRIS zu Rohstoffen |

Folgen:

- Was in diesem Tick produziert wird, kann im selben Tick verbraucht werden (Wasser, Nahrung) bzw. verarbeitet
  werden (Erze). Erzeugnisse aus diesem Tick bleiben für die nächste Stufe gesperrt (Snapshot, T-067).
- Die Produktion bucht vor dem Verbrauch. Ist das Lager ihrer Art voll oder die Grenze des Rohstoffs erreicht (T-257), pausiert sie (Vorkommen und Zutaten bleiben),
  der Bestand liegt nach dem Tick um den Verbrauch unter voll. Nur beim Recycling verfällt Überschuss, ihn
  liefert `StockLedger::pullOverflow()` ([resources.md](resources.md#bestandsänderungen-t-213)).
- Recycling läuft zuletzt: seine Erträge sind erst im nächsten Tick nutzbar.
- Ein neuer Processor braucht eine Priorität, sonst läuft er mit Priorität 0 nach Recycling.
  `tests/Tick/Engine/TickProcessorOrderTest.php` prüft die Liste aus dem echten Container.

`PlayerStartUpScenario` (Simulation) baut eine eigene `TickEngine` mit nur vier Processors in derselben
relativen Reihenfolge.

**Ein Lauf ist ein Tick**, unabhängig davon, wie viel Zeit vergangen ist. In der Demo liefert `+1d` genauso viel
Produktion wie `+15min`. Bauzeiten, Flüge, Salvage und Forschung rechnen dagegen mit der Uhr.

Das Zielmodell (Weltuhr, nummerierte Ticks, Echtzeit-Aufträge) steht im
[Architektur-Review](../architecture-review-2026-12-24.md#zeitmodell-ziel-noch-nicht-gebaut).

## Einstieg: TimeAdvanceService

`TimeAdvanceService::advance(PlayerId, int $seconds): TimeAdvanceResult` ist der
einzige Einstieg, um die Zeit vorzuspulen. Demo-CLI (Tick Forward) und Web rufen
ihn gleich auf, das Web mit [vier festen Sprüngen](demo.md#web-zeit-vorspulen-t-201). Er führt in fester Reihenfolge aus:

1. `AdvanceableClockInterface::advanceSeconds()`
2. `TickEngine::run()` (Processors, siehe oben)
3. die globalen Tick-Services unten
4. liefert `TimeAdvanceResult` (Uhrzeit und Zähler je Service)

Ein Aufruf ist genau ein Produktions-Tick, egal wie viele Sekunden vergehen.
Der Spieler wird per ID geladen (`PlayerNotFoundException`, wenn er fehlt).
0 oder negative Sekunden lehnt der Service mit `InvalidTimeAdvanceException` ab, bevor sich etwas ändert.

## Globale Tick-Services (NICHT TickProcessorInterface)

Alle Services laufen im `TimeAdvanceService`, nicht im Command:

| Service | Aufruf in `TimeAdvanceService` |
|---------|--------------------------------|
| `FleetArrivalService::resolveArrivedFleets()` | ja |
| `SalvageProcessor::runTick()` | ja |
| `TelescopeDiscoveryService::runTickForPlayer()` | ja |
| `ResearchCompletionService::runTickForPlayer()` | ja |
| `CrewTrainingCompletionService::runTick()` | ja |
| `TradeRouteProcessor` | nein, Trade-Routes laufen nur in Tests |

## SoftCap-Hooks (T-151)

`SoftCapConfig` zentral verwaltet Diminishing-Returns:
- `popGrowthMultiplier(popTotal)` — clamp 0.1 ab 1M Pop
- `buildingCostMultiplier(level)` — 1.05^(level-20) ab Level 20+
- `miningMultiplier(stockpile)` — clamp 0.5 ab 100k

## Files

- `src/Tick/Service/TimeAdvanceService.php` (Einstieg, Reihenfolge der Ticks)
- `src/Tick/ValueObject/TimeAdvanceResult.php` (Ergebnis eines Aufrufs)
- `src/Tick/Engine/TickEngine.php` (atomic, `tagged_iterator`)
- `src/Tick/Interface/TickProcessorInterface.php`
- `src/Tick/Processor/*Processor.php` (8 Processors, Priorität als Attribut)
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

- T-044 Tick-Scheduler (Cron/Messenger) statt manuellem Demo-Tick
