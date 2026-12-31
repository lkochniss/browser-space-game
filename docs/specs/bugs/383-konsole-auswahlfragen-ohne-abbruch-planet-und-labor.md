---
title: "Konsole: Auswahlfragen ohne Abbruch, Planet und Labor nur per UUID"
date: 2026-12-31
description: "Wiki-Bot: Schiffstyp und Ausbau lassen sich nicht abbrechen; Planet und Hauptlabor muss man als UUID tippen; die Ausbauliste zeigt keine Kosten, Dauer, Sperrgruende und bei laufendem Ausbau die Zielstufe."
---

# 383 — Konsole: Auswahlfragen ohne Abbruch, Planet und Labor nur per UUID

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

In der Konsolen-Demo laesst sich keine Auswahl abbrechen, Planeten und Labore waehlt man als UUID, und die Ausbauliste zeigt
weder Kosten noch Dauer noch Sperrgruende. Befund aus dem [Wiki-Bot-Lauf](../../development/playthroughs/2026-12-31-3-wiki-bot.md).

## Repro Steps

1. `app:demo:run`, "Schiff bauen", bei "Schiffstyp" Enter oder 0 eingeben: Fehler, kein Weg zurueck.
2. Mit zwei Planeten "Gebaeude bauen": "Planet:" zeigt zwei UUIDs.
3. "Gebaeude ausbauen": nur "Hub Stufe 1 (id=...)".

## Expected vs Actual

Erwartet laut Wiki: Auswahl mit Nummer oder Namen. Tatsaechlich: UUID, kein Abbruch, keine Kosten.

## Root Cause

`InteractiveDemoCommand`: `choose()` nimmt Kennungen als Schluessel und kennt keinen Rueckweg; `upgradeBuilding()` baut die
Zeile nur aus Name, Stufe und ID.

## Decisions

### Abbrechen (2026-12-31, User)

Jede Auswahl hat "[0] Zurueck", leere Eingabe tut dasselbe (verworfen: nur der Eintrag). Ausnahme: hat eine Frage eine
Vorgabe, nimmt Enter wie heute die Vorgabe, 0 fuehrt zurueck.

### Ausbauliste (2026-12-31, User)

Wie beim Neubau: Zielstufe, Kosten, Bauzeit, Sperrgrund, laufende Ausbauten mit "im Bau" (verworfen: nur Kosten).

### Namen in der Auswahl (2026-12-31, User)

Nummer, Typ, System; ebenso Labore, Flotten und Schiffe, nie eine UUID (verworfen: eigene Planetennamen).

### Dev-Modell

sonnet: eine Datei, viele gleichartige Stellen.

### Dev-Hinweise

- Alle Auswahlwege: `choose()`, `pick()`, `askQuestion()` mit Mehrfachauswahl, `ask('Menge')`, `confirm()`, `ask('Sekunden')`.
- Menuepunkte zaehlen Positionen (T-279): Tests mit Beschriftung statt Nummer fuettern.
- `GermanConsoleTest` und `lastActionParams` (Demo-Protokoll) mitziehen; ein Abbruch darf nichts dispatchen.

## Open Questions

None

## Acceptance Criteria

- [x] Jede Auswahlfrage zeigt "[0] Zurueck"; 0 und (ohne Vorgabe) Enter kehren ins Hauptmenue zurueck, ohne Zustandsaenderung.
- [x] Bei Mengenfragen fuehrt 0 zu keiner Aktion.
- [x] Keine Auswahl zeigt oder verlangt eine UUID; Planeten erscheinen als Nummer, Typ und System und werden per Nummer gewaehlt.
- [x] Die Ausbauliste zeigt je Gebaeude Zielstufe, Kosten, Bauzeit wie das Neubaumenue, bei gesperrten Ausbauten den Sperrgrund.
- [x] Ein Gebaeude im Bau ist in der Ausbauliste mit "im Bau" gekennzeichnet.
- [x] Wiki (`index.md`) und Referenz (`demo.md`) beschreiben Abbruch und Auswahl.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Planetennamen durch den Spieler | eigenes Feature |
| Web-Oberflaeche | nicht betroffen |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Demo/` | Abbruch je Frageart, Auswahl per Nummer, Ausbauliste |

## Fixtures Needed

Zwei Planeten unterschiedlichen Typs, ein Gebaeude im Bau, ein gesperrter Ausbau.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · Symfony catches exceptions in a ChoiceQuestion validator and asks again; return null and throw after askQuestion(). Wrong test input loops until memory is exhausted: run console tests with timeout.
- 2026-12-31 · dev · fit · right: one file, many similar places, old tests
- 2026-12-31 · tester · pitfall · A question with a default takes it on Enter, feeding the next menu command loops; timeout must run inside the container (host timeout leaves it running).
- 2026-12-31 · tester · fit · right: building a world where every selection is reachable
- 2026-12-31 · qa · pitfall · Selection labels without id are identical for non-unique buildings (depot, mines): add a distinguishing attribute such as the storage kind.
- 2026-12-31 · qa · fit · right: one file, many places

## Progress Log

- 2026-12-31 15:44 · created as Draft
- 2026-12-31 15:49 · Draft → Ready · Entscheidungen vom User, ready_check ok
- 2026-12-31 15:49 · base 43fee91
- 2026-12-31 15:49 · Ready → In Progress · delivery started
- 2026-12-31 16:28 · dev done
- 2026-12-31 17:08 · tests: ACs in SelectionBack/UpgradeList/StorageMarker-Tests, volle Suite 2976 gruen; Doku durch dev
- 2026-12-31 17:08 · In Progress → In QA
- 2026-12-31 17:10 · In QA → In Acceptance · QA pass, volle Suite 2976
- 2026-12-31 17:10 · In Acceptance → Done
