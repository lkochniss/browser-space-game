---
title: "Ausbau als Auftrag mit Ziel-Level"
date: 2026-12-24
description: "Während des Ausbaus arbeitet das alte Level weiter, Abbruch stellt den alten Zustand her"
---

# 214 — Ausbau als Auftrag mit Ziel-Level

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Building System
- **Domain**: Building
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Während eines Ausbaus arbeitet das Gebäude auf der alten Stufe weiter, auch Produktion, Strom, Verteidigung und Freischaltungen.

## Context

Seit 236 zählt für Lager und Boni `Building::getEffectiveLevel($now)`. Produktion, Strom, Verteidigung und Freischaltungen prüfen noch `isReady` und fallen beim Ausbau aus. Siehe [Buildings](../../development/reference/buildings.md) und 253 (HP nach Abbruch).

## Decisions

### 2026-12-24 · Altes Level arbeitet weiter

Während des Ausbaus arbeitet das Gebäude auf der alten Stufe weiter. Ändert T-062. Verworfen: Stillstand beim Ausbau. (User)

### 2026-12-24 · Abbruch

Abbruch erstattet die Hälfte, wie heute. Verworfen: nach Restzeit; alles. (User)

### 2026-12-24 · Ohne Auftrags-Umbau

Die Abhängigkeit von 210 entfällt: die alte Stufe folgt aus `getEffectiveLevel`. Verbrauch (z. B. Strom) richtet sich während des Ausbaus ebenfalls nach der alten Stufe. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Während eines Ausbaus produzieren Minen, Versorger und Hütten mit der alten Stufe (Test, schlägt ohne Fix fehl)
- [x] Strom (Erzeugung und Verbrauch), Verteidigung und Freischaltungen (Werft, Labor, Teleskop, Akademie) wirken während eines Ausbaus auf der alten Stufe (Test)
- [x] Nach Fälligkeit gilt die neue Stufe (Test)
- [x] Ein Neubau wirkt bis zur Fertigstellung nirgends (Test)
- [x] Ein Ausbau des einzigen Versorgungsgebäudes unterbricht die Versorgung nicht (Test)
- [x] Abbruch eines Ausbaus belässt die alte Stufe, erstattet die Hälfte und kann nie eine höhere Stufe oder sofortige Fertigstellung ergeben (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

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

Planet mit je einem Gebäude im Ausbau (Stufe 3 auf 4, damit alte, neue und keine Wirkung verschieden sind).

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · BuildingType::getPowerProduction(0) liefert beim HUB 50: Stufe 0 in Summen überspringen. getBuildings()->first() ist der HUB.
- 2026-12-24 · dev · pitfall · Die Expansions-Kettenprüfung lebte davon, dass Hungertote gebundene Arbeiter freigaben; 'Ship not found' heißt Schiff verhungert.
- 2026-12-24 · dev · fit · right: mechanisch, Kettenprüfung neu
- 2026-12-24 · tester · fit · right: Datenprovider über Phasen
- 2026-12-24 · qa · aha · Ändert sich Verhalten von 'fertig' auf 'wirksam', auch Meldungstexte nach 'fertig' durchsuchen; Absätze nach Doku-Edits lesen.
- 2026-12-24 · qa · fit · right: mechanisch

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:09 · Draft → Ready · refined with user: cancel refunds half
- 2026-12-24 14:04 · base 01381f9
- 2026-12-24 14:04 · Ready → In Progress · delivery started
- 2026-12-24 14:15 · dev done: effective level everywhere, HUB chain test
- 2026-12-24 14:17 · In Progress → In QA
- 2026-12-24 14:19 · In QA → In Acceptance · QA pass: 1091 tests
- 2026-12-24 14:19 · In Acceptance → Done
