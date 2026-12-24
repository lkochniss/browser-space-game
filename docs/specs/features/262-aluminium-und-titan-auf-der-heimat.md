---
title: "Aluminium und Titan auf der Heimat"
date: 2026-12-24
description: "Kleine Vorkommen am Start, damit Werft und Kolonieschiff erreichbar sind."
---

# 262 — Aluminium und Titan auf der Heimat

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: 255
- **Dev Model**: sonnet

## Summary

Werft und Kolonieschiff brauchen Aluminium und Titan, die es auf der Heimat nicht gibt: Expansion ist vom Start aus unmöglich.

## Context

Aus 219. Baut auf 255 (Größe der Vorkommen) auf.

## Decisions

### 2026-12-24 · Vorkommen auf der Heimat

Kleine Vorkommen Aluminium und Titan am Start, die Kosten bleiben. Verworfen: erste Schiffe ohne Aluminium und Titan. (User)

### 2026-12-24 · Größe

"Klein" = ein Zehntel des Maßstabs aus 255: Basisförderung × 35.040 (eine Mine auf Stufe 5 fördert 0,2 Jahre, gut 2 Monate). Für mehr muss man expandieren. (PO)

### 2026-12-24 · Platz für sechs Rohstoffe

Mit 25 % je Rohstoff bekommen später gebaute Minen keinen Platz. Die Vorgabe-Grenze teilt das Schüttgutlager so, dass die Summe aller am Planeten vorhandenen Rohstoffe 100 % nicht übersteigt; vom Spieler gesetzte Werte bleiben. Jedes neue Vorkommen braucht eine Bestandszeile. (PO, aus QA 257)

## Open Questions

None

## Acceptance Criteria

- [x] Der Startplanet hat Aluminium- und Titan-Vorkommen (Basisförderung × 35.040) samt Bestandszeile (Test)
- [x] Vom Start ohne Demo-Guthaben lassen sich mit Spielaktionen Werft und Kolonieschiff bauen und ein zweiter Planet besiedeln (Test, schlägt ohne Fix fehl)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das Verhalten
- [x] Laufen alle sechs Minen der Heimat lange durch, bekommt jeder Rohstoff mit Vorgabe-Grenzen Lagerplatz (Test)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Frischer Claim ohne Demo-Buff.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · ShipSupplyProcessor entfernt ein fertiges Schiff im ersten Tick, wenn Nahrung 0 ist; der Test sieht nur 'Ship not found'.
- 2026-12-24 · dev · gap · Kolonisieren legt den Tick lahm (227): in der Kettenprüfung nach dem Ziel immer noch einen Tick laufen lassen.
- 2026-12-24 · dev · fit · hard: Bevölkerung, Nahrung, Bauplätze, Schiffsversorgung
- 2026-12-24 · tester · fit · right: gezielte Tests
- 2026-12-24 · tester · gap · Werft braucht mehr Eisen als die 16-%-Grenze: Spieler muss die Grenze anheben, das Wiki muss es sagen.
- 2026-12-24 · qa · fit · hard: Kette Start bis Kolonie

## Progress Log

- 2026-12-24 13:06 · created as Draft
- 2026-12-24 13:06 · Draft → Blocked
- 2026-12-24 13:27 · Blocked → Ready · blocker 255 done
- 2026-12-24 13:27 · base 44abfa8
- 2026-12-24 13:27 · Ready → In Progress · delivery started
- 2026-12-24 13:35 · dev done: home aluminium/titanium, bulk default splits among deposits
- 2026-12-24 13:37 · In Progress → In QA
- 2026-12-24 13:39 · In QA → In Acceptance · QA pass: 1038 tests
- 2026-12-24 13:39 · In Acceptance → Done
