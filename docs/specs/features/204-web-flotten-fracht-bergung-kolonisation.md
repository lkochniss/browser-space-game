---
title: "Web: Bergung starten und stoppen"
date: 2026-12-24
description: "Bergungsschiffe auf der Flotten-Seite starten und stoppen; die Galaxie zeigt Felder mit Inhalt."
---

# 204 — Web: Bergung starten und stoppen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Fleet
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Bergung geht nur in der Konsole. Flotten, Fracht und Kolonisation aus dem urspruenglichen Ticket sind im Web schon da.

## Context

Konsole: `InteractiveDemoCommand::startSalvage()`. Commands `StartSalvageCommand`, `StopSalvageCommand`. Flotten-Seite:
`templates/fleet/_ship.html.twig`.

## Decisions

### Start beim Schiff (2026-12-31, User)

Auf der Flotten-Seite am Bergungsschiff Feld und Rohstoff waehlen, Stand sehen, stoppen (verworfen: beim Feld). Die Galaxie
zeigt je erkundetem System die bergbaren Felder mit Inhalt.

### Gleiche Regeln wie die Konsole (2026-12-31, PO)

Dieselben Commands und Ablehnungen (`RefusalText`), keine Regel im Controller.

## Open Questions

None

## Acceptance Criteria

- [x] Ein fertiges Bergungsschiff an einem Planeten bietet die Felder des Systems mit Rohstoffen an; Start legt die Bergung an.
- [x] Ein bergendes Schiff zeigt Feld und Rohstoff und laesst sich stoppen.
- [x] Ohne Feld oder mit vollem Laderaum steht der deutsche Grund da, ohne Zustandsaenderung.
- [x] Die Galaxie zeigt Felder mit Inhalt nur fuer erkundete Systeme.
- [x] Start und Stopp pruefen Besitz und CSRF-Token.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Bergungsregeln aendern | nur Oberflaeche |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Controller/` | je AC |

## Fixtures Needed

System mit Asteroidenfeld, ein unerkundetes System mit Feld, ein fremdes Schiff.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · gap · An AC assumed a full-hold refusal for salvage that did not exist; verify refusals in code before writing the AC.
- 2026-12-31 · dev · fit · right: many places, no open design problem
- 2026-12-31 · tester · pitfall · The demo galaxy puts random fields in the home system; salvage tests need their own SolarSystem with an own planet.
- 2026-12-31 · tester · fit · right: existing patterns
- 2026-12-31 · qa · fit · right: existing patterns

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 19:48 · Draft → Ready · auf den Rest zugeschnitten, mit dem User verfeinert
- 2026-12-31 20:32 · base 12ee095
- 2026-12-31 20:32 · Ready → In Progress · delivery started
- 2026-12-31 21:01 · dev done; Full-Hold-Ablehnung bei Bergung ergaenzt (AC 204-3, PO ok)
- 2026-12-31 21:13 · In Progress → In QA
- 2026-12-31 21:16 · In QA → In Acceptance · QA pass, 3094 Tests, 43 JS
- 2026-12-31 21:16 · In Acceptance → Done
