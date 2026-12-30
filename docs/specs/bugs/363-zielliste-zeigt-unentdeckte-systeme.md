---
title: "Erkundung: Teleskop findet Systeme, Sonde zeigt Planeten"
date: 2026-12-28
description: "Teleskop zeigt nur Existenz und Entfernung eines Systems, erst eine Systemsonde zeigt die Planeten und macht sie zum Ziel."
---

# 363 — Erkundung: Teleskop findet Systeme, Sonde zeigt Planeten

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Galaxy
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Erkundung bekommt zwei Schritte mit Kosten und Wartezeit: Das Teleskop findet Systeme, eine Systemsonde fliegt hin und zeigt die Planeten.
Nur erkundete Systeme sind Ziele. Referenz: [probes.md](../../development/reference/probes.md), [discovery.md](../../development/reference/discovery.md).

## Repro Steps

1. Im Web die Schiffsseite öffnen: Die Zielliste enthält alle Systeme, auch unentdeckte.
2. In der Konsole `Planet kolonisieren` öffnen: alle Planeten, ohne Entdeckungsprüfung.
3. Eine Sonde bauen: Sie hat keine Wirkung.

## Expected vs Actual

Erwartet: Unbekanntes ist kein Ziel, und eine Sonde bringt Wissen.
Ist: Alles ist anfliegbar, das Teleskop deckt binnen einer Stunde alles auf, Sonden tun nichts.

## Root Cause

Entdeckung ist nur eine Anzeige auf der Galaxie-Seite. Zielprüfungen kennen sie nicht, Sonden haben keine Einsatzmechanik.

## Decisions

### Teleskop und Sonde (2026-12-28, User)

Teleskop: Das System existiert, mit Entfernung. Sonde: Planeten mit Typ, Größe und Vorkommen. Verworfen: Teleskop zeigt alles.

### Sonde ist verbraucht (2026-12-28, User)

Eine Sonde je System. Sie fliegt hin und bleibt dort. Die Flugzeit hängt an der Entfernung.

### Ohne Sonde kein Ziel (2026-12-28, User)

Kein Flug und keine Kolonisation in ein nicht erkundetes System. Das Heimatsystem ist erkundet.

### Nur die Systemsonde (2026-12-28, User)

Orbital- und Tiefensonde verschwinden aus den Menüs, bis sie eine Wirkung haben.

### Teleskop findet die nächsten zuerst (2026-12-28, User)

Nach Schritten vom Heimatsystem, bei Gleichstand wie bisher aus Seed und Tick. Das Tempo bleibt bis nach dem ersten Spieltest.

### Flugzeit und Altstände (2026-12-28, PO)

600 Sekunden je Schritt vom Bauplaneten der Sonde, mindestens ein Schritt. Kosten und Bauzeit bleiben.
Alte Spielstände: Systeme mit eigener Kolonie, eigenem Schiff oder Flugziel darin gelten als erkundet, alle anderen entdeckten nur als entdeckt. Laufende Flüge kommen an.

### Dev-Modell (2026-12-28, PO)

opus: neuer Zustand, Migration, Zielprüfung an vielen Stellen.

### Dev-Hinweise

- `PlayerSystemDiscovery`, `TelescopeDiscoveryService`, `GalaxyOverviewService`, `SolarSystem::stepsTo()`, `HomeDistance`, `FlightPlanner`, `ProbeCostConfig`.
- Prüfung in den Spielaktionen, nicht nur in den Auswahllisten. POIs, Handelsrouten, Fraktionen und Gouverneur auf Ziele in nicht erkundeten Systemen prüfen und berichten.

## Open Questions

None

## Acceptance Criteria


- [ ] Nach dem Claim ist genau das Heimatsystem erkundet.
- [ ] Ein entdecktes, nicht erkundetes System zeigt in Konsole und Web nur Name und Entfernung, keine Planeten. Unentdeckte Systeme stehen in keiner Zielliste.
- [ ] Eine neue Spielaktion schickt eine fertige Systemsonde in ein entdecktes, nicht erkundetes System. Sie kommt nach 600 Sekunden je Schritt an, auch ohne Spieler über den Welt-Lauf; danach ist das System erkundet und die Sonde verbraucht.
- [ ] Abgelehnt ohne Zustandsänderung: fremde oder unfertige Sonde, unentdecktes System, bereits erkundet, eine Sonde dorthin unterwegs.
- [ ] Jeder Flug und jede Kolonisation auf ein System oder einen Planeten in einem nicht erkundeten System wird in der Spielaktion abgelehnt.
- [ ] Orbital- und Tiefensonde lassen sich nicht mehr bauen.
- [ ] Das Teleskop deckt das System mit den wenigsten Schritten vom Heimatsystem zuerst auf.
- [ ] Konsole und Web bieten Sonde bauen und losschicken, mit Ankunftszeit unterwegs.
- [ ] Alte Spielstände werden nach der Entscheidung umgestellt; kein laufender Flug hängt.
- [ ] Referenz und Wiki beschreiben beide Schritte.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Teleskop-Tempo | nach dem ersten Spieltest |
| Wirkung für Orbital- und Tiefensonde | eigenes Ticket |
| POI-Entdeckung (087) | eigenes Ticket |

## Affected Tests

| Test | What is added |
|------|---------------|
| Discovery-, Probe-, Flight- und Kolonisationstests | neue Regeln; Flüge brauchen erkundete Ziele |

## Fixtures Needed

Galaxie mit Systemen in 1, 2 und mehr Schritten; alter Spielstand mit Kolonie und Flug in fremde Systeme.

## Status

`In Progress`

## Progress Log

- 2026-12-28 04:07 · created as Draft
- 2026-12-28 08:54 · Draft → Ready · Erkundung mit User 2026-12-28 entschieden
- 2026-12-30 10:49 · base 4a218f2
- 2026-12-30 10:49 · Ready → In Progress · delivery started
