---
title: "Bergung warnt vor fehlendem Lagerplatz und lässt sich begrenzen"
date: 2027-01-01
description: "Vor dem Start zeigt die Bergung, wie viel Lagerplatz sie höchstens belegt, und lässt sich auf Menge oder Dauer begrenzen."
---

# 405 — Bergung warnt vor fehlendem Lagerplatz und lässt sich begrenzen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Vor dem Start zeigt die Bergung, wie viel Lagerplatz sie höchstens belegt und warnt, wenn er fehlt; sie lässt sich auf
Menge oder Dauer begrenzen, damit nichts verfällt.

## Context

Bergung und Entladen: [Resources](../../development/reference/resources.md), [Ships](../../development/reference/ships.md).
Baut auf 396 und 397 auf.

## Decisions

### Warnung und Grenze (2027-01-01, User)

Bei Bergungsschiffen eine Warnung, wenn kein Lagerplatz da ist, und die Angabe, wie viel höchstens belegt wird. Reicht es
nicht, gibt man der Bergung ein Maximum an Zeit oder Trümmern mit, damit nichts verschwendet wird.

### Einzelregeln (2027-01-01, PO)

- Gerechnet wird für den Planeten, an dem das Schiff entladen wird (Heimatplanet), je Stoff mit seinem Lageranteil.
- Höchstbelegung: Feldinhalt, begrenzt durch den freien Laderaum und die gewählte Grenze, in m³.
- Die Warnung blockiert nicht, man darf trotzdem starten.
- Grenze wahlweise als Menge (Einheiten) oder Dauer (Stunden Spielzeit); ohne Angabe wie bisher. Bei Erreichen hört die
  Bergung auf, der Rest bleibt im Feld.
- Vorschlag im Eingabefeld: so viel, wie derzeit ins Lager passt.

### Dev-Modell

sonnet: eine Aktion, zwei Oberflächen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Vor dem Start zeigen Konsole und Web die Höchstbelegung in m³ und den freien Platz am Entladeplaneten (Test)
- [x] Passt ein Stoff nicht vollständig, steht eine Warnung mit Stoff und fehlender Menge da; starten geht trotzdem (Test)
- [x] Mit Mengengrenze hört die Bergung bei genau dieser Menge auf, der Rest bleibt im Feld (Test)
- [x] Mit Zeitgrenze hört sie nach dieser Dauer auf, auch bei einem langen Zeitsprung (Test)
- [x] Alte Spielstände mit laufender Bergung laden und verhalten sich wie bisher (Test)
- [x] `ships.md` und die Wiki beschreiben Warnung und Grenze (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Ship`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Trümmerfeld mit mehr Inhalt als freiem Lagerplatz; Bergungsschiff am Feld.

## Status

`Done`

## Learnings

- 2027-01-02 · dev · pitfall · a new console prompt breaks scripted console tests as an endless loop ending in 'Allowed memory size exhausted' (ScrapConsoleTest, RefusalConsoleTest), which also aborts paratest before it lists other failures
- 2027-01-02 · dev · pitfall · SalvagePageTest selected every option in the salvage box; any further select breaks it
- 2027-01-02 · dev · pitfall · SalvagePageTest fixtures: extra planets have no population, TimeAdvanceService treats the colony as dead and salvage stops early; use SalvageProcessor::runTick($at) for long jumps
- 2027-01-02 · dev · aha · Planet::getUnloadableQuantity() with a huge quantity gives how much cargo can be unloaded there, incl. spaceport loss and bulk share
- 2027-01-02 · dev · gap · ticket did not say whether cargo on board counts for the warning, or whether the suggested limit is prefilled (applied) or only a hint
- 2027-01-02 · dev · fit · right: two surfaces plus one migration; most work was preview UI and console test scripts
- 2027-01-02 · doc · gap · ticket did not state that cargo of the same resource already on board counts towards the missing amount
- 2027-01-02 · doc · fit · right: three existing pages and a clear dev report
- 2027-01-02 · tester · pitfall · a new column also has to go into DemoSession::ADDED_NULL_COLUMNS; a migration alone makes existing demo saves fail with OutdatedSaveException
- 2027-01-02 · tester · pitfall · console tests: 0 at askAmount means back, use -5 for invalid amounts; a wrong choice label loops until memory runs out
- 2027-01-02 · tester · pitfall · claimPlanet does not make a home planet; without markAsHome() there is no spaceport and the 80% entry loss changes the free room
- 2027-01-02 · tester · aha · tests/Demo/Service/RouteDepartureUpgradeTest.php is a short template for old-save and migration tests
- 2027-01-02 · tester · gap · 'old saves load' in an AC means the DemoSession upgrade path, say so in the ticket
- 2027-01-02 · tester · fit · right: four test files plus js; found the demo-save upgrade miss
- 2027-01-02 · qa · gap · restarting an already running, limited salvage on the same target without a limit keeps the old limit but the console says 'Bergung gestartet'; say what 'no limit' means on restart
- 2027-01-02 · qa · aha · salvage limits and stop conditions live in SalvageProcessor::processShip; tick, settle() and preview all go through it
- 2027-01-02 · qa · pitfall · full suite takes about 12.5 min, longer than one 10 min foreground call: run it in the background
- 2027-01-02 · qa · fit · right: two surfaces, one migration, contained processor change

## Progress Log

- 2027-01-01 16:52 · created as Draft
- 2027-01-01 16:52 · Draft → Ready · user request 2027-01-01, deliver after 397
- 2027-01-02 10:28 · base 5263f60
- 2027-01-02 10:28 · Ready → In Progress · delivery started
- 2027-01-02 10:52 · dev done: preview, warning, amount/time limit in console and web; migration; AC6 left to docs
- 2027-01-02 11:04 · tests: AC1-4 command/page/console, AC5 upgrade test, js preview; demo-save columns fixed
- 2027-01-02 11:04 · In Progress → In QA
- 2027-01-02 11:17 · QA pass: 3295/3295, js 47/47; PO: ACs met
- 2027-01-02 11:17 · In QA → In Acceptance · QA pass
- 2027-01-02 11:17 · In Acceptance → Done
