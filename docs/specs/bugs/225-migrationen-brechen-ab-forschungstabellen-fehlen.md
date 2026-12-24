---
title: "Migrationen brechen ab, Forschungstabellen fehlen"
date: 2026-12-24
description: "Keine Migration legt active_research und player_research an"
---

# 225 — Migrationen brechen ab, Forschungstabellen fehlen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: Game Integrity
- **Domain**: Research
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Keine Migration legt active_research und player_research an.

## Context

Nachgestellt mit SQLite: `Version20260622000001` findet `active_research` nicht. Tests nutzen `SchemaTool` und merken es nicht. Quelle: [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Regressionstest, der ohne Fix fehlschlägt: `doctrine:migrations:migrate` auf leerer Datenbank schlägt fehl
- [ ] Migrationen laufen auf leerer SQLite- und MySQL-Datenbank durch, `doctrine:schema:validate` ist danach synchron (Test für SQLite, MySQL-Lauf dokumentiert)
- [ ] Volle Testsuite grün
- [ ] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das geänderte Verhalten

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

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
