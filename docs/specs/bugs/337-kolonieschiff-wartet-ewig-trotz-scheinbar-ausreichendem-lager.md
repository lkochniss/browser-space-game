---
title: "Kolonieschiff wartet ewig trotz scheinbar ausreichendem Lager"
date: 2026-12-27
description: "Der Verbrauch je Tick haelt den Bestand unter dem Bedarf, die Pruefung Lager >= Bedarf meldet das nicht."
---

# 337 — Kolonieschiff wartet ewig trotz scheinbar ausreichendem Lager

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: fleet
- **Blocked By**: None
- **Dev Model**: opus

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

Spiellauf T-330: Wüstenplanet braucht 3075 Wasser, das Lager fasst 3100, nach Produktion trinkt die Bevölkerung 38; mehr als 3062 sind nie da. `tooSmall` bleibt leer, der Spieler wartet ewig ohne Hinweis. Verwandt: `ColonizePlanetCommandService::plan`.

## Decisions

### Verbrauch mitrechnen (PO, 2026-12-27)

Als zu klein gilt ein Lager, dessen Grenze minus Verbrauch eines Ticks unter dem Bedarf liegt. Verworfen: Vorräte senken.

### Dev-Modell (2026-12-27)

opus: berührt Flug- und Gründungsprüfungen

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Liegt Lagergrenze minus Verbrauch je Tick unter dem Startbedarf, nennt die Ablehnung das Lagerhaus als Abhilfe, in Web und Konsole (Test mit 3075 Bedarf, 3100 Grenze, 38 Verbrauch).
- [x] Reicht der Rest aus, bleibt die Meldung wie bisher (Test).
- [x] Dieselbe Regel gilt für jede Prüfung, die auf Vorrat warten lässt (Tank, Zwischenstopp); sonst im Ticket begründet.
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| andere Verbrauchswerte | Balancing |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Wüstenkolonie-Ziel und Heimat mit einem Wasserlager

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Meldung muss den Verbrauch nennen, nicht nur frueher ausloesen; sonst widerspricht sie sich (3100 fasst, 3075 noetig).
- 2026-12-27 · dev · aha · Kann dieser Planet so viel je halten: neue Pruefungen gehoeren in StorageRoomService::tooSmall.
- 2026-12-27 · dev · gap · Ticket sagt Lagerhaus/Lagergrenze, im Code Depot und volle Kapazitaet; Prozentgrenze des Spielers bleibt ohne Hinweis.
- 2026-12-27 · dev · fit · right: Alle Wartepfade finden brauchte Urteil
- 2026-12-27 · tester · aha · docker compose run -v <Mutante>:/var/www/html/src/...:ro prueft, ob ein Test fehlschlagen kann, ohne den Worktree anzufassen.
- 2026-12-27 · tester · pitfall · Stopp erzwingen: Stopp 1002, freies Sprungsystem 1004, Ziel 1005; 4 Abschnitte passen je nach Bahn in den 192er Tank.
- 2026-12-27 · doc · pitfall · Tabellenzeilen in ships.md einzeln editieren und mit git diff -U0 pruefen; md_lint meldet verschmolzene Zeilen.
- 2026-12-27 · tester · fit · right: Fixtures brauchten Rechnung
- 2026-12-27 · doc · fit · right: Wartepfad falsch gelesen, korrigiert
- 2026-12-27 · qa · fit · right: Wartepfade und Grenzfaelle geprueft

## Progress Log

- 2026-12-27 15:23 · created as Draft
- 2026-12-27 15:23 · Draft → Ready · PO: Sackgasse aus T-330
- 2026-12-27 15:47 · base 82e180e, branch wip/337
- 2026-12-27 15:47 · Ready → In Progress · delivery started
- 2026-12-27 15:54 · dev done: StorageRoomService, three refusals name the depot; 1908 green
- 2026-12-27 15:59 · In Progress → In QA
- 2026-12-27 16:02 · In QA → In Acceptance · QA pass: 1911 PHP, 42 JS
- 2026-12-27 16:02 · In Acceptance → Done
