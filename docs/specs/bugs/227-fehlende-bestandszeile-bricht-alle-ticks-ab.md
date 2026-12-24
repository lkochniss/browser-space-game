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

### 2026-12-24 · Ausrüstung der Kolonie

Beim Kolonisieren wird zusätzlich Material für die Versorger von der Heimat abgebucht; fehlt es, geht die Kolonisation nicht. Verworfen: ausgerüstete Kolonie; nur Nachschub per Schiff. (User)

### 2026-12-24 · Umfang

Material für alles, was die Versorgung braucht: HUB (Strom), Wasseraufbereiter und Farm, nach den Baukosten. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: kolonisieren und einen Tick laufen lassen wirft
- [x] Mine auf Deposit ohne Bestand produziert (Test)
- [x] Ein frisch kolonisierter Planet verarbeitet Ticks (Test)
- [x] Volle Testsuite grün
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten
- [x] Die Kette vom echten Start bis zur besiedelten Kolonie läuft danach 100 Ticks ohne Fehler; die Kolonie hat beim Besiedeln Wasser und Nahrung für mindestens 96 Ticks dabei (Test)
- [x] Beim Kolonisieren wandert das Baumaterial für HUB, Wasseraufbereiter und Farm von der Heimat zur Kolonie; fehlt etwas, wird ohne Zustandsänderung abgelehnt (Test)
- [x] Die Kolonie baut mit dem Mitgebrachten die drei Gebäude und hat nach 1000 Ticks Einwohner (Test, schlägt ohne Fix fehl)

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

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · ColonizePlanetCommand braucht jetzt Wasser und Nahrung am Heimatplaneten; Tests entsprechend bestücken.
- 2026-12-24 · dev · fit · right: Herkunft der Vorräte zu entscheiden
- 2026-12-24 · tester · pitfall · StockLedger::credit schneidet am Lagerlimit ab (Nahrung 1666 ohne Depot): Rückgabewert in Fixtures prüfen. Verbrauch mit Faktor 1.5 rundet durch Float auf 16 statt 15.
- 2026-12-24 · tester · fit · right: Grenzfälle
- 2026-12-24 · qa · gap · Beim Schließen eines Bugs die Referenz nach dem Symptom durchsuchen ('Bekannte Lücke'). transfer() lässt Überlauf beim Ziel verfallen.
- 2026-12-24 · qa · fit · right: enger Fix

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 13:07 · Draft → Ready · refined: bug batch
- 2026-12-24 13:39 · base f7d5609
- 2026-12-24 13:39 · Ready → In Progress · delivery started
- 2026-12-24 13:43 · dev done: missing row is 0, 96 ticks provisions transferred from home
- 2026-12-24 13:57 · dev done: material for HUB, water, farm transferred
- 2026-12-24 14:00 · In Progress → In QA
- 2026-12-24 14:02 · In QA → In Acceptance · QA pass: 1061 tests
- 2026-12-24 14:02 · In Acceptance → Done
