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
Dort lassen sich [[Gebäude]] bauen, ausbauen und abreißen, laufende Aufträge abbrechen und die [[Lager]]grenzen
einstellen, das Schüttgutlager aufteilen und Bestand abwerfen. Zu jeder Möglichkeit stehen Kosten, Bauzeit und, falls sie gerade nicht geht, der Grund dabei; reicht die
Lagergrenze für die Kosten nicht, sagt die Seite, was zu tun ist. Forschung, Zeit vorspulen sowie Schiffe und Flotten
gehen ebenfalls im Web. Laufende Restzeiten zählen sekündlich herunter; ist die Zeit um, lädt die Seite einmal neu.

## Konsole

Die Konsole ist deutsch und nutzt dieselben Namen wie die Web-Demo. Ihr Menü: Status, Ziele, Galaxie, Log anzeigen, Gebäude bauen,
Gebäude ausbauen, Bau abbrechen, Gebäude abreißen, Lagergrenzen, Schüttgut aufteilen, Bestand abwerfen, Schiff bauen, Sonde bauen, Flotte bilden, Flug starten, Flug
abbrechen, Flotte auflösen, Fracht laden, Fracht entladen, Fracht abwerfen, Bergung starten, Bergung beenden, Planet kolonisieren,
Kolonieflug abbrechen, Zeit vorspulen, Forschung, Forschung vormerken, Vormerkung entfernen, Captain ausbilden, Captain zuweisen,
Captain fördern, Herkunft wählen, Demo zurücksetzen, Beenden. Einträge wählst du mit ihrer Nummer oder ihrem Namen, Fragen beantwortest
du mit ja oder nein.

## Einstiege

[[Planet]] · [[Gebäude]] · [[Bevölkerung]] · [[Rohstoff]] · [[Lager]] · [[Erzeugnis]] · [[Raumschiff]] · [[Flotte]] · [[Handel]] · [[Gouverneur]] · [[Industriewelt]] · [[POI]] · [[Erkundung]] · [[Forschung]] · [[Tick]] · [[Spielzeit]]
