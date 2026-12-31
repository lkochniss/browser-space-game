---
title: "Galaxie fuer hunderte Systeme"
date: 2026-12-31
description: "Lage, Flugwege, Teleskop und Listen so bauen, dass einige hundert Systeme in Clustern bedienbar und schnell bleiben."
---

# 372 — Galaxie fuer hunderte Systeme

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Später soll die Galaxie einige hundert Systeme haben. Lage, Flugwege, Teleskop und Listen sind heute für 5 gebaut.

## Risk If Ignored

<!-- fill: what breaks or gets harder if this stays -->

## Refactor Strategy

<!-- fill: approach -->

## Decisions

<!-- fill: one ### per decision taken in refinement, with the rejected alternative and why -->

### 2026-12-31 · Zielgrösse

Ein paar hundert aktive Spieler, je Spieler ein weiches Limit von etwa 100 Planeten für den Anfang. Das sind bis zu
rund 30.000 besiedelte Planeten und mehrere Tausend Systeme. (User)

## Open Questions

- Was bremst jenseits von 100 Planeten (weiches Limit: steigende Kosten, Unterhalt, Verwaltung)?
- Braucht es dafür die Karte (160), oder reicht eine Gliederung nach Clustern?

## Acceptance Criteria

<!-- fill: every AC measurable and testable; tag human-only checks with [manual] -->

- [ ] 

## Manual Verification

<!-- fill: "None", or which [manual] ACs block this ticket, or which checks moved to the collected manual-run ticket NNN -->

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

<!-- fill: "None" or the data that makes the tests prove something -->

## Progress Log

- 2026-12-31 07:15 · created as Draft
- 2026-12-31 11:50 · aus 370: ein Cluster wird heute ueber sein Tor-System erkannt; mehrere Cluster hinter einem Tor brauchen eine eigene Cluster-ID
- 2026-12-31 14:26 · Messung 2026-12-31 (SQLite, test env, 100 Planeten je Spieler, je 1 Mine): Welt-Tick 100=0,09s, 1000=1,2s, 10000=55s (143 MB); waechst staerker als linear
- 2026-12-31 18:04 · aus 379: Gouverneure ohne Abfahrtsgedaechtnis brauchen fuer eine aussichtslose Planung 0,23 s bei 14 Planeten, ggf. jeden Tick
- 2026-12-31 18:30 · aus 379 QA: FlightRouter::searchSupplied waechst steil mit teilweise gefuellten Stopps (6: 0,13 s, 12: 0,7 s, 14: 15 s je Tick und Route); bei 100 Planeten nicht haltbar
