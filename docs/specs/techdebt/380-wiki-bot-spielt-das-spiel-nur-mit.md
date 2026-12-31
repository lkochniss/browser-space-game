---
title: "Wiki-Bot spielt das Spiel nur mit dem Wiki"
date: 2026-12-31
description: "Ein Bot spielt ab echtem Start und darf nur das Wiki und die Spielausgaben lesen; jede Stelle, an der er nicht weiterweiss, ist eine Doku-Luecke."
---

# 380 — Wiki-Bot spielt das Spiel nur mit dem Wiki

## Type, Epic, Domain

- **Type**: TechDebt
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Ein Bot (LLM-Agent) spielt ab dem echten Spielstart. Er darf ausschliesslich das Spiel-Wiki (`docs/wiki/`) und die Ausgaben
des Spiels lesen, keinen Code, keine Referenz, keine Tickets. Jede Stelle, an der er nicht weiterweiss oder das Wiki falsch
ist, ist eine Doku-Luecke und wird ein Ticket.

## Risk If Ignored

Das Wiki wird pro Ticket gepflegt, aber nie als Ganzes geprueft. Fehlende Zusammenhaenge merkt erst der Spieler.

## Refactor Strategy

Der Bot bekommt eine Kopie nur mit dem Wiki und einen Weg, Eingaben an die Konsolen-Demo zu schicken und die Ausgabe zu
lesen. Er fuehrt ein Protokoll: Ziel, was er gelesen hat, was er versucht hat, wo er haengt. Aus dem Protokoll entstehen die
Tickets. Der Lauf bekommt eine Seite unter `docs/development/playthroughs/`.

## Decisions

### Nur Wiki (2026-12-31, User)

Der Bot spielt ausschliesslich mit Hilfe des Wikis. Weiss er nicht weiter, ist das ein Zeichen fuer fehlende Doku und ein
Ticket wert.

### Ziel, Oberflaeche, Befunde (2026-12-31, User)

Ziel ist Stufe 1 des Sternentors, gespielt ueber die Konsole (verworfen: nur erste Kolonie, alle vier Stufen, Web). Befunde
sind Haenger, Widersprueche zwischen Wiki und Spiel, unverstaendliche Meldungen und muehsame Stellen.

### Rhythmus (2026-12-31, User)

Alle zwei bis drei Tage, wenn sich an den Features mehr getan hat: vorher fragen, der User sagt ja oder nein.

### Abgeschirmte Kopie (2026-12-31, PO)

Der Bot bekommt nur das Wiki und ein Skript zum Eingeben und Lesen. Das Spiel laeuft in einer Kopie des Stands, nie auf dem
Demo-Spielstand. Abbruch: Ziel erreicht oder an einer Stelle ohne weiteren Weg laut Wiki.

## Open Questions

None

## Acceptance Criteria

- [x] Ein Skript unter `tests/Playthrough/` startet ein neues Spiel in einer Kopie, nimmt Eingaben an und gibt die Ausgabe
  zurueck; der Demo-Spielstand bleibt unveraendert.
- [x] Ein Lauf vom echten Start, in dem der Bot nur Wiki und Spielausgaben liest, hat eine Spiellauf-Seite mit erreichtem Ziel
  oder Abbruchstelle.
- [x] Jeder Befund steht mit Stelle auf der Seite und hat ein Ticket oder ist dort als schon bekannt verlinkt.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-31 · po · aha · tests/Playthrough/wikibot.sh drives the console in a git-archive copy via a FIFO; a sonnet agent reaches Stargate stage 1 in about 170 inputs.
- 2026-12-31 · po · fit · right: sonnet bot is enough

## Progress Log

- 2026-12-31 14:19 · created as Draft
- 2026-12-31 15:28 · Draft → Ready · Ziel, Oberflaeche, Befunde, Rhythmus entschieden
- 2026-12-31 15:28 · Ready → In Progress · Skript steht, erster Lauf
- 2026-12-31 15:44 · In Progress → In QA
- 2026-12-31 15:44 · In QA → In Acceptance · PO-Pruefung ohne QA-Agent: Skript im Lauf benutzt, demo.db unveraendert, sonst nur Doku
- 2026-12-31 15:44 · In Acceptance → Done
