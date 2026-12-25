---
title: "Ablehnungen im Web sind englisch und zeigen UUIDs"
date: 2026-12-25
description: "Sperrgruende und Ablehnungen kommen als rohe Exception-Texte, z. B. 'Planet \"26eca819-...\" needs a finished SHIPYARD' an jedem Schiffstyp (QA 315)."
---

# 324 — Ablehnungen im Web sind englisch und zeigen UUIDs

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Sperrgründe und Ablehnungen im Web sind englische Exception-Texte mit UUIDs. Die Web-Seiten zeigen
künftig deutsche Sätze mit lesbaren Namen.

## Context

Alle Web-Seiten geben `getMessage()` aus (Befund QA 315 und 316).

## Decisions

### Übersetzung in der Web-Schicht (2026-12-25, PO)

Eine Stelle übersetzt Domain-Exceptions und Sperrgründe in deutsche Sätze mit den Namen der Oberfläche
(Gebäude, Rohstoffe, Forschungen, Planet wie in der Oberfläche). Exception-Texte, Konsole und Logs
bleiben englisch. Verworfen: Exception-Meldungen selbst übersetzen.

### Dev-Modell (2026-12-25)

opus: viele Exception-Klassen, jede Web-Seite betroffen.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Ein neues Spiel zeigt auf `/fleets` als Sperrgrund einen deutschen Satz mit "Raumwerft", ohne UUID (WebTest).
- [ ] Jede Domain-Exception, die eine Web-Aktion oder -Seite erreichen kann, hat einen deutschen Text; ein Test
      schlägt fehl, wenn eine neue ohne Text hinzukommt.
- [ ] Kein Web-Text enthält eine UUID oder einen Enum-Wert wie `iron_bar` (Test über die Sperrgründe und
      Ablehnungen der Seiten Status, Forschung, Schiffe, Galaxie, auch Wartegründe).
- [ ] Die Texte nennen dieselben Zahlen wie bisher (fehlende Menge, Grenze, Stufe) (Test).
- [ ] Konsole und Exception-Meldungen bleiben unverändert.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Mehrsprachigkeit, Übersetzungskomponente | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Web-Tests der vier Seiten | deutsche Texte |

## Fixtures Needed

None

## Status

`In Progress`

## Progress Log

- 2026-12-25 06:15 · created as Draft
- 2026-12-25 06:59 · Draft → Ready · Ziel klar aus Befund
- 2026-12-25 06:59 · base bd4960a
- 2026-12-25 06:59 · Ready → In Progress · delivery started
