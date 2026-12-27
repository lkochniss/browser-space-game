---
title: "Feste Spielszenarien fürs Kolonie-Hüpfen"
date: 2026-12-25
description: "Wiederholbare Szenarien: Hüpfen mit Zwischenstopps, mit Transporter-Begleitung, manuell mit Nachtanken."
---

# 330 — Feste Spielszenarien fürs Kolonie-Hüpfen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: 333
- **Dev Model**: opus

## Summary

Drei feste, wiederholbare Szenarien in `tests/Playthrough/` vergleichen, wie man zur nächsten Kolonie hüpft.

## Context

Bisherige Spielläufe waren Einmal-Skripte und kaum vergleichbar ([Spielläufe](../../development/playthroughs.md)).

## Decisions

### Drei Szenarien (2026-12-25, User)

A: Hüpfen über Kolonien mit automatischen Zwischenstopps. B: dasselbe mit Transporter als Begleitung. C: die
Mischung für aktive Spieler (Min-Max): erst von Hand zu Planet 2, dort nachtanken, dann weiterfliegen.

### Dev-Modell (2026-12-25)

opus: lange Spielabläufe mit Spielaktionen, Vergleichbarkeit über feste Galaxien.

## Open Questions

Keine

## Acceptance Criteria

- [ ] A, B und C laufen mit einem dokumentierten Befehl, nicht in der normalen Testsuite.
- [ ] Alle drei nutzen dieselben festen Galaxien; zwei Läufe liefern dieselben Zahlen.
- [ ] Jedes nennt Ticks bis zum Ziel, verbrauchte Vorräte, Zahl der Spieleraktionen und woran es hing (Ausgabe).
- [ ] B vergleicht sich mit A: erreichbare Ziele und Dauer mit und ohne Begleitschiff.
- [ ] Ergebnisse stehen als datierte Tabelle in `playthroughs.md`.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Regeländerungen aus den Ergebnissen | eigene Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Playthrough/` | Szenarien |

## Fixtures Needed

Feste Galaxien

## Status

`In QA`

## Learnings

- 2026-12-27 · dev · pitfall · Kernel ohne debug erneuert var/cache/test nie: eigenes Cache-Verzeichnis. mt_srand allein macht Laeufe nicht wiederholbar (UUIDs, WorldTickStore, PlanetOrbitService): seeded_random.php.
- 2026-12-27 · dev · pitfall · Nutzbarer Bestand nach einem Tick ist hoechstens Lager minus Verbrauch eines Ticks; Pruefungen 'Lager >= Bedarf' uebersehen das.
- 2026-12-27 · dev · fit · right: lange Spiellaeufe

## Progress Log

- 2026-12-25 11:50 · created as Draft
- 2026-12-25 11:50 · Draft → Ready · Wunsch des Users
- 2026-12-25 11:50 · Ready → Blocked
- 2026-12-25 12:23 · 2026-12-25: laufender Spiellauf abgebrochen (User): mit dem Systemrand (333) ändern sich die Flugzeiten; Szenarien erst nach 328 und 333 bauen. Unfertiger Entwurf in browser-space-game-dev unter tests/Playthrough (uncommittet, ungeprüft).
- 2026-12-25 12:49 · Blocked → Ready · 328 done
- 2026-12-25 12:49 · Ready → Blocked
- 2026-12-27 14:08 · Blocked → Ready · Blocker 333 done
- 2026-12-27 14:55 · base 3a376d9, branch wip/330
- 2026-12-27 14:55 · Ready → In Progress · delivery started
- 2026-12-27 15:23 · In Progress → In QA
