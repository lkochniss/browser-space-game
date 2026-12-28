---
title: "Volles Erzlager sperrt bei seltenen Besuchen das Spiel"
date: 2026-12-28
description: "Besuch alle 8 oder 24 Stunden: 16 von 16 Testspielen haengen nach der 1. oder 2. Heimatkolonie; Nebenerze fuellen das Lager, Bauplaetze voll, HQ 4 passt nicht ins Lager (Nachtlauf F1)."
---

# 357 — Volles Erzlager sperrt bei seltenen Besuchen das Spiel

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Die Anteile der Rohstoffe im Schüttgutlager ergeben künftig immer genau 100 % und gelten als fester Platz je Rohstoff. So kann kein Erz ein anderes verdrängen.
Wer Platz für einen anderen Rohstoff braucht, verteilt die Anteile neu und wirft Bestand ab, der dann verloren ist.
Referenz: [buildings.md](../../development/reference/buildings.md#grenze-je-rohstoff), [Nachtlauf F1](../../development/reports/2026-12-28-szenarien-wirtschaft.md).

## Repro Steps

1. Heimatplanet mit sechs Schüttgut-Vorkommen, Standardgrenzen (Eisen 35 %, übrige 16 %, Uran 4 %, zusammen über 100 %).
2. Alle Minen bauen, dann 8 oder 24 Stunden nichts tun.
3. HQ 4 (1600 Eisen) ausbauen.

## Expected vs Actual

Erwartet: Eisen hat seinen Platz und erreicht 1600, HQ 4 lässt sich bezahlen.
Ist: Die Nebenerze füllen das Lager, Eisen bleibt bei 655, alle Bauplätze sind belegt (16 von 16 Testspielen).

## Root Cause

Die Grenzen dürfen zusammen über 100 % liegen und bremsen nur die Produktion. Außerdem ist die Grenze für Eisen mit 35 % zu klein für HQ 4.

## Decisions

### Summe immer 100 % (2026-12-28, User)

Die Anteile im Schüttgutlager ergeben immer genau 100 %. Verworfen: Überbuchung wie bisher; Höchstsumme 100 % mit freiem Rest.

### Überschuss abwerfen (2026-12-28, User)

Ein gesenkter Anteil löscht nichts: Der Bestand darüber bleibt und die Förderung pausiert. Braucht der Spieler den Platz, wirft er Bestand ab (verloren), wie bei der Schiffsfracht (T-350).

### Anteil gilt für jeden Zugang (2026-12-28, User)

Entladen, Recycling, Erstattung und Handel halten den Anteil ein. Was nicht passt, bleibt im Schiff; Recycling und Erstattung verfallen.

### Nur Schüttgutlager (2026-12-28, User)

Das Lagerhaus bleibt wie bisher (Grenze je Rohstoff, keine Summe). Entscheidung dazu nach Tests.

### Startaufteilung (2026-12-28, User und PO)

Eisenerz 55 % auf jedem Planeten (Vorschlag vom User bestätigt für die Heimat; PO: auch auf Kolonien, sonst ließe sich ohne Eisenvorkommen kein Eisen anliefern). Die übrigen 45 % gehen zu gleichen Teilen an die anderen Schüttgut-Vorkommen des Planeten, ganzzahlig, Rest an die ersten in Enum-Reihenfolge. Ohne weiteres Vorkommen hat Eisen 100 %. Stoffe ohne Vorkommen: 0 %.

### Alte Spielstände (2026-12-28, PO)

Ohne eigene Werte gilt die neue Startaufteilung. Gesetzte Werte: Die wirksame alte Aufteilung wird anteilig auf 100 % gebracht (größte Reste zuerst), per Migration oder beim Lesen.

### Dev-Modell (2026-12-28, PO)

opus: Datenumstellung alter Spielstände und viele Zugangswege, ein vergessener Weg verliert Fracht.

### Dev-Hinweise

- `Planet::maxAddableQuantity()` ist der gemeinsame Weg für `StockLedger`, `SupplyForecastService` und Entladen; `maxProducibleQuantity()` für die Produktion.
- `GovernorPlanner` nutzt `hasCustomStorageLimit()`: Bedeutung für Schüttgut prüfen.
- `ClaimStartPlanetCommandService` setzt heute Eisen auf 35 % (T-318), das entfällt. Eine Grenze über 16 % überbuchte bisher das Lager, danach nach der allgemeinen Regel in den Docs suchen.
- Testfixtures mit viel Schüttgut ohne Vorkommen brauchen nun einen Anteil.

## Open Questions

None

## Acceptance Criteria


- [x] Nach dem Claim hat die Heimat Eisenerz 55 %, die übrigen Schüttgut-Vorkommen zusammen 45 % zu gleichen Teilen, alle anderen Schüttgut-Stoffe 0 %. Die Summe über alle Schüttgut-Stoffe ist 100.
- [x] Jeder Planet (jeder Typ, mit und ohne Eisenvorkommen, ohne weiteres Vorkommen) hat ohne eigene Werte eine Aufteilung mit Summe 100 nach der Startregel.
- [x] Eine neue Spielaktion setzt alle Schüttgut-Anteile eines Planeten in einem Schritt. Summe 99 oder 101, negative Werte, Werte über 100 und Nicht-Schüttgut werden abgelehnt, ohne Zustandsänderung. Fremder Planet: `PlanetNotFoundException`. Das bisherige Einzelsetzen lehnt Schüttgut ab.
- [x] Für jeden Weg (Förderung, Entladen, Recycling, Erstattung, Handel) gilt: Der Bestand wächst höchstens bis zum Anteil. Bei 0 % kommt nichts hinzu. Beim Entladen bleibt der Rest im Schiff.
- [x] Liegt der Bestand über dem neuen Anteil, bleibt er erhalten. Die anderen Rohstoffe können trotzdem bis zum physisch freien Platz wachsen, nie darüber.
- [x] Eine neue Spielaktion wirft eine gewählte Menge eines Rohstoffs vom eigenen Planeten ab (jede Lagerart). Der Bestand sinkt um genau diese Menge, nichts entsteht. Menge 0, negativ oder über dem Bestand und fremde Planeten werden abgelehnt, ohne Zustandsänderung.
- [x] Die Konsole bietet beide Aktionen an, mit Anzeige der Summe beim Aufteilen und Bestätigung vor dem Abwerfen. Die Hinweise auf fehlenden Lagerplatz (T-263) nennen für Schüttgut das Neuaufteilen.
- [x] Das Web bietet beide Aktionen an: ein Formular mit allen Schüttgut-Anteilen und Summe, ein Abwerfen mit Bestätigung. Bei 360 px ohne seitliches Rollen (Screenshot).
- [x] Alte Spielstände (ohne Werte, mit Einzelwerten, mit Summe über 100) ergeben eine Aufteilung mit Summe 100; Bestände bleiben unverändert.
- [x] Heimat mit den Gebäuden bei HQ 3: Die Eisengrenze ist mindestens 1600 Einheiten.
- [x] Lagerhaus, Tanks und Kühllager verhalten sich wie vorher.
- [x] Referenz und Wiki beschreiben Aufteilung, Zugangswege und Abwerfen.
- [x] Die seltenen Besuche (8 h und 24 h, je 8 Galaxien) sind mit der neuen Regel nachgespielt; das Ergebnis steht im Progress Log (auch wenn Spiele weiter hängen).

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Lagerhaus auf 100 % umstellen | Entscheidung nach Tests |
| Abbau je Erz an/aus | späterer Schritt |
| Gouverneur verteilt Anteile oder wirft ab | eigenes Ticket, falls nötig |
| HQ- und Depotkosten ändern | erst nach der Nachspielung |

## Affected Tests

| Test | What is added |
|------|---------------|
| Planet-, StockLedger- und Ship-Tests zu Lagergrenzen | Anteile, Zugangswege, Abwerfen |
| Konsolen- und Controller-Tests | beide neuen Aktionen |

## Fixtures Needed

Heimat mit sechs Vorkommen nahe vollem Lager; Kolonie ohne Eisenvorkommen; Planet mit nur Eisen; alter Spielstand mit Summe über 100; Frachter mit mehr Erz, als der Anteil fasst.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · InteractiveDemoCommand: dispatch() macht vorher geladene Entities veraltet, vor dem Lesen neu laden; Ship::unloadResourceCargo wirft bei Menge 0.
- 2026-12-28 · dev · aha · tests/Playthrough/run.php findet Endlosschleifen, die die Suite nicht sieht.
- 2026-12-28 · po · gap · Ticket nannte weder Gruendungsfracht noch Demo-Startbestand noch den Gebaeudestand fuer AC 10.
- 2026-12-28 · dev · fit · hard: Anteil beruehrt jeden Lagerzugang, Gouverneur, Routen und 35 Fixtures
- 2026-12-28 · tester · pitfall · Die Eisenmine vom Claim ist Stufe 5 (50 m3 je Stufe); setLevel(4) verkleinert das Lager.
- 2026-12-28 · tester · fit · right: gezielte Luecken-Tests
- 2026-12-28 · qa · pitfall · Nach Aenderung einer Grenzregel auch nach 'Vorgabe' und 'anheben' in docs und wiki suchen, nicht nur nach alten Prozentwerten.
- 2026-12-28 · qa · fit · hard: alle Lagerzugaenge und beide Oberflaechen

## Progress Log

- 2026-12-28 03:44 · created as Draft
- 2026-12-28 08:49 · Draft → Ready · Entscheidungen mit User 2026-12-28: Schuettgut-Anteile immer 100 %
- 2026-12-28 08:49 · base f401f43
- 2026-12-28 08:49 · Ready → In Progress · delivery started
- 2026-12-28 10:11 · dev done: Anteile 100 %, Abwerfen, Umrechnung beim Lesen; 2545 Tests gruen. PO: Gruendungsvorraete duerfen ueber den Anteil (Schiff ist danach weg); AC 10 gilt mit dem Gebaeudestand aus Nachtlauf F1 (HQ 3, Minen ausgebaut)
- 2026-12-28 10:16 · tests: 11 neu, 2556 gruen; AC1-11 gemappt
- 2026-12-28 10:16 · In Progress → In QA
- 2026-12-28 10:25 · AC 13 (8 Galaxien, 31 Tage, Skript verteilt um und wirft ab): 8h und 24h je 8/8 bei 2. und 3. Heimatkolonie, Hyperantrieb, S1 (vorher 2/8 und 0/8). Hyperantrieb Median Tick 864 (8h), 2400 (24h). S4 7/8 (8h), 1/8 (24h).
- 2026-12-28 10:25 · In QA → In Acceptance · QA pass: 2556 PHP, 43 JS
- 2026-12-28 10:25 · In Acceptance → Done
