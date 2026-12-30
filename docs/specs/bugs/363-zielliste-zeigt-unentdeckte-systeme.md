---
title: "Erkundung: Teleskop findet Systeme, Sonde zeigt Planeten"
date: 2026-12-28
description: "Teleskop zeigt nur Existenz und Entfernung eines Systems, erst eine Systemsonde zeigt die Planeten und macht sie zum Ziel."
---

# 363 — Erkundung: Teleskop findet Systeme, Sonde zeigt Planeten

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Galaxy
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Erkundung bekommt zwei Schritte mit Kosten und Wartezeit: Das Teleskop findet Systeme, eine Systemsonde fliegt hin und zeigt die Planeten.
Nur erkundete Systeme sind Ziele. Referenz: [probes.md](../../development/reference/probes.md), [discovery.md](../../development/reference/discovery.md).

## Repro Steps

1. Im Web die Schiffsseite öffnen: Die Zielliste enthält alle Systeme, auch unentdeckte.
2. In der Konsole `Planet kolonisieren` öffnen: alle Planeten, ohne Entdeckungsprüfung.
3. Eine Sonde bauen: Sie hat keine Wirkung.

## Expected vs Actual

Erwartet: Unbekanntes ist kein Ziel, und eine Sonde bringt Wissen.
Ist: Alles ist anfliegbar, das Teleskop deckt binnen einer Stunde alles auf, Sonden tun nichts.

## Root Cause

Entdeckung ist nur eine Anzeige auf der Galaxie-Seite. Zielprüfungen kennen sie nicht, Sonden haben keine Einsatzmechanik.

## Decisions

### Teleskop und Sonde (2026-12-28, User)

Teleskop: Das System existiert, mit Entfernung. Sonde: Planeten mit Typ, Größe und Vorkommen. Verworfen: Teleskop zeigt alles.

### Sonde ist verbraucht (2026-12-28, User)

Eine Sonde je System. Sie fliegt hin und bleibt dort. Die Flugzeit hängt an der Entfernung.

### Ohne Sonde kein Ziel (2026-12-28, User)

Kein Flug und keine Kolonisation in ein nicht erkundetes System. Das Heimatsystem ist erkundet.

### Nur die Systemsonde (2026-12-28, User)

Orbital- und Tiefensonde verschwinden aus den Menüs, bis sie eine Wirkung haben.

### Teleskop findet die nächsten zuerst (2026-12-28, User)

Nach Schritten vom Heimatsystem, bei Gleichstand wie bisher aus Seed und Tick. Das Tempo bleibt bis nach dem ersten Spieltest.

### Flugzeit und Altstände (2026-12-28, PO)

600 Sekunden je Schritt vom Bauplaneten der Sonde, mindestens ein Schritt. Kosten und Bauzeit bleiben.
Alte Spielstände: Systeme mit eigener Kolonie, eigenem Schiff oder Flugziel darin gelten als erkundet, alle anderen entdeckten nur als entdeckt. Laufende Flüge kommen an.

### Dev-Modell (2026-12-28, PO)

opus: neuer Zustand, Migration, Zielprüfung an vielen Stellen.

### Dev-Hinweise

- `PlayerSystemDiscovery`, `TelescopeDiscoveryService`, `GalaxyOverviewService`, `SolarSystem::stepsTo()`, `HomeDistance`, `FlightPlanner`, `ProbeCostConfig`.
- Prüfung in den Spielaktionen, nicht nur in den Auswahllisten. POIs, Handelsrouten, Fraktionen und Gouverneur auf Ziele in nicht erkundeten Systemen prüfen und berichten.

## Open Questions

None

## Acceptance Criteria


- [x] Nach dem Claim ist genau das Heimatsystem erkundet.
- [x] Ein entdecktes, nicht erkundetes System zeigt in Konsole und Web nur Name und Entfernung, keine Planeten. Unentdeckte Systeme stehen in keiner Zielliste.
- [x] Eine neue Spielaktion schickt eine fertige Systemsonde in ein entdecktes, nicht erkundetes System. Sie kommt nach 600 Sekunden je Schritt an, auch ohne Spieler über den Welt-Lauf; danach ist das System erkundet und die Sonde verbraucht.
- [x] Abgelehnt ohne Zustandsänderung: fremde oder unfertige Sonde, unentdecktes System, bereits erkundet, eine Sonde dorthin unterwegs.
- [x] Jeder Flug und jede Kolonisation auf ein System oder einen Planeten in einem nicht erkundeten System wird in der Spielaktion abgelehnt.
- [x] Orbital- und Tiefensonde lassen sich nicht mehr bauen.
- [x] Das Teleskop deckt das System mit den wenigsten Schritten vom Heimatsystem zuerst auf.
- [x] Konsole und Web bieten Sonde bauen und losschicken, mit Ankunftszeit unterwegs.
- [x] Alte Spielstände werden nach der Entscheidung umgestellt; kein laufender Flug hängt.
- [x] Referenz und Wiki beschreiben beide Schritte.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Teleskop-Tempo | nach dem ersten Spieltest |
| Wirkung für Orbital- und Tiefensonde | eigenes Ticket |
| POI-Entdeckung (087) | eigenes Ticket |

