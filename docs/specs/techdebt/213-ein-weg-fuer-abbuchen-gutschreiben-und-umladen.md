---
title: "Ein Weg für Abbuchen, Gutschreiben und Umladen"
date: 2026-12-24
description: "Alle Bestandsänderungen (Rohstoffe und Bevölkerung) laufen über eine Stelle: nie negativ, Lager-Obergrenze, Heimatplanet der gebundenen Bevölkerung"
---

# 213 — Ein Weg für Abbuchen, Gutschreiben und Umladen

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: Architecture
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Alle Bestandsänderungen (Rohstoffe und Bevölkerung) laufen über eine Stelle: nie negativ, Lager-Obergrenze, Heimatplanet der gebundenen Bevölkerung.

## Context

Jeder Service rechnet selbst. Daraus folgen E2, E6 und B4. Siehe [Architektur-Review](../../development/architecture-review-2026-12-24.md), Punkt 3.

## Decisions

### 2026-12-24 · Lager voll

Für die Förderung und Produktion ersetzt durch "Minen bei vollem Lager": dort pausiert sie. Verfallen nur noch Entladen, Recycling und Erstattungen.

Überschuss verfällt, mit Hinweis. Die Grenze gilt überall, auch beim Entladen, Recycling und bei Erstattungen. Verworfen: Produktion pausiert; Überlaufen erlaubt. (User)

### 2026-12-24 · Minen bei vollem Lager

Minen pausieren: das Vorkommen schrumpft nicht. Hütten verbrauchen keinen Einsatz, wenn für das Ergebnis kein Platz ist. Verworfen: weiter fördern und verfallen lassen. (User)

### 2026-12-24 · Demo-Guthaben

Das Demo-Startguthaben passt ins Lager, die Sonderbuchung für die Demo entfällt. (User)

## Open Questions

None

## Acceptance Criteria

- [x] Keine Buchung ergibt einen negativen Bestand (Test)
- [x] Keine Gutschrift überschreitet das Lagervolumen; der Überschuss folgt einer festgelegten Regel (Test)
- [x] Gebundene Bevölkerung kennt ihren Heimatplaneten und wird dort freigegeben (Test)
- [x] Ein Test verbietet direkte Bestandsänderungen außerhalb dieser Stelle
- [x] Beim Entladen auf einen vollen Planeten bleibt die nicht aufgenommene Bevölkerung an Bord (Test)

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

## Learnings

- 2026-12-24 · dev · pitfall · Neue gemappte Spalten machen alte Demo-Spielstände ungültig: Eintrag wie ADDED_SHIP_COLUMNS plus Backfill in DemoSession.
- 2026-12-24 · dev · pitfall · Hunger tötet auch gebundene Bevölkerung: Freigaben immer über StockLedger::releasePopulation(), das kappt.
- 2026-12-24 · dev · fit · right: 20 Aufrufstellen und Schema-Änderung
- 2026-12-24 · tester · pitfall · Demo-Guthaben liegt weit über dem Lagerlimit: vor Lagerplatz-Tests erst verbrauchen.
- 2026-12-24 · tester · fit · right: Flotten und Lager aufbauen
- 2026-12-24 · dev · pitfall · Planet::getStorageVolumeFree(null) ignoriert Gebäude mit Fertigstellungszeit: in Tests die Spielzeit übergeben.
- 2026-12-24 · po · gap · Die Regel 'Lager voll' unterschied nicht zwischen Förderung und Gutschrift: vor Ready klären, was mit endlichen Vorkommen passiert.
- 2026-12-24 · qa · pitfall · Vorratsdauer nie durch Division angeben: Wachstum erhöht Verbrauch und belegt Lager (10 m³ je Person); mit TimeAdvanceService simulieren.
- 2026-12-24 · qa · fit · right: viele Aufrufstellen, Schema, Bevölkerungsregeln

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-24 10:58 · Draft → Ready · refined with user: integrity rules
- 2026-12-24 12:15 · base 3fe9d35
- 2026-12-24 12:15 · Ready → In Progress · delivery started
- 2026-12-24 12:26 · dev done: StockLedger, home planet columns, 892 tests
- 2026-12-24 12:38 · In Progress → In QA
- 2026-12-24 12:45 · In QA → In Acceptance · QA pass: 945 tests
- 2026-12-24 12:45 · In Acceptance → Done
