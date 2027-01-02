---
title: "Bleierz und Bleiabschirmung"
date: 2027-01-02
description: "Neue Kette von Bleierz zu Bleibarren; Grundlage für den Schutz verstrahlter Planeten."
---

# 408 — Bleierz und Bleiabschirmung

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Resource
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Neue Kette Bleierz, Bleimine, Bleischmelze, Bleibarren. Sie ist die Versorgungsgrundlage für den Schutz auf verstrahlten
Planeten (407).

## Context

[Planets](../../development/reference/planets.md): Vorkommen je Typ; garantiert ist heute nur eine Ozean- sowie eine Eis- oder
Vulkanwelt je Galaxie. [Resources](../../development/reference/resources.md) und
[Buildings](../../development/reference/buildings.md): bestehende Paare aus Mine und Hütte.

## Decisions

### Neue Kette (2027-01-02, User)

Der Schutz verbraucht ein neues Bleiprodukt. Verworfen: vorhandene Barren, nur Energie.

### Vorkommen (2027-01-02, User)

Bleierz liegt auf Ödland und Vulkan. Verworfen: Asteroidenfelder, Heimatvorkommen.

### Vorhandene Spielstände (2027-01-02, User)

Unbesiedelte fremde Planeten bekommen die Vorkommen nachträglich, besiedelte nicht.

### Einzelregeln (2027-01-02, PO)

- Das Produkt heißt Bleibarren. Mine und Schmelze folgen Kosten, Dauer, Ertrag, Lageranteil und Bedienung des Paars für
  Kupfer; die Forschung zum Freischalten liegt auf derselben Stufe wie die für Aluminium.
- Jede Galaxie hat mindestens eine fremde Ödland- oder Vulkanwelt.
- Hat ein alter Spielstand keine unbesiedelte Ödland- oder Vulkanwelt, bekommt ein unbesiedelter fremder Planet eines anderen
  Typs das Vorkommen, damit Blei erreichbar bleibt.

### Dev-Modell

opus: neue Rohstoffe und Gebäude durch alle Schichten, dazu Umbau alter Spielstände.

### Dev-Hinweise

- Neue Spalten und Tabellen auch in `DemoSession` nachziehen, eine Migration allein lehnt alte Spielstände ab.
- Neue Ablehnungen brauchen `RefusalText` und einen Fall in `RefusalTextTest`.
- Änderungen an Vorkommen und Erträgen brechen Tests in Tick, Trade, GameState, Building, Common und Playthrough.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Neue Galaxien haben Bleierz auf jeder Ödland- und Vulkanwelt und mindestens eine solche fremde Welt (Test)
- [ ] Alte Spielstände bekommen die Vorkommen nach den Einzelregeln, besiedelte Planeten bleiben unverändert (Test)
- [ ] Nach der Forschung lassen sich Bleimine und Bleischmelze in Konsole und Web bauen und liefern Bleibarren (Test)
- [ ] Bleierz und Bleibarren lassen sich lagern, verladen und über Handelsrouten liefern (Test)
- [ ] Vom echten Start aus ist die erste Bleibarre erreichbar, ohne Demo-Guthaben (Test)
- [ ] `resources.md`, `buildings.md`, `planets.md`, `research.md` und die Wiki beschreiben die Kette (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Verstrahlung und Schutzgebäude | 407 |
| Weitere Verwendungen für Blei | eigenes Ticket, falls gewünscht |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Planet`, `tests/Building`, `tests/Resource`, `tests/Demo` | Kriterien oben |

## Fixtures Needed

Alter Spielstand mit besiedelter und unbesiedelter Ödlandwelt, einer ganz ohne.

## Status

`Ready`

## Progress Log

- 2027-01-02 11:54 · created as Draft
- 2027-01-02 11:55 · Draft → Ready · decided with user 2027-01-02
