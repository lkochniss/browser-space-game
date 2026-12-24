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

## Open Questions

Keine

## Acceptance Criteria

- [ ] Ein Schiff im Hafen verbraucht nichts (Test)
- [ ] Beim Abflug wird der Tank aus dem Bestand des Abflugplaneten bis zur Reichweite gefüllt, alles über StockLedger; verbraucht wird nur im Flug (Test)
- [ ] Ein Flug, den Tank und Bestand nicht decken, wird vor dem Start ohne Zustandsänderung abgelehnt und die Meldung nennt fehlende Menge oder Reichweite (Test)
- [ ] Kein Schiff stirbt mehr an fehlender Versorgung, auch nicht in bestehenden Spielständen (Test)
- [ ] Ein Transport vom Start zur Kolonie und zurück gelingt vom echten Start aus (Test)
- [ ] Konsole zeigt je Schiff Tank und Reichweite (Test)
- [ ] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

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

`In Progress`

## Progress Log

- 2026-12-24 18:00 · created as Draft
- 2026-12-24 18:00 · Draft → Ready · user agreed 2026-12-24
- 2026-12-24 18:06 · base 3af9be8
- 2026-12-24 18:06 · Ready → In Progress · delivery started, lean mode
