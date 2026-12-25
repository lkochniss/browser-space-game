---
title: "45 Minuten Leerlauf beim echten Spielstart"
date: 2026-12-25
description: "Nach den drei Versorgern wartet man auf Eisen (50 je 15 Minuten); das Labor steht erst nach rund 60 Minuten (Spiellauf 2026-12-25)."
---

# 318 — 45 Minuten Leerlauf beim echten Spielstart

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Am echten Start passiert rund 45 Minuten nichts. Mehr Startguthaben und etwas mehr Eisenförderung,
damit man nach wenigen Minuten forschen kann.

## Context

Start: 300 Eisenerz, genau die drei Versorger. Labor 200 und Grundlagen-Bergbau 100 fehlen, die
Start-Mine (Stufe 5) fördert 50 je Tick (15 min). Befund in
[Spielläufe](../../development/playthroughs.md).

## Decisions

### Werte (2026-12-25, User: mehr Guthaben, etwas mehr Förderung; Zahlen PO)

- Start-Eisenerz 600 statt 300: Versorger, Labor und Grundlagen-Bergbau gehen sofort.
- Eisenerz-Basisförderung 15 statt 10 je Stufe (+50 %): Start-Mine 75 je Tick. Gilt für alle Eisenminen.
- Die Heimat startet mit Eisen-Grenze 35 % (923), für jeden Spieler (bisher nur Demo, T-308). Sonst
  pausiert die Mine bei 422 und die Raumwerft (500) passt nicht ins Lager.
- Verworfen: kürzerer Tick (beschleunigt auch das späte Spiel).

### Dev-Modell (2026-12-25)

sonnet: drei Werte und die davon abhängigen Tests.

### Dev-Hinweise

- `ClaimStartPlanetCommandService::START_IRON_STOCK`, `ResourceProductionConfig`, `DemoSession`
  (T-308 setzt die Grenze, gehört in den Claim). Vorkommensmengen leiten sich aus der Basisförderung ab:
  bestehende Spielstände behalten ihre Mengen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Vom echten Start aus sind nach den drei Versorgern und dem Labor ohne Tick noch 100 Eisenerz da,
      und Grundlagen-Bergbau startet innerhalb von 5 Minuten Spielzeit (Test).
- [x] Die Start-Mine fördert 75 Eisenerz je Tick (Test).
- [x] Die neue Heimat hat die Eisen-Grenze 923; Kolonien behalten die Vorgabe (Test).
- [x] Die Demo startet weiter mit 900 Eisenerz, nicht über der Grenze (Test).
- [x] Bestehende Spielstände behalten Bestände, Grenzen und Vorkommensmengen (Test).
- [x] `resources.md`, `player.md`, `demo.md` und die Wiki-Notizen nennen die neuen Werte.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Förderung anderer Rohstoffe, Baukosten, Tick-Länge | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Start-, Produktions- und Demo-Tests | neue Werte |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Eigene Lagergrenze verkleinert die Vorgabe der anderen nicht: jeder Wert über 16 % überbucht das Schüttlager (T-262). Basisförderung Eisen bestimmt auch Vorkommensmengen.
- 2026-12-25 · dev · fit · right: Werte einfach, Lagerfrage brauchte Urteil
- 2026-12-25 · po · pitfall · Demo-Buff füllt auf Zielwerte auf, er addiert nicht: Claim-Bestand zählt mit.
- 2026-12-25 · doc · fit · right: viele Fundstellen
- 2026-12-25 · tester · fit · right: drei Werte
- 2026-12-25 · qa · fit · right: Nebenwirkung Lagergrenze
- 2026-12-25 · qa · pitfall · Nach Grenzwert-Änderungen auch nach der allgemeinen Regel suchen ('jedes Erz ... 16 %'), nicht nur nach alten Zahlen.

## Progress Log

- 2026-12-25 05:55 · created as Draft
- 2026-12-25 06:22 · Draft → Ready · Vorgabe User: mehr Startguthaben, mehr Eisen
- 2026-12-25 06:30 · base 8fd41a7
- 2026-12-25 06:30 · Ready → In Progress · delivery started
- 2026-12-25 06:38 · dev done: 600 start iron, 15 per level, home iron limit 35 %; 1484 green; PO accepts bulk overcommit (T-262)
- 2026-12-25 06:40 · tests: AC1-5 mapped, 1489 green; docs committed
- 2026-12-25 06:40 · In Progress → In QA
- 2026-12-25 06:43 · In QA → In Acceptance · QA pass: 1489 green
- 2026-12-25 06:43 · In Acceptance → Done · PO accepted
