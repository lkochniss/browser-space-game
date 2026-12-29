---
title: "Gouverneur liefert nach Aufgabe"
date: 2026-12-27
description: "Ein Gouverneur erhaelt die Aufgabe, Rohstoff X je Tag an Planet Y zu liefern; er baut Foerderung oder Werke, richtet die Route ein und berichtet."
---

# 349 — Gouverneur liefert nach Aufgabe

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Crew
- **Blocked By**: 353, 358
- **Dev Model**: opus

## Summary

Ein Gouverneur erhält die Aufgabe "Rohstoff X je Tag an Planet Y". Er baut Förderung oder Werke, richtet die Route ein und berichtet, was er erreicht und was fehlt.

## Context

Baut auf 348 auf. Ein Tag sind 96 Ticks.

## Decisions

### 2026-12-27 · Nur "Liefern"
Erste Aufgabenart (User). "Vorrat halten" und "Ausbauen" später.

### 2026-12-27 · Unerfüllbar heißt Bericht
Er tut, was geht, und nennt Grund und erreichte Menge je Tag (User).

### 2026-12-27 · Umfang
(PO) Eine Aufgabe je Gouverneur. Die Aufgabe geht der Pflege vor, nicht dem Überleben: knappe Versorger auf dem eigenen Planeten werden zuerst behoben. Für die Aufgabe darf er den ganzen Bestand über dem Versorgungsbedarf ausgeben.

### 2026-12-28 · Startregel aus 353
Die Aufgabe hat keine eigene Startgrenze: Ihre Route folgt der einen Regel aus 353 (User). Spielerpause gewinnt gegen den Gouverneur.

### Dev-Modell
opus.

### Dev-Hinweise
- Vorhandene Arbeit auf Branch `wip/349` auf `main` nachziehen, dort die eigenen Startgrenzen (`DAILY_PER_TANK`, Untergrenze Tank) entfernen.
- Siehe Learnings unten.

## Open Questions

None

## Acceptance Criteria

- [x] Eine Aufgabe (Rohstoff, Zielplanet, Menge je Tag) lässt sich im Web anlegen, ändern und löschen (Test).
- [x] Liegt die Förderung unter dem Ziel und gibt es Vorkommen oder Rezept, baut oder erweitert er die passende Anlage (Test).
- [x] Er legt die Route zum Zielplaneten an und liefert höchstens die Tagesmenge (Test).
- [x] Die Seite zeigt erreichte Menge je Tag und den Grund, wenn das Ziel verfehlt wird: kein Vorkommen, kein Schiff, kein Raumhafen, Rohstoffmangel (Test je Grund).
- [x] Ein Spiellauf erfüllt eine Aufgabe ohne Spieleraktion.
- [x] Eine Spielerpause der Route bleibt bestehen (Test).
- [x] Ware mal Frachtergröße mal Entfernung: Keine Aufgabe liefert über 8 Spieltage 0, obwohl Ware ladbar ist (Test).
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Weitere Aufgabenarten | später |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Zwei Kolonien, eine mit Vorkommen.

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · Schiffstanks zehren vom Kolonievorrat (Deadlock mit Routenpause); Reserve kann groesser als das Depot sein; AdjustableClock::advance statt reset im Test.
- 2026-12-28 · dev · fit · hard: Planer, Handel, mehrtaegige Laeufe
- 2026-12-28 · qa · pitfall · Mindestladung immer gegen das Maximum der Quelle (Lagergrenze minus Reserve) und den Platz am Ziel pruefen; isEnding() in jedem Wartezustand; Ware x Schiffsgroesse 8 Tage durchspielen.
- 2026-12-28 · qa · fit · hard: mehrtaegige Laeufe
- 2026-12-28 · dev · pitfall · new Ship() hat Laderaum 0 ohne cargoVolumeCapacity; Ziel in Langlaeufen mehrmals am Tag leeren, sonst verdeckt das volle Lager die Lieferrate.
- 2026-12-28 · qa · pitfall · RouteLoad::isUrgent umgeht jede Mindestladung; ist die Ware auch Tankvorrat (Sauerstoff), fressen Kleinstfluege den Ueberschuss. In Langlaeufen Fluege je Tag mitzaehlen.
- 2026-12-28 · dev · pitfall · Dringlichkeits-Abkuerzungen um Mindestladungen sind riskant, wenn die Ware Treibstoff ist; Fallback-Grund 'Schiff zu klein' muss pruefen, ob der Rat hilft.
- 2026-12-28 · qa · pitfall · Startgrenze = voller Laderaum ist bei Bruchvolumen (Nahrung 1,2; Kohle 1,8; Barren 1,5) unerreichbar; Kolonien im Nachbarsystem testen (grosse Tanks).
- 2026-12-28 · qa · fit · hard: drei Ablehnungen
- 2026-12-29 · dev · pitfall · Fixed supply thresholds (TANK_STOCK 200) deadlock once a trip needs more; a colony producing exactly its use stays below the need forever.
- 2026-12-29 · dev · pitfall · RoundTripPlanner::plan() costs about 23 ms with 13 planets; called every tick it took 65% of the runtime. Use FlightPlanner::flight() for estimates.
- 2026-12-29 · dev · pitfall · Since 357 a good without a deposit has a 0% bulk share at the target; tests need setBulkShares().
- 2026-12-29 · dev · aha · paratest distributes whole classes, so split long matrices by class.
- 2026-12-29 · dev · gap · Ticket did not say whether a daily rest below the start limit counts as reached.
- 2026-12-29 · dev · fit · hard: 25 merge conflicts, deadlock only visible in multi-day matrix runs
- 2026-12-29 · doc · pitfall · A new migration needs a row in reference/persistence.md besides the file lists in trade.md/governor.md; 349's row was missing.
- 2026-12-29 · doc · fit · right: proofread by grepping symbol names
- 2026-12-29 · tester · pitfall · Ship cargo of the task good that the source cannot take back bypasses the daily amount (GovernorTaskPlanner::largestFirst, unloadGoods).
- 2026-12-29 · tester · pitfall · iron_ore takes 2 m3; bulk goods fill a target only up to getStorageLimitQuantity, not getStorageCapacityQuantity.
- 2026-12-29 · tester · aha · TradeRouteLoadPlanner::plan() is testable without a database (in-memory planets, TradeRoute::createDaily); --log-junit=var/x.xml gives per-class timings.
- 2026-12-29 · tester · fit · hard: defect only shows across multi-step state
- 2026-12-29 · dev · pitfall · Capping what is loaded is not enough when cargo can stay on board; the daily limit must also apply at unload (TradeRoute deliverable).
- 2026-12-29 · qa · aha · Balance probes over many combinations can run in a scratch copy (docker compose run -v copy:/probe -w /probe) without touching the repo.
- 2026-12-29 · qa · pitfall · In GovernorTaskMatrixTestCase the amount is passed as '$good, self::PER_DAY'; a probe must replace that exact call or silently runs at 1000.
- 2026-12-29 · po · gap · Ticket set no runtime budget for the matrix AC; the suite grew from 5 to about 9 minutes.
- 2026-12-29 · qa · fit · hard: multi-day state

