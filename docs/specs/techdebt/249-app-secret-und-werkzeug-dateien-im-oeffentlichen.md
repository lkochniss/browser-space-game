---
title: "APP_SECRET und Werkzeug-Dateien im öffentlichen Repo"
date: 2026-12-24
description: ".env.dev enthält ein APP_SECRET; .idea und der Obsidian-Arbeitsbereich sind eingecheckt"
---

# 249 — APP_SECRET und Werkzeug-Dateien im öffentlichen Repo

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Tech-Debt & Cleanup
- **Domain**: Common
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

.env.dev enthält ein APP_SECRET; .idea und der Obsidian-Arbeitsbereich sind eingecheckt.

## Context

Das Repo ist öffentlich. Der Wert ist nur für Entwicklung, steht aber in der Historie.

## Decisions

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Kein Secret-Wert in eingecheckten `.env*`-Dateien der dev-Umgebung, lokaler Wert kommt aus `.env.local`
- [ ] Der alte Wert wird nirgends weiter verwendet
- [ ] `.idea/` und `docs/wiki/.obsidian/workspace.json` sind ignoriert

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
