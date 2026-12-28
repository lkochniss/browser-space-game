---
title: "Nach Hunger lassen sich dieselben Arbeiter doppelt binden"
date: 2026-12-27
description: "Hunger senkt die gebundenen Einwohner, neue Einwohner gelten als frei: ein Bau wird angeboten und drückt danach die Arbeiterquote."
---

# 345 — Nach Hunger lassen sich dieselben Arbeiter doppelt binden

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Nach einer Hungersnot gelten nachgewachsene Einwohner als frei, obwohl ihre Stellen noch besetzt werden müssen. Ein Bau wird als gedeckt angeboten und drückt danach die Arbeiterquote.

## Repro Steps

1. Kolonie mit 100 Einwohnern und Bedarf 100.
2. Auf 10 verhungern lassen, wieder auf 100 wachsen lassen.
3. `frei` steht bei 90, ein weiterer Bau für 90 wird angeboten.

## Expected vs Actual

Erwartet: Zuwachs besetzt zuerst die offenen Stellen. Tatsächlich: dieselben Arbeiter werden doppelt gebunden.

## Root Cause

`Population::kill` senkt die gebundenen Einwohner, Wachstum stellt sie nicht wieder her (`Workforce::ratioOf`).

## Decisions

### 2026-12-27 · Zuwachs besetzt zuerst offene Stellen
(PO) Neue Einwohner gelten erst als frei, wenn der Bedarf gedeckt ist. Verworfen: Bau ablehnen; das kann eine hungernde Kolonie blockieren.

### Dev-Modell
sonnet: eine Regel an einer Stelle.

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Nach Hunger und Erholung entspricht `frei` dem Wert ohne Hunger (Test).
- [x] Eine hungernde Kolonie kann weiterhin ein Versorger-Gebäude bauen, wenn sie vor dem Hunger freie Einwohner hatte (Test).
- [x] Ein Altstand mit bereits doppelt gebundenen Arbeitern lädt und kann durch Abriss oder Wohnraum zu 100 % zurück (Test).
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Neue Hungerregeln | 243 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Kolonie mit Bedarf knapp am Wohnraum.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · Stellen (positions) statt assigned: Regeln auf free() gegen Hungerfaelle pruefen, auch Neusiedlung und GovernorPlanner::findBlocker() (eigene Arbeiterpruefung).
- 2026-12-28 · dev · fit · hard: Hunger, Neusiedlung, Gouverneur
- 2026-12-28 · qa · pitfall · Abfluege (removeBound) koennen eine ausgehungerte Heimat leeren und per Aussterbe-Regel die Stellen vergessen (273).
- 2026-12-28 · qa · fit · hard: viele Stellen

## Progress Log

- 2026-12-27 17:58 · created as Draft
- 2026-12-27 20:14 · Draft → Ready · refined by PO
- 2026-12-28 01:34 · base cda08f7, branch wip/354, zusammen mit 354
- 2026-12-28 01:34 · Ready → In Progress · delivery started
- 2026-12-28 01:48 · PO: ausgehungerte Kolonie (Stellen > Einwohner) darf Strom und Versorger ohne freie Einwohner bauen; ausgestorbener Planet vergisst Stellen; keine Reparatur alter Staende.
- 2026-12-28 01:48 · In Progress → In QA
- 2026-12-28 01:52 · In QA → In Acceptance · QA pass: 2468 PHP, 42 JS
- 2026-12-28 01:52 · In Acceptance → Done
