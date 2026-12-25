---
title: "Kurze Bauzeiten am Anfang"
date: 2026-12-25
description: "Die ersten Stufen dauern Sekunden statt Minuten; ab Stufe 10 gelten die bisherigen Zeiten."
---

# 311 — Kurze Bauzeiten am Anfang

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: building
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die ersten Gebäude dauern viel zu lange, um einen Spieler bei Laune zu halten. Die ersten Stufen
dauern künftig Sekunden bis wenige Minuten, ab Stufe 10 gelten die bisherigen Zeiten.

## Context

Bauzeiten laufen in Sekunden (Echtzeit, T-062), bewusst getrennt vom Tick: ein Gebäude darf
schneller als ein Tick (15 min) fertig sein. Heute `base * 2^Stufe`, siehe
[Gebäude](../../development/reference/buildings.md) und `BuildingDurationConfig`.

## Decisions

### Kurve (2026-12-25, User)

`Dauer = min(base / 30 * 3^Stufe, base * 2^Stufe)` in Sekunden, `base` wie heute, `Stufe` die aktuelle
Stufe (0 beim Neubau). Verworfen: Zehntel als Start (zu langsam) und alles durch zehn (macht auch
das späte Spiel schneller).

### Geltung (2026-12-25, PO)

Alle Gebäudetypen. Boni (Forschung, Bauhof, Planetentyp) und der halbe Wert beim Abriss rechnen
wie bisher auf dieser Dauer. Forschungszeiten bleiben unverändert.

### Dev-Modell (2026-12-25)

sonnet: eine Formel und die davon abhängigen Tests.

## Open Questions

Keine

## Acceptance Criteria

- [x] Neubau: Eisenmine 10 s, Wasseraufbereiter 30 s, Forschungslabor 90 s, HQ 120 s (Test).
- [x] Ausbau je Stufe dreimal so lang: Eisenmine von Stufe 1 auf 2 30 s, von 2 auf 3 90 s (Test).
- [x] Nie länger als bisher, ab aktueller Stufe 9 genau `base * 2^Stufe` (Test: Stufe 8 noch kürzer,
      Stufe 9 gleich).
- [x] Ein gerade begonnener Eisenminen-Bau ist nach 10 s Spielzeit fertig, ohne dass ein Tick lief (Test).
- [x] Bereits laufende Bauten in bestehenden Spielständen behalten ihre Fertigstellungszeit.
- [x] `buildings.md` und die Wiki-Notiz nennen die neue Formel und die Werte.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Forschungs- und Schiffsbauzeiten | nicht verlangt |
| Länge eines Ticks, Produktionsmengen | getrennt von der Bauzeit |

## Affected Tests

| Test | What is added |
|------|---------------|
| Tests zu `BuildingDurationConfig`, Bau, Ausbau, Abriss | neue Dauern |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · BuildQueueTest::test_finished_build_frees_slot: Uhr muss zwischen 10 und 30 s vorgehen; Basisdauern müssen durch 30 teilbar bleiben.
- 2026-12-25 · po · gap · Ticket übersah, dass Abriss-Abschluss und Einwohnergrenze erst beim Tick wirken.
- 2026-12-25 · dev · fit · right: eine Formel, zwei Testdateien
- 2026-12-25 · doc · fit · easy: Textstellen und Tabellenspalte
- 2026-12-25 · tester · fit · right: eine Formel, Fixtures für AC4/AC5
- 2026-12-25 · qa · gap · Bei Formeländerungen die Referenzseiten nach dem alten Ausdruck durchsuchen (research.md, discovery.md wiederholen Bauzeit-Formeln).
- 2026-12-25 · qa · fit · right: Formel plus Tests

## Progress Log

- 2026-12-25 04:58 · created as Draft
- 2026-12-25 04:58 · Draft → Ready · Werte vom User gewählt
- 2026-12-25 05:17 · base 6606bf5
- 2026-12-25 05:17 · Ready → In Progress · delivery started
- 2026-12-25 05:20 · dev done: min(base/30*3^n, base*2^n); 1384 green
- 2026-12-25 05:22 · tests: AC1-5 in ShortEarlyBuildDurationTest, 1403 green; AC6 docs committed
- 2026-12-25 05:22 · In Progress → In QA
- 2026-12-25 05:24 · In QA → In Acceptance · QA pass: 1403 green
- 2026-12-25 05:24 · In Acceptance → Done · PO accepted
