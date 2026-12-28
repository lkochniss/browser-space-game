# Version 0.2.0: Erste spielbare Web-Demo

24.12.2026 · [[Changelog|Zurück zur Übersicht]]

Die Nummern in Klammern sind die Tickets im [Ticket-Index](https://github.com/lkochniss/browser-space-game/blob/main/docs/specs/index.md).

## Neu

- Web-Grundgerüst und Gestaltung (034, 035)
- Statusseite mit Planeten, Rohstoffen, Bevölkerung und Gebäuden (045)
- Bauen, ausbauen, abbrechen und Zeit vorspulen im Web (200, 201)
- Fünf getrennte Lagerarten und das Depot (257)
- Versorgungswarnung vor drohendem Mangel (259)
- Neue Siedler für eine ausgestorbene Heimat (260)
- Gebäude abreißen mit halber Erstattung (261)
- Hinweis, was zu tun ist, wenn Kosten nicht ins Lager passen (263)
- Weitere freie Planeten im Heimatsystem (283)
- System- und Sternenantrieb je Schiff (295)
- Kolonisieren ist ein echter Flug mit Dauer (294)
- Flugdauer hängt von der Entfernung ab (293)
- Forschung ohne Stufengrenze, darunter Effizienz und Fördertechnik (297, 301, 302)
- Forschungen vormerken (303)

## Geändert

- Während eines Ausbaus arbeitet die alte Stufe weiter (214)
- Vorkommen halten Spieljahre (255)
- Kleine Aluminium- und Titanvorkommen am Start (262)
- Nahrungsproduktion verdoppelt (264)
- Eine unversorgte Kolonie stirbt erst nach ein bis zwei Tagen aus (265)
- Die ersten Bauschritte dauern Minuten statt Stunden (266)
- Hubs brauchen keine Arbeitskräfte (285)
- Schneller an Eisenbarren für Forschung und Kolonieschiff (286)
- Schiffe haben Tanks und verbrauchen im Hafen nichts (287)
- Gebundene Einwohner je Stufe bleiben gleich, statt sich zu verdoppeln (304)
- Beim Abflug wird nur so viel getankt, wie nötig (306)
- Größere Tanks passend zur Sprungweite (299)

## Behoben

- Der Spielstart ohne Demo-Guthaben ist spielbar: Strom, Kohle, Eisen (222)
- Produktion läuft im Tick vor dem Verbrauch (223)
- Fehlende Bestände nach einer Kolonisation brechen keine Ticks mehr ab (227)
- Ausbau von Hub oder Hauptquartier löscht keine Bevölkerung mehr (231)
- Kein sofortiger Stufengewinn ohne Bauzeit, keine Boni ab Baubeginn (232, 236)
- Ein Fehler in der Konsole hinterlässt keinen halben Zustand (242)
- Ein Lesefehler setzt den Spielstand nicht mehr zurück (250)
- Forschung und höhere Labore sind vom Start aus erreichbar (251, 252)
- Kolonien ohne Eisen sind keine Sackgasse mehr (284)
- Uran für den Hyperraum-Antrieb ist am Start vorhanden (292)
- Zusätzliche Fracht geht beim Gründen nicht verloren (296)
- Effizienzforschung spart nicht mehr doppelt (300)
- Wer alle 8 Stunden spielt, hat genug Startwasser (305)

## Unter der Haube

- Gemeinsame Services für Web und Konsole, eine gespeicherte Spieluhr (198, 199)
- Nummerierte Welt-Ticks und eine einzige Stelle für Bestandsänderungen (209, 213)
- Testlauf parallel und schneller (268)
