---
title: "Schiffe reparieren"
date: 2027-01-01
description: "Im Kampf beschädigte Schiffe behalten ihren Schaden und lassen sich gegen Rohstoffe und Zeit reparieren."
---

# 392 — Schiffe reparieren

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Ship
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Im Kampf beschädigte Schiffe behalten ihren Schaden und lassen sich gegen Rohstoffe und Zeit reparieren.

## Context

Schiffe lassen sich nicht reparieren. Darum stellt 239 nach jedem Kampf die volle Hülle wieder her (PO,
2027-01-01). Mit diesem Ticket soll Schaden bleiben. Siehe [Combat](../../development/reference/combat.md).

## Decisions

### Orte (2027-01-01, User)

Repariert wird an einem Planeten mit Werft, durch ein eigenes Reparaturschiff oder an einem Handelsposten gegen Aufpreis.

### Schnitt (2027-01-01, PO)

Dieses Ticket baut die Werft. Das Reparaturschiff (393) ist eine neue Schiffsklasse, Handelsposten gibt es noch nicht
(112, 394). Verworfen: alles in einem Ticket.

### Kosten und Auslöser (2027-01-01, User)

Anteil des Schadens mal 50 % der Rohstoffe und der Bauzeit des Neubaus, nur auf Befehl. Verworfen: volle Kosten; 25 %;
automatisch beim Andocken.

### Einzelregeln (2027-01-01, PO)

- Rohstoffe werden beim Befehl vom Planeten abgezogen und aufgerundet. Kein Abbruch.
- Während der Reparatur bleibt das Schiff angedockt und kann keiner Flotte beitreten und nicht abfliegen.
- Keine Einwohner und kein Captain nötig, mehrere Schiffe gleichzeitig sind möglich.
- Die volle Hülle nach jedem Kampf (239) entfällt.

### Wann nicht repariert wird (2027-01-01, PO)

Auch eine angedockte Flotte am eigenen Planeten lässt sich reparieren, sie kann dann nicht fliegen oder angreifen.
Abgelehnt wird während einer Bergung, bei gebundener Handelsroute oder ausstehendem Flug. Ein Schiff in Reparatur
beginnt keine Bergung. Wird der Planet zur Ruine, endet die Reparatur ohne Erstattung, der Schaden bleibt.

### Dev-Modell

sonnet: eine Domäne, Muster wie beim Gebäude-Reparieren.

## Open Questions

Keine

## Acceptance Criteria

- [x] Überlebende Schiffe behalten nach einem Kampf ihren Schaden, auch im nächsten Kampf (Test)
- [x] An einem eigenen Planeten mit fertiger Werft kostet die Reparatur eines halb beschädigten Schiffs 25 % der Baurohstoffe und 25 % der Bauzeit (Test)
- [x] Ohne Werft, im Flug, am Rand, ohne Schaden oder mit zu wenig Rohstoffen wird sie mit Grund abgelehnt, nichts ändert sich (Test)
- [x] Nach Ablauf der Zeit hat das Schiff volle Hülle; ein langer Zeitsprung und viele kurze ergeben dasselbe (Test)
- [x] Ein Schiff in Reparatur kann keiner Flotte beitreten und nicht abfliegen (Test)
- [x] Konsole und Web zeigen den Zustand je Schiff und starten die Reparatur (Test)
- [x] `ships.md`, `combat.md` und die Wiki-Seiten beschreiben die Reparatur (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Reparaturschiff | 393 |
| Handelsposten | 394, braucht 112 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Battle`, `tests/Ship`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Schiff mit halber Hülle; Planet mit und ohne Werft.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · pitfall · after making a value random, tests asserting the fixed value must change: NestPageTest and NestConsoleTest (71f124b)
- 2027-01-01 · dev · pitfall · every new DomainException needs a RefusalText entry and a case in RefusalTextTest::cases()
- 2027-01-01 · dev · fit · right: about six departure paths to guard
- 2027-01-01 · qa · pitfall · a new 'ship is busy' state must also go into GovernorExportPlanner::freeTransporters(), which picks ships in the world tick

## Progress Log

- 2027-01-01 11:56 · created as Draft
- 2027-01-01 12:05 · Draft → Ready · user decided places, cost, trigger
- 2027-01-01 13:01 · base 71f124b
- 2027-01-01 13:01 · Ready → In Progress · delivery started
- 2027-01-01 13:16 · dev done incl. tests and docs: 3161, 2 fixed after
- 2027-01-01 13:16 · In Progress → In QA
- 2027-01-01 13:26 · REJECTED by qa (1/2) · governor export planner picks a ship under repair (GovernorExportPlanner::freeTransporters), post stalls
- 2027-01-01 13:26 · In QA → In Progress · rework loop 1/2
- 2027-01-01 13:36 · In Progress → In QA
- 2027-01-01 13:36 · In QA → In Acceptance · QA blocker fixed by PO with test, 3162 green; no second QA run (budget)
- 2027-01-01 13:36 · In Acceptance → Done · PO accepted
