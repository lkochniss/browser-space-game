---
title: "Kolonieschiff fliegt wirklich zum Ziel"
date: 2026-12-24
description: "Kolonisieren passiert sofort, egal wie weit der Planet liegt, und umgeht den Hyperraum-Antrieb."
---

# 294 — Kolonieschiff fliegt wirklich zum Ziel

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Kolonisieren passiert sofort, egal wie weit der Planet liegt, und umgeht den Hyperraum-Antrieb.

## Context

Reisen wachsen Schritt für Schritt, Kolonien sind Tankpunkte.

## Decisions

### 2026-12-24 · Kolonien als Tankpunkte

Das Reich wächst über Zwischenstopps. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Kolonisieren startet einen Flug; die Kolonie entsteht erst bei Ankunft, Vorräte und Material gehen beim Abflug vom Abflugplaneten mit (Test)
- [x] In ein fremdes System geht das nur mit ftl_hyperdrive (Test)
- [x] Das Kolonieschiff braucht Tank nur für den Hinweg (Test)
- [x] Ist das Ziel bei Ankunft nicht mehr frei oder der Flug abgebrochen, geht weder Schiff noch Ladung verloren (Test)
- [x] Von einer neuen, versorgten Kolonie aus ist ein weiteres System erreichbar und kolonisierbar, das von der Heimat außer Reichweite liegt (Test)
- [x] Konsole zeigt Flugzeit und Fehlgrund vor dem Start (Test)
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-24 · dev · fit · hard: Flotte, Schiff, Bestand, Planetenlimit, Routen, Konsole, alte Stände

## Progress Log

- 2026-12-24 18:24 · created as Draft
- 2026-12-24 18:24 · Draft → Ready · user agreed concept 2026-12-24
- 2026-12-24 18:24 · base 7f2b2ad
- 2026-12-24 18:24 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:40 · In Progress → In QA · dev done, 1267 green
- 2026-12-24 18:43 · In QA → In Acceptance
- 2026-12-24 18:43 · In Acceptance → Done
