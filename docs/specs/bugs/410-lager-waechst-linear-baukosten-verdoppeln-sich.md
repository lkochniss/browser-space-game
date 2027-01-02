---
title: "Lager wächst linear, Baukosten verdoppeln sich"
date: 2027-01-02
description: "Depots fassen je Stufe gleich viel mehr, Ausbaukosten verdoppeln sich: höhere Stufen werden unbezahlbar, auch beim Depot selbst."
---

# 410 — Lager wächst linear, Baukosten verdoppeln sich

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Building
- **Blocked By**: 398
- **Dev Model**: opus

## Summary

Depots fassen je Stufe gleich viel mehr, die Ausbaukosten verdoppeln sich. Die Kapazität wächst künftig so mit, dass ein
Ausbau neben der laufenden Produktion ins Lager passt.

## Context

[Buildings](../../development/reference/buildings.md): `Building::getStorageVolume()` rechnet Beitrag mal Stufe. Die Kosten
steigen bis Stufe 4 je Stufe um das 1,5-fache, danach um das 2-fache (364), ab Stufe 20 mit Aufschlag. Lagergrenzen je
Rohstoff und Schüttgut-Anteile (357) teilen die Kapazität auf.

## Decisions

### Anforderung (2027-01-02, User)

Das Lager darf Rohstoffe begrenzen, aber ein Ausbau darf nicht daran scheitern, dass man andere Produktionen einstellen oder
drosseln muss. Auch ein belieferter Planet braucht genug freien Platz. Min-Maxing liegt an anderen Stellen. Verworfen:
lineares Wachstum.

### Höchstens die Hälfte (2027-01-02, User)

Der nächste Ausbau belegt höchstens die Hälfte des Lagers. Verworfen: ein Drittel, drei Viertel.

### Träger (2027-01-02, User)

Der Träger verlangt nach dem Umbau wieder Raumwerft Stufe 10.

### Einzelregeln (2027-01-02, PO)

- "Etwa so hoch ausgebaut" heißt: höchstens 3 Depots je Lagerart auf der Stufe, die das Gebäude gerade hat, mindestens
  Stufe 1.
- Die Kapazität verdoppelt sich je Depot-Stufe, ab Stufe 20 mit demselben Aufschlag wie die Kosten. Reicht das nicht für die
  Hälfte-Regel, steigt der Grundwert der Stufe 1. Gilt für jedes Gebäude, das Lager gibt.
- Kein vorhandenes Lager wird kleiner.

### Dev-Modell

opus: Lagergrenzen wirken auf Förderung, Verluste, Abbruch-Erstattung und Anzeigen an vielen Stellen.

### Dev-Hinweise

- Änderungen an Grundwerten brechen Tests in Tick, Trade, GameState, Building, Common und Playthrough.
- `WarshipReachabilityTest` prüft Erreichbarkeit über echte Befehle und lässt sich wiederverwenden.
- Rundungen nur über `Rounding`.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Jeder Ausbau jedes Gebäudes bis Stufe 15 belegt mit den Depots aus den Einzelregeln höchstens die Hälfte jeder
  betroffenen Lagerart (Test über alle Gebäude)
- [ ] Kein Lagergebäude fasst auf irgendeiner Stufe weniger als vorher (Test)
- [ ] Der Träger verlangt Raumwerft Stufe 10 und ist auf einem erreichbaren Planeten baubar (Test)
- [ ] Alte Spielstände laden mit den neuen Kapazitäten, Bestände und Lagergrenzen bleiben (Test)
- [ ] `buildings.md`, `resources.md`, `ships.md` und die Wiki beschreiben das Wachstum (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Baukosten und Förderwerte | bleiben; nur das Lager ändert sich |
| Lagerhinweis bei Lagerhausgütern | 409 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Building`, `tests/Planet`, `tests/Ship`, `tests/Demo` | Kriterien oben |

## Fixtures Needed

Gebäude und Depots je Stufe aus den echten Configs; alter Spielstand mit gefüllten Depots.

## Status

`Ready`

## Progress Log

- 2027-01-02 12:13 · created as Draft
- 2027-01-02 12:24 · Draft → Blocked · refined with user 2027-01-02
- 2027-01-02 12:26 · Blocked → Ready · blockers done
