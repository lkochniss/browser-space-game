---
title: "Wiki-Bot spielt im Web und folgt Tutorial und Hilfe-Links"
date: 2027-01-02
description: "Der Bot spielt die Web-Demo und findet die nächsten Schritte über Popups und ?-Symbole; andere Wiki-Seiten erreicht er nur über Links."
---

# 414 — Wiki-Bot spielt im Web und folgt Tutorial und Hilfe-Links

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: None
- **Domain**: Web
- **Blocked By**: 413
- **Dev Model**: sonnet

## Summary

Der Wiki-Bot spielt die Web-Demo und findet die nächsten Schritte über Tutorial-Popups und ?-Symbole. Andere Wiki-Seiten
erreicht er nur über Links.

## Risk If Ignored

Ob die neuen Hilfen einen Spieler wirklich führen, bleibt ungeprüft.

## Refactor Strategy

Das Skript aus 380 (`tests/Playthrough/wikibot.sh`) bekommt eine Web-Variante: Seite als Text ausgeben, Links und Formulare
bedienen, Popups zeigen und schließen. Links auf das veröffentlichte Wiki liest es aus `docs/wiki/` der Kopie.

## Decisions

### Im Web (2027-01-02, User)

Der Bot spielt im Web. Ersetzt für diesen Lauf die Konsole aus 380. Verworfen: Hinweise zusätzlich in die Konsole.

### Nur über Links (2027-01-02, User)

Er öffnet nur Seiten, auf die ein ?, ein Popup oder ein Link in einer schon geöffneten Wiki-Seite zeigt. Verworfen: freie
Suche, wenn er hängt.

### Einzelregeln (2027-01-02, PO)

- Ziel und Rhythmus wie in 380: Sternentor Stufe 1, vor jedem weiteren Lauf fragen.
- Befunde: Hänger, fehlende Links, fehlende oder späte Popups, Widersprüche. Je Befund ein Ticket oder ein Verweis.

### Dev-Modell

sonnet: Skript und ein Lauf; der Bot-Lauf mit sonnet reichte bei 380.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Ein Skript startet ein neues Spiel in einer Kopie und gibt Web-Seiten als Text samt Popups, Links und Formularen aus; der Demo-Spielstand bleibt unverändert (Test)
- [ ] Eine Wiki-Seite lässt sich nur über einen zuvor angezeigten Link öffnen (Test)
- [ ] Ein Lauf vom echten Start hat eine Spiellauf-Seite mit erreichtem Ziel oder Abbruchstelle, und je Schritt steht dabei, was ihn ausgelöst hat: Popup, ?-Symbol oder Wiki-Link (Code-Durchsicht)
- [ ] Jeder Befund steht auf der Seite und hat ein Ticket oder ist als bekannt verlinkt (Code-Durchsicht)

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Befunde beheben | eigene Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Playthrough` | Web-Skript und Prüfung der Link-Regel |

## Fixtures Needed

None

## Status

`Blocked`

## Progress Log

- 2027-01-02 12:43 · created as Draft
- 2027-01-02 12:43 · Draft → Blocked · decided with user 2027-01-02
