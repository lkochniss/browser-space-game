---
title: "Transporter stranden ab zwei Schritten am Ziel"
date: 2026-12-28
description: "Die Kolonie muss den Rueckflug betanken; ohne Sauerstoff oder bei Hunger bleibt das Schiff fuer immer stehen, auch 11 von 17 Gouverneursrouten (Nachtlauf D1, D2)."
---

# 358 — Transporter stranden ab zwei Schritten am Ziel

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Trade
- **Blocked By**: 353
- **Dev Model**: opus

## Summary

Eine Route nimmt den Rückflug schon an der Quelle mit, und ein Schiff, das doch liegen bleibt, kehrt nach einem Tag von selbst heim.
So bleibt kein Schiff für immer stehen. Referenz: [trade.md](../../development/reference/trade.md), [ships.md](../../development/reference/ships.md#tank-und-reichweite-t-287).

## Repro Steps

1. Route mit einem Transporter auf eine Kolonie zwei Schritte entfernt, die keinen Sauerstoff hat oder hungert.
2. Nach der Lieferung bleibt das Schiff am Ziel.

## Expected vs Actual

Erwartet: Das Schiff kommt zurück. Ist: Es wartet für immer, auch 11 von 17 Gouverneursrouten.

## Root Cause

Ab zwei Schritten reicht der Tank nicht für hin und zurück, am Ziel muss die Kolonie den Rückflug stellen.

## Decisions

### Rückflug an der Quelle (2026-12-28, User)

Die Route lädt die Vorräte für den Rückflug an der Quelle. Was nicht in den Tank passt, belegt Laderaum. Dem Ziel wird nichts genommen. Verworfen: Vorräte vom Ziel.

### Notheimflug (2026-12-28, User)

Ein Schiff, das wegen fehlender Vorräte 96 Ticks festsitzt, fliegt ohne Fracht zum Heimatort der Route (sonst zur nächsten eigenen Kolonie) mit halber Geschwindigkeit und ohne Verbrauch. Gilt auch für Flüge von Hand. Fracht an Bord verfällt. Verworfen: Schiff bleibt verloren.

### Auslegung (2026-12-28, PO)

Ein leerer Flug in halber Geschwindigkeit darf nie lohnender sein als ein versorgter: Frachtverlust und doppelte Zeit genügen. Passagiere bleiben an Bord und fliegen mit. Ohne eigene Kolonie wartet das Schiff.

### Dev-Modell (2026-12-28, PO)

opus: Flugplanung, Tank, Laderaum und Routenzustände greifen ineinander.

### Dev-Hinweise

- `FlightPlanner`, `FlightRouter`, `FlightRoute::withoutWayBack()` (Heimflug-Regel entfällt für Routen), `RouteLoad` mit der Startregel aus 353.

## Open Questions

None

## Acceptance Criteria


- [x] Eine Route lädt an der Quelle die Vorräte für Hin- und Rückflug; am Ziel wird nichts entnommen.
- [x] Reicht der Tank nicht, sinkt die Ladung um den Platz der Rückflugvorräte. Bleibt kein Platz für Fracht, meldet die Route `OUT_OF_RANGE`.
- [x] Ein Schiff, das 96 Ticks wegen fehlender Vorräte wartet, fliegt leer heim, mit halber Geschwindigkeit, ohne Verbrauch, auch ohne Spieler.
- [x] Alte Spielstände: festsitzende Schiffe kommen nach derselben Regel heim.
- [x] Langlauf mit Zielen in 1 bis 4 Schritten, auch hungernd und ohne Sauerstoff: Am Ende sitzt kein Schiff fest.
- [x] Referenz und Wiki beschreiben beide Regeln.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Größere Tanks | Balance, später |

## Affected Tests

| Test | What is added |
|------|---------------|
| Flug- und Routentests | Rückflugvorrat, Notheimflug |

## Fixtures Needed

Ziele in 1 bis 4 Schritten, eines ohne Sauerstoff, eines hungernd.

## Status

`Done`

## Learnings

- 2026-12-29 · dev · pitfall · Ship::maxAddableResource() rounds used hold up to whole m3 on every load, so the last unit of oxygen did not fit and the route paused with OUT_OF_RANGE. Use RouteSupplies::volumeOf() (round up, +1 m3 per resource).
- 2026-12-29 · dev · pitfall · The flight router counts water, food and oxygen in the hold as range; planning with cargo aboard picks a direct flight that eats the return supply. RoundTripPlanner plans with empty ship copies.
- 2026-12-29 · dev · pitfall · StockChangesOnlyInLedgerTest also flags changes on detached ship copies; use StockLedger there too.
- 2026-12-29 · dev · aha · consumption_permille = 0 marks an emergency flight without another column.
- 2026-12-29 · dev · gap · Ticket did not say when a hand-flown fleet counts as stuck, whether single trips carry return supplies, or how stopovers behave.
- 2026-12-29 · dev · fit · right: tank, hold, router and route states interact
- 2026-12-29 · doc · aha · Trade rules live in three places (reference/trade.md, reference/fleets.md Zwischenstopps, wiki Handel.md); a rule change needs a grep for the old phrase across docs/wiki and docs/development/reference.
- 2026-12-29 · doc · pitfall · Existing wiki prose (Handel.md) still stated the old rule; check for contradicting text, not only for a place to add the new one.
- 2026-12-29 · doc · fit · right: judging which old wiki text is contradicted needed care
- 2026-12-29 · tester · pitfall · A hand-flown flight with stopovers is briefly isDocked() at the stop; wait-until-docked helpers must also check getRouteDestination() === null (RoundTripWorld::advanceUntilDocked).
- 2026-12-29 · tester · pitfall · A fleet arriving with an empty tank gets strandedSince in the arrival tick; count the 96 ticks from getStrandedSince().
- 2026-12-29 · tester · pitfall · A long-running route with a non-consumed good fills the target storage and then waits legitimately; empty the target each tick or a 'still trips' assertion fails.
- 2026-12-29 · tester · aha · tests/Trade/RoundTripWorld.php with tests/Governor/GovernedColonies.php gives distance-based route and governor worlds; move a colony with SolarSystem::addPlanet.
- 2026-12-29 · tester · fit · right: stranded clock and stopover timing needed care
- 2026-12-29 · qa · pitfall · InsufficientShipSuppliesException with port=null (route WAY_BACK) produces the 'only at your own planets' text even at own colonies.
- 2026-12-29 · qa · gap · Ticket did not say whether a hand-flown fleet may stay at a dry colony after the emergency flight, or whether the player is warned before cargo is lost (now ticket 366).
- 2026-12-29 · qa · pitfall · paratest --log-junit /dev/stdout crashes in the JUnit writer; write to a file or omit.
- 2026-12-29 · po · pitfall · Doc-writer's new ships.md table stated the opposite of AC2; check each new doc sentence against the AC it describes. StrandedLongRunTest costs about 110 s of the suite.
- 2026-12-29 · qa · fit · right: interacting flight, tank, hold and tick states

## Progress Log

- 2026-12-28 03:44 · created as Draft
- 2026-12-28 09:20 · Draft → Ready · mit User 2026-12-28
- 2026-12-28 09:20 · Ready → Blocked
- 2026-12-28 11:14 · Blocked → Ready · 353 done
- 2026-12-29 12:38 · base a0c9937
- 2026-12-29 12:38 · Ready → In Progress · delivery started
- 2026-12-29 13:07 · dev done: Rueckflug an der Quelle, Notheimflug nach 96 Ticks; 2581 Tests gruen
- 2026-12-29 13:09 · docs done: reference trade/fleets/ships/tick/governor/persistence, wiki Handel/Flotte/Transportschiff
- 2026-12-29 13:24 · tests: AC1-2 EmergencyFlightTest+RoundTripSuppliesTest, AC3-4 EmergencyFlightTest+StrandedColumnsUpgradeTest, AC5 StrandedLongRunTest; 2610 green
- 2026-12-29 13:24 · In Progress → In QA
- 2026-12-29 13:34 · In QA → In Acceptance · QA pass: 2610 tests, 43 JS
- 2026-12-29 13:34 · In Acceptance → Done · PO accepted
