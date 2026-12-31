---
title: "Handelsroute plant Tankstopp ohne Sauerstoffquelle und wartet ewig"
date: 2026-12-31
description: "Der Routenplaner prueft nicht, ob ein Stopp das Schiff je versorgen kann (aus 371)."
---

# 379 — Handelsroute plant Tankstopp ohne Sauerstoffquelle und wartet ewig

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Der Routenplaner waehlt Tankstopps auf eigenen Planeten, die einen Vorrat nie liefern koennen; das Schiff wartet ewig.

## Repro Steps

1. Route ueber eine Kolonie ohne Sauerstoffproduktion und ohne Bestand.
2. Zeit vorspulen.

## Expected vs Actual

Erwartet: anderer Stopp oder Ablehnung. Tatsaechlich: "Es fehlt: 2 Sauerstoff", ohne Ende (Spiellauf 2026-12-31, Galaxie 8).

## Root Cause

`FlightRouter` nimmt jeden eigenen Planeten als Tankstelle (`isOwn`), ohne zu pruefen, ob er den Vorrat hat oder herstellt.

## Decisions

### Stopp meiden (2026-12-31, User)

Nur Stopps, die alle Vorraete haben oder herstellen. Gibt es keinen Weg, wird die Route mit Begruendung abgelehnt
(verworfen: Heimfahrt nach einem Tag, beides).

### Dev-Modell

opus: Wegsuche, leicht entstehen neue Ablehnungen fuer heute machbare Fluege.

### Dev-Hinweise

- Gilt fuer Handelsrouten; einzelne Fluege duerfen weiter warten (T-358 holt sie heim).
- `TradeRouteDepartures::stateOf()` merkt sich Fluege (T-279/QA): neue Eingaben dort ergaenzen.

## Open Questions

None

## Acceptance Criteria

- [x] Beim Anlegen nutzt eine Route als Tankstopp nur Planeten, die jeden fehlenden Vorrat im Bestand haben oder selbst herstellen.
- [x] Gibt es keinen solchen Weg, wird die Route abgelehnt und die Meldung nennt Planet und fehlenden Vorrat.
- [x] Eine laufende Route plant die naechste Fahrt nach derselben Regel und sagt, warum sie nicht faehrt.
- [x] Einzelne Fluege verhalten sich wie bisher.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Vorrat geht waehrend der Fahrt aus | bestehende Wartemeldung |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Trade/` | Stopp ohne Sauerstoff, mit und ohne Alternative |

## Fixtures Needed

Zwei moegliche Stopps, nur einer mit Sauerstoff.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · Check stops including the return supplies; ships re-plan at every stop (FleetRouteService::nextRoute), so a departure-only rule is lost there.
- 2026-12-31 · dev · pitfall · A route waiting on dry stops retries every detour each tick; TradeRouteDepartures must remember it.
- 2026-12-31 · dev · gap · Ticket did not define 'produces' or whether a running route waits or pauses.
- 2026-12-31 · dev · fit · hard: four places plus memory for waiting routes
- 2026-12-31 · doc · gap · trade.md named the wrong check for creating routes; verify file references against code.
- 2026-12-31 · doc · fit · right: bounded, rules read from diff
- 2026-12-31 · tester · pitfall · FlightRouter orders stops by lowest tank stock: dry-stop fixtures need more stock on the dry planet; Terran planets consume no oxygen.
- 2026-12-31 · tester · fit · right: world geometry and discriminating fixtures
- 2026-12-31 · qa · pitfall · TradeRouteDepartures::stateWithStops() must contain every input of RoundTripPlanner::plan(), also the hold size; a stale entry shows as an active route without wait reason.
- 2026-12-31 · qa · fit · hard: bug in the cache the ticket warned about
- 2026-12-31 · dev · pitfall · TradeRouteDepartures compares a hand-built state string: every new input of RoundTripPlanner or FlightRouter::tradeRoute() must be added; prove it by removing the field and seeing the test fail.
- 2026-12-31 · dev · fit · right: rework: small fix, much reading
- 2026-12-31 · qa · fit · right: narrow re-check

## Progress Log

- 2026-12-31 12:56 · created as Draft
- 2026-12-31 15:51 · Draft → Ready · mit dem User verfeinert
- 2026-12-31 17:36 · base 6379d42
- 2026-12-31 17:36 · Ready → In Progress · delivery started
- 2026-12-31 18:04 · dev done; PO bestaetigt: herstellen = mehr als Verbrauch, andere Routen und Fracht an Bord zaehlen nicht
- 2026-12-31 18:21 · tests: volle Suite 3023 gruen
- 2026-12-31 18:21 · In Progress → In QA
- 2026-12-31 18:30 · REJECTED by qa (1/2) · Wartegedaechtnis kennt die Laderaumgroesse nicht (TradeRouteDepartures::stateWithStops); nach Sternentor Stufe 2 steht die Route still ohne Meldung
- 2026-12-31 18:30 · In QA → In Progress · rework loop 1/2
- 2026-12-31 18:45 · rework done, volle Suite 3025 gruen
- 2026-12-31 18:45 · In Progress → In QA
- 2026-12-31 18:53 · In QA → In Acceptance · QA pass nach Nacharbeit, volle Suite 3025
- 2026-12-31 18:53 · In Acceptance → Done
