---
title: "Web: Zeit vorspulen"
date: 2026-12-24
description: "Knöpfe +15 min, +1 h, +4 h, +1 Tag auf der Statusseite, Anzeige der Spielzeit und Restzeiten"
---

# 201 — Web: Zeit vorspulen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Tick
- **Blocked By**: 045, 199
- **Dev Model**: sonnet

## Summary

Knöpfe +15 min, +1 h, +4 h, +1 Tag auf der Statusseite, Anzeige der Spielzeit und Restzeiten.

## Context

Konsole: `Tick Forward`. Ein Aufruf ist genau ein Produktions-Tick, siehe [tick.md](../../development/reference/tick.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [x] Die Knöpfe nutzen den Vorspul-Service der Spielsitzung und die gespeicherte Uhr (Test: nach Klick ist die Spielzeit höher)
- [x] Ein laufender Bau zeigt die Restzeit und ist nach genügend Vorspulen fertig (Test)
- [x] Die Seite sagt, dass ein Klick ein Produktions-Tick ist, solange der Zeitkern fehlt
- [x] Seitenaufrufe (GET) ändern keinen Zustand (Test)

## Manual Verification

In den gesammelten Testlauf 275 verschoben (Entscheidung Nutzer 2026-12-24); vorher prüft der PO per Screenshot.

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · fit · right: dünner Controller
- 2026-12-24 · qa · fit · right: dünner Controller

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:57 · Draft → Blocked
- 2026-12-24 16:56 · Blocked → Ready · blockers done
- 2026-12-24 16:56 · base 02616d1
- 2026-12-24 16:56 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:59 · In Progress → In QA · dev done, 1194 green
- 2026-12-24 17:00 · In QA → In Acceptance · QA pass: 1194; PO screenshot 360px ok
- 2026-12-24 17:00 · In Acceptance → Done
