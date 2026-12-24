---
title: "Eine gemeinsame Welt mit Seed"
date: 2026-12-24
description: "Galaxie-Erzeugung aus ClaimStartPlanet lösen; die Welt entsteht einmal aus einem Seed, Spieler bekommen darin einen Startplaneten"
---

# 215 — Eine gemeinsame Welt mit Seed

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Architecture
- **Domain**: SolarSystem
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Galaxie-Erzeugung aus ClaimStartPlanet lösen; die Welt entsteht einmal aus einem Seed, Spieler bekommen darin einen Startplaneten.

## Context

Jeder Start-Claim erzeugt eigene fünf Systeme (`ClaimStartPlanetCommandService`, Zeilen 97–122). Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 5.

## Decisions

### 2026-12-24 · Eine gemeinsame Welt

Alle Spieler teilen eine Welt, erzeugt aus einem Welt-Seed. Verworfen: eine eigene Galaxie je Spieler. (User)

## Open Questions

Keine.

## Acceptance Criteria

- [ ] Welt anlegen und Startplanet beanspruchen sind getrennte Commands
- [ ] Gleicher Seed ergibt dieselbe Welt (Test)
- [ ] Zwei Spieler liegen in derselben Welt auf verschiedenen Planeten (Test)
- [ ] Demo-Bootstrap funktioniert weiter (Test)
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
