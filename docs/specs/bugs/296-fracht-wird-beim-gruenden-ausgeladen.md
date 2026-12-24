---
title: "Fracht wird beim Gründen ausgeladen"
date: 2026-12-24
description: "Was ein Kolonieschiff zusätzlich geladen hat, geht beim Gründen der Kolonie verloren."
---

# 296 — Fracht wird beim Gründen ausgeladen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Was ein Kolonieschiff zusätzlich geladen hat, geht beim Gründen der Kolonie verloren.

## Repro Steps

<!-- fill: numbered steps -->

## Expected vs Actual

<!-- fill: expected / actual -->

## Root Cause

<!-- fill: known cause, or "Unknown — part of the work" -->

## Decisions

### 2026-12-24 · Ausladen

Bei der Gründung wird die Fracht in den Bestand der Kolonie gebucht; was die Lagergrenze überschreitet, verfällt mit Hinweis wie beim Abriss. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [ ] Fracht des Kolonieschiffs liegt nach der Gründung in der Kolonie, Überschuss wird genannt (Test)
- [ ] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

<!-- fill: "None", or which [manual] ACs block this ticket, or which checks moved to the collected manual-run ticket NNN -->

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

<!-- fill: "None" or the data that makes the tests prove something -->

## Status

`In QA`

## Progress Log

- 2026-12-24 18:43 · created as Draft
- 2026-12-24 18:43 · Draft → Ready · from dev and QA of 294
- 2026-12-24 18:43 · base 76f6e70
- 2026-12-24 18:43 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:53 · In Progress → In QA · dev done, 1276 green
