---
title: "Eigene Raumstation: Lager, Versorgung, Reparatur"
date: 2027-01-01
description: "Eine übernommene Station ist Umschlagplatz, Tankstelle und Werft im fremden System."
---

# 402 — Eigene Raumstation: Lager, Versorgung, Reparatur

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: POI
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Eine übernommene Station ist eine kleine, ausbaubare Basis im fremden System, vor allem Lager, die man von Planeten aus
versorgen muss.

## Context

Stationen gibt es als POI ([POI](../../development/reference/poi.md)); übernommen werden sie nach 175.

## Decisions

### Nutzen (2027-01-01, User)

Lager und Umschlag, Tanken und Vorräte, Reparatur. Handel mit NPC-Flotten und Spielern gibt es nur an Stationen (403).

### Station als Basis (2027-01-01, User)

Ausbaubar wie ein Planet, primär Lager. Sie braucht Nahrung, Wasser und Sauerstoff. Versorger-Gebäude gibt es,
vergleichsweise teuer; die Bevölkerung ist viel kleiner als auf Planeten. Eine Raumwerft ist immer als Modul da und
ausbaubar, ein Handelsstützpunkt kommt später dazu. Alle Module passen in eine Station. Außer dem Handelszentrum ist
alles auf Stufe 1 gebaut, je Gebäude gibt es Limits. Kein Gouverneur. Rohstoffe heranzukarren ist die Aufgabe.
Mangel wirkt wie auf Planeten (Einwohner sterben, leere Station lässt sich neu besiedeln, Lager bleibt). Bauschlange wie
auf Planeten. Verworfen: feste drei Funktionen; Produktion über Versorger hinaus.

### Werte (2027-01-01, PO)

- Start nach Übernahme: Lager, Raumwerft, Habitat, Wasser-, Nahrungs- und Sauerstoffversorger, je Stufe 1.
- Höchststufen: Lager 10, Habitat 3, Raumwerft 5, Versorger 3.
- Lager 5000 m³ je Stufe (User: "mehr Lager", 2027-01-01; vorher 2000). Habitat 50 Einwohner je Stufe.
- Ein Versorger liefert halb so viel wie auf einem erdähnlichen Planeten und kostet das Dreifache.
- Keine Minen, keine Hütten.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Nach der Übernahme stehen die Startmodule auf Stufe 1; Handelszentrum, Minen und Hütten gibt es nicht (Test)
- [ ] Ausbau bis zur Höchststufe mit Bauschlange wie auf Planeten, darüber Ablehnung mit Grund (Test)
- [ ] Die Station verbraucht Wasser, Nahrung und Sauerstoff; bei Mangel sterben Einwohner, eine leere Station behält ihr Lager und lässt sich neu besiedeln (Test)
- [ ] Transporter und Handelsrouten laden und entladen an der Station (Test)
- [ ] Flotten versorgen sich aus dem Stationslager, beschädigte Schiffe werden an der Werft repariert (Test)
- [ ] Ein Gouverneur lässt sich der Station nicht zuweisen (Test)
- [ ] Konsole und Web zeigen Lager, Module, Bevölkerung und Mangel (Test)
- [ ] `poi.md`, `trade.md`, `ships.md` und die Wiki beschreiben es (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/POI`, `tests/Trade`, `tests/Ship` | Kriterien oben |

## Fixtures Needed

Eigene Station im fremden System.

## Status

`Ready`

## Progress Log

- 2027-01-01 14:10 · created as Draft
- 2027-01-01 14:11 · Draft → Ready · user decided 2027-01-01
