---
title: "Fracht laden und entladen im Web"
date: 2026-12-25
description: "Schiffe lassen sich auf der Schiffe-Seite beladen und entladen."
---

# 327 — Fracht laden und entladen im Web

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Schiffe im Hafen lassen sich auf der Schiffe-Seite beladen und entladen.

## Context

Laden und Entladen gibt es nur in der Konsole ([Schiffe](../../development/reference/ships.md)). Begleitschiffe brauchen beladene Fracht.

## Decisions

### Gleiche Aktionen wie die Konsole (2026-12-25, PO)

Die Web-Seite nutzt `LoadCargoCommand` und `UnloadCargoCommand`; keine neuen Regeln.

### Volles Lager nur im Web (2026-12-25, PO)

Das Web lehnt ein Entladen ab, das nicht ganz ins Lager passt. Konsole und Command lassen den Rest wie bisher verfallen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Jedes Schiff im Hafen zeigt Fracht und freien Laderaum in m³ (WebTest).
- [x] Rohstoffe lassen sich mit Menge laden und entladen; Planetenbestand und Fracht ändern sich wie in der Konsole (WebTest).
- [x] Ablehnungen (zu wenig Bestand, Laderaum voll, Lager voll) stehen als deutscher Text da und ändern nichts (WebTest).
- [x] Schiffe im Flug haben keine Lade-Aktion (WebTest).
- [x] Bei 360 px ist die Aktion ohne seitliches Rollen erreichbar.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Handelsrouten, Bevölkerung laden | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Flotten-Seiten-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · gap · Entladen in ein volles Lager verfällt in Command und Konsole; das Web prüft vorher mit Planet::maxAddableQuantity und lehnt ab.
- 2026-12-25 · dev · fit · right: Commands plus Formular
- 2026-12-25 · doc · fit · right: drei Seiten
- 2026-12-25 · tester · fit · right: eine Testdatei
- 2026-12-25 · qa · fit · right: Exploit-Proben
- 2026-12-25 · qa · pitfall · Vor einem Layout-Check tailwind:build im Worktree ausführen, sonst ist app.built.css älter als das Template.

## Progress Log

- 2026-12-25 11:47 · created as Draft
- 2026-12-25 11:47 · Draft → Ready · mit User besprochen
- 2026-12-25 12:05 · base dbb8808
- 2026-12-25 12:05 · Ready → In Progress · delivery started
- 2026-12-25 12:10 · dev done: ship_cargo route; web refuses an unload that would lose cargo; 1616 green
- 2026-12-25 12:13 · tests: AC1-4 mapped, AC5 (360 px) for QA; 1634 green
- 2026-12-25 12:13 · In Progress → In QA
- 2026-12-25 12:19 · In QA → In Acceptance · QA pass: 1634 green
- 2026-12-25 12:19 · In Acceptance → Done · PO accepted
