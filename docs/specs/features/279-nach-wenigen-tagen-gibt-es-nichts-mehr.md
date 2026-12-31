---
title: "Nach wenigen Tagen gibt es nichts mehr zu tun"
date: 2026-12-24
description: "Die Lager stehen an der Grenze und die Barren-Forschung dauert rund anderthalb Tage."
---

# 279 — Nach wenigen Tagen gibt es nichts mehr zu tun

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Nach den ersten Kolonien fehlt ein Ziel. Ein Großprojekt in Stufen verbraucht Güter verschiedener Planetentypen
und soll das Spiel bei normalem Spiel etwa zwei Wochen weitertragen.

## Context

Stand 2026-12-31 (0.7.0):

- Kunstharz (Ozeanwelten) und Tritium (Eis- und Vulkanwelten) gibt es ([resources](../../development/reference/resources.md)).
- Rumpfplatten haben keinen Abnehmer. Schildmodule verbrauchen nur Planetenschild und Kampfschiffe, die ohne Gegner nichts bewirken.
- Planetenplätze: 5, mit Logistik bis 8. Die Galaxie hat 5 Sonnensysteme.
- Nicht gemessen: was ein Spieler nach Stufe S4 des Messskripts noch tut.

## Decisions

### 2026-12-24 · Ausbreiten als Antrieb

Nach den ersten Tagen treibt das Ausbreiten: Kolonien, neue Systeme, Rohstoffe, die es nur draußen gibt. Verworfen: Bedrohung oder Forschungsketten als Kern. (User)

### 2026-12-24 · Eigene Rohstoffe je Planetentyp

Fortgeschrittene Bauten brauchen Stoffe, die nur auf bestimmten Planetentypen vorkommen. Verworfen: nur in fremden Systemen; nur mehr vom Gleichen. (User)

### 2026-12-24 · Takt

Bei normalem Spiel mindestens ein spürbarer Schritt pro Tag (Bau, Forschung, Schiff oder Kolonie). (User)

### 2026-12-31 · Großprojekt in Stufen

Ein Großprojekt (Beispiel: Sternentor daheim) verbraucht in Stufen Güter von verschiedenen Planetentypen. Jede Stufe
schaltet etwas Großes frei. Verworfen: neue Gebäude-Generation (kein gemeinsames Ziel), Lieferaufträge (Pflichtgefühl),
Erkundungsfunde (bei 5 Systemen schnell erschöpft). (User)

### 2026-12-31 · Reichweite

Etwa 2 Wochen bei normalem Spiel, danach messen und verlängern. Verworfen: 1 Woche; mehrere Monate auf Verdacht. (User)

### 2026-12-31 · Lieferung zur Heimat

Die Güter müssen per Schiff oder Handelsroute auf dem Heimatplaneten ankommen, Teillieferungen bleiben erhalten.
Verworfen: von allen Planeten bezahlen. (User)

### 2026-12-31 · Vier Stufen

1 Fundament (Stahl) gibt einen Kolonieplatz. 2 Rahmen (Rumpfplatten, braucht Ozeanwelt) gibt grössere Ladung auf
Transportschiffen. 3 Energiekern (Schildmodule, braucht Eis- oder Vulkanwelt) gibt schnellere Flüge. 4 Aktivierung
(Rumpfplatten, Schildmodule, Titanbarren) öffnet die Aussencluster (370). Mengen und Prozente legt der PO nach
Messung auf etwa 2 Wochen fest. Die Garantie der Planetentypen ist 369. (User)

## Open Questions

<!-- fill: questions for the user; must be empty (or "None") before Ready -->

## Acceptance Criteria

<!-- fill: every AC measurable and testable; tag human-only checks with [manual] -->

- [ ] 

## Manual Verification

<!-- fill: "None", or which [manual] ACs block this ticket, or which checks moved to the collected manual-run ticket NNN -->

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

<!-- fill: "None" or the data that makes the tests prove something -->

## Progress Log

- 2026-12-24 16:41 · created as Draft
