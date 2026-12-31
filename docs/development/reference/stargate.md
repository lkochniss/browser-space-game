---
title: "Sternentor"
date: 2026-12-31
description: "Ist-Stand: Großprojekt in Stufen, Einliefern von der Heimat, Belohnungen"
---

# Sternentor

Großprojekt je Spieler (`Stargate/`). Stufen verbrauchen Güter vom Heimatplaneten und geben dauerhafte Belohnungen.

## Stufen

`StargateStageConfig` ist die einzige Stelle mit Mengen, Belohnungen und Voraussetzungen.

| Stufe | Name | Menge | Belohnung | Braucht |
|-------|------|-------|-----------|---------|
| 1 | Fundament | 1000 `STEEL` | +1 Planetenplatz ([planets.md](planets.md#planet-cap-pro-player-t-101)) | mindestens 2 Planeten |
| 2 | Rahmen | 200 `HULL_PLATE` | +25 % Laderaum der drei Transporter ([ships.md](ships.md#cargo-t-178--universal-volume-cargo)) | Stufe 1 fertig |
| 3 | Energiekern | 150 `SHIELD_MODULE` | Flüge dauern 20 % kürzer ([fleets.md](fleets.md#travel-duration)) | Stufe 2 fertig |
| 4 | Aktivierung | | Außencluster | **geplant** (Ticket 370) |

## Zustand

Tabelle `stargates`, eine Zeile je Spieler. Sie entsteht mit der ersten begonnenen Stufe.

| Spalte | Inhalt |
|--------|--------|
| `completed_stages` | Zahl der fertigen Stufen |
| `stage_started` | die nächste Stufe läuft |
| `paused` | das Tor nimmt nichts |
| `delivered` | Lieferstand der laufenden Stufe je Rohstoff |

Anzeige je Stufe (`StargateStageState`): `LOCKED` (Gesperrt), `AVAILABLE` (Bereit zum Beginnen), `RUNNING` (Im Bau), `PAUSED` (Pausiert), `DONE` (Fertig).

## Aktionen

| Command | Verhalten |
|---------|-----------|
| `StartStargateStageCommand(playerId, stage)` | beginnt die nächste Stufe |
| `SetStargatePausedCommand(playerId, paused)` | pausiert oder setzt fort, doppelt ändert nichts. Gelieferter Stand bleibt |

Abbrechen gibt es nicht, Eingeliefertes kommt nicht zurück.

Ablehnungen (`StargateRefusedException`, Texte in `RefusalText`), ohne Zustandsänderung: unbekannte Stufe, schon fertig, schon begonnen,
vorige Stufe offen, zu wenige Planeten, beim Pausieren oder Fortsetzen keine Stufe begonnen. Die Planetenzahl zählt nur eigene Planeten,
keine Kolonieflüge.

## Einliefern

`StargateProcessor` (Priorität 5, [tick.md](tick.md#tick-reihenfolge-ist-stand)) ruft für den Heimatplaneten `StargateDeliveryService::deliverFrom()`.

- Je Tick nimmt das Tor über den `StockLedger` vom Lager der Heimat höchstens, was noch fehlt, ohne Mindestbestand.
- Güter auf Kolonien und Schiffen bleiben unberührt.
- Ist alles da, ist die Stufe im selben Tick fertig. Die nächste muss der Spieler selbst beginnen.
- In der [Vorschau](tick.md#vorschau-des-nächsten-ticks-t-310) (`StockLedger::isTrial()`) ändert sich nur der Bestand der Kopie,
  Lieferstand und Stufe bleiben.

## Belohnungen

`StargateBonuses` rechnet die fertigen Stufen in Werte um. Aufrufer lesen dort, nicht aus der Config.

| Methode | Gelesen von |
|---------|-------------|
| `planetSlots()` | `PlayerPlanetCapCalculator` |
| `cargoVolume()` | Schiffsbau, Bauliste in Web und Konsole, `StargateDeliveryService` |
| `flightTimePercent()` | `DriveService`, von dort `Drives`, `FlightPlanner`, `FlightPlan` |

- Der Laderaum steht am Schiff: Beim Abschluss von Stufe 2 wachsen alle vorhandenen Transporter, auch fliegende und unfertige.
- Die Flugzeit gilt für neue Flüge. Wer schon fliegt, behält seine Ankunft. Der Vorrat je Flug bleibt gleich. Sonden sind nicht schneller.

## Web und Konsole

`StargateOverviewService` liefert je Stufe Menge, Lieferstand, Belohnung, Zustand und Sperrgrund.

| Weg | Inhalt |
|-----|--------|
| `GET /stargate` | Seite, Navigation "Sternentor" (`StargateController`, `templates/stargate/`) |
| `POST /stargate/stages/{stage}/start` | beginnen |
| `POST /stargate/pause`, `/resume` | pausieren, fortsetzen |
| Konsole, Menüpunkt `Sternentor` | dieselben Angaben und Commands |

## Alte Spielstände

Fehlt die Tabelle, legt `DemoSession::addMissingStargates()` sie beim Laden an (Migration `Version20261231000003`).

## Files

- `src/Stargate/{Command,Exception,Model,Repository,Service,ValueObject}/`
- `src/Tick/Processor/StargateProcessor.php`
- `src/Controller/StargateController.php`, `templates/stargate/index.html.twig`
- `src/GameState/Service/StargateOverviewService.php`, `src/GameState/ValueObject/StargateStageView.php`
- `tests/Stargate/`
