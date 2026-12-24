---
title: "Fehlende Bestandszeile bricht alle Ticks ab"
date: 2026-12-24
description: "B2/B3: nach Kolonisation fehlt Wasser, Mine auf neuem Deposit hat keinen Bestand; der Tick rollt alles zurück"
---

# 227 — Fehlende Bestandszeile bricht alle Ticks ab

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

B2/B3: nach Kolonisation fehlt Wasser, Mine auf neuem Deposit hat keinen Bestand; der Tick rollt alles zurück.

## Context

`PopulationConsumptionProcessor` Zeile 40, `ResourceProductionProcessor` Zeile 45. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Fehlende Bestandszeile

Eine fehlende Zeile zählt als Bestand 0 und wird beim ersten Buchen angelegt; keine Sonderfälle je Erzeuger. (PO)

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: kolonisieren und einen Tick laufen lassen wirft
- [ ] Mine auf Deposit ohne Bestand produziert (Test)
- [ ] Ein frisch kolonisierter Planet verarbeitet Ticks (Test)
- [ ] Volle Testsuite grün
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten
- [ ] Die Kette vom echten Start bis zur besiedelten Kolonie läuft danach 100 Ticks ohne Fehler; die Kolonie hat beim Besiedeln Wasser und Nahrung für mindestens 96 Ticks dabei (Test)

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

`In Progress`

## Learnings

- 2026-12-24 · dev · pitfall · ColonizePlanetCommand braucht jetzt Wasser und Nahrung am Heimatplaneten; Tests entsprechend bestücken.
- 2026-12-24 · dev · fit · right: Herkunft der Vorräte zu entscheiden

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-24 13:39 · base f7d5609
- 2026-12-24 13:39 · Ready → In Progress · delivery started
- 2026-12-24 13:43 · dev done: missing row is 0, 96 ticks provisions transferred from home
