---
title: "Arbeiter wachsen gleichmäßig je Gebäudestufe"
date: 2026-12-24
description: "Gebundene Einwohner verdoppeln sich je Stufe; die Heimat sperrt sich um Stufe 6."
---

# 304 — Arbeiter wachsen gleichmäßig je Gebäudestufe

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Gebundene Einwohner verdoppeln sich je Stufe; die Heimat sperrt sich um Stufe 6.

## Context

Befunde: `docs/development/playthroughs.md`, vierter Lauf und Vergleich.

## Decisions

### 2026-12-24 · Festlegung

Ersetzt den Vorschlag, fest 10 je Stufe zu binden. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Jede Stufe bindet so viele Einwohner wie der Neubau; Rohstoffkosten verdoppeln sich weiter (Test für Stufe 1, 5, 10)
- [x] Bestehende Spielstände geben die zu viel gebundenen Einwohner frei, genau einmal und nie ins Minus (Test)
- [x] Abriss und Abbruch geben genau das frei, was gebunden wurde (Test: kein Gewinn durch Wiederholen)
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

- 2026-12-24 · qa · pitfall · Neuberechnungen alter Spielstände müssen frühere Geschenkwerte beachten (Start-Eisenmine Stufe 1 vor T-266), nicht nur heutige Konstanten.

## Progress Log

- 2026-12-24 21:05 · created as Draft
- 2026-12-24 21:05 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 21:05 · base 19fb008
- 2026-12-24 21:05 · Ready → In Progress · delivery started
- 2026-12-24 21:21 · In Progress → In QA · dev done, 1350 green
- 2026-12-24 21:24 · In QA → In Acceptance
- 2026-12-24 21:24 · In Acceptance → Done
