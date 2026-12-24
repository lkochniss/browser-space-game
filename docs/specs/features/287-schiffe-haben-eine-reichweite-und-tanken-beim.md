---
title: "Schiffe haben eine Reichweite und tanken beim Abflug"
date: 2026-12-24
description: "Schiffe verbrauchen auch im Hafen Vorräte, haben nie welche dabei und sterben bei der Ankunft."
---

# 287 — Schiffe haben eine Reichweite und tanken beim Abflug

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Schiffe verbrauchen auch im Hafen Vorräte, haben nie welche dabei und sterben bei der Ankunft.

## Context

Befunde: `docs/development/playthroughs.md`.

## Decisions

### 2026-12-24 · Reichweite statt Verbrauch im Hafen

Jedes Schiff hat einen eigenen Tank, getrennt von der Fracht, gefüllt beim Abflug; zu weite Flüge werden abgelehnt; weiter kommt man über Zwischenstopps, später mit Kälteschlaf. Verworfen: Verbrauch im Hafen; kein Verbrauch. (User)

### 2026-12-24 · Werte

Reichweite in Ticks: kleiner Transporter 48, großer Transporter 192, alle anderen 96. Geht unterwegs oder beim Bergen der Tank leer, stoppt die Arbeit, niemand stirbt. (PO)

### 2026-12-24 · Kein Schiff strandet sich selbst

Ein Flug zu einem Planeten, der nicht dem Spieler gehört, startet nur, wenn Tank plus Bestand Hin- und Rückweg decken. Bergen endet dort, solange die Reserve für den Heimweg noch im Tank ist. Die Meldung nennt den Grund. Gilt auch für Flotten und Routen. Auflösen einer Flotte an einem solchen Planeten ist ein eigenes Ticket. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [x] Ein Schiff im Hafen verbraucht nichts (Test)
- [x] Beim Abflug wird der Tank aus dem Bestand des Abflugplaneten bis zur Reichweite gefüllt, alles über StockLedger; verbraucht wird nur im Flug (Test)
- [x] Ein Flug, den Tank und Bestand nicht decken, wird vor dem Start ohne Zustandsänderung abgelehnt und die Meldung nennt fehlende Menge oder Reichweite (Test)
- [x] Kein Schiff stirbt mehr an fehlender Versorgung, auch nicht in bestehenden Spielständen (Test)
- [x] Kein Schiff strandet sich selbst: Flug zu einem nicht eigenen Planeten nur mit gedecktem Rückweg, Bergen endet vor der Reserve für den Heimweg, die Meldung nennt den Grund, auch für Flotten und Routen (Test)
- [x] Ein Transport vom Start zur Kolonie und zurück gelingt vom echten Start aus (Test)
- [x] Konsole zeigt je Schiff Tank und Reichweite (Test)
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

- 2026-12-24 · dev · fit · hard: Bewegung, Bergung, Routen, Vorschau, Konsole, alte Stände greifen ineinander
- 2026-12-24 · dev · pitfall · Rückflugreserve mit dem Tempo des langsamsten Schiffs der Flotte rechnen; Routen vor dem Laden prüfen.
- 2026-12-24 · qa · pitfall · TradeRouteProcessor hängt nicht im Welt-Tick; Routen laufen im Spiel nie.

## Progress Log

- 2026-12-24 18:00 · created as Draft
- 2026-12-24 18:00 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 18:06 · base 3af9be8
- 2026-12-24 18:06 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:19 · In Progress → In QA · dev done, 1240 green
- 2026-12-24 18:21 · In QA → In Acceptance
- 2026-12-24 18:21 · In Acceptance → Done
