---
title: "Wiki-Links im Web"
date: 2027-01-02
description: "Ein ?-Symbol an Gebäuden, Schiffen, Forschungen und Seiten öffnet die passende Wiki-Seite in einem kleinen Fenster."
---

# 412 — Wiki-Links im Web

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Web
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ein ?-Symbol an Gebäuden, Schiffen, Forschungen und Seiten öffnet die passende Wiki-Seite in einem kleinen neuen Fenster.

## Context

Das Wiki liegt unter https://lkochniss.github.io/browser-space-game/ (`mkdocs.yml`), die Quellen in `docs/wiki/`. Die
Web-Demo verlinkt es bisher nicht. [Frontend-Guideline](../../development/frontend-guideline.md).

## Decisions

### Am Element (2027-01-02, User)

Symbol an Gebäude, Schiff, Forschung und je Seite. Verworfen: nur je Seite; nur ein Link im Menü.

### Kleines Fenster (2027-01-02, User)

Die Wiki-Seite öffnet in einem kleinen neuen Fenster, das Spiel bleibt stehen.

### Einzelregeln (2027-01-02, PO)

- Ein Fenster mit festem Namen, rund 480 × 720 Pixel; der nächste Klick nutzt es weiter. Ohne JavaScript und auf schmalen
  Bildschirmen ein neuer Tab.
- Gibt es zu einem Element keine eigene Seite, führt das Symbol zur Sammelseite (z. B. Gebäude).
- Die Zuordnung Element zu Wiki-Seite steht an einer Stelle.

### Dev-Modell

sonnet: eine Zuordnung, ein Baustein in den Vorlagen.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Jede Web-Seite sowie jeder Eintrag für Gebäude, Schiff und Forschung hat ein ?-Symbol mit dem Link auf seine Wiki-Seite (Test)
- [ ] Jedes Ziel der Zuordnung ist eine vorhandene Seite in `docs/wiki/` (Test)
- [ ] Der Klick öffnet ein kleines Fenster und nutzt es beim nächsten Klick wieder; ohne JavaScript öffnet ein neuer Tab (Test)
- [ ] Das Symbol hat einen lesbaren Namen für Screenreader, ist per Tastatur erreichbar und sprengt bei 360 px keine Zeile (Code-Durchsicht)
- [ ] `demo.md` und die Wiki nennen die Hilfe-Links (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Fehlende Wiki-Inhalte | 245 bis 248 |
| Links in der Konsole | nur Web |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Controller`, `tests/js` | Kriterien oben |

## Fixtures Needed

None

## Status

`Ready`

## Progress Log

- 2027-01-02 12:41 · created as Draft
- 2027-01-02 12:41 · Draft → Ready · refined with user 2027-01-02
