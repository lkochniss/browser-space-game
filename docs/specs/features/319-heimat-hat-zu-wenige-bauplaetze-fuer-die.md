---
title: "Heimat hat zu wenige Bauplaetze fuer die Raumwerft"
date: 2026-12-25
description: "17 bis 18 Plaetze sind belegt, die Werft braucht 3; jeder Lauf musste Minen abreissen (Spiellauf 2026-12-25)."
---

# 319 — Heimat hat zu wenige Bauplaetze fuer die Raumwerft

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der Heimatplanet bekommt 4 Bauplätze mehr, damit die Raumwerft ohne Abriss passt.

## Context

Mittlerer Planet: 18 Bauplätze plus HQ-Bonus ([Slot-Cap](../../development/reference/buildings.md#slot-cap-pro-planetsize)). Die Werft braucht 3; in den Testspielen waren Abrisse nötig ([Spielläufe](../../development/playthroughs.md)).

## Decisions

### Heimat +4 (2026-12-25, User)

Nur der Startplanet bekommt 4 zusätzliche Plätze, auch in bestehenden Spielständen. Verworfen: Werft kleiner, nur erklären.

## Open Questions

Keine

## Acceptance Criteria

- [x] Der Heimatplanet hat 4 Bauplätze mehr als ein gleich großer anderer Planet mit gleichem HQ (Test, mit und ohne HQ-Bonus).
- [x] Das gilt für bestehende Spielstände ohne Neustart (Test: gespeicherter Heimatplanet).
- [x] Kolonien und fremde Planeten bleiben unverändert (Test).
- [x] Web und Konsole zeigen die neue Grenze (WebTest).
- [x] `buildings.md` und das Wiki nennen die Regel.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Größe oder Vorkommen des Startplaneten | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Planet-, Bau- und Status-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Die Anzeige nutzte den Basis-Slot-Cap ohne HQ-Bonus, die Bauprüfung den effektiven: Anzeige und Prüfung aus derselben Methode.
- 2026-12-25 · dev · fit · right: zwei Dateien
- 2026-12-25 · doc · fit · right: drei Seiten
- 2026-12-25 · tester · fit · right: eine Regel
- 2026-12-25 · qa · fit · right: eine Regel

## Progress Log

- 2026-12-25 05:55 · created as Draft
- 2026-12-25 10:42 · Draft → Ready · vom User entschieden
- 2026-12-25 10:42 · base d670575
- 2026-12-25 10:42 · Ready → In Progress · delivery started
- 2026-12-25 10:45 · dev done: +4 on home; display now shows the enforced cap incl. HQ bonus; 1566 green
- 2026-12-25 10:47 · tests: AC1-4 mapped, AC5 docs; 1577 green
- 2026-12-25 10:47 · In Progress → In QA
- 2026-12-25 10:48 · In QA → In Acceptance · QA pass: 1577 green
- 2026-12-25 10:48 · In Acceptance → Done · PO accepted