## Progress Log

- 2026-12-27 20:26 · created as Draft
- 2026-12-27 20:26 · Draft → Blocked
- 2026-12-28 00:00 · Aus 348-QA, zuerst beheben: PauseRouteCommand auf eine vom Gouverneur pausierte Route wirkt nicht (TradeRoute::pause), er setzt sie wieder fort; Spielerpause muss gewinnen, Test. Ausserdem Mangel-Arten im ExportPlanner testen (Raffinerie-Einsatz, Planet ohne Gouverneur, Heimat) und Forschung/Industrie-Multiplikator im Bedarf.
- 2026-12-28 00:00 · Blocked → Ready · 348 done
- 2026-12-28 00:00 · base e6cc7fd, branch wip/349
- 2026-12-28 00:00 · Ready → In Progress · delivery started
- 2026-12-28 00:36 · PO: Menge = was ankommt, je UTC-Tag; Route laeuft nach Abberufen weiter; akzeptiert.
- 2026-12-28 00:36 · In Progress → In QA
- 2026-12-28 00:40 · REJECTED by qa (1/2) · Aufgabe liefert mit groesseren Frachtern dauerhaft 0: Mindestladung groesser als an der Quelle moeglich
- 2026-12-28 00:40 · In QA → In Progress · rework loop 1/2
- 2026-12-28 00:58 · In Progress → In QA
- 2026-12-28 01:12 · REJECTED by qa (2/2) · Sauerstoff-Aufgabe an knappes Ziel: bis 48 Kleinstfluege je Tag verbrauchen den Ueberschuss, Menge bleibt dauerhaft darunter, falscher Grund
- 2026-12-28 01:12 · In QA → In Progress · rework loop 2/2
- 2026-12-28 01:26 · In Progress → In QA
- 2026-12-28 01:34 · REJECTED by qa (3/2) · Tank-Untergrenze: ins Nachbarsystem liefern kleine/mittlere Frachter Nahrung/Kohle dauerhaft 0, Startgrenze gleich Laderaum unerreichbar
- 2026-12-28 01:34 · In QA → Pending · rejection limit reached, needs a second refinement
- 2026-12-28 01:34 · PO: dritte Ablehnung, wip/349 bleibt ungemerged. Vorschlag naechster Versuch: Untergrenze in ganzen Einheiten/Losen rechnen oder DAILY_PER_TANK streichen und Dringlichkeit erst ab 10 % zaehlen lassen (einfacher); Matrix Ware x Schiff x Entfernung.
- 2026-12-28 09:18 · Pending → Ready · zweite Verfeinerung: Startregel aus 353
- 2026-12-28 09:18 · Ready → Blocked
- 2026-12-28 09:20 · Blocked → Ready · Reihenfolge
- 2026-12-28 09:20 · Ready → Blocked
- 2026-12-29 13:34 · Blocked → Ready · 353 und 358 done
- 2026-12-29 13:34 · base 9e67d61
- 2026-12-29 13:34 · Ready → In Progress · delivery started
- 2026-12-29 14:41 · dev done: wip/349 auf main, eigene Startgrenzen entfernt, Matrix Ware x Frachter x Schritte gruen; 2703 Tests
- 2026-12-29 14:42 · docs done: governor, persistence, trade, wiki
- 2026-12-29 15:13 · tests: AC1-7 gemappt, 2708 Tests, 1 Produktfehler (Fracht an Bord uebersteigt Tagesmenge), Suite 8:41
- 2026-12-29 15:24 · In Progress → In QA · rest-on-board fix, 2708 Tests gruen
- 2026-12-29 15:35 · In QA → In Acceptance · QA pass: 2708 tests, 43 JS
- 2026-12-29 15:35 · In Acceptance → Done · PO accepted
