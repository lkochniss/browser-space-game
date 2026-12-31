---
title: "Ausgestorbene Kolonie wird zur Ruine, die verfällt und neu besiedelt werden kann"
date: 2026-12-28
description: "Die Kolonie wird frei, Lager und Gebäude verfallen ab Tag 8 langsam, wer das System erkundet hat, kann sie neu besiedeln."
---

# 361 — Ausgestorbene Kolonie wird zur Ruine, die verfällt und neu besiedelt werden kann

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: 363
- **Dev Model**: opus

## Summary

Eine ausgestorbene Kolonie ist nicht mehr für immer verloren: Der Planet wird frei, Lager und Gebäude bleiben als Ruine und verfallen langsam.
Wer früh zurückkommt, bekommt fast alles wieder, wer spät kommt, muss reparieren und neu ausbauen. Die Heimat bleibt wie bisher ([Neue Siedler](../../development/reference/population.md#neue-siedler-auf-der-heimat-t-260)).

## Repro Steps

1. Eine Kolonie ohne Versorgung aussterben lassen.
2. Im Web versuchen, sie wieder zu beleben oder neu zu kolonisieren.

## Expected vs Actual

Erwartet: Der Platz wird frei, die Kolonie lässt sich neu besiedeln.
Ist: Sie belegt einen Planetenplatz, Kolonieschiffe werden abgelehnt, Aufgeben gibt es nicht.

## Root Cause

Aussterben ändert nichts am Besitz. Kolonien bekommen keine neuen Siedler.

## Decisions

### Ruine statt Verlust (2026-12-28, User)

Der Planet wird frei und zählt nicht zum Planetenlimit. Verworfen: endgültig weg; sofortiger Lagerverfall.

### Verfall (2026-12-28, User)

In echter Serverzeit ab dem Aussterben. Tag 1 bis 7 unverändert. Ab Tag 8 je vollem Tag: jeder Bestand minus 5 % vom Rest, jeder Gebäudezustand minus 10 Punkte. Bei 0 Punkten sinkt die Stufe um 1 und der Zustand beginnt bei 100; Stufe 1 verschwindet.

### Beschädigte Gebäude (2026-12-28, User)

Nach der Neubesiedlung arbeitet ein Gebäude mit seinem Zustand (40 % Zustand, 40 % Förderung und Verarbeitung). Versorger und Stromerzeugung laufen voll. Reparieren kostet den fehlenden Anteil der Kosten der Stufe. Verworfen: nur ganze Stufen verlieren.

### Offen für alle (2026-12-28, User)

Wer das System erkundet hat, darf die Ruine sofort besiedeln. Der alte Besitzer hat keinen Vorzug.

### Weg zurück und Arbeiter (2026-12-28, PO)

Kolonieschiff oder abgesetzte Passagiere besiedeln neu, beides mit Planetenlimit. Die Gebäude der Ruine brauchen dabei wieder ihre Arbeiter (Stellen wie bei einer ausgehungerten Kolonie, T-345): Aussterbenlassen darf keine Arbeiter schenken.
Beim Aussterben enden Bauaufträge ohne Rückgabe, der Gouverneur kehrt in den Kader zurück, Routen dorthin halten an. Lagerkapazität und Einwohnergrenze hängen nicht am Zustand.

### Dev-Modell (2026-12-28, PO)

opus: Besitzwechsel, neuer Zustand aller Gebäude, Migration, viele Verweise auf den Planeten.

### Dev-Hinweise

- `Population::kill()` vergisst heute die Stellen; `ResettlementProcessor` (nur Heimat) bleibt.
- Zustand gibt es heute nur als HP der Verteidigungsgebäude; `RepairBuildingCommandService` erweitern.
- Verweise auf den Besitzer: Routen, Gouverneur, Flotten am Planeten, Handel, Statusseiten.

## Open Questions

None

## Acceptance Criteria


- [x] Stirbt der letzte Einwohner einer Kolonie, hat sie keinen Besitzer mehr und zählt nicht zum Planetenlimit. Auf der Heimat ändert sich nichts.
- [x] Verfall: Tag 7 unverändert; Tag 14 rund 70 % Lager und 30 % Zustand; Tag 17 eine Stufe weniger bei 100 % Zustand; ein Gebäude auf Stufe 1 ist dann weg. Gleich bei vielen kleinen und einem großen Zeitsprung, ohne Spieler über den Welt-Lauf.
- [x] Neubesiedlung per Kolonieschiff und per abgesetzten Passagieren, durch den alten oder einen anderen Spieler mit erkundetem System; Restbestand, Gebäude und Zustand bleiben, der Verfall endet.
- [x] Die Gebäude brauchen nach der Neubesiedlung ihre Arbeiter wie vor dem Aussterben.
- [x] Ein Gebäude mit Zustand unter 100 % fördert und verarbeitet anteilig; Versorger und Strom laufen voll.
- [x] Reparieren kostet den fehlenden Anteil der Stufenkosten, setzt 100 % und erzeugt nie Rohstoffe. Konsole und Web zeigen Zustand und bieten Reparieren an.
- [x] Routen, Gouverneur, Bauschlange und Flotten am Planeten hängen nach dem Aussterben nicht und werfen keine Fehler.
- [x] Alte Spielstände: ausgestorbene Kolonien werden zu Ruinen, deren Verfall ab der Umstellung zählt.
- [x] Referenz und Wiki beschreiben Verfall, Neubesiedlung und Reparatur.
- [x] Gefühlstest im Progress Log: Aussterben, Neubesiedlung an Tag 3 und an Tag 30, je mit Aufwand gegenüber einer frischen Kolonie, Wartezeiten und einem Urteil, ob die Rückkehr lohnt.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Kolonie absichtlich aufgeben (189) | eigenes Ticket |
| Ausgestorbene Heimat | hat schon neue Siedler |
| Vorzug für den alten Besitzer | nicht gewollt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Bevölkerungs-, Tick-, Kolonisations- und Reparaturtests | Ruine, Verfall, Neubesiedlung |

## Fixtures Needed

Kolonie mit Lagerbestand, Gebäuden auf Stufe 1 und 3, Route und Gouverneur; zweiter Spieler mit erkundetem System.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · Test fixtures with 0-pop colonies now become ruins (trait tests/Planet/KeepsEmptyColonies); RoundTripWorld::$home was not marked as home.
- 2026-12-31 · dev · pitfall · Ownership loss: ships without a fleet and crews bound at a lost planet must be moved, or they are stuck or cost the next owner.
- 2026-12-31 · dev · aha · Checking state (0 pop) every tick instead of hooking the death also covers old saves and people who leave.
- 2026-12-31 · dev · gap · Ticket named passengers as a way back although no UI for them exists, and did not say what happens to ships, crews and probes.
- 2026-12-31 · dev · fit · right: about 40 production files, ownership side effects
- 2026-12-31 · doc · gap · Repair tickets should name the reference section (buildings.md Repair-Mechanik had stale cost/cooldown text).
- 2026-12-31 · doc · aha · Many small doc edits go fastest as one Python script with exact-count replacements, then one md_lint run.
- 2026-12-31 · doc · fit · hard: about 17 pages, facts from a 60-file diff
- 2026-12-31 · tester · pitfall · Ruin age counts from the death tick (kill + 900 s); 'day 18 after the kill' is ruin day 17.
- 2026-12-31 · tester · pitfall · Short early build durations finish jobs before the next tick; set finishedAt explicitly to test running jobs.
- 2026-12-31 · tester · aha · tests/Planet/RuinWorld.php: player with supplied home, ruins via the real world tick, passToRuinDay().
- 2026-12-31 · tester · gap · Ticket did not say what upgrading a damaged building does to the new level's condition.
- 2026-12-31 · tester · fit · right: many side effects, precise rules
- 2026-12-31 · qa · pitfall · StockLedger::rehomeCrew binds min(crew, free) but Ship::populationAssigned stays full, so loseShipPopulation unbinds home workers; partial binding needs the bound number stored.
- 2026-12-31 · qa · aha · Compare Population::getPositions() with Workforce::boundIn($planet) before and after an ownership change to find gifted or lost workers.
- 2026-12-31 · po · gap · Ticket did not say what happens to a dead colony's crews when home has no free residents.
- 2026-12-31 · qa · fit · right: ownership side effects needed opus, one slipped
- 2026-12-31 · dev · pitfall · Whenever a binding is capped (rehomeCrew), persist the number actually bound and release only that.
- 2026-12-31 · dev · pitfall · A colony ship takes 1920 food from its start planet; a test home starves within a day unless resupplied.
- 2026-12-31 · qa · aha · ColonyRuinTest::nearlyFullHomes is a reusable data provider for partial-binding cases.
- 2026-12-31 · qa · fit · right: small rework

## Progress Log

- 2026-12-28 04:07 · created as Draft
- 2026-12-28 09:17 · Draft → Blocked
- 2026-12-30 11:50 · Blocked → Ready · blockers done
- 2026-12-31 08:04 · base 2895aef
- 2026-12-31 08:04 · Ready → In Progress · delivery started
- 2026-12-31 08:46 · dev done: ColonyRuinService (extinction, decay, resettlement), condition per building, repair; dead colony crews go home, idle ships into a docked fleet
- 2026-12-31 08:46 · Gefuehlstest: frische Kolonie 10,75 h (1768 Erz, 425 Kohle); Rueckkehr Tag 3: 0,5 h (100 Erz, alles da); Rueckkehr Tag 30: 7,5 h (1718 Erz, 425 Kohle, 15 Erz Reparatur). Urteil: in der ersten Woche lohnt die Rueckkehr klar, an Tag 30 kaum besser als neu, aber keine Falle
- 2026-12-31 09:03 · tests: AC1-8 (34 tests, 2470 affected green); AC9 docs, AC10 Gefuehlstest oben
- 2026-12-31 09:03 · In Progress → In QA
- 2026-12-31 09:12 · REJECTED by po (1/2) · Crew der toten Kolonie: rehomeCrew bindet nur so viele wie frei, loseShipPopulation zieht spaeter die volle Crew ab und schenkt der Heimat freie Arbeiter
- 2026-12-31 09:12 · In QA → In Progress · rework loop 1/2
- 2026-12-31 09:24 · dev done (rework): population_bound per ship, Migration ...0002
- 2026-12-31 09:24 · In Progress → In QA
- 2026-12-31 09:34 · PO: nicht an der Heimat gebundene Besatzung siedelt ohne Abzug dort: sie war an Bord und hat das Aussterben ueberlebt, kein Gewinn gegenueber vorher
- 2026-12-31 09:34 · In QA → In Acceptance · QA pass: 2846 tests, 43 JS
- 2026-12-31 09:34 · In Acceptance → Done
