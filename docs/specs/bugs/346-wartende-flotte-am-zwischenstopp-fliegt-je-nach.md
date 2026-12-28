---
title: "Wartende Flotte am Zwischenstopp fliegt je nach Tick-Schritten frueher ab"
date: 2026-12-27
description: "FleetArrivalService versucht wartende Flotten nach dem letzten Tick eines Sprungs erneut; ein langer Sprung weicht von vielen kurzen ab."
---

# 346 — Wartende Flotte am Zwischenstopp fliegt je nach Tick-Schritten frueher ab

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Wartende Flotten und die nächste Forschung werden auch zwischen zwei Ticks versucht. Ein langer Zeitsprung ergibt dadurch ein anderes Ergebnis als viele kurze.

## Repro Steps

1. Flotte wartet am Zwischenstopp auf Vorrat, der mitten in einem Sprung entsteht.
2. Einmal in einem Sprung, einmal in kurzen Schritten vorspulen.
3. Abflugzeit und Bestände unterscheiden sich.

## Expected vs Actual

Erwartet: gleicher Weltzustand. Tatsächlich: die kurzen Schritte fliegen früher.

## Root Cause

`WorldTickService::advanceTo` ruft nach dem letzten Tick `completeOrders()` auf, das wartende Flotten erneut versucht; im Tick läuft die Forschung vor der Baubuchung.

## Decisions

### 2026-12-27 · Wiederholversuche nur im Tick
(PO) Ankünfte und fällige Aufträge werden weiter sofort gebucht; neue Versuche wartender Flotten nur je Tick. Fällige Bauten werden im Tick vor Forschung und Flotten gebucht. Wichtig für den Hintergrundlauf (044).

### Dev-Modell
opus: Reihenfolge im Welt-Tick.

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst Tests für beide Fälle, die ohne die Änderung fehlschlagen.
- [x] Wartende Flotte am Zwischenstopp: ein Sprung und kurze Schritte ergeben denselben Weltzustand (Test).
- [x] Vorgemerkte Forschung, die eine fällige Abriss-Erstattung braucht, startet in beiden Fällen gleich (Test).
- [x] Fällige Ankünfte werden weiterhin ohne Tick gebucht (Test).
- [x] Volle Suite grün; Referenz beschreibt die Reihenfolge.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Umbau des Zeitmodells | Architektur-Review |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

`Tests\Tick\WorldSnapshots`.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · Faellige Auftraege nach Faelligkeit buchen (DueOrderService), nicht nach Art; startNext() braucht das aeussere Ende als latest.
- 2026-12-28 · dev · fit · right: Reihenfolge brauchte Urteil
- 2026-12-28 · qa · pitfall · Von globaler auf Spieler-Abfrage umgestellt: Test mit zweitem Spieler noetig, sonst bleibt Ueberspringen unbemerkt.
- 2026-12-28 · qa · fit · right: Buchungsreihenfolge

## Progress Log

- 2026-12-27 19:38 · created as Draft
- 2026-12-27 19:50 · Aus 290: gleiche Ursache bei Forschung: completeOrders() laeuft vor der Baubuchung; braucht die naechste Forschung eine faellige Abriss-Erstattung, kann der Start abweichen.
- 2026-12-27 20:14 · Draft → Ready · refined by PO
- 2026-12-27 21:47 · Aus 044: der Lauf versucht wartende Flotten alle 5 s zwischen den Ticks; dringlicher.
- 2026-12-28 01:53 · base d6ed548, branch wip/346
- 2026-12-28 01:53 · Ready → In Progress · delivery started
- 2026-12-28 02:05 · PO: Buchen nach Faelligkeit statt fester Reihenfolge akzeptiert; wartende Flotte fliegt erst beim naechsten Tick (bis 15 Minuten).
- 2026-12-28 02:05 · In Progress → In QA
- 2026-12-28 02:13 · In QA → In Acceptance · QA pass: 2488 PHP, 42 JS
- 2026-12-28 02:13 · In Acceptance → Done
