---
title: "Baumenue der Kolonie markiert ueber Lagergrenze, obwohl der Bau geht"
date: 2026-12-31
description: "Wiki-Bot: 'Hub (50 Eisenerz, 25 Kohle) [ueber Lagergrenze: Kohle 0]' bei 25 Kohle im Lager, der Bau startet trotzdem."
---

# 385 — Baumenue der Kolonie markiert ueber Lagergrenze, obwohl der Bau geht

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die Konsole markiert Bauoptionen mit "ueber Lagergrenze", auch wenn der Bestand die Kosten deckt und der Bau klappt.

## Repro Steps

1. Kolonie ohne Kohlegrenze, aber mit 25 Kohle aus dem Kolonieschiff.
2. "Gebaeude bauen": "Hub (50 Eisenerz, 25 Kohle) [ueber Lagergrenze: Kohle 0]".
3. Hub waehlen: "Bau gestartet".

## Expected vs Actual

Erwartet: keine Markierung, wenn der Bestand reicht (so macht es das Web). Tatsaechlich: Markierung.

## Root Cause

`InteractiveDemoCommand::storageMarker()` ruft `StorageShortfallService::find()` ohne `onlyMissing: true`.

## Decisions

### Markierung nur bei fehlendem Bestand (2026-12-31, PO)

Wie im Web. Verworfen: anderer Text, weil er den Spieler weiter aufhaelt.

### Dev-Modell

sonnet: eine Stelle.

## Open Questions

None

## Acceptance Criteria

- [x] Deckt der Bestand die Kosten, zeigt keine Konsolenauswahl (Bau, Ausbau, Schiff, Sonde, Forschung) "ueber Lagergrenze".
- [x] Fehlt Bestand und liegen die Kosten ueber der Grenze, bleibt die Markierung.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Lagergrenzen neuer Kolonien | keine Regelaenderung |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Demo/` | beide Faelle |

## Fixtures Needed

Planet mit Grenze 0 fuer Kohle, einmal mit und einmal ohne Kohlebestand.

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
- 2026-12-31 15:49 · base 2bcc99e
- 2026-12-31 15:49 · Ready → In Progress · delivery started
- 2026-12-31 16:28 · dev done
- 2026-12-31 17:08 · tests: ACs in SelectionBack/UpgradeList/StorageMarker-Tests, volle Suite 2976 gruen; Doku durch dev
- 2026-12-31 17:08 · In Progress → In QA
- 2026-12-31 17:10 · In QA → In Acceptance · QA pass, volle Suite 2976
- 2026-12-31 17:10 · In Acceptance → Done