## Affected Tests

| Test | What is added |
|------|---------------|
| Discovery-, Probe-, Flight- und Kolonisationstests | neue Regeln; Flüge brauchen erkundete Ziele |

## Fixtures Needed

Galaxie mit Systemen in 1, 2 und mehr Schritten; alter Spielstand mit Kolonie und Flug in fremde Systeme.

## Status

`Done`

## Learnings

- 2026-12-30 · dev · pitfall · A console test whose target is missing from a ChoiceQuestion does not fail, it loops until 128 MB are used and aborts the whole paratest run (RouteConsoleTest).
- 2026-12-30 · dev · pitfall · Every DemoSession::getOrCreatePlayer() call reloads the save and drops unflushed changes; in WebTestCases fetch the player once, then flush.
- 2026-12-30 · dev · pitfall · A data migration that needs a new column must be separate from the one adding it through the Schema API.
- 2026-12-30 · dev · aha · A check in MoveFleetCommandService::find() and ColonizePlanetCommandService::plan() covers action, preview and suggestions together.
- 2026-12-30 · dev · aha · For a new rule on flight targets, adapt the private planet() fixture helpers; that fixed most of 60+ broken tests at once.
- 2026-12-30 · dev · gap · Ticket did not say that nearly all flight tests and playthrough scripts use unexplored targets (largest part of the work); names of undiscovered systems in route previews are not covered.
- 2026-12-30 · dev · fit · hard: small rule, but flights, colonising, world run, console, web, save upgrade, scripts and about 20 test files
- 2026-12-30 · po · gap · Fleet preview and console still name undiscovered systems on multi-jump routes; follow-up draft.
- 2026-12-30 · doc · pitfall · A [[Page/Text]] link inside a wiki table cell splits the row; escape the pipe.
- 2026-12-30 · doc · gap · docs/wiki/POI.md says POIs are visible once a system is discovered, but GalaxyOverviewService has no POI path; needs a check.
- 2026-12-30 · doc · aha · md_lint does not check anchors; verify #links against headings by hand.
- 2026-12-30 · doc · fit · right: docs only, about 20 pages with code checks
- 2026-12-30 · tester · pitfall · SQLite CREATE TABLE AS SELECT yields type NUM and DBAL introspection fails; fake old tables with explicit column types (ExploredSystemsUpgradeTest).
- 2026-12-30 · tester · aha · The migration down/up pattern of StrandedColumnsUpgradeTest also works for data migrations: call up(new Schema()) and execute each getSql() query.
- 2026-12-30 · tester · aha · FleetController place() returns 404 before the game action runs, so web tests cannot prove the service check; use a command bus test.
- 2026-12-30 · tester · gap · AC9 does not say whether the departure rim of an in-flight fleet counts as in use; ExploredSystemsUpgrade counts origin rims only for docked fleets.
- 2026-12-30 · tester · fit · right: AC5 and AC9 needed every target and source to fail on its own
- 2026-12-30 · qa · gap · Removing markDiscovered and changing visibility left stale lines in poi.md, POI.md, player.md, demo.md, discovery.md; grep for removed method names and 'entdeckt' after such a change.
- 2026-12-30 · qa · fit · right: opus suits: new state, save upgrade, target checks in many places

## Progress Log

- 2026-12-28 04:07 · created as Draft
- 2026-12-28 08:54 · Draft → Ready · Erkundung mit User 2026-12-28 entschieden
- 2026-12-30 10:49 · base 4a218f2
- 2026-12-30 10:49 · Ready → In Progress · delivery started
- 2026-12-30 11:25 · dev done: telescope discovers, system probe explores, targets checked; suite 2724 green, migrations not run on MySQL
- 2026-12-30 11:38 · tests: AC1-9 mapped (6 new files), AC10 docs; 2769 green, migrations pass on SQLite
- 2026-12-30 11:38 · In Progress → In QA
- 2026-12-30 11:49 · In QA → In Acceptance · QA pass: 2769 PHP + 43 JS green
- 2026-12-30 11:49 · In Acceptance → Done
