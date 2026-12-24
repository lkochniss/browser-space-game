---
title: "Spielstart ohne Demo-Guthaben ist unspielbar"
date: 2026-12-24
description: "B1: kein Strom, keine Kohle, kein Eisen; die Bevölkerung stirbt nach wenigen Ticks"
---

# 222 — Spielstart ohne Demo-Guthaben ist unspielbar

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Player
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

B1: kein Strom, keine Kohle, kein Eisen; die Bevölkerung stirbt nach wenigen Ticks.

## Context

Nachgestellt: Claim ohne Demo-Buff, 50 Ticks später Bevölkerung 0 und Eisen 0. Strom 0 von 4, weil nur HUB Strom erzeugt; HUB kostet Eisen und Kohle. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

### 2026-12-24 · Startausstattung

Ein fertiger HUB, ein kleines Kohlevorkommen und Startbestand für die drei Versorgungsgebäude; danach baut der Spieler selbst. Verworfen: fertige Grundbasis; nur Rohstoffe. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: nach Claim und 100 Ticks ist Eisen 0
- [x] Nach dem Claim kann ein Spieler ohne Zusatzguthaben die ersten Gebäude bauen und überlebt 100 Ticks mit den nötigen Bauaktionen (Test)
- [x] Volle Testsuite grün
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Forschung war ohne Demo-Buff unerreichbar (T-251); ResourceProductionProcessor braucht zu jedem Vorkommen eine Bestandszeile.
- 2026-12-24 · tester · pitfall · HUB ist nicht unique: ein zweiter Start-HUB fällt nur durch eine Anzahl-Prüfung auf.
- 2026-12-24 · tester · fit · right: trennscharfe Fixtures
- 2026-12-24 · qa · pitfall · Zahlen für die Doku per Tick-Schleife messen: der Startvorrat reicht 12 Ticks, nicht 20, weil das Wachstum den Verbrauch erhöht.
- 2026-12-24 · qa · fit · right: Sackgassen per Simulation

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:58 · Draft → Ready · refined with user: integrity rules
- 2026-12-24 11:23 · base 67e22af
- 2026-12-24 11:23 · Ready → In Progress · delivery started (dev done in worktree)
- 2026-12-24 11:23 · dev done: start HUB, coal deposit and iron stock
- 2026-12-24 11:24 · In Progress → In QA
- 2026-12-24 11:27 · In QA → In Acceptance · QA pass: 820 tests; docs figure fixed by PO, long-term supply in 219
- 2026-12-24 11:27 · In Acceptance → Done
