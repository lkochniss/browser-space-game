---
title: "Web bietet wirkungslose Bauten ohne Warnung an"
date: 2026-12-28
description: "Harz- und Tritiummine ohne Vorkommen, Tempel ohne Wirkung, Sondenlabor, Recycling, Bergungsschiff, 10 von 28 Forschungen ohne Nutzen; Gebaeude ohne Beschreibung (Nachtlauf M1, M2)."
---

# 362 — Web bietet wirkungslose Bauten ohne Warnung an

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Building
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Konsole und Web bieten nichts mehr an, was keine Wirkung hat, und jedes Gebäude sagt, was es bringt.

## Repro Steps

1. Auf einem Planeten ohne Harz- oder Tritiumvorkommen die Mine bauen.
2. Einen Tempel bauen.

## Expected vs Actual

Erwartet: Ablehnung mit Grund. Tatsächlich: Der Bau geht und bringt nichts.

## Root Cause

Unknown — part of the work

## Decisions

### Minen, Tempel, Texte (2027-01-01, User)

Harz- und Tritiummine ohne Vorkommen werden gesperrt und bleiben mit Grund sichtbar (verworfen: ausblenden). Der Tempel
ist gesperrt, bis er eine Wirkung hat (399; verworfen: jetzt eine Wirkung). Jedes Gebäude bekommt einen Satz zur
Wirkung in Konsole und Web.

### Rest (2027-01-01, PO)

Die Mk-Forschungen bekommen ihren Nutzen durch 398, Bergungsschiff und Recycling durch 396 und 397. Hat das Sondenlabor
oder ein anderes Gebäude ebenfalls keine Wirkung, wird es wie der Tempel gesperrt und im Bericht genannt. Vorhandene
Gebäude bleiben stehen und lassen sich abreißen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Ohne Vorkommen werden Harz- und Tritiummine mit dem Grund "kein Vorkommen" abgelehnt, in Konsole und Web, auch aus der Bauschlange und durch den Gouverneur (Test)
- [x] Der Tempel wird mit Grund abgelehnt und nicht ausgebaut; vorhandene lassen sich abreißen (Test)
- [x] Jeder Gebäudetyp hat einen Beschreibungssatz, Konsole und Web zeigen ihn; ein neuer Typ ohne Satz lässt den Test fehlschlagen (Test)
- [x] `buildings.md` und die Wiki-Seite Gebäude beschreiben die Sperren (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Building`, `tests/Controller`, `tests/Demo/Command` | Kriterien oben |

## Fixtures Needed

Planet mit und ohne Vorkommen; Spielstand mit Tempel.

## Status

`Done`

## Learnings

- 2027-01-01 · dev · aha · rules in assertBuildable/assertUpgradable cover web, console and governor; only the console build menu builds its own labels
- 2027-01-01 · dev · fit · right: few places

## Progress Log

- 2026-12-28 04:07 · created as Draft
- 2026-12-28 11:42 · Doku-Durchsicht 2026-12-28, weitere wirkungslose Angebote: Standardschiff (in Web und Konsole baubar, ohne Aufgabe); Captain ausbilden/foerdern kostet Rohstoffe, wirkt nur im nicht ausloesbaren Kampf; Herkunft waehlen nennt Boni, die nicht wirken (T-196), Wahl ist dauerhaft; Planetenschild, Geschuetzturm, Flugabwehr, Sensorphalanx wirken nicht; Demo-Ziel Truemmer nur ueber die Konsole erreichbar
- 2027-01-01 14:04 · Draft → Ready · user decided 2027-01-01
- 2027-01-01 15:12 · base ee93aa2
- 2027-01-01 15:12 · Ready → In Progress · delivery started
- 2027-01-01 15:28 · dev done incl. tests and docs: 3174, 3 fixed after
- 2027-01-01 15:28 · In Progress → In QA
- 2027-01-01 15:36 · In QA → In Acceptance · QA pass 3174
- 2027-01-01 15:36 · In Acceptance → Done · PO accepted
