---
title: "Konsole wendet gewaehlte Hilfslabore nie an"
date: 2026-12-28
description: "setValidator ersetzt die Mehrfachauswahl-Pruefung, die Antwort bleibt ein String und is_array() ist falsch (InteractiveDemoCommand ~2000; aus 343-QA, gelesen, nicht ausgefuehrt)."
---

# 356 — Konsole wendet gewaehlte Hilfslabore nie an

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die in der Konsole gewählten Hilfslabore werden bei der Forschung angewendet.

## Repro Steps

Konsole: Forschung starten, Hilfslabore wählen.

## Expected vs Actual

Erwartet: Forschung nutzt die Labore. Tatsächlich: werden still verworfen.

## Root Cause

Eigener Validator ersetzt den der Mehrfachauswahl; die Antwort bleibt ein String.

## Decisions

### 2026-12-28 · Verhalten wie im Web
(PO)

### Dev-Modell
sonnet.

## Open Questions

None

## Acceptance Criteria

- [ ] Zuerst ein Test, der ohne die Änderung fehlschlägt (oder belegt, dass der Fall nicht eintreten kann).
- [ ] gewählten Labore werden übernommen; leere Auswahl bleibt möglich (Test).
- [ ] Volle Suite grün; Referenz beschreibt den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Weitere Umbauten | nicht Teil |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Zwei Labore.

## Status

`In QA`

## Learnings

- 2026-12-28 · dev · pitfall · setValidator auf ChoiceQuestion ersetzt das Mehrfachauswahl-Parsing; fuer optionale Mehrfachauswahl 'keine' als Default wie chooseEscorts.
- 2026-12-28 · dev · fit · right: klein

## Progress Log

- 2026-12-28 03:18 · created as Draft
- 2026-12-28 03:18 · Draft → Ready · small clear bug
- 2026-12-28 03:18 · base 53b97fa, branch wip/355, zusammen
- 2026-12-28 03:18 · Ready → In Progress
- 2026-12-28 03:40 · In Progress → In QA
