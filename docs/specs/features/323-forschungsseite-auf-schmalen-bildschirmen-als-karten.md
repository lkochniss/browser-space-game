---
title: "Forschungsseite auf schmalen Bildschirmen als Karten"
date: 2026-12-25
description: "Bei 360 px sieht man nur Name und Stufe; Kosten und Knoepfe liegen rechts ausserhalb in der rollbaren Tabelle (Screenshot bei Abnahme 314)."
---

# 323 — Forschungsseite auf schmalen Bildschirmen als Karten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary


## Context

Bei 360 px liegen Kosten und Knöpfe der Forschungstabelle außerhalb des Bildes.

## Decisions

### Karten auf schmalen Bildschirmen (PO, 2026-12-27)

Unter 640 px ist jede Forschung eine Karte, darüber bleibt die Tabelle. Verworfen: seitliches Rollen.

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [x] Bei 360 px zeigt jede Forschung Name, Stufe, Kosten, Dauer und Knöpfe ohne seitliches Rollen (Screenshot des PO und Test auf die Klassen).
- [x] Ab 640 px bleibt die Tabelle wie bisher.
- [x] Sperrgründe und Warteschlange bleiben sichtbar (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| andere Seiten | eigene Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-27 · dev · aha · Tabelle zu Karten nur mit max-sm:block und before:content; Twig-Zelle mit Leerraum ist nicht :empty, leere Zellen in Twig ausblenden.
- 2026-12-27 · dev · fit · right: ein Template
- 2026-12-27 · po · gap · Forschungsbeschreibungen mischen Englisch (Iron-Smelter, Telescope, Shipyard): bei 280 mitnehmen.
- 2026-12-27 · tester · aha · Layout-Tests: class-Attribut aufsplitten (classes()/assertNotHidden() in ResearchPageTest), sonst passt 'block' auf 'max-sm:block'.
- 2026-12-27 · tester · fit · easy: Klassen-Assertions
- 2026-12-27 · doc · fit · easy: vier Saetze
- 2026-12-27 · qa · aha · Tabellen-Stile in app.css liegen in @layer base, max-sm-Utilities ueberschreiben sie ohne !important.
- 2026-12-27 · qa · fit · easy: ein Template

## Progress Log

- 2026-12-25 06:04 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 16:33 · base 85bf7d1, branch wip/323
- 2026-12-27 16:33 · Ready → In Progress · delivery started
- 2026-12-27 16:38 · In Progress → In QA
- 2026-12-27 16:41 · In QA → In Acceptance · QA pass: 1946 PHP, 42 JS
- 2026-12-27 16:41 · In Acceptance → Done
