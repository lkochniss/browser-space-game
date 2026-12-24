---
title: "Baumenü nennt fehlenden Lagerplatz"
date: 2026-12-24
description: "Liegen Kosten über der Lagergrenze eines Rohstoffs, sagt das Spiel, was zu tun ist."
---

# 263 — Baumenü nennt fehlenden Lagerplatz

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Mit den Lagergrenzen aus 257 kann ein Bau mehr verlangen, als je gelagert wird (z. B. großer Transporter: 1000 Eisenbarren bei 333 Grenze). Der Spieler erfährt das heute nicht.

## Context

Folgt auf 257. Grenze: `Planet::getStorageLimitQuantity`, Kapazität je Art: `StorageKind`.

## Decisions

### 2026-12-24 · Hinweis statt Automatik

Das Spiel nennt den Rohstoff, die Grenze und den nötigen Schritt (Grenze anheben oder Depot der Art ausbauen). Grenzen werden nicht selbst geändert. (User: Ticket gewünscht; Ausgestaltung PO)

## Open Questions

None

## Acceptance Criteria

- [x] Im Baumenü der Konsole sind Gebäude, Schiffe, Sonden und Forschungen markiert, deren Kosten über der Grenze eines Rohstoffs liegen (Test)
- [x] Wird eine solche Aktion wegen fehlender Rohstoffe abgelehnt, nennt die Meldung Rohstoff, Grenze und ob die Grenze anzuheben oder das Depot der Art auszubauen ist (Test)
- [x] Liegen die Kosten unter der Grenze, erscheint kein Hinweis (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben den Hinweis

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Planet mit Grundlager; Bau mit 1000 Eisenbarren.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Konsolentests mit vollem Auswahltext brechen, wenn das Label einen Zusatz bekommt (Endlosschleife bis Speicherende): Index wählen.
- 2026-12-24 · dev · fit · right: Sparmodus
- 2026-12-24 · qa · fit · right: Konsole und kleiner Dienst

## Progress Log

- 2026-12-24 13:13 · created as Draft
- 2026-12-24 13:13 · Draft → Ready · user asked for the ticket
- 2026-12-24 16:30 · base 3f90a2b
- 2026-12-24 16:30 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:33 · In Progress → In QA · dev done, 1159 green
- 2026-12-24 16:33 · In QA → In Acceptance · QA pass: 1159 tests
- 2026-12-24 16:33 · In Acceptance → Done
