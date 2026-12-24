---
title: "Große Sprünge am Anfang: Tempo, Fördertechnik, Tankgröße"
date: 2026-12-24
description: "Erste Forschungsstufen sollen spürbar helfen und dann abflachen; Bergbau hat keine Forschung und der Tank passt nicht zur Sprungweite."
---

# 301 — Große Sprünge am Anfang: Tempo, Fördertechnik, Tankgröße

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Erste Forschungsstufen sollen spürbar helfen und dann abflachen; Bergbau hat keine Forschung und der Tank passt nicht zur Sprungweite.

## Context

Vergleich gegen den Spiellauf vor dieser Änderung. Löst auch 299.

## Decisions

### 2026-12-24 · Grundregel

Am Anfang große Sprünge, danach flacher; große Sprünge nur durch neue Technik oder neue Rohstoffe. Umsetzung erst nach dem laufenden Spiellauf. (User)

## Open Questions

Keine

## Acceptance Criteria

- [x] Tempo der Antriebseffizienz: plus 100 % mal L / (L + 4), Stufe 1 = 20 % (Test); Verbrauch unverändert
- [x] Neue unendliche Forschung Fördertechnik ab Grundlagen-Bergbau: Abbau plus 200 % mal L / (L + 4), Stufe 1 = 40 %, Kosten mal 1,6 je Stufe (Test)
- [x] Tank wächst mit dem besten Sternenantrieb: Warp mal 1,5, Sprungantrieb mal 3 (Test je Schiffstyp)
- [x] Vergleichslauf vor und nach der Änderung steht in docs/development/playthroughs.md
- [x] ADR, Wiki-Notiz und technische Referenzseite beschreiben die Regel

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Bergbau-Boni werden nach allen Faktoren auf ganze Einheiten gekürzt; kleine Prozente verschwinden bei seltenen Erzen. Gegen die Lagergrenze prüfen.

## Progress Log

- 2026-12-24 19:24 · created as Draft
- 2026-12-24 19:24 · Draft → Ready · user agreed; start after the running playthrough
- 2026-12-24 20:05 · base 5ed9eee
- 2026-12-24 20:05 · Ready → In Progress · baseline run done
- 2026-12-24 20:14 · In Progress → In QA · dev done, 1314 green
- 2026-12-24 20:48 · In QA → In Acceptance
- 2026-12-24 20:48 · In Acceptance → Done
