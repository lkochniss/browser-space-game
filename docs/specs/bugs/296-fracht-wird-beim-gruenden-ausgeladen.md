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

Entfällt.

## Expected vs Actual

Entfällt.

## Root Cause

Entfällt.

## Decisions

### 2026-12-24 · Ausladen

Bei der Gründung wird die Fracht in den Bestand der Kolonie gebucht; was die Lagergrenze überschreitet, verfällt mit Hinweis wie beim Abriss. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [x] Fracht des Kolonieschiffs liegt nach der Gründung in der Kolonie, Überschuss wird genannt (Test)
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

Entfällt.

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Entfällt.

## Status

`Done`

## Progress Log

- 2026-12-24 18:43 · created as Draft
- 2026-12-24 18:43 · Draft → Ready · from dev and QA of 294
- 2026-12-24 18:43 · base 76f6e70
- 2026-12-24 18:43 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:53 · In Progress → In QA · dev done, 1276 green
- 2026-12-24 18:55 · In QA → In Acceptance
- 2026-12-24 18:55 · In Acceptance → Done
