---
title: "Alle Kriegsschiffklassen baubar"
date: 2027-01-01
description: "Zerstörer, Kreuzer, Schlachtschiff und Träger lassen sich samt Mk II und III in Konsole und Web bauen."
---

# 398 — Alle Kriegsschiffklassen baubar

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Zerstörer, Kreuzer, Schlachtschiff und Träger lassen sich samt Mk II und III in Konsole und Web bauen.

## Context

Nur die Fregatte Mk I ist freigegeben (`ShipClass::OFFERED`). Werte, Kosten und Werftstufen stehen schon in [Ships](../../development/reference/ships.md). Damit bekommen 10 Forschungen einen Nutzen (aus 362).

## Decisions

### Alle Klassen (2027-01-01, User)

Alle Kampfschiffklassen werden baubar. Verworfen: nur Fregatten; Forschungen ausblenden.

### Werte (2027-01-01, PO)

Vorhandene Werte, Kosten, Werftstufen und Voraussetzungen bleiben. Balancing erst nach Testspielen.

### Werftstufe des Trägers (2027-01-02, User)

Mit Stufe 10 (362.880 m³ Lager für den Ausbau) ist der Träger nirgends baubar. Er verlangt jetzt Stufe 8 wie das
Schlachtschiff. Verworfen: Stufe 9; Werftausbau verbilligen.

### Größte Stufen auf großen Kolonien (2027-01-02, User)

Die größten Stufen (Mk III) dürfen eine sehr große Kolonie verlangen und müssen nicht auf der Heimat baubar sein.
"Vom echten Start aus baubar" heißt: auf einem erreichbaren Planeten.

## Open Questions

Keine

## Acceptance Criteria

- [x] Jede Klasse und Mk-Stufe lässt sich in Konsole und Web bauen, sobald Werftstufe, Forschung, Captain und Kosten erfüllt sind (Test)
- [x] Vorher steht der fehlende Grund dabei (Test)
- [x] Jede Klasse ist vom echten Start aus baubar: die Kosten passen in ausbaubare Lagergrenzen (Test)
- [x] Ein Träger kämpft gegen ein starkes Nest, Verluste und Schrott folgen seiner Klasse (Test)
- [x] `ships.md`, `research.md` und die Wiki-Seite Raumschiff nennen die baubaren Klassen (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Ship`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Spielstart mit ausgebauter Werft und Lagern.

## Status

`Done`

## Learnings

- 2027-01-02 · dev · pitfall · BuildingCostConfig doubles from level 4: check every 'level N or higher' gate against slots and depots, not only the product cost
- 2027-01-02 · dev · pitfall · console menus with more than 9 entries pad numbers ([2 ]), breaking regexes like \[\d+\]
- 2027-01-02 · po · gap · ticket fixed values and demanded reachability without checking it; for unlock tickets compute reachability during refinement
- 2027-01-02 · dev · fit · hard: small code change, but reachability calculation and a balance decision
- 2027-01-02 · doc · gap · unlocking something means grepping OFFERED/class names across ships.md, research.md, demo.md, reference index and wiki; tickets list only some
- 2027-01-02 · doc · fit · right: six files, mostly find-and-replace
- 2027-01-02 · tester · pitfall · ship population stays bound after a build (release between builds); in WebTestCase re-find the planet after a request
- 2027-01-02 · tester · aha · WarshipReachabilityTest helpers (supply/build/upgrade/settle via StockLedger) prove cost reachability through real commands
- 2027-01-02 · tester · fit · hard: AC3 needed a slot, storage and population calculation
- 2027-01-02 · qa · gap · wiki pages use the PlanetSize labels (gross, riesig), not free wording; research names are English while ship names are German
- 2027-01-02 · qa · fit · right: small code change, reachability and balance justified opus

## Progress Log

- 2027-01-01 14:04 · created as Draft
- 2027-01-01 14:04 · Draft → Ready · user decided 2027-01-01
- 2027-01-02 11:55 · base b5097db
- 2027-01-02 11:55 · Ready → In Progress · delivery started
- 2027-01-02 12:02 · dev done: all 15 classes offered; carrier shipyard 10->8 (user); Mk III needs HUGE colony
- 2027-01-02 12:14 · tests: 37 new, AC1-4; 1035 targeted green; Battleship Mk III barely fits on HUGE
- 2027-01-02 12:14 · In Progress → In QA
- 2027-01-02 12:26 · QA pass: 3352/3352, js 47/47; PO: ACs met, wiki wording fixed
- 2027-01-02 12:26 · In QA → In Acceptance · QA pass
- 2027-01-02 12:26 · In Acceptance → Done
