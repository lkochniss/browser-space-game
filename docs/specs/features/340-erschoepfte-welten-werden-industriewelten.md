---
title: "Erschöpfte Welten werden Industriewelten"
date: 2026-12-27
description: "Ein Planet ohne lohnende Vorkommen bekommt als Industriewelt einen Verarbeitungsbonus; Terraforming folgt später."
---

# 340 — Erschöpfte Welten werden Industriewelten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: 290, 341
- **Dev Model**: opus

## Summary

Ein Industriekomplex macht eine Kolonie zur Industriewelt: keine Minen mehr, dafür verarbeiten die Raffinerien dort deutlich mehr. Die Rohstoffe kommen per Handelsroute. Terraforming folgt später.

## Context

Ein leeres Vorkommen liefert nichts, die Mine belegt weiter Plätze und lässt sich abreißen (336). Kein Typ hat einen Verarbeitungsbonus (`getRefinementBonus` ist überall 0). Terraforming steht nur im Wiki (027 Draft). Ein mittleres Vorkommen hält bei Minenstufe 5 zwei Jahre, ein kleines gut zwei Monate.

## Decisions

### 2026-12-27 · Bauwerk statt Schalter
Die Industriewelt entsteht durch Gebäude, nicht durch einen Schalter; die Rohstoffe kommen per Handelsroute (User).

### 2026-12-27 · Ein Industriekomplex
Ein neues Gebäude je Planet mit Stufen und vielen Bauplätzen, Bonus auf alle Raffinerien dort, schließt Minen aus (User). Verworfen: Minen erlaubt; Bonus ab drei Raffinerien.

### 2026-12-27 · Werte und Sackgassen
(PO) Einzigartig, 6 Bauplätze, höchstens Stufe 4, je Stufe +25 % Durchsatz (Einsatz wächst mit). 500 Eisenbarren, 200 Silizium, 30 Einwohner, Forschung Metallurgie. Nur auf Kolonien mit fertigem Raumhafen. Dort darf auch die letzte Eisenmine abgerissen werden; auf der Heimat bleibt sie geschützt. Solange der Komplex steht, bleibt der Raumhafen. Vorkommen bleiben liegen. Die Laufzeit der Vorkommen bleibt unverändert.

### Dev-Modell
opus: neue Bauregeln, Ausnahme vom Abrissschutz, Sackgassen.

### Dev-Hinweise
`RefinementProductionProcessor` nutzt `getEffectiveRefinementMultiplier` heute nicht: Bonus zusammen mit dem Forschungs-Durchsatz vor `unitsInTick()` anwenden. Abrissschutz: `DemolishBuildingCommandService::KEEP_ONE`.

## Open Questions

None

## Acceptance Criteria

- [x] Der Industriekomplex lässt sich nur auf einer Kolonie mit fertigem Raumhafen und ohne Minen bauen; jede Ablehnung nennt den Grund (Test).
- [x] Solange er steht oder gebaut wird, lässt sich dort keine Mine bauen und der Raumhafen nicht abreißen (Test).
- [x] Auf einer Kolonie mit Raumhafen lässt sich die letzte Eisenmine abreißen, auf der Heimat nicht (Test).
- [x] Stufe n erhöht den Durchsatz jeder Raffinerie auf dem Planeten um n × 25 %, der Einsatz wächst mit, höchstens Stufe 4 (Test über mehrere Ticks).
- [x] Ein Spiellauf zeigt eine Industriewelt, die per Handelsroute versorgt Barren liefert; Ergebnis in `playthroughs.md`.
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Terraforming | später, 027 |
| Typvergleich im Spiellauf | 277 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Heimat und Kolonie mit und ohne Raumhafen, mit letzter Eisenmine.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Bonus auf Raffinerie-Ausstoss nie nach Tick-Nummer verteilen: TickLength::yieldInTick(); neue Unlock-Eintraege auch in die Forschungsbeschreibung; BuildBuildingCommandService::findSiteBlocker() ist die Stelle fuer Bauplatzregeln.
- 2026-12-27 · dev · fit · right: Ertrag und Durchsatz trennen
- 2026-12-27 · qa · fit · right: Bauregeln, Rundung

## Progress Log

- 2026-12-27 15:56 · created as Draft
- 2026-12-27 16:06 · Draft → Blocked
- 2026-12-27 21:02 · Blocked → Ready · 341 done
- 2026-12-27 22:45 · base 5f88ebb, branch wip/340
- 2026-12-27 22:45 · Ready → In Progress · delivery started
- 2026-12-27 22:57 · PO: 0 Strom und 120 s Bauzeit akzeptiert; Kulturbonus (mehr Ausbeute) und Komplex (mehr Durchsatz) multiplizieren; winzige Planeten ohne Platz sind ok.
- 2026-12-27 22:57 · In Progress → In QA
- 2026-12-27 23:00 · In QA → In Acceptance · QA pass: 2396 PHP, 42 JS
- 2026-12-27 23:00 · In Acceptance → Done
