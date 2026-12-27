---
title: "Raumhafen und Verlust beim Entladen"
date: 2026-12-25
description: "Ohne Raumhafen lassen sich nur Grundstoffe entladen, 20 % gehen beim Eintritt verloren."
---

# 331 — Raumhafen und Verlust beim Entladen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: building
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Auf einem Planeten ohne Raumhafen lassen sich nur Grundstoffe entladen, und 20 % gehen beim Eintritt in die
Atmosphäre verloren. Die Heimat hat einen Raumhafen, Kolonien müssen einen bauen.

## Context

Heute entlädt man überall verlustfrei ([Schiffe](../../development/reference/ships.md)). Einen Raumhafen gibt es
noch nicht; Ticket 100 nennt `SPACEPORT` für Handelsgebäude.

## Decisions

### Grundstoffe mit 20 % Verlust (2026-12-25, User)

Ohne Raumhafen kommen Wasser, Nahrung, Sauerstoff, Erze, Kohle und Silizium zu 80 % an (abgerundet). Barren und
Bauteile bleiben an Bord. Verworfen: 40 % Verlust, nur Vorräte.

### Heimat hat einen (2026-12-25, User)

Die Regel gilt auf jedem Planeten; die Heimat zählt ohne Bauplatz und ohne Kosten als Raumhafen, auch in alten
Spielständen.

### Gebäude und Grenzen (2026-12-25, PO)

Raumhafen: 500 Eisenerz, 100 Kohle, 2 Bauplätze, 10 Einwohner, einmal je Planet, ohne Forschung. Die Regel gilt
für jedes Entladen von Fracht auf einen Planeten, auch in Handelsrouten. Nicht betroffen: Stationen,
Aussteigen von Bevölkerung, Gründungsvorräte, Rückgabe beim Flugabbruch, Laden. Die Werte sind ein erster
Vorschlag und dürfen nach Spielläufen geändert werden.

### Aus dem Bau (2026-12-27, PO)

Der Raumhafen ist nicht ausbaubar (höhere Stufen täten nichts). Kunstharz und Tritiumerz zählen als Grundstoffe. Bauzeit wie andere 2-Platz-Gebäude, kein Strom. Schrott braucht den Raumhafen. Die Fracht des Kolonieschiffs kommt bei der Gründung ganz an.

## Open Questions

Keine

## Acceptance Criteria

- [x] Der Raumhafen lässt sich in Web und Konsole mit den genannten Werten bauen; die Heimat braucht keinen (Test).
- [x] Entladen ohne Raumhafen: von 100 Wasser kommen 80 an, die Fracht sinkt um 100; die Meldung nennt den Verlust (Test).
- [x] Barren und Bauteile lassen sich dort nicht entladen, die Ablehnung sagt warum und ändert nichts (Test).
- [x] Mit fertigem Raumhafen und auf der Heimat kommt alles an (Test); ein Raumhafen im Bau zählt nicht.
- [x] Handelsrouten folgen derselben Regel (Test).
- [x] Vor dem Entladen zeigt die Oberfläche, wie viel ankommt (Test).
- [x] Gründungsvorräte, Abbruch und Stationen bleiben unverändert (bestehende Tests).
- [x] `ships.md`, `buildings.md` und Wiki beschreiben die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Handel und weitere Gebäude aus 100, Raumhafen-Stufen | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Fracht-, Handelsrouten-, Bau- und Web-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · StockLedger::unloadAllToPlanet (Gruendung) und unloadToPlanet (Fracht) sind getrennt; Testplaneten sind keine Heimat (Raumhafen oder markAsHome). Symfony choice() liefert bei Nummernluecken den Schluessel.
- 2026-12-27 · dev · gap · Ticket nannte weder Bauzeit, Strom, Schrott noch Ausbau (Ausbau ohne Wirkung wurde gesperrt).
- 2026-12-27 · dev · fit · right: Routen, Gruendung, Lagerpruefung
- 2026-12-27 · doc · fit · right: Referenz und Wiki
- 2026-12-27 · tester · gap · Kunstharz und Tritiumerz zaehlen als Grundstoffe (PO: ja). Einzelfahrt bei vollem Ziel endet CANCELLED mit Fracht an Bord: gehoert zu T-290.
- 2026-12-27 · tester · fit · right: Command, Web, Konsole, Route, Echtstart
- 2026-12-27 · qa · pitfall · getUnloadableQuantity (Fracht-Einheiten) kann groesser als der freie Platz sein, maxAddableQuantity zaehlt angekommene Einheiten: nicht mischen.
- 2026-12-27 · qa · fit · right: Sackgassen und Umgehungen geprueft

## Progress Log

- 2026-12-25 11:55 · created as Draft
- 2026-12-25 11:55 · Draft → Ready · mit User besprochen
- 2026-12-27 14:37 · base fbd9e2c, branch wip/331
- 2026-12-27 14:37 · Ready → In Progress · delivery started
- 2026-12-27 14:46 · dev done: Raumhafen Stufe 1, 1799 gruen
- 2026-12-27 14:51 · In Progress → In QA
- 2026-12-27 14:53 · In QA → In Acceptance · QA pass: 1846 PHP, 42 JS
- 2026-12-27 14:53 · In Acceptance → Done
