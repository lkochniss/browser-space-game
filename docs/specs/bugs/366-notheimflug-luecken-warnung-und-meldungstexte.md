---
title: "Notheimflug: Luecken, Warnung und Meldungstexte"
date: 2026-12-29
description: "Zwei Wege bleiben ohne Heimflug, Fracht verfaellt ohne Vorwarnung, zwei Meldungen fuehren in die Irre (QA 358)."
---

# 366 — Notheimflug: Luecken, Warnung und Meldungstexte

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Kein Schiff bleibt für immer an einer leeren Kolonie liegen, vor dem Frachtverlust beim Notheimflug steht eine Warnung mit Restzeit, und zwei Tank-Meldungen nennen den richtigen Grund.

## Repro Steps

1. Nach einem Notheimflug auf einer selbst leeren eigenen Kolonie liegen.
2. Oder: an einer leeren Kolonie die Flotte auflösen und neu bilden (`departedAt` wird NULL).

## Expected vs Actual

Erwartet laut 358: Kein Schiff bleibt für immer stehen. Ist (aus dem Code gelesen, nicht nachgestellt): In beiden Fällen zählt die Flotte nie als festsitzend.

## Root Cause

`StrandedFleetService::cannotLeave()` nimmt eigene Planeten aus, wenn `departedAt` NULL ist oder die Flotte schon per Notheimflug da ist (Schutz gegen Pendeln zwischen zwei leeren Kolonien).

## Decisions

### Warnung (2026-12-30, User)

Vor dem Notheimflug steht eine Warnung mit Restzeit und dem Hinweis, dass Fracht verfällt. Verworfen: ohne Vorwarnung.

### Geparkte Flotten (2026-12-30, User)

Auch absichtlich geparkte Flotten fliegen heim, aber nur, wenn sie aus eigener Kraft nicht wegkommen, und mit derselben Warnung. Verworfen: nie; immer.

### Meldungstexte (2026-12-30, User)

Beide irreführenden Meldungen werden korrigiert.

### Kein Pendeln (2026-12-30, PO)

An einer leeren Kolonie, die nicht die Heimat ist, zählen auch frisch gebildete und schon einmal notgeflogene Flotten als festsitzend. Ein zweiter Notheimflug und der erste aus frisch gebildeter Flotte gehen zum Heimatplaneten: dort sitzt niemand fest, also kein Pendeln. Verworfen: nächster eigener Planet (pendelt).

### Dev-Modell (2026-12-30, PO)

sonnet: eng begrenzte Regel und Texte.

## Open Questions

None

## Acceptance Criteria

- [x] Eine Flotte, die an einer leeren eigenen Kolonie (nicht Heimat) neu gebildet wurde und nicht einmal den nächsten eigenen Planeten erreicht, fliegt nach 96 Ticks zum Heimatplaneten (Test).
- [x] Eine Flotte, die nach einem Notheimflug an einer leeren Kolonie liegt und dort nicht wegkommt, fliegt nach weiteren 96 Ticks zum Heimatplaneten; dort startet kein weiterer Notheimflug (Test über mindestens 300 Ticks).
- [x] Eine geparkte Flotte, die den nächsten eigenen Planeten aus eigenem Tank und Bestand erreicht, fliegt nicht von selbst (Test).
- [x] Solange eine Flotte als festsitzend zählt, zeigen `/fleets` und die Konsolen-Demo eine Warnung mit der Restzeit bis zum Notheimflug und dem Hinweis, dass Fracht an Bord verfällt; kommt die Flotte weg, verschwindet sie (Tests Web und Konsole).
- [x] Ist das Ziel ein eigener Planet, enthält die Ablehnung wegen fehlender Vorräte oder Reichweite nicht den Satz "Schiffe tanken nur auf deinen eigenen Planeten" (Test für beide Ausnahmen).
- [x] Scheitert eine Route nur am zu kleinen Laderaum für den Rückflugvorrat, nennt die Meldung den Laderaum und nicht den Tank als Grund (Test).
- [x] Referenz (`fleets.md`, `trade.md`) und Wiki beschreiben Warnung und Heimflug-Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Dauer (96 Ticks) und Tempo des Notheimflugs | entschieden in 358 |
| Frachtverlust abschaffen | Teil der Regel aus 358 |

## Affected Tests

| Test | What is added |
|------|---------------|
| Notheimflug-Tests (`tests/Trade`) | beide Lücken, Pendeln, geparkt mit Vorrat |
| Web-, Konsolen- und `RefusalText`-Tests | Warnung und Texte |

## Fixtures Needed

Heimat mit Vorrat und zwei leere Kolonien, davon eine näher an der gestrandeten Flotte als die Heimat.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · tests/Trade/RoundTripWorld.php never calls markAsHome() on its home, so home-dependent rules behave differently there.
- 2026-12-31 · dev · pitfall · ShipTankService checks don't know the flight target; hand flights (FleetRouteService::launch) and previews (assertCanStart, FlightRouter::route) each need the flag.
- 2026-12-31 · dev · gap · Ticket did not say whether an owned route source or the home planet is the destination for fresh or emergency-flown route fleets (route source kept).
- 2026-12-31 · dev · fit · right: upper end for sonnet, several throw sites
- 2026-12-31 · doc · gap · Tickets should state the order of destination candidates and name the file of a message they mean.
- 2026-12-31 · doc · fit · right: three pages
- 2026-12-31 · tester · pitfall · TRANSPORT_SMALL holds 96 ticks of supplies; at 4 steps in RoundTripWorld a hold-too-small fixture hits the tank refusal, use 3 steps.
- 2026-12-31 · tester · aha · StrandedFleetService::runTickForPlayer() sets strandedSince without advancing the world, handy for warning tests.
- 2026-12-31 · tester · fit · right: several refusal paths
- 2026-12-31 · qa · gap · When a ticket narrows a rule in the docs, replace the old sentence instead of appending a restriction.
- 2026-12-31 · qa · aha · The full paratest run (about 8.5 min) exceeds the foreground limit; redirect to a log and wait for the completion notice.
- 2026-12-31 · qa · fit · right: contained rule change plus texts

## Progress Log

- 2026-12-29 13:33 · created as Draft
- 2026-12-30 10:21 · Draft → Ready · User: Warnung ja, geparkte nur wenn festsitzend, Texte ja
- 2026-12-31 09:34 · base 4f5e98e
- 2026-12-31 09:34 · Ready → In Progress · delivery started
- 2026-12-31 09:55 · dev done: destination rule, warning web+console, two messages, pause reason HOLD_TOO_SMALL
- 2026-12-31 10:07 · tests: AC1-6 (EmergencyFlightGapsTest 15, FleetPageTest, RouteConsoleTest, RefusalTextTest; 1647 affected green); AC7 fleets.md, trade.md, wiki/Flotte.md
- 2026-12-31 10:07 · In Progress → In QA
- 2026-12-31 10:16 · In QA → In Acceptance · QA pass: 2863 tests, 43 JS
- 2026-12-31 10:16 · In Acceptance → Done
