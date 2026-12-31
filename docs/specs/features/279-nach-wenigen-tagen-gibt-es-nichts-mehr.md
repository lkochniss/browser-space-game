---
title: "Nach wenigen Tagen gibt es nichts mehr zu tun"
date: 2026-12-24
description: "Die Lager stehen an der Grenze und die Barren-Forschung dauert rund anderthalb Tage."
---

# 279 — Nach wenigen Tagen gibt es nichts mehr zu tun

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: 369
- **Dev Model**: opus

## Summary

Nach den ersten Kolonien fehlt ein Ziel. Ein Großprojekt in Stufen verbraucht Güter verschiedener Planetentypen
und soll das Spiel bei normalem Spiel etwa zwei Wochen weitertragen.

## Context

Stand 2026-12-31 (0.7.0):

- Kunstharz (Ozeanwelten) und Tritium (Eis- und Vulkanwelten) gibt es ([resources](../../development/reference/resources.md)).
- Rumpfplatten haben keinen Abnehmer. Schildmodule verbrauchen nur Planetenschild und Kampfschiffe, die ohne Gegner nichts bewirken.
- Planetenplätze: 5, mit Logistik bis 8. Die Galaxie hat 5 Sonnensysteme.
- Nicht gemessen: was ein Spieler nach Stufe S4 des Messskripts noch tut.

## Decisions

### 2026-12-24 · Ausbreiten als Antrieb

Nach den ersten Tagen treibt das Ausbreiten: Kolonien, neue Systeme, Rohstoffe, die es nur draußen gibt. Verworfen: Bedrohung oder Forschungsketten als Kern. (User)

### 2026-12-24 · Eigene Rohstoffe je Planetentyp

Fortgeschrittene Bauten brauchen Stoffe, die nur auf bestimmten Planetentypen vorkommen. Verworfen: nur in fremden Systemen; nur mehr vom Gleichen. (User)

### 2026-12-24 · Takt

Bei normalem Spiel mindestens ein spürbarer Schritt pro Tag (Bau, Forschung, Schiff oder Kolonie). (User)

### 2026-12-31 · Großprojekt in Stufen

Ein Großprojekt (Beispiel: Sternentor daheim) verbraucht in Stufen Güter von verschiedenen Planetentypen. Jede Stufe
schaltet etwas Großes frei. Verworfen: neue Gebäude-Generation (kein gemeinsames Ziel), Lieferaufträge (Pflichtgefühl),
Erkundungsfunde (bei 5 Systemen schnell erschöpft). (User)

### 2026-12-31 · Reichweite

Etwa 2 Wochen bei normalem Spiel, danach messen und verlängern. Verworfen: 1 Woche; mehrere Monate auf Verdacht. (User)

### 2026-12-31 · Lieferung zur Heimat

Die Güter müssen per Schiff oder Handelsroute auf dem Heimatplaneten ankommen, Teillieferungen bleiben erhalten.
Verworfen: von allen Planeten bezahlen. (User)

### 2026-12-31 · Vier Stufen

1 Fundament (Stahl) gibt einen Kolonieplatz. 2 Rahmen (Rumpfplatten, braucht Ozeanwelt) gibt grössere Ladung auf
Transportschiffen. 3 Energiekern (Schildmodule, braucht Eis- oder Vulkanwelt) gibt schnellere Flüge. 4 Aktivierung
(Rumpfplatten, Schildmodule, Titanbarren) öffnet die Aussencluster (370). Mengen und Prozente legt der PO nach
Messung auf etwa 2 Wochen fest. Die Garantie der Planetentypen ist 369. (User)

### 2026-12-31 · Automatisches Einliefern

Ist eine Stufe begonnen, nimmt das Tor je Tick selbst vom Lager der Heimat, was noch fehlt. Der Spieler kann das
pausieren, damit er die Güter anders verbauen kann. So läuft es auch ohne Besuch. Verworfen: Einliefern per Klick. (PO)

### 2026-12-31 · Startwerte

Stufe 1: 1000 STEEL. Stufe 2: 200 HULL_PLATE. Stufe 3: 150 SHIELD_MODULE. Boni: +1 Planetenplatz, +25 % Ladung der drei
Transportschiffe, 20 % kürzere Flüge. Das Messen und Nachstellen ist 371. (PO)

### Dev-Modell

opus: neue Entity mit Migration, Tick-Processor, Web, Konsole und Boni an mehreren Stellen.

### Dev-Hinweise

- Bestände nur über `StockLedger` (`StockChangesOnlyInLedgerTest`); Faktoren über `Rounding`.
- Neuer TickProcessor braucht `#[AsTaggedItem(priority: N)]` unter `RecyclingProcessor`; `TickPreviewService` rechnet auf Kopien mit.
- Tests gegen `TickEngine::run()`, nicht `process()` ohne flush (T-234).
- Flugzeit und Ladung werden auch in Vorschau, Gouverneur und Vorratsrechnung gelesen: eine Stelle, nicht je Aufrufer.
- Ändernde Aktionen als Command über den `CommandBus`, Ablehnungstexte in `RefusalText`.

## Open Questions

None

## Acceptance Criteria

- [x] Test: Stufe 1 lässt sich erst beginnen, wenn der Spieler mindestens 2 Planeten hat; vorher Ablehnung mit
      deutschem Satz, ohne Zustandsänderung. Stufe N+1 erst nach fertiger Stufe N.
