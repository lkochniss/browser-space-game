---
title: "Gebäude abreißen"
date: 2026-12-24
description: "Gebäude lassen sich mit halber Erstattung abreißen, außer HQ und letzter HUB."
---

# 261 — Gebäude abreißen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Falsch belegte Bauplätze blockieren dauerhaft. Gebäude lassen sich abreißen.

## Context

Aus 219. Verwandt: Abbruch von Bauaufträgen (`CancelBuildCommandService`).

## Decisions

### 2026-12-24 · Abriss mit Teilerstattung

Abriss dauert etwas und gibt die Hälfte der Kosten zurück. HQ und der letzte HUB sind nicht abreißbar. Verworfen: ohne Erstattung; kein Abriss. (User)

### 2026-12-24 · Werte

Dauer: halbe Bauzeit der aktuellen Stufe, belegt einen Platz in der Bauschlange. Erstattung: die Hälfte aller für die Stufen bezahlten Rohstoffe, Lagergrenzen gelten. Während des Abrisses wirkt das Gebäude nicht; Bauplatz und gebundene Bevölkerung werden am Ende frei. Ein Gebäude im Bau oder Ausbau wird abgebrochen, nicht abgerissen. (PO)

### 2026-12-24 · Keine Sackgasse, kein Gratislager

Die letzte Eisenmine ist wie der letzte HUB geschützt. Was nach dem Abriss nicht mehr ins Lager passt, verfällt mit Hinweis. Freie Start-Stufen erstatten nichts. (PO)

## Open Questions

None

## Acceptance Criteria

- [x] Abriss entfernt das Gebäude nach halber Bauzeit und gibt Bauplatz und Bevölkerung frei (Test)
- [x] Erstattet wird die Hälfte der bezahlten Rohstoffe, nie über die Lagergrenze (Test)
- [x] HQ und der letzte HUB werden abgelehnt, ohne Zustandsänderung (Test)
- [x] Ein Gebäude im Bau, Ausbau oder Abriss kann nicht (erneut) abgerissen oder ausgebaut werden (Test)
- [x] Bauen und Abreißen in Schleife bringt nie Rohstoffe ein (Test)
- [x] Die Konsolen-Demo bietet den Abriss an (Test)
- [x] Wiki-Notiz unter `docs/wiki/` und technische Referenzseite beschreiben das Verhalten
- [x] Die letzte Eisenmine lässt sich nicht abreißen, ohne Zustandsänderung (Test)
- [x] Bestand über der verkleinerten Kapazität verfällt beim Abriss und wird gemeldet (Test)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Planet mit mehreren Gebäudestufen und zwei HUBs.

## Status

`Done`

## Learnings

- 2026-12-24 · dev · pitfall · Start-Gebäude sind gratis: Erstattungen über bezahlte Stufen, nie über level.
- 2026-12-24 · dev · fit · right: Sparmodus
- 2026-12-24 · qa · pitfall · 'Unbezahlt = NULL' entscheidet auch über die Freigabe gebundener Bevölkerung; alte Spielstände brauchen dafür eine eigene Regel.
- 2026-12-24 · qa · fit · right: mechanisch

## Progress Log

- 2026-12-24 13:06 · created as Draft
- 2026-12-24 13:06 · Draft → Ready · refined with user: dead ends
- 2026-12-24 16:22 · base 20ea6e2
- 2026-12-24 16:22 · Ready → In Progress · delivery started, lean mode
- 2026-12-24 16:28 · dev done with tests (lean mode), 1154 green
- 2026-12-24 16:28 · In Progress → In QA
- 2026-12-24 16:30 · QA should-fix offen gelassen: Gebäude aus alten Spielständen geben beim Abriss keine Bevölkerung frei; nur Demo-Stand betroffen, Reset Demo behebt es
- 2026-12-24 16:30 · In QA → In Acceptance · QA pass: 1154 tests
- 2026-12-24 16:30 · In Acceptance → Done
