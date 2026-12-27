---
title: "Routenvorschläge zur Wahl"
date: 2026-12-25
description: "Die Flugvorschau zeigt mehrere Routen; der Spieler wählt eine."
---

# 332 — Routenvorschläge zur Wahl

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Die Flugvorschau zeigt bis zu drei Routen mit Dauer und Tankstellen, der Spieler wählt eine.

## Context

Heute gilt immer die schnellste Route ([Zwischenstopps](../../development/reference/fleets.md#zwischenstopps-t-307)).

## Decisions

### Vorschläge zur Wahl (2026-12-25, User)

Wie bei einem Navi: schnellste, größter Überschuss, wenigste Stopps. Verworfen: Filter, Stopps selbst setzen.

### Regeln (2026-12-25, PO)

"Größter Überschuss" ist die Route, deren knappster Stopp nach dem Tanken den größten Vorrat behält; bei Gleichstand
die schnellere. Gleiche Routen erscheinen einmal mit allen Namen. Vorauswahl ist die schnellste. Die gewählten Stopps
werden gespeichert und eingehalten; ist einer nicht mehr möglich, sucht das Spiel wie bisher neu und sagt das.
Kolonieschiffe bekommen nur versorgte Routen. Je Stopp stehen Name, Planetentyp und getankte Menge dabei.

### Aus dem Bau (2026-12-27, PO)

Die Überschuss-Route hat höchstens 2 Stopps mehr als nötig. Eine schon beim Start unmögliche Wahl wird abgelehnt. Fehlt am Start der Vorrat für die schnellste Route, wird die ganze Vorschau wie bisher abgelehnt. Die bestätigte Vorauswahl gilt als Wahl.

### Dev-Modell (2026-12-25)

opus: Routensuche mit Tankstand, Speichern der Wahl, Weiterflug.

## Open Questions

Keine

## Acceptance Criteria

- [x] Mit zwei möglichen Stopps (einer näher, einer mit mehr Vorrat) zeigt die Vorschau beide Routen mit Dauer und Tankmengen, in Web und Konsole (Test).
- [x] Die gewählte Route wird geflogen, auch nach dem Neuberechnen am Stopp (Test).
- [x] Ohne Auswahl verhält sich der Start wie heute (bestehende Tests).
- [x] Wird ein gewählter Stopp unmöglich, fliegt die Flotte eine andere Route und die Anzeige nennt das (Test).
- [x] Kolonieschiffe bekommen nur Routen, deren Stopps genug haben (Test).
- [x] Bei 360 px ist die Wahl ohne seitliches Rollen bedienbar.
- [x] `fleets.md` und Wiki beschreiben die Wahl.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Filter nach Planetentyp, Stopps selbst setzen | verworfen |

## Affected Tests

| Test | What is added |
|------|---------------|
| Flotten-, Kolonie- und Web-Tests | ACs oben |

## Fixtures Needed

Zwei Stopp-Kandidaten mit unterschiedlicher Dauer und Vorrat

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Ein Stopp kann auf der Route liegen ohne zu tanken; Nachtanken deckt die folgenden Etappen mit. Fuer einen wirklich trockenen Stopp getrennte Systeme im Abstand 2 nehmen.
- 2026-12-27 · dev · aha · Routensuche gegen Brute Force ueber alle Stopp-Reihenfolgen mit Zufallskarten pruefen: schnell geschrieben, prueft auch angezeigte Tankmengen.
- 2026-12-27 · dev · gap · Ticket liess Ueberschuss bei Direktflug, Umweg-Grenze und unmoegliche Wahl beim Start offen.
- 2026-12-27 · dev · fit · right: Suche mit Tankstand, Speichern, Kolonie, Web und Konsole
- 2026-12-27 · doc · fit · right: Referenz und Wiki
- 2026-12-27 · tester · pitfall · Kolonie-Routentests: TRANSPORT_LARGE bremst und nimmt die zweite Route, Startvorrat reicht sonst nicht; RouteConsoleTest erreicht mit 5 Planeten das Limit.
- 2026-12-27 · tester · aha · Migrationen ohne MySQL pruefen: require_once, up() auf geklontem introspizierten Schema, Diff auf SQLite ausfuehren.
- 2026-12-27 · tester · fit · right: Tank/Tempo-Rechnung
- 2026-12-27 · qa · aha · Laufzeit der Routensuche haengt an der Zahl eigener Planeten (hoechstens 10): 9 Stopps = 0,4 s.
- 2026-12-27 · qa · fit · right: Exploits und Laufzeit geprueft

## Progress Log

- 2026-12-25 11:57 · created as Draft
- 2026-12-25 11:57 · Draft → Ready · mit User besprochen
- 2026-12-27 14:08 · base d33bcca, branch wip/332
- 2026-12-27 14:08 · Ready → In Progress · delivery started
- 2026-12-27 14:24 · dev done: suggestions/via, Wahl gespeichert, 1743 gruen
- 2026-12-27 14:32 · In Progress → In QA
- 2026-12-27 14:36 · In QA → In Acceptance · QA pass: 1794 PHP, 42 JS
- 2026-12-27 14:36 · In Acceptance → Done
