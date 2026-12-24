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

`$now = gameState.getClock()->now()`. ClockInterface ist alias to:
- `SystemClock` (default, prod/dev)
- `AdjustableClock` (demo/test, time-travel via `advanceSeconds(int)`)

## Tick-Reihenfolge (Ist-Stand)

Die Processors haben keine Priorität. `tagged_iterator` liefert sie alphabetisch nach Klassenname
(prüfbar mit `bin/console debug:container --tag=app.tick_processor`):

1. `ConstructionCompletionProcessor`: Pop-Cap neu berechnen
2. `PopulationConsumptionProcessor`: Verbrauch Wasser und Nahrung, Wachstum
3. `RecyclingProcessor`: DEBRIS zu Rohstoffen
4. `RefinementProductionProcessor`: alle Refinery-Rezepte
5. `RenewableProductionProcessor`: Wasser, Nahrung, Sauerstoff
6. `ResourceProductionProcessor`: Mining
7. `ShipSupplyProcessor`: Versorgung der Schiffe

Die Tickets gingen von Produktion vor Verbrauch aus. Der Code verbraucht zuerst
(offen, siehe [Bug-Tickets](../../specs/bugs/index.md)).

**Ein Lauf ist ein Tick**, unabhängig davon, wie viel Zeit vergangen ist. In der Demo liefert `+1d` genauso viel
Produktion wie `+15min`. Bauzeiten, Flüge, Salvage und Forschung rechnen dagegen mit der Uhr.

Das Zielmodell (Weltuhr, nummerierte Ticks, Echtzeit-Aufträge) steht im
[Architektur-Review](../architecture-review-2026-12-24.md#zeitmodell-ziel-noch-nicht-gebaut).

## Einstieg: TimeAdvanceService

`TimeAdvanceService::advance(PlayerId, int $seconds): TimeAdvanceResult` ist der
einzige Einstieg, um die Zeit vorzuspulen. Demo-CLI (Tick Forward) und Web rufen
ihn gleich auf. Er führt in fester Reihenfolge aus:

1. `AdjustableClock::advanceSeconds()`
2. `TickEngine::run()` (Processors, siehe oben)
3. die globalen Tick-Services unten
4. liefert `TimeAdvanceResult` (Uhrzeit und Zähler je Service)

Ein Aufruf ist genau ein Produktions-Tick, egal wie viele Sekunden vergehen.
Der Spieler wird per ID geladen (`PlayerNotFoundException`, wenn er fehlt).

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
- `src/Tick/Processor/*Processor.php` (7 Processors)
- `src/Tick/Policy/BasicResourceExtractionPolicy.php` (Mining-Hook für T-151)
- `src/Common/Service/{SoftCapConfig,Randomizer,AdjustableClock,SystemClock}.php`
- `src/GameState/Model/GameState.php` (Player + Clock-Wrapper)

## Cross-Domain

Jeder Processor wirkt auf `Planet` als Aggregat-Wurzel: Buildings, Resources,
Population, Ships am Planet werden mutiert. Cross-Aggregat (Fleet, Salvage,
Discovery) läuft über die globalen Services oben.

## Geplant

- T-044 Tick-Scheduler (Cron/Messenger) statt manuellem Demo-Tick
