---
title: "Flüge mit automatischen Zwischenstopps"
date: 2026-12-24
description: "Liegt ein Ziel außer Reichweite, muss jede Etappe selbst gestartet werden; die Flotte soll eigene Planeten automatisch anfliegen."
---

# 307 — Flüge mit automatischen Zwischenstopps

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Liegt ein Ziel außer Reichweite, muss jede Etappe selbst gestartet werden; die Flotte soll eigene Planeten automatisch anfliegen.

## Context

Baut auf 287, 294, 295 und 306 auf.

## Decisions

### 2026-12-24 · Automatisch anfliegen

Bei mehreren Stopps fliegt die Flotte die Planeten selbst an. (User)

### 2026-12-24 · Stopps

Nur eigene Planeten, weil nur dort getankt werden darf; bei fehlendem Vorrat warten statt ablehnen. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [ ] Liegt das Ziel außer Sprungweite oder Tank, wählt das Spiel eine Route über eigene Planeten und fliegt sie ohne weitere Aktion, auch für Kolonieschiffe (Test über mindestens 2 Zwischenstopps, auch in einem einzigen Zeitsprung)
- [ ] An jedem Zwischenstopp wird nach Bedarf getankt; fehlt Vorrat, wartet die Flotte dort und fliegt automatisch weiter, sobald er da ist, niemand stirbt (Test)
- [ ] Es wird die schnellste machbare Route gewählt, bei Gleichstand die mit weniger Stopps (Test)
- [ ] Die Konsole zeigt vor dem Start Stopps, Gesamtdauer und Verbrauch, unterwegs die aktuelle Etappe; eine wartende Flotte nennt den Grund (Test)
- [ ] Ein laufender Mehrfachflug lässt sich abbrechen, die Flotte endet am nächsten eigenen Planeten (Test)
- [ ] Gibt es keine machbare Route, wird ohne Zustandsänderung abgelehnt (Test)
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

## Learnings

- 2026-12-25 · dev · pitfall · StockChangesOnlyInLedgerTest schlägt schon bei einer eigenen Methode namens release() an (ColonyFlightService: settleAt()).
- 2026-12-25 · dev · pitfall · Angedockte Flotte behält departedAt/arrivedAt: getUsedSupplies() bucht beim Abbruch eines wartenden Flugs sonst doppelt ab.
- 2026-12-25 · dev · gap · Ticket sagte nichts zu Handelsrouten und zur Bedeutung von 'nächster eigener Planet'; Affected Tests war leer.
- 2026-12-25 · dev · fit · hard: Zustandsautomat über Ankunft, Kolonieflug, Handel, Spielstand-Upgrade und Konsole; im WIP fehlte mehr als die Hälfte
- 2026-12-25 · doc · pitfall · Kolonieschiffe routen mit oneWay: true (ohne Rückweg-Reserve), Flotten mit oneWay: false; nicht als allgemeine Regel dokumentieren.
- 2026-12-25 · doc · fit · right: Fakten standen in Diff und Ticket

## Progress Log

- 2026-12-24 21:23 · created as Draft
- 2026-12-24 21:23 · Draft → Ready · user requirement 2026-12-24; after QA of 302-306
- 2026-12-24 21:24 · base 1259ab0
- 2026-12-24 21:24 · Ready → In Progress · delivery started
- 2026-12-25 04:55 · resumed 2026-12-25: wip rebased onto main
- 2026-12-25 05:09 · dev done: routing, waiting, abort, console preview; 1350 green
