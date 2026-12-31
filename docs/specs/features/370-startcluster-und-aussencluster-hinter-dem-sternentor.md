---
title: "Startcluster und Aussencluster hinter dem Sternentor"
date: 2026-12-31
description: "Spieler starten nur in Startclustern; Aussencluster mit mehr oder seltenen Rohstoffen erreicht man nur durch das Tor."
---

# 370 — Startcluster und Aussencluster hinter dem Sternentor

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: 279
- **Dev Model**: opus

## Summary

Zu den Startclustern kommt ein Aussencluster mit reicheren Welten, in dem niemand starten kann. Das Sternentor (Stufe 4)
öffnet ihn.

## Context

Heute erzeugt jeder Start eine eigene Galaxie aus 5 Systemen. Ticket 215 (eine gemeinsame Welt) ist Draft. Stufe 4 des
Sternentors (279) öffnet den Zugang zu den Aussenclustern.

## Decisions

### 2026-12-31 · Zwei Arten von Systemclustern

Startcluster: hier beginnen Spieler. Aussencluster: mehr oder seltene Rohstoffe, dort kann kein Spieler starten. Erreicht
werden sie durch das Sternentor. (User)

### 2026-12-31 · Erst reicher, nicht neu

Zuerst grössere Planeten und reichere Vorkommen. Verworfen: gleich ein neuer seltener Rohstoff; er kommt später mit
einem Abnehmer. (User)

### 2026-12-31 · Grösse

3 Systeme mit je 2 bis 3 Planeten. Verworfen: 1 System; 6 und mehr. (User)

### 2026-12-31 · Flug durch das Tor

Ein Flug in den Aussencluster dauert wie ein Flug ins Nachbarsystem, damit Routen und Gouverneure dort sinnvoll sind.
Verworfen: deutlich längere Flüge. (User)

### 2026-12-31 · Umsetzung

Planeten sind LARGE oder grösser, Minen fördern dort 50 % mehr. Der Cluster entsteht beim Abschluss von Stufe 4, so
funktionieren vorhandene Spielstände. Stufe 4 kostet 200 HULL_PLATE, 150 SHIELD_MODULE, 300 TITANIUM_BAR. (PO)

### 2026-12-31 · Später hunderte Systeme

Cluster sind die Einheit, in der die Galaxie wächst (372). Die Aussensysteme werden als Block um eine eigene Mitte
gelegt, nicht als Kette von der Heimat. (User: Ziel; PO: Umsetzung)

### Dev-Modell

opus: Galaxie-Modell mit Migration, Flugzeiten, Entdeckung, Förderung.

### Dev-Hinweise

- Unentdeckte Systeme dürfen nirgends beim Namen stehen (363, 368).
- Galaxie-Erzeugung liegt in `ClaimStartPlanetCommandService`; die Erzeugung eines Planeten samt Vorkommen wiederverwenden.

## Open Questions

None

## Acceptance Criteria

- [x] Test: Stufe 4 lässt sich erst nach Stufe 3 beginnen, verbraucht 200 HULL_PLATE, 150 SHIELD_MODULE und 300
      TITANIUM_BAR wie die anderen Stufen (279).
- [x] Test: erst beim Abschluss entstehen genau einmal 3 Aussensysteme mit je 2 bis 3 unbesiedelten Planeten, alle
      mindestens LARGE, darunter eine Ozeanwelt und eine Eis- oder Vulkanwelt.
- [x] Test: die Aussensysteme sind danach entdeckt, aber nicht erkundet; Erkundung mit Systemsonde, dann Flug und
      Kolonie möglich. Vor Stufe 4 taucht nichts davon in Listen oder Zählern auf.
- [x] Test: ein neuer Spielstart legt den Heimatplaneten nie in ein Aussensystem, und kein Aussensystem gehört beim
      Start zur Galaxie.
- [x] Test: ein Flug vom Heimatsystem in ein Aussensystem dauert so lange wie zum nächsten Nachbarsystem.
- [x] Test: eine Mine auf einem Aussenplaneten fördert 150 % dessen, was dieselbe Mine auf einem gleichen Planeten im
      Startcluster fördert.
- [x] Test: Galaxie-Seite und Konsole kennzeichnen Aussensysteme.
- [x] `docs/development/reference/` und `docs/wiki/` beschreiben Start- und Aussencluster.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Neuer seltener Rohstoff | eigenes Ticket mit Abnehmer |
| Geteilte Aussencluster für mehrere Spieler | 215 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Stargate/` | Stufe 4, Erzeugung, Flugzeit, Förderung |

## Fixtures Needed

Spieler mit fertiger Stufe 3 und Gütern für Stufe 4.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · SystemPlacementService queries only see flushed systems; OuterClusterService::open() must flush or two players' blocks overlap.
- 2026-12-31 · dev · pitfall · StargatePageTest and StargateStageTest hardcode the number of stages.
- 2026-12-31 · dev · aha · HomeDistance::label() and Planet::getEffectiveMiningMultiplier() are single seams reaching web, console, tick, preview and governors.
- 2026-12-31 · dev · gap · Ticket did not define distances from colonies outside home, or planet types and special places of the outer cluster.
- 2026-12-31 · dev · fit · right: many places, central seams existed
- 2026-12-31 · doc · aha · wiki/Erzeugnis.md and Rohstoff.md list the Stargate goods; changing stage costs (371) updates them too.
- 2026-12-31 · doc · fit · right: many pages, diff answered everything
- 2026-12-31 · tester · pitfall · Test schema from metadata names FK/index differently from migrations; calling down() on it fails, drop columns by local columns first.
- 2026-12-31 · tester · aha · OuterClusterService::open($stranger) after a second ClaimStartPlanet is a cheap 'no leak' fixture.
- 2026-12-31 · tester · fit · right: many surfaces, helpers existed
- 2026-12-31 · qa · aha · Throwaway QA tests can live outside the repo: mount with -v <dir>:/qa:ro and run phpunit --do-not-cache-result; tests/ traits autoload.
- 2026-12-31 · qa · pitfall · ColonyRuinService ends a ruin without buildings and stock at the first decay check; ruin fixtures need stock.
- 2026-12-31 · qa · fit · right: central seams carried the change

## Progress Log

- 2026-12-31 07:11 · created as Draft
- 2026-12-31 07:15 · Draft → Blocked · ACs fertig, wartet auf 279
- 2026-12-31 11:36 · Blocked → Ready · 279 done
- 2026-12-31 11:37 · base 3f80514
- 2026-12-31 11:37 · Ready → In Progress · delivery started
- 2026-12-31 11:50 · dev done: ClusterKind/OuterClusterService, Migration ...0004; PO bestaetigt: keine Gasriesen, keine Asteroiden/Nebel/Wurmloecher draussen, Tor steht im Heimatsystem (Fluege von fernen Kolonien fuehren ueber daheim)
- 2026-12-31 12:02 · tests: AC1-7 (OuterCluster*-Tests, volle Suite 2906 gruen); AC8 Doku
- 2026-12-31 12:02 · In Progress → In QA
- 2026-12-31 12:12 · In QA → In Acceptance · QA pass: 2906 tests, 43 JS
- 2026-12-31 12:12 · In Acceptance → Done
