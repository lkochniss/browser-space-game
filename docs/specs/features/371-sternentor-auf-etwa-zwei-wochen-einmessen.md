---
title: "Sternentor auf etwa zwei Wochen einmessen"
date: 2026-12-31
description: "Messskript baut das Sternentor; Mengen der Stufen werden auf 12 bis 16 Tage eingestellt."
---

# 371 — Sternentor auf etwa zwei Wochen einmessen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: 370
- **Dev Model**: opus

## Summary

Die Mengen der Sternentor-Stufen werden gemessen und auf etwa zwei Wochen Spielzeit eingestellt.

## Context

Die Mengen aus 279 und 370 sind Schätzungen. `tests/Playthrough/run.php` kennt das Sternentor noch nicht.

## Decisions

### 2026-12-31 · Ziel

Etwa 2 Wochen bei einem Besuch alle 8 Stunden. (User)

### Dev-Modell

opus: Messskript und Balancing über lange Läufe.

### Dev-Hinweise

- Jeder Lauf bekommt eine Spiellauf-Seite und eine Zeile im Index (Handbuch).

## Open Questions

None

## Acceptance Criteria

- [x] Ein Szenario in `tests/Playthrough/` spielt ab echtem Start, nur mit Spielaktionen, bei Besuch alle 8 Stunden bis
      Stufe 4 und meldet je Stufe den Spieltag.
- [x] Mit den eingestellten Mengen ist Stufe 4 in mindestens 6 von 8 Galaxien zwischen Tag 12 und 16 fertig.
- [x] Keine Galaxie bleibt ohne Ausweg stecken; jede, die nach Tag 16 nicht fertig ist, ist mit Ursache genannt.
- [x] Spiellauf-Seite, Index und die Mengen in `reference/` und `wiki/` passen zum Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Neue Belohnungen oder Stufen | eigene Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Playthrough/` | Szenario Sternentor |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · Tests grant fixed Stargate amounts; searching for old numbers misses some, only the full suite finds them.
- 2026-12-31 · dev · pitfall · Playthrough: supply buildings take every slot before the mine; distant ice colonies need ore and coal in the colony ship.
- 2026-12-31 · dev · pitfall · A before/after comparison needs the same script version.
- 2026-12-31 · dev · aha · run.php --visit=32 also works for A/B/C for rare-visit runs.
- 2026-12-31 · dev · gap · Ticket did not say whether the window applies outside galaxies 1-8.
- 2026-12-31 · dev · fit · hard: player script needed several diagnosis rounds
- 2026-12-31 · qa · aha · Prove playthrough output unchanged: git archive <base> into a temp dir, run run.php there with vendor mounted read-only, diff.
- 2026-12-31 · qa · aha · run.php --scenario=T --seed=9..16 gives cross-check galaxies; var/playthrough/T<n>.json holds colonies and route states.
- 2026-12-31 · qa · fit · right: difficulty in player script

## Progress Log

- 2026-12-31 07:14 · created as Draft
- 2026-12-31 07:15 · Draft → Blocked · ACs fertig, wartet auf 370
- 2026-12-31 12:12 · Blocked → Ready · 370 done
- 2026-12-31 12:12 · base 6a31827
- 2026-12-31 12:12 · Ready → In Progress · delivery started
- 2026-12-31 12:56 · dev done: Mengen 1000/300/400/(500,400,600); Stufe 4 Tag 13,1-14,9 in 8/8 (Galaxien 9-16: 6/8); run.php --scenario=T
- 2026-12-31 12:56 · In Progress → In QA
- 2026-12-31 13:10 · In QA → In Acceptance · QA pass: 2906 tests, run T reproduced
- 2026-12-31 13:10 · In Acceptance → Done
