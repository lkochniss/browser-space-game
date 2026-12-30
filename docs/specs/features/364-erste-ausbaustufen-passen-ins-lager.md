---
title: "Erste Ausbaustufen passen ins Lager"
date: 2026-12-28
description: "Bis Stufe 4 passt ein Ausbau mit der Startaufteilung ins Lager: fruehe Stufen billiger, HQ gibt mehr Lagerplatz."
---

# 364 — Erste Ausbaustufen passen ins Lager

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: 357
- **Dev Model**: opus

## Summary

Die ersten Ausbaustufen scheitern nicht mehr am Lagerplatz. Frühe Stufen werden billiger, und das HQ gibt mehr Platz.
Erst ab Stufe 5 wird Lagerplatz zur Entscheidung (Depot, Anteile verteilen).

## Context

Kosten je Stufe: Basis × 2^Stufe (`BuildingCostConfig::getCost()`). Das HQ gibt 25 m³ Schüttgutlager je Stufe, eine Mine 50 m³ ([buildings.md](../../development/reference/buildings.md#lager-je-art-t-257)).
Mit der Startaufteilung aus 357 passen auf die Heimat rund 240 Kohle, HQ 3 braucht 400, HQ 4 braucht 1600 Eisen und 800 Kohle.

## Decisions

### Regel (2026-12-28, User)

Bis Stufe 4 passt jeder Ausbau mit der Startaufteilung ins Lager, ohne Depot und ohne Umstellen. Verworfen: Zahlen einzeln raten.

### Beides: billiger und mehr Platz (2026-12-28, User)

Faktor 1,5 statt 2 bis Stufe 4, dazu mehr Lagerplatz je HQ-Stufe. Verworfen: nur eins von beiden (Kohle läge auch bei 1,5 über ihrem Anteil; lineares Lager hält mit Verdopplung nicht mit).

### Kostenfaktor (2026-12-28, PO)

Faktor für `currentLevel` 0 bis 3: 1; 1,5; 2,25; 3,375. Danach je Stufe × 2 (also 6,75 für `currentLevel` 4), SoftCap wie bisher obendrauf. Arbeiter und Bauzeit bleiben.

### Geltung der Regel (2026-12-28, PO)

- Gebäude mit Kosten nur aus Schüttgut: Neubau und Ausbau bis Stufe 4. Gezählt wird das Lager aus Grundlager, HQ (beim HQ-Ausbau auf der Ausgangsstufe, sonst Stufe 1) und je Schüttgut-Vorkommen einer Mine Stufe 1.
- Gebäude mit Barren oder Fertigwaren sind spätes Spiel: Die Regel gilt für den Neubau, mit HQ Stufe 4.
- Vorkommen: Rohstoffe, für die der Planet kein Vorkommen und damit 0 % hat (außer Eisen), zählen nicht.

### Nur Grundgebäude (2026-12-29, User)

Die Regel gilt nur für Grundgebäude: HQ, Versorger, Minen und Hütte. Werft, Teleskop und spätere Bauten dürfen ein Depot oder andere Anteile verlangen. Das ersetzt die Geltung für alle Gebäude in "Geltung der Regel" und im zweiten AC ("jedes Gebäude" heißt jedes Grundgebäude). Der HQ-Lagerplatz wird neu berechnet. Verworfen: alle Gebäude (14.000 m³ je HQ-Stufe); Ausreißer billiger machen.

### Lagerplatz je HQ-Stufe (2026-12-28, PO)

Der Dev wählt die kleinsten runden Werte (Vielfache von 250 m³) für Schüttgutlager und Lagerhaus, mit denen die Regel für alle Planetentypen gilt, und dokumentiert die Rechnung.

### Dev-Modell (2026-12-28, PO)

opus: Balance über alle Gebäude, viele Tests mit festen Kosten, Rückgaben dürfen nichts erzeugen.

### Dev-Hinweise

- `BuildingCostConfig::getCost()`, `getWorkers()` (bleibt), `DemolitionRefund`, `Building::getStorageVolume()`.
- Tests und Docs mit festen Kosten und Lagerwerten suchen; Wiki mitpflegen.

## Open Questions

None

## Acceptance Criteria


- [x] `getCost()` liefert für das HQ: Neubau 200 Eisen und 100 Kohle, Ausbau von 1: 300/150, von 2: 450/225, von 3: 675/338, von 4: 1350/675 (vor SoftCap).
- [x] Ein Test prüft die Regel aus den Entscheidungen für jedes Grundgebäude (HQ, Versorger, Minen, Hütte) und jeden Planetentyp mit dessen möglichen Vorkommen: Jede Kostenposition ist höchstens so groß wie die Grenze des Rohstoffs.
- [x] Die Heimat direkt nach dem Claim kann HQ 2, 3 und 4 nacheinander ausbauen, wenn die Rohstoffe gefördert sind, ohne Depot und ohne Umstellen (Test mit Ticks oder gesetzten Beständen an der Grenze).
- [x] Abbruch und Abriss geben nie mehr zurück, als bezahlt wurde; auch nicht bei Aufträgen, die vor der Änderung liefen.
- [x] Referenz und Wiki nennen Kostenfaktor, Lagerplatz je HQ-Stufe und die Regel mit Rechnung.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Kosten von Schiffen und Forschung | nach der Nachspielung |
| Bauzeiten und Arbeiter | keine Lagerfrage |
| Depot-Werte | ab Stufe 5 gewollt |

## Affected Tests

| Test | What is added |
|------|---------------|
| `BuildingCostConfig`- und Lagertests | neue Werte, Regeltest |

## Fixtures Needed

Je Planetentyp ein Planet mit den meisten möglichen Schüttgut-Vorkommen (kleinste Anteile).

## Status

`Done`

## Learnings

- 2026-12-30 · dev · pitfall · Reapplying wip/364 brought test fixtures tuned to 14,000 m3 per HQ level (setAmount(12000), HQ level 10, 70 ticks). When a balance value changes back, compare fixtures with main instead of only fixing red tests.
- 2026-12-30 · dev · aha · FirstUpgradesFitStorageTest::test_hq_volume_is_the_smallest_that_keeps_the_rule computes the needed value itself; after changes to costs, shares or volumes it shows the new HQ value.
- 2026-12-30 · dev · aha · The new shipyard (200 aluminium ore) now fits the home planet's start share (271); its upgrade to level 2 (300) does not at HQ level 1.
- 2026-12-30 · dev · gap · The older decision 'Geltung der Regel' and the 'Lagerhaus' wording remain in the ticket although 'Nur Grundgebaeude' makes the warehouse part pointless.
- 2026-12-30 · dev · fit · right: small code change, recalculation touched many tests and doc numbers
- 2026-12-30 · doc · aha · The ADR index is append-only: superseded facts go into the 'Ueberholt' table plus a new dated Log row; old rows are not rewritten.
- 2026-12-30 · doc · aha · Cost numbers in the docs can be checked without tests: levelFactor() in BuildingCostConfig and ResourceVolumeConfig are enough for every table and wiki figure.
- 2026-12-30 · doc · fit · right: bounded proofread against a few code constants
- 2026-12-30 · tester · aha · An order placed before a price change can be simulated with setLevel(n) plus setFinishedAt(now + 1h), without dispatching a command (CancelBuildCommandServiceTest).
- 2026-12-30 · tester · pitfall · RESEARCH_LAB has its own upgrade base (upgradeCosts in BuildingCostConfig); 'old price = base * 2^N' loops must handle it, not skip it.
- 2026-12-30 · tester · gap · Full suite now takes up to 11.5 min, longer than the 10 min foreground limit; start it in the background.
- 2026-12-30 · tester · fit · easy: AC tests existed, review plus two small additions
- 2026-12-30 · qa · aha · tests/Playthrough/run.php takes over 3 min while the full suite runs alongside (about 1.5 min alone); run it in the background then.
- 2026-12-30 · qa · gap · The fit rule counts one level-1 mine per deposit; a fresh colony has fewer mines, so wiki claims 'fits up to level 4' need that condition.
- 2026-12-30 · qa · fit · right: small code change, balance rule and refund safety needed many checks

## Progress Log

- 2026-12-28 08:52 · created as Draft
- 2026-12-28 08:52 · Draft → Blocked
- 2026-12-28 10:26 · Blocked → Ready · 357 done
- 2026-12-28 10:26 · base af7e295
- 2026-12-28 10:26 · Ready → In Progress · delivery started
- 2026-12-29 12:38 · In Progress → Pending · Frage an User: Die Regel fuer alle Gebaeude ergibt 14000 m3 Schuettgut je HQ-Stufe (Werft Aluminium, Teleskop Silizium). Nur auf Grundgebaeude anwenden? Stand auf Branch wip/364, nicht gemerged.
- 2026-12-29 14:41 · Pending → Ready · User: Regel nur fuer Grundgebaeude
- 2026-12-30 10:07 · base 07dc15e
- 2026-12-30 10:07 · Ready → In Progress · delivery resumed, scope decided
- 2026-12-30 10:25 · dev done: cost factor 1.5 up to level 4, HQ 2500 m3 bulk per level, suite 2721 green
- 2026-12-30 10:38 · tests: AC1-3 existing cost/fit tests, AC4 demolish+cancel refunds, AC5 docs; 2722 green
- 2026-12-30 10:38 · In Progress → In QA
- 2026-12-30 10:48 · In QA → In Acceptance · QA pass: 2722 PHP + 43 JS green, playthrough goals unchanged
- 2026-12-30 10:48 · In Acceptance → Done
