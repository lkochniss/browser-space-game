---
title: "035 — Frontend-Stack — Tailwind + Stimulus + AssetMapper"
date: 2026-12-24
description: "Frontend-Stack: AssetMapper und Tailwind, Stimulus vorbereitet"
---

# T-035: Frontend-Stack — Tailwind + Stimulus + AssetMapper

- **Type**: Feature
- **Epic**: Web Layer & Auth
- **Domain**: User
- **Blocked By**: 034
- **FX**: No
- **MIG**: No

## Summary

Frontend-Stack: AssetMapper und Tailwind, Stimulus vorbereitet.

## Context

Vorschlag: AssetMapper und Importmap ohne Node, Tailwind über `symfonycasts/tailwind-bundle`, Stimulus installiert, aber erst bei Bedarf genutzt. Regeln: [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

Vorschläge stehen im Context und in den Fragen, entschieden wird im Refinement.

## Open Questions

- Tailwind oder schlichtes CSS? Empfehlung: Tailwind.

## Acceptance Criteria

- [ ] Die Startseite lädt ein gebautes Stylesheet (Test)
- [ ] Ein Befehl im Handbuch baut die Assets; die Tests laufen auf frischem Klon ohne Handarbeit
- [ ] Eine leere `assets/controllers/`-Struktur ist eingebunden

## Status

`Draft`

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
