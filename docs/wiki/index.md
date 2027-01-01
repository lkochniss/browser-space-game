---
title: "Spiel-Wiki"
date: 2026-12-31
description: "Was die Mechaniken für Spieler bedeuten, Stand heute"
---

# Spiel-Wiki

Ein Weltraum-Aufbauspiel im Browser: Du startest auf einem Heimatplaneten, baust Minen und Versorgung, forschst, baust Schiffe und gründest Kolonien in anderen Sonnensystemen. Die Welt läuft weiter, auch wenn du nicht da bist.

Das Wiki beschreibt, was es **heute** im Spiel gibt. Was erst kommen soll, ist mit **Geplant** markiert.

<!-- Pflege: Jedes Ticket, das eine Spielmechanik ändert, pflegt die Notiz hier und die technische Referenzseite
(docs/development/HANDBOOK.md). Der Ordner ist auch ein Obsidian-Vault; Website: mkdocs.yml. -->

**Aktuelle Version: 0.9.1** vom 01.01.2027, siehe [[Changelog]].

## Die ersten Schritte

1. Versorgung bauen: Wasseraufbereitung und Agrarkuppel. Ohne sie beginnt nach einem Tag der [[Bevölkerung|Hunger]].
2. Forschungslabor bauen und die Grundlagen des Bergbaus erforschen, siehe [[Forschung]].
3. Kohle- und Kupfermine bauen, dann eine Eisenhütte.
4. Raumwerft und [[Kolonisationsschiff]] bauen und die erste Kolonie gründen.
5. Routen und [[Gouverneur|Gouverneure]] einrichten, damit die Kolonien ohne dich laufen.

Die Demo führt dazu eine kleine Liste, siehe [[Ziele]].

## Einstiege

**Welt:** [[Planet]] · [[Sonnensystem]] · [[Rohstoff]] · [[Rohstoffvorkommen]] · [[Spielzeit]] · [[Tick]]

**Kolonie:** [[Gebäude]] · [[Bevölkerung]] · [[Strom]] · [[Lager]] · [[Erzeugnis]] · [[Industriewelt]]

**Fortschritt:** [[Forschung]] · [[Fördertechnik]] · [[Antriebstechnologie]] · [[Sternentor]] · [[Ziele]]

**Raumfahrt:** [[Raumschiff]] · [[Flotte]] · [[Transportschiff]] · [[Kolonisationsschiff]] · [[Bergungsschiff]] · [[Handel]] · [[Erkundung]] · [[Sonde]] · [[POI]] · [[Raumschlacht]]

**Personen:** [[Crew]] · [[Gouverneur]] · [[Herkunft]]

**Geplant:** [[Orbitalsonde]] · [[Tiefenscan-Sonde]] · [[Raumstation]] · [[Terraforming]] · [[Fraktionen]]

## Web und Konsole

Das Spiel läuft als Demo im Browser und in der Konsole, beide mit demselben Spielstand. Die Konsole kann mehr:

| Im Browser | Nur in der Konsole |
|------------|--------------------|
| Planeten: bauen, ausbauen, abbrechen, abreißen, Lagergrenzen, Anteile, Abwerfen | |
| Forschung starten und vormerken | Hilfslabore wählen |
| Schiffe bauen, Flotten, Flüge, Fracht laden und abwerfen, Bergung | Bevölkerung als Passagiere |
| Galaxie ansehen, Systemsonden bauen und losschicken, kolonisieren, Handelsrouten, Piratennester angreifen | Aktions-Log ansehen |
| Gouverneure ausbilden und einsetzen, Captains ausbilden | Captains zuweisen und fördern, Herkunft |
| Ziele, neues Spiel, Zeit vorspulen | |

Im Web steht bei jeder Bau- und Forschungsmöglichkeit, was sie kostet, wie lange sie dauert und, falls sie gerade nicht geht, warum. Restzeiten zählen sekündlich herunter. In der Konsole wählst du Einträge mit Nummer oder Namen und beantwortest Fragen mit ja oder nein.

In der Konsole kommst du aus jeder Auswahl mit 0 („[0] Zurück“) wieder ins Hauptmenü, ohne dass etwas passiert. Eine leere Eingabe tut dasselbe. Hat die Frage eine Vorgabe (sie steht in eckigen Klammern), nimmt Enter die Vorgabe. Auch bei Mengen, Sekunden und ja/nein-Fragen führt 0 zurück. Prozentwerte (Lagergrenzen, Anteile) sind davon ausgenommen, dort ist 0 ein gültiger Wert.

Planeten erscheinen mit Typ, System und einem kurzen Kennzeichen wie `#1A2B` und werden mit ihrer Nummer gewählt. Beim Ausbauen siehst du je Gebäude die nächste Stufe, Kosten, Bauzeit und, falls es gerade nicht geht, den Grund. Was schon gebaut wird, steht als „im Bau“ in der Liste.
