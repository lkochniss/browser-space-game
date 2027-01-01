---
title: "Szenario C erreicht S3 in zwei Galaxien nicht"
date: 2027-01-01
description: "Testspiel C, Galaxien 2 und 3: S3 und S4 nie; in Galaxie 2 246-mal ColonyShipNotDockedException (Stand 2027-01-01). Ursache offen: Skript oder Spiel."
---

# 401 — Szenario C erreicht S3 in zwei Galaxien nicht

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Repro Steps

<!-- fill: numbered steps -->

## Expected vs Actual

<!-- fill: expected / actual -->

## Root Cause

<!-- fill: known cause, or "Unknown — part of the work" -->

## Decisions

<!-- fill: one ### per decision taken in refinement, with the rejected alternative and why -->

## Open Questions

<!-- fill: questions for the user; must be empty (or "None") before Ready -->

## Acceptance Criteria

<!-- fill: every AC measurable and testable; tag human-only checks with [manual] -->

- [ ] 

## Manual Verification

<!-- fill: "None", or which [manual] ACs block this ticket, or which checks moved to the collected manual-run ticket NNN -->

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

<!-- fill: "None" or the data that makes the tests prove something -->

## Ursache (untersucht 2027-01-01)

Beides liegt am Testskript (`tests/Playthrough/HoppingPlayer.php`, Handflug), nicht am Spiel.

- **Galaxie 2:** Das Kolonieschiff fliegt von Hand zur neuen Kolonie auf S1 (Gasriese) und soll von dort nach S3. Das
  Skript wartet 218 Ticks auf Wasser und baut dort nichts mehr. Die Kolonie hungert (ab Tick 553) und wird verlassen.
  Das Schiff liegt dann an einer Ruine, und das Skript versucht endlos von dort zu starten
  (`ColonyShipNotDockedException`). Dass das Zurückhalten der Rohstoffe den Ausbau verhindert, ist gefolgert.
- **Galaxie 3:** Als Zwischenplanet wählt das Skript eine kleine Vulkanwelt mit 8 von 8 Bauplätzen. Nahrung wächst dort
  nicht (1736 auf Lager, 2038 nötig), ein dritter Versorger passt nicht. Das Skript wählt nie einen anderen Planeten.

Behebung im Skript: Zwischenplanet nur mit Überschuss oder Zulieferung wählen; nach Verlassen der Kolonie das Schiff
zurückfliegen.

## Teilbehebung (2027-01-01)

Zwischenplanet ohne freien Bauplatz und ohne nötigen Vorrat wird übersprungen; von einer verlassenen Kolonie fliegt das
Schiff zurück. Lauf C: S3 in 8 von 8, S4 in 7 von 8 (vorher 6 und 6), Median 255 / 322 / 341. Offen: Galaxie 2 erreicht
S4 nicht, der Zwischenstopp auf dem Gasriesen S1 hat keine Nahrung (210 Ticks).

## Progress Log

- 2027-01-01 14:09 · created as Draft
