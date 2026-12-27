---
title: "Heimat kann im Web dauerhaft festsitzen"
date: 2026-12-27
description: "Volle Bauplaetze ohne Lagerhaus: HQ-Ausbau uebersteigt die Lagergrenze, und Abreissen samt Lagergrenzen gibt es nur in der Konsole."
---

# 336 — Heimat kann im Web dauerhaft festsitzen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: building
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Volle Bauplätze ohne Lagerhaus sperrten die Heimat im Web dauerhaft; Abreißen und Lagergrenzen gehen jetzt auch dort.

## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

Spiellauf T-330 (`playthroughs.md`): mit HQ 3, 24/24 Bauplätzen ohne Lagerhaus und Werft lässt sich nichts bauen; HQ 4 kostet mehr als das Lager fasst. `DemolishBuildingCommandService` und die Lagergrenzen sind nur in der Konsole erreichbar.

## Decisions

### Abreißen ins Web (PO, 2026-12-27)

Die Web-Oberfläche bekommt Abreißen (mit Rückfrage und Anzeige der Rückgabe) und zeigt die Lagergrenzen dort, wo eine Ablehnung sie braucht. Verworfen: Bauplätze oder Kosten ändern (Balancing, behebt die Sackgasse nicht allgemein).

### Aus dem Bau (2026-12-27, PO)

Das Web kann Lagergrenzen auch setzen, sonst wäre der Hinweis "Grenze anheben" nicht ausführbar. Die Rückerstattung beim Bauabbruch über die Grenze ist kein Exploit (50 % Verlust, Grenze ohnehin bis 100 % wählbar).

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Jedes in der Konsole abreißbare Gebäude lässt sich im Web mit Rückfrage abreißen; Regeln und Rückgabe sind dieselben (Test).
- [x] Aus dem Stand HQ 3, 24/24 Bauplätze, ohne Lagerhaus und Werft kommt man nur mit Web-Aktionen zu einem Lagerhaus und danach zu HQ 4 (Test).
- [x] Übersteigen Kosten die Lagergrenze, nennt die Seite Grenze und Abhilfe (Test).
- [x] Bei 360 px bedienbar.
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| andere Bauplatz- oder Kostenwerte | Balancing |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Heimat mit vollen Bauplätzen ohne Lagerhaus

## Status

`Done`

## Learnings

- 2026-12-27 · dev · gap · Ticket sagte nur 'Grenzen zeigen'; ohne Web-Aktion zum Setzen waere die Abhilfe nicht ausfuehrbar.
- 2026-12-27 · dev · pitfall · DetailsIdTest listet alle details-IDs der Statusseite; RefusalTextTest nutzt deutsche Labels.
- 2026-12-27 · dev · fit · right: vorhandene Muster
- 2026-12-27 · doc · fit · right: klare Seitenliste
- 2026-12-27 · tester · pitfall · Eisenerz braucht mehr als 1 m3, Grenze liegt weit unter Prozent x Kapazitaet; Kohlemine braucht Forschung. Altcode-Gegenprobe mit Base-Hash, nicht HEAD.
- 2026-12-27 · tester · fit · right: Sackgassenzustand nachgebaut
- 2026-12-27 · qa · fit · right: Exploits geprueft
- 2026-12-27 · qa · aha · findBlocker() im Command-Service plus ein Rechner fuer Anzeige und Gutschrift: Muster fuer Konsolenaktionen im Web.

## Progress Log

- 2026-12-27 15:23 · created as Draft
- 2026-12-27 15:23 · Draft → Ready · PO: Sackgasse aus T-330
- 2026-12-27 15:30 · QA 330: Bauabbruch erstattet ueber die Lagergrenze (moeglicher Umweg und Exploit): pruefen
- 2026-12-27 15:30 · base 4ce66c1, branch wip/336
- 2026-12-27 15:30 · Ready → In Progress · delivery started
- 2026-12-27 15:38 · dev done: Abriss und Lagergrenzen im Web, 1846 gruen
- 2026-12-27 15:44 · In Progress → In QA
- 2026-12-27 15:46 · In QA → In Acceptance · QA pass: 1906 PHP, 42 JS
- 2026-12-27 15:46 · In Acceptance → Done
