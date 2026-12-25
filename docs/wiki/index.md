---
title: "Spiel-Wiki"
date: 2026-12-24
description: "Spieler-Doku der Mechaniken (Obsidian-Vault), Grundlage für ein späteres Wiki"
---

# Spiel-Wiki

Dieser Ordner ist der Obsidian-Vault mit der Spielsicht: was eine Mechanik für Spieler bedeutet.
Die technische Doku liegt getrennt unter [development](../development/index.md).

**Pflicht:** Jedes Ticket, das eine Spielmechanik ändert, pflegt die Notiz hier *und* die technische
Referenzseite ([Handbuch](../development/HANDBOOK.md#doku-pflicht-wiki-und-technik)).

In Obsidian diesen Ordner (`docs/wiki`) als Vault öffnen. Die Notizen lagen früher direkt unter `docs/`.

## Stand

Die Notizen sind zum großen Teil Konzept und beschreiben nicht durchgehend, was implementiert ist.
Die bekannten Lücken und Widersprüche stehen in den Wiki-Tickets im [Ticket-Index](../specs/index.md).

## Web-Demo

Die Startseite zeigt den Stand aller eigenen Planeten: Rohstoffe und Lager, Bevölkerung, Strom, Gebäude mit
Stufe und Fertigstellung, Bauschlange und Bauplätze. Sie zeigt denselben Spielstand wie die Konsole.
Dort lassen sich [[Gebäude]] bauen und ausbauen und laufende Aufträge abbrechen. Zu jeder Möglichkeit stehen
Kosten, Bauzeit und, falls sie gerade nicht geht, der Grund dabei; reicht die Lagergrenze für die Kosten nicht,
sagt die Seite, was zu tun ist. Abreißen, Lagergrenzen einstellen, Forschen und Zeit vorspulen gehen im Web
noch nicht (**geplant**). Laufende Restzeiten zählen sekündlich herunter; ist die Zeit um, lädt die Seite einmal neu.

## Einstiege

[[Planet]] · [[Gebäude]] · [[Bevölkerung]] · [[Rohstoff]] · [[Lager]] · [[Erzeugnis]] · [[Raumschiff]] · [[Flotte]] · [[POI]] · [[Erkundung]] · [[Forschung]] · [[Tick]] · [[Spielzeit]]
