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


- [ ] Stirbt der letzte Einwohner einer Kolonie, hat sie keinen Besitzer mehr und zählt nicht zum Planetenlimit. Auf der Heimat ändert sich nichts.
- [ ] Verfall: Tag 7 unverändert; Tag 14 rund 70 % Lager und 30 % Zustand; Tag 17 eine Stufe weniger bei 100 % Zustand; ein Gebäude auf Stufe 1 ist dann weg. Gleich bei vielen kleinen und einem großen Zeitsprung, ohne Spieler über den Welt-Lauf.
- [ ] Neubesiedlung per Kolonieschiff und per abgesetzten Passagieren, durch den alten oder einen anderen Spieler mit erkundetem System; Restbestand, Gebäude und Zustand bleiben, der Verfall endet.
- [ ] Die Gebäude brauchen nach der Neubesiedlung ihre Arbeiter wie vor dem Aussterben.
- [ ] Ein Gebäude mit Zustand unter 100 % fördert und verarbeitet anteilig; Versorger und Strom laufen voll.
- [ ] Reparieren kostet den fehlenden Anteil der Stufenkosten, setzt 100 % und erzeugt nie Rohstoffe. Konsole und Web zeigen Zustand und bieten Reparieren an.
- [ ] Routen, Gouverneur, Bauschlange und Flotten am Planeten hängen nach dem Aussterben nicht und werfen keine Fehler.
- [ ] Alte Spielstände: ausgestorbene Kolonien werden zu Ruinen, deren Verfall ab der Umstellung zählt.
- [ ] Referenz und Wiki beschreiben Verfall, Neubesiedlung und Reparatur.
- [ ] Gefühlstest im Progress Log: Aussterben, Neubesiedlung an Tag 3 und an Tag 30, je mit Aufwand gegenüber einer frischen Kolonie, Wartezeiten und einem Urteil, ob die Rückkehr lohnt.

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

`In Progress`

## Progress Log

- 2026-12-28 04:07 · created as Draft
- 2026-12-28 09:17 · Draft → Blocked
- 2026-12-30 11:50 · Blocked → Ready · blockers done
- 2026-12-31 08:04 · base 2895aef
- 2026-12-31 08:04 · Ready → In Progress · delivery started
