---
title: "Restzeit zählt live herunter"
date: 2026-12-25
description: "Restzeiten im Web ticken sekündlich herunter; bei Ablauf lädt die Seite neu."
---

# 326 — Restzeit zählt live herunter

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Restzeiten im Web ticken sekündlich herunter; bei Ablauf lädt die Seite neu.

## Context

Heute ändert sich die Restzeit erst beim Neuladen ([Frontend-Regeln](../../development/frontend-guideline.md#aufbau)).

## Decisions

### Countdown im Browser, Stand vom Server (2026-12-25, User)

Ein Stimulus-Controller zählt die vom Server gelieferten Restsekunden herunter, im selben Format wie der
Server. Bei 0 lädt die Seite einmal neu, ein offenes, gerade ausgefülltes Formular wird dabei nicht
unterbrochen (dann nur "fertig"). Ohne JavaScript bleibt die Anzeige wie heute. Verworfen: regelmäßiges
Neuladen.

### Geltungsbereich (2026-12-25, PO)

Alle Restzeiten: Gebäude (Bau, Ausbau, Abriss), Lagerzeile, Forschung, Schiffsbau, Flüge.

## Open Questions

Keine

## Acceptance Criteria

- [x] Jede Restzeit auf Status, Forschung, Schiffe und Galaxie trägt die Restsekunden des Servers (WebTest je Stelle).
- [x] Der Countdown zeigt jede Sekunde den neuen Wert im Format des Servers, z. B. "1 h 5 min 30 s" (`node --test`, gleiche Fälle wie `DurationLabel`).
- [x] Er rechnet aus der Endzeit, nicht durch Herunterzählen: nach Pause im Hintergrund stimmt der Wert (`node --test`).
- [x] Bei 0 lädt die Seite genau einmal neu; zeigt der Server danach noch dieselbe Restzeit 0, entsteht keine Schleife (`node --test`).
- [x] Hat der Nutzer gerade ein Formularfeld im Fokus oder geändert, wird nicht neu geladen (`node --test`).
- [x] Ohne JavaScript steht die Restzeit wie heute im HTML (WebTest).
- [x] In der laufenden Demo zählt eine Bauzeit sichtbar herunter (Screenshot oder Browser-Prüfung durch QA).

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Live-Zähler für Rohstoffe, Server-Push | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Web-Tests der vier Seiten, JS-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Node 20 importiert ESM-.js nur mit type=module (assets/package.json); AssetMapper schreibt relative Importe nur in .js um.
- 2026-12-25 · dev · fit · right: klein, neues JS
- 2026-12-25 · doc · fit · right: fünf Dateien
- 2026-12-25 · tester · fit · right: JS plus vier Seiten
- 2026-12-25 · qa · fit · right: Browser-Check
- 2026-12-25 · qa · pitfall · Chrome --virtual-time-budget beschleunigt nur den Browser: 'genau ein Reload' nur in Echtzeit prüfen (Server-Log zählen).

## Progress Log

- 2026-12-25 07:19 · created as Draft
- 2026-12-25 07:19 · Draft → Ready · Wunsch des Users
- 2026-12-25 07:26 · base dce743c
- 2026-12-25 07:26 · Ready → In Progress · delivery started
- 2026-12-25 07:28 · dev done: countdown.js + lazy controller + partial; 1520 green
- 2026-12-25 07:32 · tests: AC1-6 mapped, AC7 for QA; 1527 PHP + 21 JS green
- 2026-12-25 07:32 · In Progress → In QA
- 2026-12-25 07:37 · In QA → In Acceptance · QA pass: 1527 PHP, 21 JS, browser check
- 2026-12-25 07:37 · In Acceptance → Done · PO accepted