- [x] Test: bei begonnener Stufe nimmt jeder Tick vom Heimatplaneten höchstens die noch fehlende Menge; Güter auf
      anderen Planeten und auf Schiffen bleiben unberührt. Eingeliefertes kommt nicht zurück.
- [x] Test: pausiert nimmt das Tor nichts; nach dem Fortsetzen beim nächsten Tick wieder. Der gelieferte Stand bleibt.
- [x] Test: die Mengen sind 1000 STEEL, 200 HULL_PLATE, 150 SHIELD_MODULE und stehen an einer Stelle in einer
      Config-Klasse.
- [x] Test: nach Stufe 1 ist der Planeten-Cap um 1 höher als ohne Tor (Basis und mit `logistics_1`).
- [x] Test: nach Stufe 2 fassen TRANSPORT_SMALL, TRANSPORT_MEDIUM und TRANSPORT_LARGE 250, 625 und 2500 m³, alle
      anderen Schiffe unverändert.
- [x] Test: nach Stufe 3 dauert ein Flug 80 % der vorherigen Zeit (abgerundet nach `Rounding`), in Vorschau und Flug
      gleich. Schon fliegende Schiffe behalten ihre Ankunft.
- [x] Test: ab echtem Start in einer Galaxie mit der Garantie aus 369 sind alle für Stufe 1 bis 3 nötigen Gebäude
      baubar (keine fehlende Forschung, kein fehlendes Vorkommen).
- [x] Test: Web und Konsole zeigen je Stufe Menge, gelieferten Stand, Belohnung und Zustand und können beginnen,
      pausieren und fortsetzen, über dieselben Commands.
- [x] `docs/development/reference/` und `docs/wiki/` beschreiben das Sternentor.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Stufe 4 und Aussencluster | 370 |
| Mengen nach Messung ändern | 371 |
| Gouverneur baut die Zulieferketten selbst | eigenes Ticket nach der Messung |

## Affected Tests

| Test | What is added |
|------|---------------|
| neu `tests/Stargate/` | Stufen, Einliefern, Pause, Boni, Erreichbarkeit |
| `tests/Controller/` | Seite und Aktionen |

## Fixtures Needed

Spieler mit 2 Planeten, Güter auf Heimat und Kolonie (beide nötig, damit "nur Heimat" prüfbar ist).

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · A TickProcessor that changes more than the planet copy also runs in TickPreviewService; check StockLedger::isTrial() first.
- 2026-12-31 · dev · pitfall · Hold size is stored per ship: a bonus must update existing ships and new builds. GermanConsoleTest and ResearchPageTest need every new menu item and nav link.
- 2026-12-31 · dev · aha · Player-wide flight modifiers belong in Drives (DriveService); router, governor, routes and previews read them there.
- 2026-12-31 · dev · aha · Reachability can be tested by resolving cost, unlock, refinement, research and deposit configs until nothing new appears.
- 2026-12-31 · dev · gap · Ticket did not say whether probes get the flight bonus or existing ships the bigger hold.
- 2026-12-31 · dev · fit · right: many places, hints named the traps
- 2026-12-31 · doc · gap · New consumers of goods also make wiki/Erzeugnis.md and the hold table in wiki/Raumschiff.md stale.
- 2026-12-31 · doc · fit · right: many pages, clear code
- 2026-12-31 · tester · pitfall · Console pick() numbers choices by position ('1' can mean Zurueck); feed CommandTester the label.
- 2026-12-31 · tester · pitfall · In GovernedColonies raise the home population cap before built() for high-level buildings.
- 2026-12-31 · tester · aha · tests/Stargate/StargateWorld::completeUpTo() finishes stages via real commands; StargateReachabilityTest::closure() solves reachability.
- 2026-12-31 · tester · fit · right: several areas, hints helped
- 2026-12-31 · qa · pitfall · TradeRouteDepartures::stateOf() remembers flights by research, planets, tank and cargo; a bonus that changes supplies per flight must be added there.
- 2026-12-31 · qa · pitfall · TradeRouteLoadPlanner::MIN_LOAD is a share of the hold, so bigger holds raise route start thresholds.
- 2026-12-31 · qa · aha · Deriving rewards from the number of finished stages (StargateBonuses::sumOf) rules out double rewards.
- 2026-12-31 · qa · fit · right: many places, hints named traps

## Progress Log

- 2026-12-24 16:41 · created as Draft
- 2026-12-31 07:15 · Draft → Blocked · ACs fertig, wartet auf 369
- 2026-12-31 11:01 · Blocked → Ready · 369 done
- 2026-12-31 11:01 · base 7da3074
- 2026-12-31 11:01 · Ready → In Progress · delivery started
- 2026-12-31 11:16 · dev done: src/Stargate, TickProcessor Prio 5, /stargate + Konsole; PO: Sonden bleiben gleich schnell; Ablehnung Planetenlimit nennt das Sternentor nicht (nit)
- 2026-12-31 11:27 · tests: AC1-9 in tests/Stargate und StargatePageTest (23), 2270 affected green; AC10 Doku
- 2026-12-31 11:27 · In Progress → In QA
- 2026-12-31 11:36 · In QA → In Acceptance · QA pass: 2888 tests, 43 JS
- 2026-12-31 11:36 · In Acceptance → Done
