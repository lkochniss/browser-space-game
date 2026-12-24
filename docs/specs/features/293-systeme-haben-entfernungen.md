---
title: "Systeme haben Entfernungen"
date: 2026-12-24
description: "Jeder Flug in ein fremdes System dauert gleich lang."
---

# 293 — Systeme haben Entfernungen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Jeder Flug in ein fremdes System dauert gleich lang.

## Context

Reisen wachsen Schritt für Schritt, Kolonien sind Tankpunkte.

## Decisions

### 2026-12-24 · Entfernung

6 Stunden je Schritt; ein bis zwei Systeme weiter soll bezahlbar sein. (User)

### 2026-12-24 · Reichweiten

Mittlerer Transporter und Bergungsschiff 144 statt 96, falls 96 die Zusage nicht erfüllt. (PO)

## Open Questions

Keine

## Acceptance Criteria

- [x] Jedes System hat eine Position; neue und bestehende Spielstände (Test)
- [x] Ein Flug dauert 6 Stunden je Schritt, geteilt durch das Schiffstempo; im selben System wie bisher (Test)
- [x] Mindestens ein System liegt 1 Schritt von der Heimat, keines ohne Vorgänger in höchstens 2 Schritten (Test)
- [x] Alle Schiffe außer dem kleinen Transporter erreichen 2 Schritte hin und zurück, der kleine 1 Schritt, das Kolonieschiff 2 Schritte hin (Test je Typ)
- [x] Wiki-Notiz und technische Referenzseite beschreiben das Verhalten

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-24 · qa · pitfall · Längere Flugzeiten ändern auch die Rückflugreserve: alte Stände mit dünnem Tank an fremden Planeten testen.

## Progress Log

- 2026-12-24 18:24 · created as Draft
- 2026-12-24 18:24 · Draft → Ready · user agreed concept 2026-12-24
- 2026-12-24 18:24 · base 7f2b2ad
- 2026-12-24 18:24 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 18:40 · In Progress → In QA · dev done, 1267 green
- 2026-12-24 18:43 · In QA → In Acceptance
- 2026-12-24 18:43 · In Acceptance → Done
