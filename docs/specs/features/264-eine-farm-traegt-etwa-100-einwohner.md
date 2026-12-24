---
title: "Eine Farm trägt etwa 100 Einwohner"
date: 2026-12-24
description: "Die Nahrungsproduktion wird verdoppelt."
---

# 264 — Eine Farm trägt etwa 100 Einwohner

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eine Farm trägt nur etwa 55 Einwohner. Die Nahrungsproduktion wird verdoppelt.

## Context

Aus den Demo-Läufen vom 2026-12-24 (13 Läufe, bis 2000 Ticks; ein Tick = 15 Minuten). Mit einer Farm stabilisiert sich eine Kolonie bei etwa 55 Einwohnern, mit zwei bei 115, mit drei bei 180.

## Decisions

### 2026-12-24 · Farm verdoppeln

Farm verdoppeln, sodass je ein Versorger etwa 100 Einwohner trägt. (User)

### 2026-12-24 · Korrektur des Werts

Die Farm erzeugt heute 6 Nahrung je Tick (`RenewableProductionConfig`), nicht 3; der Wert 3 stand in einer ungenutzten Einstellung. Verdoppelt sind es 12. Gemessen trägt eine Kolonie damit rund 100 Einwohner (dann begrenzt Wasser), die Nahrung bekommt Überschuss. Verworfen: 10 (keine Verdopplung, kein Puffer). (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Eine Farm auf Stufe 1 erzeugt ohne Boni 12 Nahrung je Tick (Test)
- [x] Vom echten Start mit je einem Wasseraufbereiter und einer Farm leben nach 1000 Ticks mindestens 90 Einwohner (Test, schlägt ohne Fix fehl)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben die neuen Werte

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Frischer Claim mit je einem Versorger.

## Status

`Done`

## Learnings

- 2026-12-24 · po · gap · Versorger-Raten stehen in RenewableProductionConfig; die WATER/FOOD-Werte in ResourceProductionConfig sind tot. Vor Balance-Tickets den wirksamen Wert messen.
- 2026-12-24 · dev · fit · right: klein, Wert war zu klären
- 2026-12-24 · tester · aha · Bevölkerung schwankt um das Versorgungslimit: Mittelwert über ~100 Ticks prüfen, nicht einen Tick.
- 2026-12-24 · tester · fit · right: Kapazität simuliert
- 2026-12-24 · qa · fit · right: ein Wert

## Progress Log

- 2026-12-24 13:31 · created as Draft
- 2026-12-24 13:31 · Draft → Ready · user: all three from demo runs
- 2026-12-24 14:19 · base 0940474
- 2026-12-24 14:19 · Ready → In Progress · delivery started
- 2026-12-24 14:22 · dev done: AGRI_DOME 6 -> 12
- 2026-12-24 14:23 · In Progress → In QA
- 2026-12-24 14:25 · In QA → In Acceptance · QA pass: 1095 tests
- 2026-12-24 14:25 · In Acceptance → Done
