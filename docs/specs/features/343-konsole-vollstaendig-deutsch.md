---
title: "Konsole vollständig deutsch"
date: 2026-12-27
description: "Menüs, Erfolgs- und Leerzustandsmeldungen der Konsole sind noch englisch und nennen interne Namen (z. B. IDLE, iron_bar); nur Ablehnungen sind seit 280 deutsch."
---

# 343 — Konsole vollständig deutsch

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Demo
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Alle Texte der Konsole sind deutsch: Menüs, Fragen, Tabellenköpfe, Erfolgs- und Leerzustandsmeldungen. Interne Namen wie IDLE oder iron_bar erscheinen nicht mehr.

## Context

Seit 280 sind nur die Ablehnungen deutsch ([Demo](../../development/reference/demo.md)). Die Web-Oberfläche ist deutsch und liefert die Namen.

## Decisions

### 2026-12-27 · Gleiche Wörter wie im Web
(PO) Die Konsole nutzt dieselben Namen und Texte wie das Web, keine zweite Übersetzung.

### Dev-Modell
sonnet. Hinweis: Konsolentests mit unpassenden `setInputs` laufen endlos; Menütexte und Eingaben gemeinsam ändern.

## Open Questions

None

## Acceptance Criteria

- [x] Alle Menüeinträge, Fragen und Tabellenköpfe sind deutsch (Test je Menü).
- [x] Rohstoffe, Gebäude, Schiffe, Forschungen und Zustände erscheinen mit ihrem deutschen Namen aus derselben Quelle wie im Web (Test).
- [x] Ein Durchlauf aller Menüpunkte gibt keinen Enum-Wert aus (Test).
- [x] Volle Suite grün; Referenz und Spielerwiki nennen die neuen Menünamen.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Mehrsprachigkeit | nicht geplant |
| Command-Namen für `bin/console` | technisch |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-28 · dev · pitfall · tests/Controller/ResearchPageTest faehrt auch die Konsole; Endlosschleife kommt vom Menue-Default Status, sobald Eingaben ausgehen.
- 2026-12-28 · dev · fit · right: mechanisch
- 2026-12-28 · qa · pitfall · app:demo:run per Pipe ohne 'Beenden' laeuft im Container weiter; Eingaben mit Beenden beenden und docker ps pruefen.
- 2026-12-28 · qa · fit · right: breit, mechanisch

## Progress Log

- 2026-12-27 17:15 · created as Draft
- 2026-12-27 20:14 · Draft → Ready · refined by PO
- 2026-12-28 02:24 · base 84d4f5c, branch wip/343
- 2026-12-28 02:24 · Ready → In Progress · delivery started
- 2026-12-28 03:13 · PO: Log-Anzeige ohne Parameter, nummerierte Listen akzeptiert.
- 2026-12-28 03:13 · In Progress → In QA
- 2026-12-28 03:18 · In QA → In Acceptance · QA pass: 2526 PHP, 42 JS
- 2026-12-28 03:18 · In Acceptance → Done
