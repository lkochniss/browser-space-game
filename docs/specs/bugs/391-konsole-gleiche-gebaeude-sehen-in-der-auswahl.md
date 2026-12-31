---
title: "Konsole: gleiche Gebaeude sehen in der Auswahl gleich aus, Status zeigt noch volle UUIDs"
date: 2026-12-31
description: "QA zu 383: zwei Depots mit verschiedener Lagerart heissen beide 'Depot Stufe 1', man kann das falsche abreissen; Status, Galaxie und Erfolgsmeldungen zeigen volle UUIDs."
---

# 391 — Konsole: gleiche Gebaeude sehen in der Auswahl gleich aus, Status zeigt noch volle UUIDs

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Gleiche Gebaeude sehen in der Konsolenauswahl gleich aus, man kann das falsche Lager abreissen. Status, Galaxie und
Erfolgsmeldungen zeigen weiter volle UUIDs.

## Repro Steps

1. Zwei Depots mit verschiedener Lagerart bauen.
2. "Gebaeude abreissen": beide heissen "Depot Stufe 1".

## Expected vs Actual

Erwartet: unterscheidbar. Tatsaechlich: identische Zeilen.

## Root Cause

Die Auswahlzeilen haben seit T-383 keine `id=` mehr und nennen die Lagerart nicht (`InteractiveDemoCommand`).

## Decisions

### Unterscheidung (2026-12-31, PO)

Lagerart wie im Status; bei sonst gleichen Gebaeuden zusaetzlich das Kurzkennzeichen `#ABCD`. Status und Meldungen nutzen
dieselbe Kurzform statt der UUID (verworfen: volle UUID zurueck).

### Dev-Modell

sonnet.

## Open Questions

None

## Acceptance Criteria

- [x] In Ausbauen, Abreissen, Reparieren und Abbrechen sind keine zwei Zeilen gleich; Depots nennen die Lagerart.
- [x] Status, Galaxie und Erfolgsmeldungen zeigen keine volle UUID, sondern dieselbe Bezeichnung wie die Auswahl.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Eigene Namen | Feature |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Demo/` | je AC |

## Fixtures Needed

Zwei Depots verschiedener und zwei Minen gleicher Art.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · A changed selection label makes console tests loop until memory runs out and paratest prints no summary; run tests/Demo/Command files one by one.
- 2026-12-31 · dev · fit · right: old tests expected UUIDs
- 2026-12-31 · tester · aha · GermanConsoleTest::MENU runs every menu action; one assert there checks all success messages and found a leftover UUID.
- 2026-12-31 · tester · fit · right: existing patterns
- 2026-12-31 · qa · fit · right: existing patterns

## Progress Log

- 2026-12-31 17:10 · created as Draft
- 2026-12-31 19:40 · Draft → Ready · verfeinert
- 2026-12-31 19:41 · base 0da1231
- 2026-12-31 19:41 · Ready → In Progress · delivery started
- 2026-12-31 20:05 · dev done
- 2026-12-31 20:21 · tests: 1 Fund (UUID in 'Flug starten') vom PO behoben, tests/Demo 260 gruen
- 2026-12-31 20:21 · In Progress → In QA
- 2026-12-31 20:32 · In QA → In Acceptance · QA pass, 3057 Tests, 43 JS
- 2026-12-31 20:32 · In Acceptance → Done
