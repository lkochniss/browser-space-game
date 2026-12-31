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

Noch keine, wird im Refinement entschieden.

## Open Questions

None

## Acceptance Criteria

- [ ] Je Idee ein Draft-Ticket oder ein Vermerk "verworfen" mit Grund in der Notiz:
- [ ] Mangel legt Gebäude still, Versorgung erholt sich zuerst ([[Bevölkerung]])
- [ ] Flottenbegegnung löst Kampf aus, Nachversorgung in Nebel und Orbit ([[Flotte]])
- [ ] Flotten verstecken sich im Nebel, Hinterhalt ([[Nebel]])
- [ ] Kolonisation erst nach Sonden-Erkundung ([[Planet]])
- [ ] Sonden reisen auf Schiffen, Sonden-Tempo durch Antriebsforschung, Einmalsonde verbraucht Treibstoff ([[Sonde]], [[Systemsonde]])
- [ ] Teleskop mit Reichweite, deckt das eigene System auf ([[Teleskop]])
- [ ] Scanner-Forschung und Entdeckungs-Schwierigkeit je POI ([[POI]])
- [ ] Kleine Transporter verlassen das System nicht, große sind langsam ([[Transportschiff]])
- [ ] Sauerstoff nur auf Planeten ohne Atmosphäre ([[Sauerstoff]])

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

`Draft`

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 16:28 · User 2026-12-31: Mangel=387, versteckte Orte=388, Sauerstoff=389, Kampf/Nebel ins NPC-Paket; Sonden auf Schiffen verworfen. Offen: Teleskop-Reichweite, kleine Transporter, Kolonie nach Sonde, eigene Raumstation
