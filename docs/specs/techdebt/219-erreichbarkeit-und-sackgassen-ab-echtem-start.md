---
title: "Erreichbarkeit und Sackgassen ab echtem Start"
date: 2026-12-24
description: "Automatisch prüfen, dass vom Start ohne Demo-Guthaben jedes Gebäude, Schiff und jede Forschung erreichbar ist und kein Zustand ohne Ausweg entsteht"
---

# 219 — Erreichbarkeit und Sackgassen ab echtem Start

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Game Integrity
- **Domain**: Demo
- **Blocked By**: 222, 198
- **Dev Model**: opus

## Summary

Automatisch prüfen, dass vom Start ohne Demo-Guthaben jedes Gebäude, Schiff und jede Forschung erreichbar ist und kein Zustand ohne Ausweg entsteht.

## Context

Der echte Start ist unspielbar (B1). Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 6.

## Decisions

### 2026-12-24 · Keine Sackgassen

Ein Spieler kann sich nie dauerhaft festfahren, es gibt immer einen Ausweg (Abreißen, Verwerfen). Wird automatisch getestet. Verworfen: Festfahren mit Warnung oder ohne. (User)

## Open Questions

None

## Acceptance Criteria

- [ ] Ein Test geht vom Claim ohne Demo-Guthaben aus und zeigt für jedes Ziel einen Weg aus Aktionen
- [ ] Nicht erreichbare Ziele werden namentlich gemeldet
- [ ] Geprüfte Sackgassen: Strom null, Bevölkerung null, Rohstoff erschöpft, Lager voll mit dem falschen Gut, Slots voll
- [ ] Jede Sackgasse hat einen Ausweg oder ein Bug-Ticket
- [ ] Bei Bevölkerung 0 gibt es einen Ausweg (Test)
- [ ] Vom echten Start aus lässt sich die Versorgung dauerhaft halten: 1000 Ticks ohne Bevölkerungsverlust bis 0 (Test; Stand heute: mit je einem Versorgungsgebäude Bevölkerung 0 bei Tick 600)
- [ ] Ist das Eisen-Vorkommen am Start erschöpft, gibt es weiterhin einen Weg zu Eisen (Test)
- [ ] Ein volles Lager verhindert nicht dauerhaft die Produktion von Wasser und Nahrung (Test)
- [ ] Ein Ausbau des einzigen Versorgungsgebäudes führt nicht zum Aussterben (Test)
- [ ] Falsch belegte Bauplätze blockieren keinen Fortschritt dauerhaft, z. B. durch Abriss (Test)
- [ ] Kupfer-Raffinerien können das endliche Kupfer nicht so verbrauchen, dass Fortschritt unmöglich wird (Test)
- [ ] Vom echten Start aus ist Expansion möglich: Werft und Kolonieschiff sind erreichbar (Test)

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
- 2026-12-24 10:58 · Draft → Blocked
- 2026-12-24 12:15 · Blocked → Draft · blockers done, but grown too large: split with user
