---
title: "Prüfung auf Ressourcen-Schleifen"
date: 2026-12-24
description: "Jede Folge aus Bauen, Abbrechen, Reparieren, Recyceln, Laden und Auflösen darf nichts erzeugen"
---

# 221 — Prüfung auf Ressourcen-Schleifen

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Game Integrity
- **Domain**: Resource
- **Blocked By**: 220
- **Dev Model**: sonnet

## Summary

Jede Folge aus Bauen, Abbrechen, Reparieren, Recyceln, Laden und Auflösen darf nichts erzeugen.

## Context

Beispiele E1, E2, E6 im [Architektur-Review](../../development/architecture-review-2026-12-24.md).

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Für jedes Paar aus Aktion und Gegenaktion: danach nicht mehr Rohstoffe, Bevölkerung oder Level als vorher (Test)
- [ ] Recycling-Erwartungswert eines zerstörten Schiffs liegt unter seinen Baukosten (Test)
- [ ] Jede neue Mechanik mit Erstattung ergänzt diese Tests (im Handbuch festgehalten)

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
