---
title: "Tutorial-Popup bei neuen Funktionen"
date: 2027-01-02
description: "Wird eine Funktion freigeschaltet, erklärt ein Popup sie einmal kurz, mit Knopf zur Seite und Link ins Wiki."
---

# 413 — Tutorial-Popup bei neuen Funktionen

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Web
- **Blocked By**: 412
- **Dev Model**: opus

## Summary

Wird eine Funktion freigeschaltet, erklärt ein Popup sie einmal: was neu ist, was der erste Schritt ist, mit Knopf zur Seite
und Link ins Wiki.

## Context

Freischaltungen hängen an Gebäuden und Forschung ([Buildings](../../development/reference/buildings.md),
[Research](../../development/reference/research.md)); sie passieren auch, während niemand spielt. Ein Einstieg mit Quests
ist getrennt geplant (120).

## Decisions

### Neue Bereiche (2027-01-02, User)

Popup nur bei neuen Funktionen, nicht bei jeder Stufe oder jedem Gebäude. Verworfen: jede Freischaltung; auch beim ersten
Seitenbesuch.

### Kurztext plus Wiki (2027-01-02, User)

Drei bis vier Sätze, Knopf zur Seite, Wiki-Link. Verworfen: Schritt-für-Schritt-Führung.

### Einmal, abschaltbar (2027-01-02, User)

Jedes Popup einmal, alle abschaltbar, später in einer Liste nachlesbar. Alte Spielstände bekommen nichts rückwirkend.
Verworfen: ohne Liste; rückwirkend.

### Einzelregeln (2027-01-02, PO)

- Funktionen: Forschung, Galaxie und Sonden, Schiffbau und Flotten, Bergung, Kolonisation, Handelsrouten, Gouverneure,
  Kampf, Sternentor.
- Freigeschaltet heißt: Die erste Aktion der Funktion ist zum ersten Mal möglich, abgesehen von Rohstoffen.
- Mehrere neue Popups kommen nacheinander beim nächsten Seitenaufruf.
- Gemerkt wird je Spieler im Spielstand, nicht im Browser. Nur Web.

### Dev-Modell

opus: neuer Zustand je Spieler, alte Spielstände, Erkennung über viele Bereiche.

### Dev-Hinweise

- Neue Tabellen und Spalten auch in `DemoSession` nachziehen.
- Wiki-Link über den Baustein aus 412.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Jede Funktion aus den Einzelregeln zeigt ihr Popup beim ersten Seitenaufruf nach der Freischaltung, auch wenn diese in der Abwesenheit geschah (Test)
- [ ] Ein geschlossenes Popup kommt nicht wieder, auch in einem anderen Browser (Test)
- [ ] Das Popup nennt die Funktion, den ersten Schritt, hat einen Knopf zur Seite und den Wiki-Link (Test)
- [ ] Popups lassen sich abschalten und wieder einschalten; alle freigeschalteten Texte stehen in einer Liste (Test)
- [ ] Alte Spielstände zeigen für schon Freigeschaltetes kein Popup, die Liste enthält es (Test)
- [ ] Das Popup ist per Tastatur bedienbar, schließt mit Escape und passt bei 360 px (Code-Durchsicht)
- [ ] `demo.md` und die Wiki beschreiben die Popups (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Quests mit Belohnung | 120 |
| Popups in der Konsole | nur Web |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Controller`, `tests/GameState`, `tests/Demo` | Kriterien oben |

## Fixtures Needed

Neuer Spielstart, Spielstand kurz vor jeder Freischaltung, alter Spielstand mit mehreren Funktionen.

## Status

`Blocked`

## Progress Log

- 2027-01-02 12:41 · created as Draft
- 2027-01-02 12:41 · Draft → Blocked · refined with user 2027-01-02
