---
title: "Demo startet mit Eisenerz ueber der Lagergrenze"
date: 2026-12-25
description: "Die Demo stellt die Eisen-Grenze im Schuettgutlager so ein, dass das Startguthaben hineinpasst."
---

# 308 — Demo startet mit Eisenerz ueber der Lagergrenze

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die Demo startete mit 900 Eisenerz bei einer Grenze von 422. Sie stellt die Eisen-Grenze im
Schüttgutlager jetzt auf 35 % (923), sodass das Startguthaben hineinpasst.

## Context

Siehe [Demo-Buff](../../development/reference/demo.md#demo-buff-t-082b--t-082e).

## Decisions

### Grenze statt Guthaben (2026-12-25)

Vorgabe des Users: das Schüttgutlager zu Beginn passend für Eisen einstellen. Verworfen: das
Startguthaben senken. Nur die Demo, der Spielstart selbst (300 Eisenerz) liegt unter der Grenze.

## Open Questions

None

## Acceptance Criteria

- [x] Nach einem Reset hat Eisenerz die Grenze 923 bei 900 Bestand, und kein Startbestand liegt über
      seiner Grenze (`DemoSessionTest`).

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Anzeige erklären, dass die Grenze nur die Förderung stoppt | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| `DemoSessionTest`, `InteractiveDemoCommandTest`, `StartPlanetPlayableTest` | neue Grenze |

## Fixtures Needed

None

## Status

`Done`

## Progress Log

- 2026-12-25 04:48 · created as Draft
- 2026-12-25 04:51 · Draft → Done · direkt umgesetzt, 1350 Tests grün
