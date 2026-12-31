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

- [ ] Ein Szenario in `tests/Playthrough/` spielt ab echtem Start, nur mit Spielaktionen, bei Besuch alle 8 Stunden bis
      Stufe 4 und meldet je Stufe den Spieltag.
- [ ] Mit den eingestellten Mengen ist Stufe 4 in mindestens 6 von 8 Galaxien zwischen Tag 12 und 16 fertig.
- [ ] Keine Galaxie bleibt ohne Ausweg stecken; jede, die nach Tag 16 nicht fertig ist, ist mit Ursache genannt.
- [ ] Spiellauf-Seite, Index und die Mengen in `reference/` und `wiki/` passen zum Stand.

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

`In Progress`

## Progress Log

- 2026-12-31 07:14 · created as Draft
- 2026-12-31 07:15 · Draft → Blocked · ACs fertig, wartet auf 370
- 2026-12-31 12:12 · Blocked → Ready · 370 done
- 2026-12-31 12:12 · base 6a31827
- 2026-12-31 12:12 · Ready → In Progress · delivery started
