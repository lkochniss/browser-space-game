---
title: "Versorger hängen am Planetentyp"
date: 2026-12-27
description: "Wasser, Nahrung und Sauerstoff werden je nach Planetentyp stark reduziert gefördert, damit Handelsrouten zwischen Kolonien nötig und lohnend werden."
---

# 338 — Versorger hängen am Planetentyp

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Resource
- **Blocked By**: 290, 341
- **Dev Model**: opus

## Summary

Wasser, Nahrung und Sauerstoff werden je nach Planetentyp reduziert gefördert, und auf lebensfeindlichen Typen verbraucht die Bevölkerung auch Sauerstoff. Damit lohnen sich Handelsrouten zwischen Kolonien.

## Context

Heute produzieren die drei Versorger-Gebäude auf jedem Typ gleich viel (`RenewableProductionConfig`); der Typ ändert nur den Verbrauch ([Planeten](../../development/reference/planets.md)). Sauerstoff verbraucht nur die Flotte (siehe 243). Die Handelsrouten werden erst mit 290 im Spiel angestoßen.

## Decisions

### 2026-12-27 · Schwach statt unmöglich
Versorger sind auf ungünstigen Typen reduziert, aber möglich (User). Verworfen: gar nicht möglich, weil eine Kolonie bei ausgefallener Route sofort stirbt.

### 2026-12-27 · Faktoren "spürbar"
Wasser / Nahrung / Sauerstoff in Prozent: Erdähnlich 100/100/100, Ozean 100/100/100, Wüste 25/50/75, Eis 100/25/50, Vulkan 50/25/50, Karg 50/50/50, Gasriese 50/25/100 (User). Verworfen: mild, hart.

### 2026-12-27 · Sauerstoff nur auf lebensfeindlichen Typen
Eis, Vulkan, Karg, Gasriese und Wüste verbrauchen Sauerstoff, 0,1 je Einwohner und Tick wie Wasser; Folgen eines Mangels wie bei Wasser (User). Erdähnlich und Ozean haben Atemluft. Verworfen: überall, gar nicht.

### 2026-12-27 · Bestehende Kolonien und neue
Die Regeln gelten sofort. Bestehende Spielstände bekommen auf lebensfeindlichen Kolonien einmalig Sauerstoff für 192 Ticks; das Kolonieschiff nimmt ihn als Gründungsvorrat mit wie Wasser und Nahrung (PO).

### Dev-Modell
opus: neuer Verbrauch an mehreren Stellen, Altstände, Sackgassen.

### Dev-Hinweise
`RenewableProductionConfig::getOutputPerTick` speist Produktion und Versorgungswarnung. Gründungsvorrat und Lagerraum: `ColonizePlanetCommandService`, `StorageRoomService` (337). Vorräte mit Deckel 200 statt 100 rechnen (320).

## Open Questions

None

## Acceptance Criteria

- [x] Jeder Planetentyp fördert Wasser, Nahrung und Sauerstoff mit den Faktoren aus Decisions (Test je Typ).
- [x] Auf Eis, Vulkan, Karg, Gasriese und Wüste verbrauchen 100 Einwohner 10 Sauerstoff je Tick, auf Erdähnlich und Ozean keinen (Test).
- [x] Die Kolonisation eines lebensfeindlichen Planeten verlangt und überträgt Sauerstoff für 192 Ticks (Test).
- [x] Ein bestehender Spielstand bekommt den Sauerstoff genau einmal (Test).
- [x] Web zeigt beim Versorger-Gebäude den Faktor des Planeten und warnt bei Sauerstoffmangel wie bei Wasser (Test).
- [x] Ein Spiellauf zeigt je Typ: eine neue Kolonie mit eigenen Versorgern stirbt nicht aus; Ergebnis in `playthroughs.md`.
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Handelsrouten anstoßen | 290 |
| Versorgung der Schiffe im Flug | 243 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Ein Planet je Typ; ein Altstand mit lebensfeindlicher Kolonie.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Tests mit zufaelligem Planetentyp: ein gruener Lauf beweist wenig; PopulationConsumptionConfig::getSupplies(type) ist die eine Verbrauchsliste.
- 2026-12-27 · dev · fit · hard: Gruendung, Altstaende, Handel, Playthrough
- 2026-12-27 · qa · pitfall · Einmalige Vorraete: Marker-Spalte innerhalb der Transaktion erneut pruefen; generatePlanet() hat keine Vorkommen (falsches Aussterben in Probes).
- 2026-12-27 · qa · fit · right: Altstaende, Langlauf

## Progress Log

- 2026-12-27 15:56 · created as Draft
- 2026-12-27 16:06 · Draft → Blocked
- 2026-12-27 21:02 · Blocked → Ready · 341 done
- 2026-12-27 22:02 · base 1e48b26, branch wip/338
- 2026-12-27 22:02 · Ready → In Progress · delivery started
- 2026-12-27 22:38 · PO: 100 Eisen fuer den Atmosphaerenprozessor akzeptiert; Gruendungsvorrat bleibt bei Limit-100-Formel; Galaxie 2/4 (A/C ohne S4, mit Transporter loesbar) ist gewollter Handelsdruck, kommt in den Nachtbericht; kuerzere 2-Tage-Spanne auf feindlichen Typen ebenso.
- 2026-12-27 22:38 · In Progress → In QA
- 2026-12-27 22:45 · In QA → In Acceptance · QA pass: 2346 PHP, 42 JS
- 2026-12-27 22:45 · In Acceptance → Done
