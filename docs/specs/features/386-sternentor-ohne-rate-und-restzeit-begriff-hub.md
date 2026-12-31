---
title: "Sternentor ohne Rate und Restzeit, Begriff HUB-Grenze unerklaert"
date: 2026-12-31
description: "Wiki-Bot: Das Sternentor zeigt nur geliefert von gesamt; die Warnung 'HUB-Grenze' steht so nicht im Wiki."
---

# 386 — Sternentor ohne Rate und Restzeit, Begriff HUB-Grenze unerklaert

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Das Sternentor zeigt nur geliefert von gesamt. Die Warnung "HUB-Grenze" benutzt einen Begriff, den das Wiki nicht kennt.

## Context

[Wiki-Bot-Lauf](../../development/playthroughs/2026-12-31-3-wiki-bot.md). `StargateOverviewService`, `SupplyWarning`.

## Decisions

### Zufluss und Restzeit (2026-12-31, User)

Aus der heutigen Produktion der Heimat (verworfen: nur Zufluss, nichts).

### Wie gerechnet wird (2026-12-31, PO)

Zufluss ist der Netto-Zuwachs des Guts auf der Heimat im naechsten Tick (Tick-Vorschau). Vorrat im Lager zaehlt zur
Restzeit mit. Ist der Zufluss 0 und der Vorrat zu klein: "kommt nicht nach". Pausiert: keine Restzeit. Der Begriff heisst
ueberall "Wohnraum-Grenze".

### Dev-Modell

sonnet.

## Open Questions

None

## Acceptance Criteria

- [x] Die laufende Stufe zeigt in Web und Konsole je Gut den Zufluss je Tick und die geschaetzte Restzeit.
- [x] Ohne Zufluss und mit zu wenig Vorrat steht "kommt nicht nach"; pausiert steht keine Restzeit.
- [x] Das Anzeigen aendert keinen Zustand.
- [x] "HUB-Grenze" kommt in keiner Ausgabe mehr vor; Web, Konsole und Wiki sagen "Wohnraum-Grenze".

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Prognose ueber kuenftige Bauten | nur heutiger Stand |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Stargate/`, `tests/Controller/`, `tests/Demo/` | je AC |

## Fixtures Needed

Heimat mit und ohne Stahlproduktion, mit Vorrat.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · A changed selection label makes console tests loop until memory runs out and paratest prints no summary; run tests/Demo/Command files one by one.
- 2026-12-31 · dev · fit · right: old tests expected UUIDs
- 2026-12-31 · tester · pitfall · Steel has a default limit of 25 % and the home warehouse starts partly filled: forecast fixtures silently hit 'full'; zero stocks first.
- 2026-12-31 · tester · fit · right: existing patterns
- 2026-12-31 · qa · fit · right: existing patterns

## Progress Log

- 2026-12-31 15:44 · created as Draft
- 2026-12-31 19:40 · Draft → Ready · verfeinert
- 2026-12-31 19:41 · base 292fa7f
- 2026-12-31 19:41 · Ready → In Progress · delivery started
- 2026-12-31 20:05 · dev done
- 2026-12-31 20:21 · tests: 1 Fund (UUID in 'Flug starten') vom PO behoben, tests/Demo 260 gruen
- 2026-12-31 20:21 · In Progress → In QA
- 2026-12-31 20:32 · In QA → In Acceptance · QA pass, 3057 Tests
- 2026-12-31 20:32 · In Acceptance → Done
