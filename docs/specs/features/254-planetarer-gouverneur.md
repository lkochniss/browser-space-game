---
title: "Planetarer Gouverneur"
date: 2026-12-24
description: "Konzept für später: Spezialisten aus dem Kader führen Planeten nach einem Auftrag selbstständig."
---

# 254 — Planetarer Gouverneur

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

**Konzept für später, nicht Teil der Klick-Demo.** Ein Planet kann einer Person aus dem Kader der Spezialisten zugewiesen werden. Sie bekommt einen Auftrag (z. B. Agrarwelt, Manufakturwelt) und führt den Planeten danach selbstständig.

## Context

Ziel: Später besitzt man so viele Planeten, dass Einzelverwaltung unmöglich wird. Das Spiel verschiebt sich vom Verwalten zum Koordinieren. Stimmung angelehnt an düstere Sci-Fi wie Warhammer 40.000, mit eigenen Namen und eigener Welt.

Verwandt: [Crew](../../development/reference/crew.md) (Captain als begrenzter Spezialist, Akademie, Offiziersquartiere), 194 (weitere Crew-Rollen).

## Decisions

### 2026-12-24 · Kern der Idee

- Gouverneur ist eine Person aus dem Spezialisten-Kader.
- Er bekommt je Planet einen Auftrag und handelt automatisch.
- Er hat eine Effizienz, die zunächst verborgen ist. (User)

### 2026-12-24 · Sicht und Eingriff

- Die Effizienz erscheint nie als Zahl, sondern zeigt sich in Berichten und Ergebnissen. Ein Gouverneur kann seine Zahlen schönen.
- Der Spieler sieht auf einem verwalteten Planeten weiterhin die Gebäude und den Stand, aber keine Bauaufträge, und kann sie nicht beeinflussen.
- Der Gouverneur nutzt dieselben Spielaktionen wie der Spieler, für ihn gelten alle Regeln. (User)

### 2026-12-24 · Abberufen

- Abberufen ist möglich, kann aber zu einer Revolte führen.
- Danach gibt es eine Übergangszeit, in der der Nachfolger einen Malus auf seine Effizienz hat. (User)

### 2026-12-24 · Revolte

Bei einer Revolte wird der Planet zum NPC-Planeten und muss zurückerobert werden. (User)

### 2026-12-24 · Heimatplanet

Der Heimatplanet muss selbst verwaltet werden: er bekommt keinen Gouverneur und kann nicht revoltieren. So bleibt immer eine Basis zur Rückeroberung. (User)

## Open Questions

- Welche Aufträge gibt es zum Start, und was tut ein Gouverneur je Auftrag genau?
- Wann und wie wird die Effizienz sichtbar (nach Zeit, nach Ergebnissen, durch Inspektion)?
- Ändert sie sich durch Erfahrung?
- Wirkt die Effizienz auf Tempo, Fehlentscheidungen oder beides?
- Darf er Ressourcen ausgeben, abreißen, handeln? Was braucht die Freigabe des Spielers?
- Gibt es Loyalität, Eigenheiten oder Ereignisse (Aufstand, Korruption)?
- Kosten: Gehalt, Ausbildung, Grenze durch Offiziersquartiere?
- Ebene darüber (Sektor-Verwalter) für sehr große Reiche?
- Grenze: Ein Gouverneur darf keine Sackgasse bauen (siehe 219).
- Revolte: Wovon hängt die Wahrscheinlichkeit ab?
- Revolte: Was ist mit Gebäuden, Beständen, Flotten und dem Gouverneur nach dem Abfall?
- Übergang: Wie lange dauert der Malus, wie stark ist er, und gilt er auch ohne Nachfolger (Planet wieder selbst verwaltet)?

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

- 2026-12-24 12:22 · created as Draft
- 2026-12-27 20:26 · 2026-12-27 User: Verwalter und Gouverneur sind eine Rolle in Stufen; Stufe 1 in 348/349. Hier bleiben Effizienz, Revolte, eingeschraenkte Sicht.
