---
title: "Kolonieschiff mit zugewiesenem Crewmitglied kann beim Gruenden scheitern"
date: 2026-12-28
description: "crew.assigned_ship_id verweist auf das Schiff; ColonyFlightService loescht es ohne Abberufen (nur gelesen, nicht getestet; aus 347)."
---

# 355 — Kolonieschiff mit zugewiesenem Crewmitglied kann beim Gruenden scheitern

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Crew
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ein Kolonieschiff mit zugewiesenem Crewmitglied muss gründen können; das Mitglied wird dabei abberufen.

## Repro Steps

Crew dem Kolonieschiff zuweisen, Kolonie gründen (Fremdschlüssel aktiv).

## Expected vs Actual

Erwartet: Kolonie entsteht, Mitglied wieder verfügbar. Vermutet: Fremdschlüsselfehler. Falls die Zuweisung gar nicht möglich ist, genügt ein Test, der das belegt.

## Root Cause

`ColonyFlightService` löscht das Schiff ohne Abberufen (gelesen).

## Decisions

### 2026-12-28 · Abberufen statt ablehnen
(PO)

### Dev-Modell
sonnet.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Test, der ohne die Änderung fehlschlägt (oder belegt, dass der Fall nicht eintreten kann).
- [ ] Mitglied wird verfügbar (Test).
- [ ] Volle Suite grün; Referenz beschreibt den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Weitere Umbauten | nicht Teil |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

`tests/Integration/EnforcesForeignKeys`.

## Status

`In QA`

## Learnings

- 2026-12-28 · dev · fit · right: klein

## Progress Log

- 2026-12-28 02:21 · created as Draft
- 2026-12-28 03:18 · Draft → Ready · small clear bug
- 2026-12-28 03:18 · base 53b97fa, branch wip/355, zusammen
- 2026-12-28 03:18 · Ready → In Progress
- 2026-12-28 03:40 · In Progress → In QA
