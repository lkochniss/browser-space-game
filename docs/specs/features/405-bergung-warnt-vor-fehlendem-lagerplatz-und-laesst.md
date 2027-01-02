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

- [ ] Vor dem Start zeigen Konsole und Web die Höchstbelegung in m³ und den freien Platz am Entladeplaneten (Test)
- [ ] Passt ein Stoff nicht vollständig, steht eine Warnung mit Stoff und fehlender Menge da; starten geht trotzdem (Test)
- [ ] Mit Mengengrenze hört die Bergung bei genau dieser Menge auf, der Rest bleibt im Feld (Test)
- [ ] Mit Zeitgrenze hört sie nach dieser Dauer auf, auch bei einem langen Zeitsprung (Test)
- [ ] Alte Spielstände mit laufender Bergung laden und verhalten sich wie bisher (Test)
- [ ] `ships.md` und die Wiki beschreiben Warnung und Grenze (Code-Durchsicht)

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

`In Progress`

## Learnings

- 2027-01-02 · dev · pitfall · a new console prompt breaks scripted console tests as an endless loop ending in 'Allowed memory size exhausted' (ScrapConsoleTest, RefusalConsoleTest), which also aborts paratest before it lists other failures
- 2027-01-02 · dev · pitfall · SalvagePageTest selected every option in the salvage box; any further select breaks it
- 2027-01-02 · dev · pitfall · SalvagePageTest fixtures: extra planets have no population, TimeAdvanceService treats the colony as dead and salvage stops early; use SalvageProcessor::runTick($at) for long jumps
- 2027-01-02 · dev · aha · Planet::getUnloadableQuantity() with a huge quantity gives how much cargo can be unloaded there, incl. spaceport loss and bulk share
- 2027-01-02 · dev · gap · ticket did not say whether cargo on board counts for the warning, or whether the suggested limit is prefilled (applied) or only a hint
- 2027-01-02 · dev · fit · right: two surfaces plus one migration; most work was preview UI and console test scripts
- 2027-01-02 · doc · gap · ticket did not state that cargo of the same resource already on board counts towards the missing amount
- 2027-01-02 · doc · fit · right: three existing pages and a clear dev report

## Progress Log

- 2027-01-01 16:52 · created as Draft
- 2027-01-01 16:52 · Draft → Ready · user request 2027-01-01, deliver after 397
- 2027-01-02 10:28 · base 5263f60
- 2027-01-02 10:28 · Ready → In Progress · delivery started
- 2027-01-02 10:52 · dev done: preview, warning, amount/time limit in console and web; migration; AC6 left to docs
