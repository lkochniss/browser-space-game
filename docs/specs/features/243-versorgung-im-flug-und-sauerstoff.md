---
title: "Versorgung im Flug und Sauerstoff"
date: 2026-12-24
description: "Entscheiden und bauen: Verbrauchen Schiffe im Flug Vorräte, braucht die Bevölkerung Sauerstoff"
---

# 243 — Versorgung im Flug und Sauerstoff

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Ships & Fleet
- **Domain**: Ship
- **Blocked By**: 210
- **Dev Model**: sonnet

## Summary

Entscheiden und bauen: Verbrauchen Schiffe im Flug Vorräte, braucht die Bevölkerung Sauerstoff.

## Context

Die Wiki-Notizen [[Raumschiff]], [[Flotte]] und [[Sauerstoff]] sagen ja, der Code nicht. Überschneidung mit T-105 und T-066. Treibstoff selbst bleibt bei T-066 und T-105.

## Decisions

### 2026-12-27 · Sauerstoff der Bevölkerung
In 338 entschieden: nur auf lebensfeindlichen Planetentypen (User). Hier bleibt die Versorgung im Flug.

Noch keine, wird im Refinement entschieden.

## Open Questions

- Gilt das Konzept aus dem Wiki? Empfehlung: ja, aber erst nach dem Zeitkern.

## Acceptance Criteria

- [ ] Das entschiedene Verhalten ist getestet
- [ ] Kein neuer Zustand ohne Ausweg (Test)
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

## Manual Verification

None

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

`Won't Fix`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 21:53 · Draft → Won't Fix · bereits erledigt durch T-287/T-328/T-338/T-358
