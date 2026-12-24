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
- Kann der Spieler den Gouverneur jederzeit abberufen, und was passiert dann mit seinen laufenden Aufträgen?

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
