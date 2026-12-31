# Version 0.8.0: Dichte Stellen

31.12.2026 · [[Changelog|Zurück zur Übersicht]]

Die Nummern in Klammern sind die Tickets im [Ticket-Index](https://github.com/lkochniss/browser-space-game/blob/main/docs/specs/index.md).

## Neu

- Das Sternentor: ein Großprojekt in Stufen, das Güter aus dem Heimatlager verbaut und einen Kolonieplatz, größere Transporter und kürzere Flüge bringt (279)
- Stufe 4 des Sternentors öffnet einen Außencluster mit drei Systemen, reichen Planeten und 50 Prozent mehr Minenertrag (370)
- Bergung lässt sich im Web am Schiff starten und stoppen, und die Galaxie zeigt die Felder (204)
- Ziele auf der Web-Startseite, „Neues Spiel“ mit Rückfrage und ein Protokoll auch für Web-Aktionen (207)

## Geändert

- Das Sternentor braucht mehr Güter, damit es etwa zwei Wochen dauert (371)
- In der Konsole lässt sich jede Auswahl abbrechen, Planeten wählt man per Nummer, und die Ausbauliste zeigt Kosten, Bauzeit und Sperrgründe (383)
- Der Bedarf einer neuen Kolonie steht schon in der Galaxie-Übersicht, und eine Ablehnung nennt alle fehlenden Stoffe (384)
- Das Sternentor zeigt Zufluss und Restzeit; aus „HUB-Grenze“ wurde „Wohnraum-Grenze“ (386)

## Behoben

- Eine ausgestorbene Kolonie ist nicht mehr verloren: Sie wird zur Ruine, die langsam verfällt, neu besiedelt und repariert werden kann (361)
- Festsitzende Flotten kommen auch von leeren Kolonien heim, mit Warnung und Restzeit vor dem Frachtverlust; zwei Meldungen nennen den richtigen Grund (366)
- Jede neue Galaxie hat eine Ozeanwelt und eine Eis- oder Vulkanwelt (369)
- Die Konsole meldet „über Lagergrenze“ nur noch, wenn wirklich Bestand fehlt (385)
- Flugvorschauen nennen unentdeckte Systeme nicht mehr beim Namen (368)
- Handelsrouten mit voreingestelltem Mindestbestand fahren auch bei großen Kolonien (359)
- Handelsrouten halten nur noch dort, wo das Schiff versorgt werden kann, sonst warten sie mit Begründung (379)
- Gleiche Gebäude sind in der Konsole unterscheidbar, und lange Kennungen sind aus Status und Meldungen verschwunden (391)

## Unter der Haube

- Abgesichert: Wer mit einem bergenden Schiff abfliegt, bekommt aus dem alten Feld nichts mehr (235)
- Abgesichert: Entladen, Abbruch-Erstattung und Recycling füllen kein Lager über die Grenze (237)
- Abgesichert: Jedes Kampfschiff bindet einen eigenen Captain (Kampfschiffe sind noch nicht baubar) (238)
- Der Messbericht zeigt Ziele auch ab Spielstart (367)
- Ein Bot spielt das Spiel nur mit dem Wiki und meldet, wo es hakt (380)
- Abgesichert: Auch wenn alle Einwohner gebunden sind, schafft eine neue oder ausgebaute Siedlung freie Arbeiter (270)
- Der Spiellauf bleibt in einzelnen Galaxien nicht mehr minutenlang in wirkungslosen Aktionen hängen (381)
