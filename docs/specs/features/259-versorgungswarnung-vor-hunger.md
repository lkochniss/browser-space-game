---
title: "Versorgungswarnung vor Hunger"
date: 2026-12-24
description: "Die Bevölkerung wächst wie bisher; der Spieler wird rechtzeitig vor Mangel gewarnt."
---

# 259 — Versorgungswarnung vor Hunger

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die Bevölkerung wächst bis zur HUB-Grenze, auch wenn die Versorger dafür nicht reichen. Das bleibt so; der Spieler wird vorher gewarnt.

## Context

Aus 219. Siehe [Population](../../development/reference/population.md).

## Decisions

### 2026-12-24 · Wachsen mit Warnung

Wachstum bleibt, mit deutlicher Warnung vor Mangel. Verworfen: Wachstum nur bei Überschuss; Untergrenze auf der Heimat. (User)

### 2026-12-24 · Auslöser

Warnung je Versorgungsgut (Wasser, Nahrung), wenn beim heutigen Stand Vorrat und Produktion keine 96 Ticks (ein Spieltag) mehr reichen, oder wenn die fertigen Versorger die Bevölkerung an der HUB-Grenze nicht versorgen können. Ausgabe in Konsolen-Status, nach dem Vorspulen und auf der Web-Startseite. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Reicht Vorrat plus Produktion für Wasser oder Nahrung weniger als 96 Ticks, nennt der Status das Gut und die verbleibenden Ticks (Test)
- [x] Können die fertigen Versorger die Bevölkerung an der HUB-Grenze nicht versorgen, nennt der Status das Gut (Test)
- [x] Bei ausreichender Versorgung erscheint keine Warnung (Test)
- [x] Konsolen-Status, Vorspulen und Web-Startseite zeigen die Warnung (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Planet mit je einem Versorger und wachsender Bevölkerung.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · aha · getOutputPerTick() und getDemandPerTick() sind die gemeinsame Quelle für Versorgungs-Prüfungen.
- 2026-12-24 · dev · fit · right: lesende Prognose
- 2026-12-24 · tester · fit · right: Rundung und Stufen beachten
- 2026-12-24 · qa · gap · Prognose-gegen-Tick-Tests brauchen auch einen Fall an der Lagergrenze.
- 2026-12-24 · qa · fit · right: lesende Prognose

## Progress Log

- 2026-12-24 13:06 · created as Draft
- 2026-12-24 13:06 · Draft → Ready · refined with user: dead ends
- 2026-12-24 14:38 · base aab287e
- 2026-12-24 14:38 · Ready → In Progress · delivery started
- 2026-12-24 14:41 · dev done: forecast 96 ticks and HUB cap check, console and home page
- 2026-12-24 14:43 · In Progress → In QA
- 2026-12-24 14:45 · In QA → In Acceptance · QA pass: 1127 tests
- 2026-12-24 14:45 · In Acceptance → Done
