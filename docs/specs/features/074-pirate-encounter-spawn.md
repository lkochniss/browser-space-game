---
title: "074 — Pirat-Encounter-Spawn"
date: 2026-12-24
description: "Feste Piratennester, die man mit Kampfflotten angreift; ein Sieg hinterlässt ein Trümmerfeld."
---

# 074 — Piratennester als Ziele

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: NPC Factions
- **Domain**: Faction
- **Blocked By**: 239
- **Dev Model**: opus

## Summary

Feste Piratennester in einigen Systemen. Man greift sie mit einer Kampfflotte in Konsole oder Web an; ein Sieg
hinterlässt ein Trümmerfeld, das ein Bergungsschiff abräumt.

## Context

[Combat](../../development/reference/combat.md), [Fleets](../../development/reference/fleets.md),
[Ships](../../development/reference/ships.md), [Factions](../../development/reference/factions.md). Bisher löst nur ein
Test einen Kampf aus. Im Web lassen sich Schiffe bauen und Flotten fliegen, Captains nur in der Konsole ausbilden.

## Decisions

### 2026-12-31 · Angriffe nur draußen

NPCs greifen von sich aus nur in Außenclustern an. In Startclustern greift nur der Spieler an. Starke Gegner draußen,
daheim nur schwache. (User)

### 2027-01-01 · Feste Nester (User)

Nester stehen von Anfang an in bestimmten Systemen und kommen nach einigen Tagen wieder. Verworfen: Zufallsflotten je
Tick.

### 2027-01-01 · Beute (User)

Am Ort entsteht ein Trümmerfeld mit Rohstoffen. Verworfen: Gutschrift direkt ins Lager.

### 2027-01-01 · Umfang (User)

Kampf und Piratennester in Konsole und Web. NPC-Angriffe, Stationen und Planeten später. Ersetzt die früheren Kriterien
(Zufallsspawn, Reputation, Loot-Tabelle).

### 2027-01-01 · Werte (PO)

- Ein Nest ist ein eigener POI mit Hülle und Schaden, ohne NPC-Schiffe.
- Schwaches Nest: 1500 Hülle, 60 Schaden, Feld mit 300 Eisenbarren und 100 Stahl. Eine Fregatte Mk I gewinnt.
  Je eines im Heimatsystem und in einem anderen System des Startclusters.
- Starkes Nest: 12000 Hülle, 800 Schaden, Feld mit 3000 Eisenbarren und 1500 Stahl. Je eines pro System der Außencluster.
- Nach dem Sieg kehrt das Nest 3 bis 5 Tage Spielzeit später mit voller Hülle zurück. Bei Niederlage oder Unentschieden hat es
  beim nächsten Angriff wieder volle Hülle.
- Ein Angriff braucht eine angedockte Flotte oder eine am Rand desselben Systems und wirkt sofort.
- Vorhandene Spielstände bekommen die Nester beim Laden.

### Rückkehr (2027-01-01, User)

Ein besiegtes Nest kehrt nach 3 bis 5 Tagen Spielzeit zurück, je Sieg neu gewürfelt. Verworfen: fest 3 Tage.

### Fregatte Mk I (2027-01-01, PO)

Kriegsschiffe ließen sich bisher weder in Konsole noch im Web bauen. Dieses Ticket bietet genau die Fregatte Mk I an,
sonst wäre kein Nest angreifbar. Größere Klassen nicht.

### Dev-Modell

opus: neuer POI mit Migration und Nachrüsten alter Spielstände, Kampf, Bergung, Konsole und Web.

### Dev-Hinweise

- `DemoSession::addMissingBuildQueue` zeigt, wie alte Demo-Spielstände nachgerüstet werden.
- `DebrisField` nimmt heute nur `DEBRIS_*`, `StartSalvageCommandService` nur `SalvageableField`; das Nestfeld muss mit dem Bergungsschiff abbaubar sein.
- Geänderte Auswahltexte lassen Konsolentests endlos laufen: `tests/Demo/Command` einzeln ausführen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Eine neue Galaxie hat die Nester wie unter "Werte": 2 schwache im Startcluster, davon 1 im Heimatsystem, je 1 starkes pro Außenclustersystem (Test)
- [x] Ein vorhandener Spielstand bekommt sie beim Laden genau einmal (Test)
- [x] Eine Fregatte Mk I ohne Captain-Bonus besiegt ein schwaches Nest und überlebt; dieselbe Fregatte verliert gegen ein starkes (Test)
- [x] Nach dem Sieg ist das Nest 3 bis 5 Tage lang nicht angreifbar und steht dann wieder mit voller Hülle da (Test)
- [x] Der Sieg hinterlässt ein Feld mit den genannten Mengen, das ein Bergungsschiff abbauen kann (Test)
- [x] Ein Angriff ohne Flotte im System, aus dem Flug oder ohne Kampfschiff wird mit Grund abgelehnt, nichts ändert sich (Test)
- [x] Konsole und Web zeigen Nester erkundeter Systeme mit Stärke und Stand, bieten den Angriff an und melden Ausgang, verlorene Schiffe und das Schicksal des Captains (Test)
- [x] Im Web lässt sich ein Captain ausbilden, sodass der Weg zur ersten Fregatte ohne Konsole geht (Test)
- [x] `combat.md`, `poi.md`, `demo.md` und die Wiki-Seite zum Kampf beschreiben die Nester (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Angriffe durch NPCs | später |
| Piratenstationen und -planeten | 175, 176, 374 |
| Reputation, Loot-Tabellen | 080 |
| Handelsrouten, Skillpunkte in der Konsole | 208 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Alter Spielstand ohne Nester; Flotte am Rand eines anderen Systems.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · gap · ticket assumed warships could be built in web/console; only tests could (FleetController never passed a ShipClass). Verify player paths before writing ACs
- 2027-01-01 · dev · pitfall · a new ship option breaks count asserts in FleetPageTest and RefusalPagesTest; a new menu entry needs a case in GermanConsoleTest::MENU
- 2027-01-01 · dev · aha · tests/Battle/NestWorld.php provides fleets and nests for later battle tickets
- 2027-01-01 · dev · fit · right: many places, wrong premise about ship building
- 2027-01-01 · qa · pitfall · app:world:advance does not run the demo save upgrade; test upgrades by mounting a scratch dir over /var/www/html/var (copy var/tailwind too)

## Progress Log

- 2026-12-24 · created as Draft
- 2027-01-01 11:54 · Draft → Blocked · waits for battle fixes
- 2027-01-01 12:07 · Blocked → Ready · 239 done
- 2027-01-01 12:07 · base 1e9cd95
- 2027-01-01 12:07 · Ready → In Progress · delivery started
- 2027-01-01 12:27 · dev done incl. tests and docs: 3152, 2 count asserts fixed after
- 2027-01-01 12:27 · In Progress → In QA
- 2027-01-01 12:37 · In QA → In Acceptance · QA pass 3152
- 2027-01-01 12:37 · In Acceptance → Done · PO accepted
