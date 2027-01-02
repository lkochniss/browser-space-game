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
- **Blocked By**: 408
- **Dev Model**: opus

## Summary

Manche fremde Planeten sind verstrahlt. Dort fördern Minen dreimal so viel, dafür braucht die Kolonie einen erforschten und
laufend mit Bleibarren versorgten Schutz.

## Context

[Planets](../../development/reference/planets.md): sieben Typen, keine Gefahren. Vorkommen halten schon heute rund zwei
Spieljahre (255), Hunger wirkt langsam (265), eine ausgestorbene Kolonie wird Ruine (361).

## Decisions

### Eigenschaft statt Typ (2027-01-02, User)

Verstrahlung ist eine Eigenschaft zusätzlich zum Typ. Verworfen: achter Typ.

### Lohn (2027-01-02, User)

Dreifache Förderrate der Minen. Ein exklusiver Stoff folgt später. Verworfen: größere Vorkommen (bringen nichts), nur
doppelte Rate.

### Zugang und Ausfall (2027-01-02, User)

Nur in normalen fremden Systemen. Kolonisieren erst mit der Schutzforschung. Ohne Nachschub Warnung, sinkende Förderung und
langsames Sterben, die Kolonie bleibt rettbar.

### Wahrscheinlichkeit (2027-01-02, User)

Je Typ, höchstens 30 %, Startplanet nie, mindestens ein verstrahlter Planet je Galaxie: Erdähnlich 3 %, Ozean 8 %, Eis 15 %,
Wüste 20 %, Ödland 25 %, Vulkan 30 %. Vorgelegt waren auch 12 % für Gasriesen; der PO setzt 0 %, weil sie keine Vorkommen
haben und die dreifache Förderung dort nichts brächte.

### Vorhandene Spielstände (2027-01-02, User)

Unbesiedelte fremde Planeten werden nachträglich ausgewürfelt, besiedelte nie.

### Einzelregeln (2027-01-02, PO)

- Nicht im Heimatsystem und nicht im Außencluster.
- Das Gebäude Strahlenschutz verbraucht 1 Bleibarren je Stunde Spielzeit. Es steht beim Gründen bereits und belegt keinen Bauplatz.
- Das Kolonieschiff zu einem verstrahlten Planeten braucht zusätzlich 100 Bleibarren, die als Vorrat der Kolonie ankommen.
- Warnung in Konsole und Web, sobald der Vorrat keine 24 Stunden mehr reicht.
- Ohne Bleibarren: Förderung halb so hoch wie auf einem normalen Planeten, je Tag sterben 10 % der Einwohner, nie unter 10.
  Mit der nächsten Lieferung endet beides sofort.
- Die Dreifachförderung gilt für alle Minen, nicht für Versorger und Hütten.
- Die Forschung Strahlenschutz liegt auf derselben Stufe wie die für Titan.

### Dev-Modell

opus: wirkt auf Förderung, Bevölkerung, Kolonisation, Welt-Erzeugung und alte Spielstände.

### Dev-Hinweise

- `Planet::getResource`-Zeilen bei neuen Vorkommen und Kolonien anlegen (227: fehlende Zeile bricht Ticks ab).
- Ein neuer Dienst in `WorldTickService` bricht `WorldTickServiceTest`.
- Alte Spielstände laufen über `DemoSession`, nicht nur über Migrationen.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Neue Galaxien würfeln nach der Tabelle, mit mindestens einem und ohne Startplanet, Heimatsystem, Gasriese, Außencluster (Test)
- [ ] Alte Spielstände verstrahlen nur unbesiedelte fremde Planeten (Test)
- [ ] Konsole und Web zeigen die Verstrahlung eines erkundeten Planeten (Test)
- [ ] Ohne Forschung oder ohne die 100 Bleibarren wird die Kolonisation mit Grund abgelehnt, nichts ändert sich (Test)
- [ ] Mit versorgtem Schutz fördern Minen dreimal so viel wie auf demselben Typ ohne Verstrahlung (Test)
- [ ] Der Schutz verbraucht 1 Bleibarren je Stunde, die Warnung erscheint unter 24 Stunden Vorrat (Test)
- [ ] Ohne Vorrat halbe Förderung und 10 % Verluste je Tag bis höchstens auf 10; Lieferung beendet das (Test)
- [ ] Ein langer Zeitsprung und viele kurze ergeben denselben Stand (Test)
- [ ] Handelsrouten und Gouverneur können die Kolonie mit Bleibarren versorgen (Test)
- [ ] `planets.md` und die Wiki beschreiben Verstrahlung und Schutz (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Exklusiver Rohstoff | später, sobald er eine Verwendung hat |
| Weitere Gefahren (Gift, Beben) | später nach demselben Muster |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Planet`, `tests/Tick`, `tests/Ship`, `tests/Demo` | Kriterien oben |

## Fixtures Needed

Verstrahlte und normale Welt gleichen Typs und gleicher Größe mit gleicher Mine; Kolonie mit knappem Vorrat; alter Spielstand.

## Status

`Blocked`

## Progress Log

- 2027-01-02 11:51 · created as Draft
- 2027-01-02 11:55 · Draft → Blocked · refined, waits for lead chain
