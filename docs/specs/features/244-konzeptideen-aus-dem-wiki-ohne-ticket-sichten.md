---
title: "Konzeptideen aus dem Wiki ohne Ticket sichten"
date: 2026-12-24
description: "Ideen aus den Notizen, die weder im Code noch in Tickets vorkommen: bauen, verschieben oder streichen"
---

# 244 — Konzeptideen aus dem Wiki ohne Ticket sichten

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Concept
- **Domain**: Game
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ideen aus den Notizen, die weder im Code noch in Tickets vorkommen: bauen, verschieben oder streichen.

## Context

Abgleich Wiki, Tickets und Code am 2026-12-24. Nahe Tickets, im Refinement abgleichen: T-027 (Planetologie), T-087 (Entdeckungs-Stufen), T-105 (Versorgung).

## Decisions

### Je Idee (2026-12-31, User)

- Mangel legt Gebaeude still: Entwurf 387.
- Flottenbegegnung, Verstecken im Nebel, Hinterhalt: Paket der NPC-Tickets (Notiz an 374).
- Versteckte Orte und Scanner-Forschung: Entwurf 388.
- Sonden auf Schiffen und schnellere Sonden: verworfen, die Erkundung reicht so.
- Sauerstoff nur ohne Atmosphaere: Entwurf 389.
- Teleskop mit Reichweite, kleine Transporter im System, Sondenpflicht vor der Kolonie: verworfen, so wie heute gebaut.
- Eigene Raumstation: Entwurf 390.

## Open Questions

None

## Acceptance Criteria

- [x] Je Idee ein Draft-Ticket oder ein Vermerk "verworfen" mit Grund in der Notiz:
- [x] Mangel legt Gebäude still, Versorgung erholt sich zuerst ([[Bevölkerung]])
- [x] Flottenbegegnung löst Kampf aus, Nachversorgung in Nebel und Orbit ([[Flotte]])
- [x] Flotten verstecken sich im Nebel, Hinterhalt ([[Nebel]])
- [x] Kolonisation erst nach Sonden-Erkundung ([[Planet]])
- [x] Sonden reisen auf Schiffen, Sonden-Tempo durch Antriebsforschung, Einmalsonde verbraucht Treibstoff ([[Sonde]], [[Systemsonde]])
- [x] Teleskop mit Reichweite, deckt das eigene System auf ([[Teleskop]])
- [x] Scanner-Forschung und Entdeckungs-Schwierigkeit je POI ([[POI]])
- [x] Kleine Transporter verlassen das System nicht, große sind langsam ([[Transportschiff]])
- [x] Sauerstoff nur auf Planeten ohne Atmosphäre ([[Sauerstoff]])

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Werden im Refinement festgelegt.

## Status

`Done`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 16:28 · User 2026-12-31: Mangel=387, versteckte Orte=388, Sauerstoff=389, Kampf/Nebel ins NPC-Paket; Sonden auf Schiffen verworfen. Offen: Teleskop-Reichweite, kleine Transporter, Kolonie nach Sonde, eigene Raumstation
- 2026-12-31 17:08 · Draft → Ready · Ideen im Dialog entschieden
- 2026-12-31 17:08 · Ready → In Progress · Ideen im Dialog entschieden
- 2026-12-31 17:08 · In Progress → In QA · Ideen im Dialog entschieden
- 2026-12-31 17:08 · In QA → In Acceptance · Ideen im Dialog entschieden
- 2026-12-31 17:08 · In Acceptance → Done · Ideen im Dialog entschieden
