---
title: "Versorger hängen am Planetentyp"
date: 2026-12-27
description: "Wasser, Nahrung und Sauerstoff werden je nach Planetentyp stark reduziert gefördert, damit Handelsrouten zwischen Kolonien nötig und lohnend werden."
---

# 338 — Versorger hängen am Planetentyp

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Wasser, Nahrung und Sauerstoff werden je nach Planetentyp stark reduziert gefördert, damit Handelsrouten zwischen Kolonien nötig und lohnend werden.

## Context

Heute produzieren die drei Versorger-Gebäude auf jedem Typ gleich viel (`RenewableProductionConfig`); der Typ ändert nur den Verbrauch ([Planeten](../../development/reference/planets.md)). Sauerstoff verbraucht nur die Flotte (siehe 243). Die Handelsrouten werden erst mit 290 im Spiel angestoßen.

## Decisions

### 2026-12-27 · Schwach statt unmöglich
Versorger sind auf ungünstigen Typen stark reduziert, aber möglich (User). Verworfen: gar nicht möglich, weil eine Kolonie bei ausgefallener Route sofort stirbt.

## Open Questions

- Faktoren je Typ für Wasser, Nahrung, Sauerstoff (Beispiel aus der Diskussion: Wüste wenig Wasser, Eis und Vulkan kaum Nahrung).
- Was passiert mit bestehenden Kolonien auf ungünstigen Typen?
- Braucht die Bevölkerung Sauerstoff (243)?

## Acceptance Criteria

- [ ] Jeder Planetentyp hat je Versorger einen dokumentierten Faktor; ein Test prüft die Förderung je Typ.
- [ ] Web zeigt den Faktor beim Gebäude.
- [ ] Die Heimat (erdähnlich) fördert wie bisher (Test).
- [ ] Spielerwiki und Referenz beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Handelsrouten anstoßen | 290 |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Offen bis zum Refinement

## Progress Log

- 2026-12-27 15:56 · created as Draft
