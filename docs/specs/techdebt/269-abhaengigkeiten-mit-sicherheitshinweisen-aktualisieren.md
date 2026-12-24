---
title: "Abhängigkeiten mit Sicherheitshinweisen aktualisieren"
date: 2026-12-24
description: "composer meldet 81 Sicherheitshinweise in 17 Paketen."
---

# 269 — Abhängigkeiten mit Sicherheitshinweisen aktualisieren

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

<!-- fill: what changes and why, in two to four sentences -->

## Risk If Ignored

<!-- fill: what breaks or gets harder if this stays -->

## Refactor Strategy

<!-- fill: approach -->

## Decisions

<!-- fill: one ### per decision taken in refinement, with the rejected alternative and why -->

## Open Questions

<!-- fill: questions for the user; must be empty (or "None") before Ready -->

## Acceptance Criteria

<!-- fill: every AC measurable and testable; tag human-only checks with [manual] -->

- [ ] 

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

## Progress Log

- 2026-12-24 14:04 · created as Draft

- 2026-12-24 · 035: Composer blockiert symfony/http-client 7.3 wegen Sicherheitshinweisen (7.4.27 installiert); Symfony auf 7.4 heben.

- 2026-12-24 · QA 035: symfony/process 7.3.4 (jetzt Produktions-Abhängigkeit) hat einen offenen Hinweis.

- 2026-12-24 · 200: mit 7.4 das eigene CsrfTokens durch symfony/security-csrf ersetzen.
