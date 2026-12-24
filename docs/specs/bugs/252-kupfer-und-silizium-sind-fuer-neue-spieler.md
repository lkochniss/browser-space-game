---
title: "Kupfer und Silizium sind für neue Spieler nicht beschaffbar"
date: 2026-12-24
description: "Nach dem ersten Labor hängt ein neuer Spieler fest: höhere Labore und advanced_mining brauchen Kupfer und Silizium."
---

# 252 — Kupfer und Silizium sind für neue Spieler nicht beschaffbar

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der Startplanet hat nur Eisen und Kohle. Höhere Labore, `advanced_mining` und damit Silizium, Aluminium und Titan sind unerreichbar.

## Repro Steps

1. Start ohne Demo-Buff, erstes Labor bauen.
2. Labor ausbauen oder `advanced_mining` forschen: Kupfer fehlt und ist nicht beschaffbar.

## Expected vs Actual

Erwartet: ein Weg zu Kupfer und Silizium. Tatsächlich: keiner.

## Root Cause

Kein Kupfer- und Silizium-Vorkommen am Start; die Kupfermine verlangt `basic_mining`.

## Decisions

### 2026-12-24 · Kleines Vorkommen am Start

Der Startplanet bekommt wenig Kupfer und Silizium; für mehr muss man expandieren. Verworfen: nur durch Expansion; Entscheidung vertagen. (User)

### 2026-12-24 · Auch Eisen und Kohle erhöht

Start-Vorkommen Eisen 2400 und Kohle 600, sonst reicht das Material nicht bis Labor Stufe 2. Verworfen: Kosten senken. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Der Startplanet hat je ein kleines Kupfer- und Silizium-Vorkommen samt Bestandszeile (Test)
- [x] Vom Start ohne Demo-Guthaben aus lässt sich mit Spielaktionen das Labor auf Stufe 2 bringen und `advanced_mining` erforschen (Test, schlägt ohne Fix fehl)
- [x] Jede dafür nötige Mine ist über Forschung oder frei baubar und bricht keinen Tick ab (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben die Vorkommen

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Frischer Claim ohne Demo-Buff.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Vor Ready die ganze Kostenkette gegen die Vorkommen rechnen: für Labor 2 reichten auch Eisen und Kohle nicht.
- 2026-12-24 · dev · gap · Sackgassen: volles Lager verdrängt Wasser/Nahrung, Ausbau des einzigen Versorgers tötet, kein Abriss, Expansion vom Start unmöglich (219).
- 2026-12-24 · dev · fit · hard: Balancing und Sackgassen über Tick, Lager, Bevölkerung
- 2026-12-24 · po · pitfall · Mergekonflikt zwischen parallelen Tickets in StartPlanetPlayableTest: doppelte Helfer und addResource auf nun vorhandene Zeilen.
- 2026-12-24 · tester · pitfall · Das Demo-Guthaben füllt das Lager, ein Tick fördert dann nichts: Bestände vor Produktionsprüfungen senken.
- 2026-12-24 · tester · fit · easy: Kettentests lagen vor
- 2026-12-24 · qa · fit · hard: Balancing über Tick, Lager, Bevölkerung

## Progress Log

- 2026-12-24 11:24 · created as Draft
- 2026-12-24 11:24 · Draft → Ready · user: small deposits at start
- 2026-12-24 11:24 · base 9cb57a0, dev in worktree
- 2026-12-24 11:24 · Ready → In Progress · delivery started
- 2026-12-24 11:56 · dev done: copper and silicon deposits, iron 2400 and coal 600 (user ok)
- 2026-12-24 11:58 · In Progress → In QA
- 2026-12-24 11:59 · In QA → In Acceptance · QA pass: 830 tests
- 2026-12-24 11:59 · In Acceptance → Done
