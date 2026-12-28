---
title: "Kolonie-Hüpfen A bis C"
date: 2026-12-27
description: "Spiellauf vom 2026-12-27, Version 0.4.0"
version: "0.4.0"
---

# Kolonie-Hüpfen A bis C

2026-12-27 · [Version 0.4.0](<../../wiki/versionen/Version 0.4.0.md>) · [alle Läufe](../playthroughs.md)

Erster Lauf der festen Szenarien, wiederholbar mit `php tests/Playthrough/run.php` ([Handbuch](../HANDBOOK.md#befehle)). Echter Start, nur
Spielaktionen, ein Blick je Tick, Galaxien 1 bis 8. Zwei Läufe lieferten dieselben Zahlen.

Bis zur ersten Kolonie im Nachbarsystem (S1, Planet 2) sind alle Spiele gleich: Heimatsystem besiedelt, Hyperantrieb, S1 in Tick 257 bis
365. Ab da zählen Ticks, Vorrat und Aktionen. Ziel sind S3 und danach S4 (3 und 4 Schritte von der Heimat). S2 bleibt frei.

| Szenario | So reist das Kolonieschiff |
|---|---|
| A | allein von der Heimat, das Spiel wählt die Zwischenstopps |
| B | wie A, dazu ein kleiner Transporter mit je 80 Wasser, Nahrung und Sauerstoff |
| C | von Hand zu einem eigenen Planeten auf dem Weg, dort tanken und die Vorräte der Siedler laden, dann weiter. Geht das nicht, wie A |

**Ergebnis (Median über 8 Galaxien):**

| Szenario | S3 / S4 erreicht | Ticks bis S3 | Ticks bis S4 | Flug nach S3 / S4 | Vorrat je Rohstoff | Aktionen Schiffe / alle |
|---|---|---|---|---|---|---|
| A | 8 / 8 | 67 | 134 | 19 / 24 | 310 | 3 / 17 |
| B | 8 / 8 | 69 | 137 | 17 / 24 | 598 | 7 / 27 |
| C | 8 / 8 | 67 | 118 | 19 / 24 | 321 | 3 / 23 |

Vorrat: Wasser, Nahrung und Sauerstoff für alle Flüge (je so viel), aus Tanks und Fracht, ohne die Vorräte der Siedler.

**Je Galaxie** (Ticks bis S3 / S4, † = mindestens ein Flug von Hand):

| Galaxie | S1, S3, S4 | A | B | C | Vorrat A | Vorrat B | Vorrat C | Aktionen Schiffe A / B / C |
|---|---|---|---|---|---|---|---|---|
| 1 | Erdähnlich, Vulkanwelt, Ozeanwelt | 73 / 108 | 75 / 114 | 73 / 80 † | 321 | 620 | 321 | 3 / 7 / 7 |
| 2 | Karg, Vulkanwelt, Karg | 62 / 142 | 65 / 146 | 62 / 142 | 299 | 598 | 299 | 3 / 7 / 3 |
| 3 | Ozeanwelt, Karg, Ozeanwelt | 78 / 124 | 81 / 130 | 78 / 103 † | 299 | 592 | 321 | 3 / 7 / 8 |
| 4 | Gasriese, Vulkanwelt, Vulkanwelt | 72 / 139 | 73 / 146 | 72 / 139 | 369 | 618 | 369 | 3 / 7 / 3 |
| 5 | Erdähnlich, Karg, Vulkanwelt | 76 / 133 | 78 / 137 | 76 / 133 | 295 | 582 | 295 | 3 / 7 / 3 |
| 6 | Erdähnlich, Gasriese, Wüstenwelt | 56 / 138 | 59 / 146 | 56 / 92 † | 295 | 590 | 313 | 3 / 7 / 8 |
| 7 | Erdähnlich, Eiswelt, Ozeanwelt | 53 / 103 | 53 / 104 | 53 / 103 | 343 | 598 | 343 | 3 / 7 / 3 |
| 8 | Wüstenwelt, Eiswelt, Wüstenwelt | 59 / 135 | 60 / 137 | 59 / 135 | 375 | 630 | 375 | 3 / 7 / 3 |

**Woran es hing** (Ticks je Spiel, Summe über S3 und S4, gemittelt über die Spiele):

| Grund | A | B | C |
|---|---|---|---|
| Wasser und Nahrung für die Siedler | 80 | 85 | 63 |
| letzter Flug läuft | 25 | 23 | 22 |
| S4 außer Reichweite, bis S3 steht | 11 | 0 | 10 |
| Zwischenstopp ohne Vorrat (Sauerstoff) | 9 | 0 | 9 |
| Versorger-Ausbau der Heimat, wartet auf Eisen | 0 | 15 | 0 |

**Erreichbar von der Heimat, wenn das Schiff nach S3 startet** (Zahl der Galaxien, nur Flug und Zwischenstopps):

| Ziel | allein direkt | mit Begleitung direkt | allein mit Stopps | mit Begleitung und Stopps |
|---|---|---|---|---|
| S2 | 8 | 8 | 8 | 8 |
| S3 | 3 | 8 | 8 | 8 |
| S4 | 0 | 0 | 2 | 8 |

## Was die Szenarien zeigen

- **Begleitung bringt Reichweite, keine Zeit.** Mit Transporter ist S3 immer direkt erreichbar (Median 17 statt 19 Ticks Flug) und S4, bevor S3 steht. Trotzdem
  ist B 2 bis 3 Ticks langsamer: Gewartet wird auf Wasser und Nahrung der Siedler, nicht auf die Reichweite. Dafür kostet B fast das Doppelte
  an Vorrat, 80 Barren je Flug und 4 Aktionen mehr.
- **Von Hand lohnt sich, wenn es geht.** In den 3 Galaxien mit Flug von Hand steht S4 21 bis 46 Ticks früher: Planet 2 hat die Vorräte schon,
  die Heimat müsste sie erst wieder ansammeln.
- **Von Hand geht es selten** (3 von 16 Zielen). Meist fasst das Lager der Kolonie (2100) die Vorräte für karge, Vulkan- und Wüstenwelten oder
  Eiswelten nicht, oder ihr fehlt Eisenerz (mehr als 3 kleine Transporter voll). Das Skript baut dort kein Depot.

## Befunde nach Schwere

1. **Heimat ohne Ausweg im Web** (hoch). Mit HQ Stufe 3 und 24 von 24 belegten Plätzen, ohne Depot und Werft, geht außer Bauabbrüchen (Rückerstattung auch über die Grenze) nichts mehr: HQ Stufe 4 kostet
   1600 Eisenerz und 800 Kohle, die Grenzen lagen bei 1001 und 508. Gegenprobe über 4000 Ticks: unverändert. Abriss und Lagergrenzen gibt es
   nur in der Konsole, dort hilft ein Abriss. Ohne Werft gibt es im Web nie ein Kolonieschiff.
2. **Kolonieschiff wartet ewig auf Wasser, das Lager scheint zu reichen** (hoch, erledigt mit 337: die Grenze gilt minus Verbrauch eines Ticks, die Meldung nennt das Depot). Eine Wüstenwelt im Heimatsystem braucht 3075 Wasser, das Lager
   mit einem Depot fasst 3100. Nach jedem Tick trinken die Einwohner aber 38, höchstens liegen 3062 da. Der Hinweis auf das Depot fehlt, weil
   3075 unter 3100 liegt. Ein Entwurf des Skripts hing so in 2 von 8 Galaxien über 1200 Ticks. Ausweg: noch ein Depot.
3. **Volle Kolonien sammeln nichts mehr an** (mittel). Zwei Aufbereiter der Stufe 1 liefern 20 Wasser, 200 Einwohner einer erdähnlichen Kolonie
   trinken 20. Wer dort Vorräte entnimmt, bekommt sie ohne weiteren Ausbau nie zurück. Szenario C baut deshalb mehr Versorger.
4. **Schüttgut verdrängt die Kohle** (niedrig). In der Gegenprobe zu Befund 1 blieb Kohle bei 216 von 508 stehen, weil die übrigen Erze das
   gemeinsame Lager füllten.
5. **Die schnellste Route zeigt manchmal mehr Ticks als die direkte** (niedrig). Galaxie 5: S2 direkt 11, mit Stopp 12 Ticks. Verglichen werden Sekunden,
   angezeigt wird je Etappe aufgerundet.

## Nicht geprüft

Seltene Besuche (alle 8 Stunden, täglich), mittlere und große Transporter, Routenwahl nach Überschuss, Depots auf Planet 2.
