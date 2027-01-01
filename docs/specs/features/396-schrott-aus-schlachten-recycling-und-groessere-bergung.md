---
title: "Schrott aus Schlachten, Recycling und größere Bergung"
date: 2027-01-01
description: "Zerstörte Schiffe hinterlassen Schrott je nach Zahl und Größe; das Recyclingzentrum macht daraus Rohstoffe mit Chancen je Schrottart."
---

# 396 — Schrott aus Schlachten, Recycling und größere Bergung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: POI
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Zerstörte Schiffe hinterlassen Schrott je nach Zahl und Größe; das Recyclingzentrum macht daraus Rohstoffe mit
Chancen je Schrottart.

## Context

Schrott in drei Stufen (`DEBRIS_LOW/MEDIUM/HIGH`), `RecyclingTable` mit gewichteten Chancen und `RecyclingProcessor`
gibt es schon, aber fast nichts erzeugt Schrott: Nester hinterlassen Barren und Stahl, zerstörte Schiffe nichts. Das
Bergungsschiff (500 m³) braucht für ein starkes Nest grob über 20 Fahrten. Siehe
[Buildings](../../development/reference/buildings.md), [POI](../../development/reference/poi.md), 362.

## Decisions

### Schrott und Umwandlung (2027-01-01, User)

Die Menge hängt von der Zahl der zerstörten Schiffe ab, größere Schiffe hinterlassen auch selteneren Schrott. Das
Recyclingzentrum wandelt mit Chancen je Schrottart um: normale Trümmer meist Eisen, Kupfer und Ähnliches, mit geringer
Wahrscheinlichkeit auch etwas Seltenes.

### Erzeugnisse im Loot (2027-01-01, User)

Die Chancen enthalten auch Erzeugnisse, und die Loot-Tabellen werden erweitert (mehr als die heutigen Rohstoffe und Barren).

### Beute, eigene Verluste, Erzeugnisse (2027-01-01, User)

Nester geben Barren und Stahl wie bisher und dazu Schrott (verworfen: nur Schrott). Auch eigene zerstörte Schiffe
hinterlassen Schrott. Seltene Erzeugnisse fallen auch ohne die passende Forschung (verworfen: erst nach Forschung).
Größeres Bergungsschiff und Pendeln stehen in 397.

### Mengen und Chancen (2027-01-01, PO)

Schrott je zerstörtem Schiff (leicht / mittel / schwer): zivil 10/0/0, Fregatte 20/5/0, Zerstörer 30/15/2, Kreuzer
40/30/8, Schlachtschiff 60/50/20, Träger 60/50/25. Nest zusätzlich zur Beute: schwach 30/5/0, stark 200/100/40.
Eine Schlacht legt höchstens ein Feld an, mit Beute und Schrott; auch eine Niederlage oder ein Unentschieden.

Chance in Prozent je Stück Schrott (Menge je Treffer):

- Leicht: Eisenerz 40 (5-15), Kupfererz 20 (3-10), Kohle 18 (3-10), Eisenbarren 8 (1-3), Kupferbarren 4 (1-2), nichts 10.
- Mittel: Eisenbarren 30 (3-8), Silizium 20 (5-15), Stahl 18 (2-5), Titanerz 12 (2-5), Kupferbarren 8 (2-5), Chip 5 (1-2),
  Verbundstoff 2 (1), nichts 5.
- Schwer: Stahl 25 (5-12), Titanbarren 20 (2-6), Verbundstoff 15 (1-3), Uranerz 15 (3-8), Chip 12 (1-3), Aluminiumbarren
  8 (3-8), Schildmodul 3 (1), nichts 2.

### Dev-Modell

opus: Kampf, Felder, Bergung, Lagergrenzen und Recycling greifen ineinander.

## Open Questions

Keine

## Acceptance Criteria

- [x] Jedes zerstörte Schiff, eigenes und fremdes, bringt die Schrottmengen seiner Klasse ins Feld der Schlacht, auch bei Niederlage und Unentschieden (Test)
- [x] Ein Nestsieg legt genau ein Feld mit der bisherigen Beute und dem Nest-Schrott an (Test)
- [x] Bergungsschiff nimmt Schrott auf, er lässt sich am eigenen Planeten entladen, und das Recyclingzentrum verarbeitet ihn: der Weg vom Kampf bis zum Rohstoff geht mit Spielaktionen in Konsole und Web (Test)
- [x] Die Chancen und Mengen je Schrottart entsprechen "Mengen und Chancen"; jede Zeile ist mit festem Zufall erreichbar (Test)
- [x] Seltene Erzeugnisse werden auch ohne ihre Forschung gutgeschrieben, Lagergrenzen gelten (Test)
- [x] Web und Konsole zeigen den Inhalt eines Felds und den Schrottbestand des Planeten (Test)
- [x] `combat.md`, `poi.md`, `buildings.md` und die Wiki-Seiten Trümmerfeld und Recycling beschreiben es (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Größeres Bergungsschiff, Pendeln | 397 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle`, Recycling-Tests, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Schlacht mit eigenen und fremden Verlusten; Planet mit Recyclingzentrum und fester Zufallsquelle.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · console chooseTransportShip() offered only transporters, salvage ships could not unload although web could: check console and web end to end
- 2027-01-01 · dev · aha · BattleResolver::finishBattle is the single place a battle leaves things behind; console choices accept the full 36-char id
- 2027-01-01 · dev · fit · right: decisions complete, several domains

## Progress Log

- 2027-01-01 13:56 · created as Draft
- 2027-01-01 14:00 · Draft → Ready · user decided product questions 2027-01-01
- 2027-01-01 16:25 · base 46b2a53
- 2027-01-01 16:25 · Ready → In Progress · delivery started
- 2027-01-01 16:40 · dev done incl. tests and docs: 3228 green
- 2027-01-01 16:40 · In Progress → In QA
- 2027-01-01 16:42 · In QA → In Acceptance · QA pass: 92 affected, 3228 by dev
- 2027-01-01 16:42 · In Acceptance → Done · PO accepted
