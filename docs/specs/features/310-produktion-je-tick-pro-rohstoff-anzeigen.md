---
title: "Produktion je Tick pro Rohstoff anzeigen"
date: 2026-12-25
description: "Die Web-Oberflaeche zeigt je Rohstoff, wie viel pro Tick dazukommt (User-Wunsch 2026-12-25)."
---

# 310 — Produktion je Tick pro Rohstoff anzeigen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: frontend
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Die Rohstofftabelle zeigt je Rohstoff, wie viel pro Tick dazukommt.

## Context

Web-Statusseite ([Demo](../../development/reference/demo.md#web-startseite-t-034-t-045)).

## Decisions

### Netto je Tick (2026-12-25, PO)

Angezeigt wird die Änderung beim nächsten Tick aus Förderung, Verarbeitung und Verbrauch, so wie der Tick sie rechnen würde (Strommangel, Grenze, volles Lager eingerechnet). Ein Minus ist als Verbrauch erkennbar. Die Werte kommen aus dem Server, keine Rechnung im Template.

## Open Questions

Keine

## Acceptance Criteria

- [x] Die Tabelle "Rohstoffe" hat eine Spalte "je Tick"; der Wert jedes Rohstoffs entspricht der Bestandsänderung durch einen ausgeführten Tick (Test vergleicht beide, mit Mine, Versorger, Verbrauch und Hütte).
- [x] An der Grenze bzw. bei vollem Lager steht 0 mit dem Grund als Text (WebTest).
- [x] Strommangel ist eingerechnet (Test).
- [x] Die Anzeige ändert keinen Zustand (Test).
- [x] Bei 360 px ist die Spalte ohne seitliches Rollen sichtbar.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Verlauf oder Prognose über mehrere Ticks, Konsole | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Status- und Service-Tests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · pitfall · Simulationen auf Kopien müssen StockLedger::trial() nutzen, sonst entstehen falsche Überlauf-Hinweise; der Kürzungsgrund muss beim Buchen erfasst werden, nicht am Endbestand.
- 2026-12-25 · dev · fit · hard: Kopien, gemeinsamer Ledger, Tickzeit
- 2026-12-25 · doc · fit · right: drei Seiten
- 2026-12-25 · tester · fit · right: diskriminierende Fixtures
- 2026-12-25 · qa · fit · hard: Nebenwirkungen prüfen
- 2026-12-25 · qa · pitfall · 360-px-Messung im Chrome-iframe: iframe höher als die Seite machen, sonst täuscht die Scrollleiste Überlauf vor.

## Progress Log

- 2026-12-25 04:55 · created as Draft
- 2026-12-25 07:17 · Draft → Ready · vom User bestätigt
- 2026-12-25 07:37 · base c63ddfd
- 2026-12-25 07:37 · Ready → In Progress · delivery started
- 2026-12-25 07:43 · dev done: TickPreviewService runs the tick engine on copies; 1527 green; PO: recycling/refunds count, next tick after now
- 2026-12-25 07:47 · tests: AC1-4 mapped, AC5 checked by dev at 360 px; 1544 green; PO: research start and fleet unloading are orders, not part of the value
- 2026-12-25 07:47 · In Progress → In QA
- 2026-12-25 07:50 · In QA → In Acceptance · QA pass: 1544 PHP, 21 JS
- 2026-12-25 07:50 · In Acceptance → Done · PO accepted
