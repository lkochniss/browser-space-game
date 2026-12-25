---
title: "Sternflug endet am Systemrand"
date: 2026-12-25
description: "Sprünge gehen von Rand zu Rand; vom Rand zum Planeten fliegt man mit dem Systemantrieb."
---

# 333 — Sternflug endet am Systemrand

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: 328
- **Dev Model**: opus

## Summary

Der Sternenantrieb verbindet nur die Ränder von Sonnensystemen. Zwischen Rand und Planet fliegt die Flotte mit
dem Systemantrieb. Am Rand kann sie warten und weiterspringen.

## Context

Heute fliegt man direkt von Planet zu Planet; die Sprungweite zählt ab dem letzten eigenen Planeten
([Antriebe](../../development/reference/ships.md#antriebe-t-295)).

## Decisions

### Rand in beide Richtungen (2026-12-25, User)

Planet, Rand, Sprung, Rand, Planet, auch im Heimatsystem. Grund: Der Sternenantrieb schadet Planeten, und der
Systemantrieb soll zählen. Verworfen: Rand nur beim Ankommen.

### Weg je Planet verschieden (2026-12-25, User)

Äußere Planeten liegen nah am Rand, innere weiter. Verworfen: gleicher Weg überall.

### Am Rand warten und weiterspringen (2026-12-25, User)

Der Rand ist ein Halt. Die Sprungweite gilt je Sprung; wie weit man kommt, begrenzen Vorräte und Begleiter.
Verworfen: Weite bleibt an eigene Planeten gebunden.

### Grenzen (2026-12-25, PO)

Am Rand verbraucht eine wartende Flotte nichts und wird nicht versorgt. Ein Start wird nur angenommen, wenn die
Vorräte (Tank und Begleiter) bis zu einem eigenen Planeten oder dem Ziel reichen, damit nichts strandet. Flüge
innerhalb eines Systems bleiben unverändert. Vom Rand zum Planeten 4 bis 16 Ticks bei `HYDROGEN`, nach der Lage
des Planeten im System; die Werte dürfen nach Spielläufen geändert werden. Laufende Flüge behalten ihre Ankunft.

### Dev-Modell (2026-12-25)

opus: Reise, Tank, Zwischenstopps und Kolonieflug.

### Abweichungen bei der Weite (2026-12-25, PO)

Gemessen: Jedes Schiff allein erreicht mit vollem Tank jede Sprungweite einfach; dafür Kolonieschiff-Tank 96 → 120.
Eine gemischte Flotte aus kleinem und großem Transporter kommt ohne Fracht weniger weit (Hyperraum 1 statt 2,
Warp 2 bis 3 statt 4, Sprungantrieb 9 bis 10 statt 10). Angenommen: Der große Transporter versorgt aus der Fracht.

### Flüge etwa sechsmal schneller (2026-12-25, User)

"So nicht spielbar". Das Kolonieschiff braucht mit dem Start-Antrieb ins Nachbarsystem etwa 2 Stunden (8 Ticks,
Heimat zu Bahn 4), alle anderen Flüge entsprechend weniger, auch innerhalb eines Systems. Vorräte je Strecke und
damit Reichweite und Tanks bleiben gleich. Ersetzt die Dauer "4 bis 16 Ticks" und "Flüge im System unverändert".

## Open Questions

Keine

## Acceptance Criteria

- [x] Ein Flug in ein anderes System besteht aus Planet→Rand, Sprung(en) und Rand→Planet; Vorschau nennt jeden Abschnitt mit Dauer und Verbrauch, in Web und Konsole (Test).
- [x] Rand→Planet dauert je nach Lage des Planeten unterschiedlich, immer gleich für denselben Planeten, und wird durch Systemantriebe schneller, nicht durch Sternenantriebe (Test).
- [x] Eine Flotte kann an einem Rand halten und von dort weiter springen, auch über die bisherige Sprungweite ab dem letzten eigenen Planeten hinaus (Test).
- [x] Ein Start, dessen Vorräte nirgendwo hin reichen, wird abgelehnt (Test).
- [x] Flüge im System und laufende Flüge aus alten Spielständen bleiben unverändert (Test).
- [x] Jedes Ziel, das ein voller Tank heute erreicht (einfacher Flug), bleibt erreichbar, oder die Abweichung ist gemessen und begründet (Test).
- [x] `ships.md`, `fleets.md` und Wiki beschreiben das Reisen.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Kämpfe oder Ereignisse am Rand, Stationen am Rand, neue Antriebe | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Reise-, Flotten-, Kolonie-, Handels- und Web-Tests | ACs oben |

## Fixtures Needed

Ein System mit innerem und äußerem Planeten

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Doctrine macht aus Spalte hinzufügen plus Spalte löschen ein RENAME: Drop in eigene Migration. Längere Flüge treffen auch Lagergröße (Kolonievorrat plus Tank aus demselben Lager).
- 2026-12-25 · dev · fit · hard: Routen, Vorräte, Abbruch, Handel, Spielstände, Web, Konsole
- 2026-12-25 · doc · fit · right: Tabellen nachgerechnet
- 2026-12-25 · doc · gap · Gemischte Flotte mit großem Transporter erreicht ohne Fracht weniger Weite (AC6-Abweichung im Ticket begründet).
- 2026-12-25 · tester · fit · right: Zufallsläufe gegen Sackgassen
- 2026-12-25 · tester · aha · Geseedete Zufallsläufe (RimTravelTest::seeds, waysHome) prüfen 'nie festsitzend'; für 335 und neue Flottenmechanik wiederverwendbar.
- 2026-12-25 · dev · pitfall · Verbrauch hing an der gerundeten Flugzeit in Ticks: Vorräte sind jetzt Basisgröße, Zeit = Vorräte * SECONDS_PER_SUPPLY; Dauer nur einmal am Ende runden.
- 2026-12-25 · qa · fit · right: Altstände und Zufallsläufe
- 2026-12-25 · qa · gap · Demo-Spielstand hat keine Schiffe: Altstand-Prüfung mit Basis-Code (git archive) erzeugen. Handelsrouten laufen nicht im Spiel (290); vorher volles Ziel abwarten statt weiterfliegen.

## Progress Log

- 2026-12-25 12:00 · created as Draft
- 2026-12-25 12:00 · Draft → Ready · mit User besprochen
- 2026-12-25 12:00 · Ready → Blocked
- 2026-12-25 12:48 · Blocked → Ready · 328 done
- 2026-12-25 12:48 · Hinweis aus 328: Rechnung nur in FleetSupplies (refuel(..)->fly(n)->missing(); stock [] = kein Tanken am Rand). Flotte darf am Rand nicht festsetzbar sein (Auflösen am Rand verhindern, siehe 335).
- 2026-12-25 12:49 · base 451d02c
- 2026-12-25 12:49 · Ready → In Progress · delivery started
- 2026-12-25 13:20 · dev done: segments, rim as halt, colony tank 120; 1674 green; open: 2-step colony needs more than basic storage
- 2026-12-25 13:35 · 2026-12-25 User: Grundlager 2000 -> 2100, damit ein Kolonieflug über 2 Schritte ohne Ausbau passt.
- 2026-12-25 13:46 · faster flights: SECONDS_PER_SUPPLY=120, colony 1 step 2:00 h; water/food storage 2100; 1715 green
- 2026-12-25 13:46 · In Progress → In QA
- 2026-12-25 13:52 · In QA → In Acceptance · QA pass: 1715 green
- 2026-12-25 13:52 · In Acceptance → Done · PO accepted
