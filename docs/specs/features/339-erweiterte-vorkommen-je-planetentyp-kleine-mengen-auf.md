---
title: "Erweiterte Vorkommen je Planetentyp, kleine Mengen auf erdähnlichen Welten"
date: 2026-12-27
description: "Kunstharz und Tritium bekommen Vorkommen; erdähnliche Planeten haben von den erweiterten Rohstoffen kleine Mengen."
---

# 339 — Erweiterte Vorkommen je Planetentyp, kleine Mengen auf erdähnlichen Welten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Kunstharz und Tritium bekommen Vorkommen auf Spezialwelten. Erdähnliche Planeten haben zusätzlich kleine Vorkommen von Aluminium, Titan und Uran. Titanbarren und Schildmodul bekommen Abnehmer.

## Context

Kein Planetentyp hat Vorkommen von Kunstharz oder Tritium (`PlanetType::getDepositResources`), nur zufällige Asteroidenfelder. Damit hängen Verbundstoff, Rumpfplatte und Schildmodul in der Luft. Kleine Vorkommen gibt es schon am Start (Aluminium, Titan, Uran; T-262, T-292): Basisförderung mal 35.040, ein Zehntel. Ohne Abnehmer sind Titanbarren und Schildmodul.

## Decisions

### 2026-12-27 · Kunstharz und Tritium
Kunstharz auf Ozeanwelten, Tritium auf Eis- und Vulkanwelten, Menge wie andere Typ-Vorkommen (User). Erdähnliche Planeten haben beides nicht.

### 2026-12-27 · Erdähnlich breit, aber klein
Erdähnliche Planeten haben Aluminium, Titan und Uran mit einem Zehntel eines normalen Vorkommens, mal Größe (User). Verworfen: auch Kunstharz/Tritium; ein Viertel; die Heimat knapper machen.

### 2026-12-27 · Altstände
Bestehende Planeten bekommen die neuen Vorkommen beim Laden genau einmal, wie bei T-292 (PO).

### 2026-12-27 · Abnehmer
Titanbarren und Schildmodul bekommen in diesem Ticket Abnehmer (User). Werte (PO): großer Transporter 25 Titanbarren statt 50 Titanerz; Warp 50 und Sprungantrieb 200 Titanbarren statt 100 und 400 Erz; planetarer Schild zusätzlich 20 Schildmodule; Schlachtschiff 100, Träger 80 Schildmodule.

### Dev-Modell
opus: Altstände, Lager-Vorgaben bei mehr Vorkommen, Kostenketten.

### Dev-Hinweise
Vorgabe-Grenzen im Lager ändern sich mit der Zahl der Vorkommen (292: Uran am Start fest 4 %). Die Heimat hat Aluminium, Titan, Uran schon und bekommt nichts doppelt. Barren kommen ohne Raumhafen nicht an (331): prüfen, dass kein neuer Preis eine Sackgasse baut.

## Open Questions

None

## Acceptance Criteria

- [x] Neue Ozeanwelten haben Kunstharz-, neue Eis- und Vulkanwelten Tritiumvorkommen (Test je Typ).
- [x] Ein neuer erdähnlicher Planet hat Aluminium, Titan und Uran mit Basisförderung × 35.040 × Größe, aber kein Kunstharz und Tritium (Test).
- [x] Bestehende Spielstände bekommen die neuen Vorkommen genau einmal; die Heimat nichts doppelt (Test).
- [x] Die Preise aus Decisions "Abnehmer" gelten, in Web und Konsole sichtbar (Test).
- [x] Mit den neuen Vorkommen reicht die Vorgabe-Grenze weiter für jede Forschung, die heute ohne Anpassen bezahlbar ist (Test).
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Versorger je Typ | 338 |
| Kampf auslösbar machen | eigenes Ticket |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Je ein Planet pro Typ; ein Altstand ohne die neuen Vorkommen.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Neue Vorkommen ziehen Zufalls-IDs: Playthrough-Seeds ergeben andere Galaxien; Terran ist Fixture-Default, neue Vorkommen aendern Lagergrenzen in fremden Tests.
- 2026-12-27 · dev · fit · right: Lager, Altstaende, Kostenkette
- 2026-12-27 · tester · pitfall · HoppingPlayer: reserve() kann den Ueberlebensbau am Stopp sperren, launch() rechnet Eskort-Tanks nicht: 'nie S3' ist kein Beweis fuer eine Sackgasse.
- 2026-12-27 · tester · fit · right: Playthrough nachgespielt
- 2026-12-27 · doc · fit · right: viele Seiten
- 2026-12-27 · qa · aha · Altstand-Nachtrag mit NOT EXISTS je (Typ, Rohstoff) wie DemoSession::addMissingTypeDeposits kopieren.
- 2026-12-27 · qa · fit · right: Altstaende und Kosten

## Progress Log

- 2026-12-27 15:56 · created as Draft
- 2026-12-27 16:06 · Draft → Ready · refined with user
- 2026-12-27 18:14 · base 9670c24, branch wip/339
- 2026-12-27 18:14 · Ready → In Progress · delivery started
- 2026-12-27 18:35 · PO: AC4 battleship/carrier prices accepted as code and test, combat ships have no UI. Level-1 refinery stop goes to 344. Refund of unpaid shield modules on old shields accepted.
- 2026-12-27 18:46 · In Progress → In QA
- 2026-12-27 18:49 · In QA → In Acceptance · QA pass: 2039 PHP, 42 JS
- 2026-12-27 18:49 · In Acceptance → Done
