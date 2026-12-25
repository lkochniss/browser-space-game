---
title: "Schiffe auf fremden Planeten nicht festsetzen"
date: 2026-12-25
description: "Aufgelöste Flotten und entladene Vorräte auf fremden Planeten lassen Schiffe für immer festsitzen."
---

# 335 — Schiffe auf fremden Planeten nicht festsetzen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Aufgelöste Flotten und entladene Vorräte auf fremden Planeten lassen Schiffe für immer festsitzen.

## Context

QA-Befund aus 328: Eine neue Flotte braucht einen eigenen Planeten, und `UnloadCargoCommandService` prüft den
Besitzer des Planeten nicht (Web und Konsole bieten nur eigene an).

## Decisions

Keine

## Open Questions

- Soll ein Schiff auf einem fremden Planeten allein heimfliegen dürfen, oder soll das Auflösen dort verboten sein?

## Acceptance Criteria

- [ ] Kein Weg im Spiel lässt ein Schiff dauerhaft festsitzen (Test je Weg).

## Progress Log

- 2026-12-25 12:48 · created as Draft
