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
- **Dev Model**: sonnet
- **FX**: No
- **MIG**: No

## Summary

Frontend-Stack: AssetMapper und Tailwind, Stimulus vorbereitet.

## Context

Vorschlag: AssetMapper und Importmap ohne Node, Tailwind über `symfonycasts/tailwind-bundle`, Stimulus installiert, aber erst bei Bedarf genutzt. Regeln: [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

### 2026-12-24 · Optik

Dunkles, schlichtes Weltraum-Layout mit Tailwind, Karten und Tabellen, Deutsch, auf dem Handy nutzbar. Verworfen: Konsolen-Optik; ungestaltet. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Die Startseite lädt ein gebautes Stylesheet (Test)
- [x] Ein Befehl im Handbuch baut die Assets; die Tests laufen auf frischem Klon ohne Handarbeit
- [x] Eine leere `assets/controllers/`-Struktur ist eingebunden

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · php -S braucht public/index.php als Router, sonst 404 für /assets; Tailwind scannt nur templates/ und assets/controllers/.
- 2026-12-24 · dev · fit · right: Sparmodus
- 2026-12-24 · qa · fit · right: Standard-Stack

## Progress Log

- 2026-12-24 09:30 · für die erste Web-Demo überarbeitet
- 2026-12-24 10:57 · Draft → Blocked
- 2026-12-24 16:35 · Blocked → Ready · blockers done
- 2026-12-24 16:37 · base abdcd97
- 2026-12-24 16:37 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:42 · In Progress → In QA · dev done, 1165 green
- 2026-12-24 16:44 · In QA → In Acceptance · QA pass: 1165 tests
- 2026-12-24 16:44 · In Acceptance → Done
