---
title: "Begleitschiffe versorgen die Flotte"
date: 2026-12-25
description: "Transporter in der Flotte versorgen die anderen Schiffe unterwegs aus ihrer Fracht."
---

# 328 — Begleitschiffe versorgen die Flotte

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Transporter in einer Flotte versorgen die anderen Schiffe unterwegs aus ihrer Fracht; so reicht die Flotte weiter, auch ohne eigenen Planeten dazwischen.

## Context

Getankt wird nur aus dem Lager eigener Planeten ([Zwischenstopps](../../development/reference/fleets.md#zwischenstopps-t-307)). Ohne solchen Planeten endet die Reichweite am Tank.

## Decisions

### Automatisch (2026-12-25, User)

Die Fracht (Wasser, Nahrung, Sauerstoff) der Begleiter zählt beim Start zur Reichweite und wird unterwegs selbst
umgetankt. Der Spieler belädt nur. Verworfen: Umtanken von Hand.

### Alle Transporter (2026-12-25, User)

Klein, mittel und groß. Verworfen: neuer Schiffstyp, jedes Schiff mit Fracht.

### Auch für das Kolonieschiff (2026-12-25, PO)

Beim Kolonisieren lassen sich Transporter als Begleiter wählen; sie bleiben an der neuen Kolonie. Ohne das hilft
die Regel beim Sprung zur nächsten Kolonie nicht.

### Grenzen (2026-12-25, PO)

Die Sprungweite der Antriebe bleibt (ändert sich erst mit Ticket 333). Erst werden die Tanks genutzt, dann die Fracht; nur der Verbrauch wird aus
der Fracht genommen. Für den Rückweg-Schutz zählt die Fracht wie der Tank.

### Kein Aufteilen im Flug, Abgeben nach der Gründung (2026-12-25, User)

Eine Flotte lässt sich im Flug nicht trennen; das Versorgen unterwegs bleibt. Nach der Gründung liegen die
Begleiter an der Kolonie und können ihre restliche Fracht dort entladen (Regeln dafür: Ticket 331).

### Dev-Modell (2026-12-25)

opus: Reichweite, Abbruch, Zwischenstopps und Kolonieflug hängen zusammen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Eine Flotte mit beladenem Transporter erreicht ein Ziel, das für die Tanks allein zu weit ist; die Vorschau nennt, wie viel aus der Fracht kommt (Test).
- [x] Unterwegs sinkt nur so viel Fracht, wie die Tanks nicht decken; der Rest bleibt an Bord (Test).
- [x] Reicht Tank plus Fracht nicht, lehnt der Start wie bisher ab und ändert nichts (Test).
- [x] Außerhalb der Sprungweite hilft Fracht nicht (Test).
- [x] Ein Kolonieschiff kann mit Begleitern starten; nach der Gründung liegen diese an der neuen Kolonie (Test, Web und Konsole).
- [x] Abbruch und Zwischenstopps verlieren keine Fracht (Test).
- [x] Flotten ohne Transporter verhalten sich wie bisher (bestehende Tests).
- [x] `fleets.md`, `ships.md` und Wiki beschreiben die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Umtanken im Hafen, neue Schiffstypen, Handelsrouten | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Flotten-, Kolonie- und Web-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Fracht muss über alle Etappen reichen (FlightRoute::laterCargo), sonst wartet die Flotte ewig an einem eigenen Halt; wartendes Kolonieschiff aus der Flotte nehmen muss colonyFlight der Begleiter löschen (leaveFleet).
- 2026-12-25 · dev · aha · Für 332/333: FleetSupplies->refuel(stock, needed, level)->fly(n)->missing(); stock null = unbegrenzt, [] = kein Tanken.
- 2026-12-25 · dev · fit · right: viele abhängige Stellen
- 2026-12-25 · doc · gap · Begleiter kommen an der neuen Kolonie nur mit Hinflug-Tank an; in freier/fremder Lage aufgelöste Flotte verliert die Versorgung.
- 2026-12-25 · doc · fit · right: Regeln an vielen Stellen
- 2026-12-25 · tester · fit · right: diskriminierende Zahlen über viele Pfade
- 2026-12-25 · tester · aha · Bilanz-Helfer über Lager, Tanks, Fracht und Kolonievorrat (EscortSupplyTest::total) prüft 'nichts verloren oder verdoppelt'.
- 2026-12-25 · qa · fit · right: Schlupfloch-Prüfung
- 2026-12-25 · qa · pitfall · Die Heimweg-Reserve kann jetzt in entladbarer Fracht liegen: neues Entladen/Übertragen/Rauben muss Schiffe auf fremden Planeten beachten (UnloadCargoCommandService prüft keinen Besitzer).

## Progress Log

- 2026-12-25 11:47 · created as Draft
- 2026-12-25 11:47 · Draft → Ready · mit User besprochen
- 2026-12-25 12:31 · base 188dd91
- 2026-12-25 12:31 · Ready → In Progress · delivery started
- 2026-12-25 12:41 · dev done: FleetSupplies as single calculation; colonize with escorts; 1651 green
- 2026-12-25 12:44 · tests: AC1-7 mapped, AC8 docs; 1666 green
- 2026-12-25 12:44 · In Progress → In QA
- 2026-12-25 12:48 · In QA → In Acceptance · QA pass: 1666 green
- 2026-12-25 12:48 · In Acceptance → Done · PO accepted
