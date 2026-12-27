---
title: "Gouverneur haelt einen Planeten gesund"
date: 2026-12-27
description: "Ein Gouverneur aus dem Kader wird einer Kolonie zugewiesen und haelt Versorgung und Lager in Ordnung, auch waehrend der Spieler weg ist."
---

# 348 — Gouverneur haelt einen Planeten gesund

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: Crew
- **Blocked By**: 044
- **Dev Model**: opus

## Summary

Ein Gouverneur aus dem Kader wird einer Kolonie zugewiesen und hält sie ohne Zutun gesund: Versorgung, Strom, Wohnraum, Lager, lohnende Förderung, Überschüsse an eigene Planeten mit Mangel. Erste Stufe der Rolle; der Spieler sieht alles und kann eingreifen.

## Context

Konzepte 254 (Gouverneur) und 258 (Delegation). Kader: [Crew](../../development/reference/crew.md). Baut auf Routen (341) und Hintergrundlauf (044) auf.

## Decisions

### 2026-12-27 · Eine Rolle in Stufen
Verwalter und Gouverneur sind eine Rolle "Gouverneur" (User). Effizienz, Revolte und eingeschränkte Sicht kommen später (254).

### 2026-12-27 · Person aus dem Kader
Akademie bildet aus, Offiziersquartiere begrenzen (User). Alle arbeiten gleich gut (User).

### 2026-12-27 · Ohne Aufgabe: Planet gesund halten, auch handeln
(User) (PO) Reihenfolge: Strom, Versorger, Wohnraum, Lager, Förderung vorhandener Vorkommen. Er handelt höchstens ein Vorhaben gleichzeitig. Er nutzt dieselben Spielaktionen wie der Spieler; keine Abrisse.

### 2026-12-27 · Rücklage
(PO) Ohne Aufgabe gibt er höchstens die Hälfte jedes Bestands aus. Verworfen: freie Hand; der Spieler verlöre sein Erspartes.

### 2026-12-27 · Grenzen
(PO) Nicht auf der Heimat (254). Knappheit ab: Bestand reicht unter 96 Ticks. Routen nur zwischen eigenen Planeten mit vorhandenem freien Transporter; er baut keine Schiffe.

### Dev-Modell
opus: neue Entität, automatische Ausgaben, Sackgassen.

## Open Questions

None

## Acceptance Criteria

- [x] Ausbilden (Akademie, Grenze Offiziersquartiere), einer Kolonie zuweisen und abberufen geht im Web; die Heimat wird abgelehnt (Test).
- [x] Bei knappem Strom, Versorger, Wohnraum oder Lager beauftragt er im Tick den passenden Bau nach Reihenfolge, höchstens einen gleichzeitig (Test je Fall).
- [x] Er gibt je Bau höchstens die Hälfte jedes Bestands aus und reißt nichts ab (Test).
- [x] Er richtet für Überschuss eine Route zu einem eigenen Planeten mit Mangel ein, wenn ein freier Transporter da ist (Test).
- [x] Die Planetenseite zeigt, was er zuletzt getan hat und was ihn blockiert (Test).
- [x] Ein langer Zeitsprung ergibt denselben Weltzustand wie viele kurze (Test).
- [x] Ein Spiellauf über 30 Tage ohne Spieleraktion lässt die Kolonie nicht verhungern und erzeugt keine Sackgasse.
- [x] Volle Suite grün; Referenz und Spielerwiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Aufgaben | nächstes Ticket |
| Effizienz, Revolte | 254 |
| Schiffe bauen, Forschung | später |

## Affected Tests

| Test | What is added |
|------|---------------|

## Fixtures Needed

Kolonie mit Raumhafen, Akademie und Offiziersquartiere auf der Heimat, freier Transporter.

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Automatik: nur selbst Gefoerdertes ist Ueberschuss; Route nicht auf 100 % fuellen; vor Schiffsbindung Tank pruefen; im Tick erzeugte IDs deterministisch (uuid5 aus Post, Art, Tickzeit).
- 2026-12-27 · dev · gap · Ticket nannte Ausbildungszeit und den Konflikt Halbregel/erstes Kraftwerk nicht.
- 2026-12-27 · dev · fit · hard: Planer brauchte mehrere 30-Tage-Laeufe
- 2026-12-28 · qa · pitfall · TradeRoute::pause() ignoriert einen zweiten Grund: die Pause des Spielers muss die der Automatik ueberschreiben; 30-Tage-Laeufe auch mit winzigen Planeten.
- 2026-12-28 · qa · fit · hard: lange Simulationen

## Progress Log

- 2026-12-27 20:26 · created as Draft
- 2026-12-27 20:26 · Draft → Blocked
- 2026-12-27 22:02 · Blocked → Ready · 044 done
- 2026-12-27 23:00 · base 75dc92f, branch wip/348
- 2026-12-27 23:00 · Ready → In Progress · delivery started
- 2026-12-27 23:46 · PO: erstes Kraftwerk darf den ganzen Bestand kosten; Ausbildung 1 h je Gouverneur+1, Routen pausieren bei Eigenbedarf und Weiterlaufen nach Abberufen akzeptiert.
- 2026-12-27 23:46 · In Progress → In QA
- 2026-12-28 00:00 · In QA → In Acceptance · QA pass: 2460 PHP, 42 JS
- 2026-12-28 00:00 · In Acceptance → Done
