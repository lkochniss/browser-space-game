---
title: "Hunger wirkt langsam"
date: 2026-12-24
description: "Eine unversorgte Kolonie hält ein bis zwei Tage durch, bevor sie ausstirbt."
---

# 265 — Hunger wirkt langsam

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Eine unversorgte Kolonie stirbt in wenigen Stunden. Sie soll ein bis zwei Tage durchhalten.

## Context

Aus den Demo-Läufen vom 2026-12-24 (13 Läufe, bis 2000 Ticks; ein Tick = 15 Minuten). Ohne Versorger ist die Kolonie nach 13 Ticks (gut 3 Stunden) tot, mit Demo-Guthaben nach 26.

## Decisions

### 2026-12-24 · Langsamer Hunger

Eine Kolonie hält ein bis zwei Tage durch, bevor sie stirbt. (User)

### 2026-12-24 · Regel

Bei Mangel sterben je Tick höchstens 1 % der Bevölkerung (mindestens 1), anteilig zum fehlenden Anteil des Bedarfs; bei vollständigem Mangel an Wasser und Nahrung nicht doppelt. Schiffsversorgung bleibt unverändert. Ein anderer Wert ist erlaubt, wenn die Zeitspanne im Kriterium eingehalten wird. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Ab leerem Vorrat ohne Versorger erreicht eine Kolonie mit 200 Einwohnern 0 frühestens nach 96 und spätestens nach 250 Ticks (Test, schlägt ohne Fix fehl)
- [x] Bei teilweisem Mangel sinkt die Bevölkerung auf den Stand, den die Versorgung trägt, nicht darunter auf 0 (Test)
- [x] Bevölkerung wird nie negativ, gebundene Bevölkerung bleibt stimmig (Test)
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

Kolonie mit 200 Einwohnern und leerem Vorrat.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · fit · right: eine Formel
- 2026-12-24 · tester · fit · easy: eine Formel
- 2026-12-24 · qa · fit · right: eine Formel

## Progress Log

- 2026-12-24 13:31 · created as Draft
- 2026-12-24 13:31 · Draft → Ready · user: all three from demo runs
- 2026-12-24 14:25 · base edf87b4
- 2026-12-24 14:25 · Ready → In Progress · delivery started
- 2026-12-24 14:27 · dev done: max 1% deaths per tick by missing share; 50 pop empty stock lasts 50 ticks
- 2026-12-24 14:29 · In Progress → In QA
- 2026-12-24 14:30 · In QA → In Acceptance · QA pass: 1101 tests
- 2026-12-24 14:30 · In Acceptance → Done
