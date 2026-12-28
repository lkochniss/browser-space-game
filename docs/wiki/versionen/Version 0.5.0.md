# Version 0.5.0: Gouverneure und lange Abwesenheit

28.12.2026 · [[Changelog|Zurück zur Übersicht]]

Die Nummern in Klammern sind die Tickets im [Ticket-Index](https://github.com/lkochniss/browser-space-game/blob/main/docs/specs/index.md).

## Neu

- Gouverneure: Eine Person aus dem Kader hält Versorgung und Lager einer Kolonie in Ordnung und verschifft Überschuss (348)
- Schüttgut-Anteile ergeben je Planet 100 % und gelten für jeden Weg ins Lager; Bestand lässt sich abwerfen (357)

## Geändert

- Routen starten ab 10 % Ladung sofort, sonst höchstens einmal je Spieltag. Knappe Versorger lösen keine fast leeren Flüge in jedem Tick mehr aus (353)
- Menüs und Meldungen der Konsole sind deutsch und nutzen dieselben Namen wie das Web (343)

## Behoben

- Nach Hunger besetzen neue Einwohner zuerst die leeren Stellen, ein Bau drückt nicht mehr überraschend die Arbeiterquote (345)
- Ein langer Zeitsprung ergibt für wartende Flotten dasselbe wie viele kurze (346)
- Das Zerstören eines Schiffs mit Handelsroute führt nicht mehr zu einem Fehler (347)
- Eine selbst pausierte Route setzt der Gouverneur nicht mehr fort (354)
- Gründet ein Kolonieschiff eine Kolonie, wird sein Captain wieder frei (355)
- Mehrfachauswahlen in der Konsole werden wieder richtig geprüft (356)
