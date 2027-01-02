---
title: "Verstrahlte Planeten: viel Ertrag, Schutz nötig"
date: 2027-01-02
description: "Manche fremde Planeten sind verstrahlt: deutlich mehr Rohstoff, aber nur mit erforschtem und versorgtem Schutz."
---

# 407 — Verstrahlte Planeten: viel Ertrag, Schutz nötig

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Planet
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Manche fremde Planeten sind verstrahlt. Sie lohnen sich deutlich mehr als andere, brauchen aber einen erforschten und
laufend versorgten Schutz.

## Context

[Planets](../../development/reference/planets.md): sieben Typen mit Verbrauch, Versorger-Ertrag, Vorkommen und Förder-Boni,
keine Gefahren. Vorkommen halten schon heute rund zwei Spieljahre (255), Hunger wirkt langsam (265), eine ausgestorbene
Kolonie wird Ruine (361).

## Decisions

### Eigenschaft statt Typ (2027-01-02, User)

Verstrahlung ist eine Eigenschaft zusätzlich zum Planetentyp. Verworfen: achter Planetentyp.

### Lohn in Stufen (2027-01-02, User)

Dieses Ticket: mehr von bekannten Rohstoffen (angedacht 3- bis 5-fach, siehe offene Frage). Ein exklusiver Stoff folgt
später, wenn er eine Verwendung hat. Verworfen: exklusiver Stoff sofort.

### Mittleres Spiel (2027-01-02, User)

Verstrahlte Planeten liegen in normalen fremden Systemen. Verworfen: erst im Außencluster.

### Ohne Forschung gesperrt (2027-01-02, User)

Kolonisieren geht erst mit der Schutzforschung, die Ablehnung nennt den Grund. Verworfen: siedeln mit Verlusten.

### Ausfall des Schutzes (2027-01-02, User)

Warnung vorher, Förderung sinkt, Einwohner sterben langsam, die Kolonie bleibt rettbar. Verworfen: nur Förderstopp;
schnelles Aussterben.

## Open Questions

- Lohn: Förderrate, Menge oder beides? Die Menge allein bringt nichts, Vorkommen reichen schon zwei Spieljahre.
- Was verbraucht das Schutzgebäude?
- Wie häufig, und was passiert in vorhandenen Spielständen?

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

- 2027-01-02 11:51 · created as Draft
