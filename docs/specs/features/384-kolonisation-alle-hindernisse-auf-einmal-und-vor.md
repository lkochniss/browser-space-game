---
title: "Kolonisation: alle Hindernisse auf einmal und vor dem Schiffbau zeigen"
date: 2026-12-31
description: "Wiki-Bot: Wasser, Nahrung und Sauerstoff erfaehrt man erst im Zielmenue und nacheinander; das Wiki nennt nur Spannen je Planetentyp. Rund 16 h Spielzeit verloren."
---

# 384 — Kolonisation: alle Hindernisse auf einmal und vor dem Schiffbau zeigen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Was eine Kolonie mitbringen muss, steht erst beim fertigen Kolonieschiff, und die Ablehnung nennt nur den ersten fehlenden
Stoff. Befund aus dem Wiki-Bot-Lauf (rund 16 h Spielzeit verloren).

## Context

[Wiki-Bot-Lauf](../../development/playthroughs/2026-12-31-3-wiki-bot.md). Bedarf: `ColonizePlanetCommandService::provisionsFor()`
(192 Ticks Versorgung am Wohnraum-Limit plus Baumaterial), Pruefung: `assertStocked()`.

## Decisions

### Alle fehlenden Stoffe auf einmal (2026-12-31, PO)

Die Ablehnung listet jeden fehlenden Stoff mit Bedarf und Bestand.

### Bedarf beim Planeten (2026-12-31, User)

Galaxie-Uebersicht in Web und Konsole zeigt je freiem oder verlassenem Planeten eines erkundeten Systems den Bedarf mit dem
Bestand der Heimat, auch ohne Kolonieschiff (verworfen: beim Schiffbau, beides).

### Dev-Modell

sonnet: Bedarf ist schon berechnet, neu ist nur die Anzeige. Der Tank kommt erst beim Flug dazu, das steht dabei.

## Open Questions

None

## Acceptance Criteria

- [x] Die Ablehnung der Kolonisation nennt alle fehlenden Stoffe mit Bedarf und vorhandener Menge, samt Hinweis, wenn das Lager zu klein ist.
- [x] Web und Konsole zeigen in der Galaxie je freiem Planeten (auch Ruine) eines erkundeten Systems den Bedarf und den Bestand der Heimat, ohne dass ein Kolonieschiff existiert.
- [x] Die gezeigten Mengen sind dieselben wie die beim Start geprueften (ohne Tankfuellung, mit Hinweis darauf).
- [x] Unerkundete Systeme und fremde Planeten zeigen keinen Bedarf.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Mengen aendern | Balancing |
| Planetennamen | eigenes Thema |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Planet/`, `tests/Controller/`, `tests/Demo/` | je AC |

## Fixtures Needed

Zwei Planetentypen mit verschiedenem Bedarf, Heimat mit zwei fehlenden Stoffen.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · A changed selection label makes console tests loop until memory runs out and paratest prints no summary; run tests/Demo/Command files one by one.
- 2026-12-31 · dev · fit · right: old tests expected UUIDs
- 2026-12-31 · tester · fit · right: existing patterns
- 2026-12-31 · qa · fit · right: existing patterns

## Progress Log

- 2026-12-31 15:44 · created as Draft
- 2026-12-31 19:40 · Draft → Ready · verfeinert
- 2026-12-31 19:41 · base 14eb93a
- 2026-12-31 19:41 · Ready → In Progress · delivery started
- 2026-12-31 20:05 · dev done
- 2026-12-31 20:21 · tests: 1 Fund (UUID in 'Flug starten') vom PO behoben, tests/Demo 260 gruen
- 2026-12-31 20:21 · In Progress → In QA
- 2026-12-31 20:32 · In QA → In Acceptance · QA pass, 3057 Tests
- 2026-12-31 20:32 · In Acceptance → Done
