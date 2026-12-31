---
title: "Sternentor bis Stufe 4"
date: 2026-12-31
description: "Spiellauf vom 2026-12-31, Version 0.8.0"
version: "0.8.0"
---

# Sternentor bis Stufe 4

2026-12-31 · [Version 0.8.0](<../../wiki/versionen/Version 0.8.0.md>) · [alle Läufe](../playthroughs.md)

Stand 7a92c86 plus Ticket 371 (neue Mengen, Szenario T). Skript `tests/Playthrough/run.php --scenario=T`, Galaxien 1 bis 8.

## Bedingungen

- Echter Start, nur Spielaktionen, ein Besuch von bis zu 10 Minuten alle 32 Ticks (8 Stunden), höchstens 30 Spieltage.
- Ziel: Stufe 4 zwischen Tag 12 und 16 in mindestens 6 von 8 Galaxien (Ticket 371).
- Spieltag = Ticks seit Spielstart / 96.

## Spielweise des Skripts (`StargatePlayer`)

1. Eine Kolonie im Heimatsystem, wenn möglich eine Ozean-, Eis- oder Vulkanwelt.
2. Sonden in alle Systeme, dann die nächste noch fehlende Welt: Ozean für Kunstharz, Eis oder Vulkan für Tritium. Liegt sie weiter als
   2 Schritte von allen eigenen Planeten, vorher eine Kolonie dazwischen.
3. Das Kolonieschiff bringt 90 Eisenerz und 60 Kohle für die erste Mine als Fracht mit.
4. Je Welt ein mittlerer Transporter auf einer Handelsroute ab der Heimat: Erz und Kohle hin, Kunstharz oder Tritium zurück.
5. Alles wird auf der Heimat verarbeitet. Teleskop, Sondenlabor, Uranmine, Raumwerft und Labor weichen, wenn sie ausgedient haben.

Gouverneure nutzt es nicht.

## Mengen

| Stufe | vorher | jetzt |
|---|---|---|
| 1 | 1000 Stahl | 1000 Stahl |
| 2 | 200 Rumpfplatten | 300 Rumpfplatten |
| 3 | 150 Schildmodule | 400 Schildmodule |
| 4 | 200 Rumpfplatten, 150 Schildmodule, 300 Titanbarren | 500 Rumpfplatten, 400 Schildmodule, 600 Titanbarren |

Dasselbe Skript mit den alten Mengen: Stufe 4 an Tag 10,3 bis 12,4 (Median 11,1), nur 2 von 8 Galaxien im Ziel. Stufe 3 dauerte
dort höchstens 0,3 Tage, weil die Schildmodule schon während Stufe 2 entstehen.

## Ergebnis

Tag, an dem etwas fertig oder gegründet war:

| Galaxie | Hyperantrieb | Kunstharz | Tritium | Stufe 1 | Stufe 2 | Stufe 3 | Stufe 4 | Kolonien |
|---|---|---|---|---|---|---|---|---|
| 1 | 3,7 | 2,3 | 5,8 | 7,8 | 9,8 | 11,0 | 13,1 | S0 Ozeanwelt, S1 Vulkanwelt |
| 2 | 5,7 | 6,1 | 3,0 | 9,1 | 10,6 | 11,4 | 13,5 | S0 Vulkanwelt, S2 Ozeanwelt |
| 3 | 5,7 | 6,8 | 3,0 | 9,3 | 10,9 | 11,9 | 13,9 | S0 Vulkanwelt, S2 Erdähnlich, S3 Ozeanwelt |
| 4 | 5,7 | 6,1 | 3,0 | 9,1 | 10,6 | 11,4 | 13,5 | S0 Vulkanwelt, S1 Ozeanwelt |
| 5 | 5,7 | 6,9 | 3,0 | 9,3 | 12,1 | 13,1 | 14,9 | S0 Vulkanwelt, S2 Eiswelt, S4 Ozeanwelt |
| 6 | 5,7 | 7,6 | 3,0 | 10,0 | 12,0 | 13,1 | 14,9 | S0 Eiswelt, S2 Wüstenwelt, S4 Ozeanwelt |
| 7 | 5,7 | 6,1 | 3,0 | 9,1 | 10,6 | 11,4 | 13,5 | S0 Vulkanwelt, S1 Ozeanwelt |
| 8 | 3,7 | 2,3 | 6,6 | 8,1 | 10,1 | 11,5 | 13,5 | S0 Ozeanwelt, S2 Wüstenwelt, S4 Eiswelt |
| Median | 5,7 | 6,1 | 3,0 | 9,1 | 10,6 | 11,5 | 13,5 | |

**Stufe 4 zwischen Tag 12 und 16: 8 von 8.** Keine Galaxie bleibt stecken, keine ist nach Tag 16 noch offen.

Gegenprobe mit den Galaxien 9 bis 16, nach denen nichts eingestellt wurde: Stufe 4 an Tag 11,9 bis 14,6, 6 von 8 im Ziel. Die
Galaxien 12 und 15 sind mit Tag 11,9 knapp zu früh, dort liegen beide Welten im Heimatsystem.

## Befunde

1. **In Stufe 2 bremsen Eisenbarren, danach die Fertigung.** In Stufe 2 wartet das Skript in allen Galaxien am längsten auf Eisenbarren
   für den nächsten Ausbau. In Stufe 4 wartet es 120 bis 131 Ticks, ohne dass eine Zutat fehlt: Bau und Forschung laufen, die
   Güter entstehen nebenher.
2. **Eine Handelsroute kann ohne Ende auf Sauerstoff warten.** In Galaxie 8 tankt die Route von der Heimat nach S4 an der eigenen Ozeanwelt im
   Heimatsystem nach. Dort stellte nichts Sauerstoff her, das Schiff wartete bis zum Ende des Laufs: „Es fehlt: 2 Sauerstoff“.
   Ausweg: dort einen Atmosphärenprozessor bauen oder die Route beenden. Das Skript baut ihn seitdem auf jeder Lieferwelt.
3. **Eine Eiswelt ohne Kohle läuft schwer an.** In einem Zwischenstand des Skripts kam das Kolonieschiff ohne Erz und Kohle nach S4 (Galaxie 8,
   alte Mengen). Die Tritiummine stand erst 6 Tage nach der Gründung, die Einwohner sanken auf rund 25. Stufe 4 war an Tag 15,3 fertig,
   mit der Fracht an Tag 10,9.
4. **Unversorgte Zwischenkolonien schrumpfen** (S2 in den Galaxien 5, 6 und 8 auf 31 bis 47 Einwohner). Das Sternentor hält das nicht auf.

## Nicht geprüft

Andere Besuchsabstände, Gouverneure mit Lieferaufgabe, Verarbeitung auf Kolonien, Asteroidenfelder, der Außencluster nach Stufe 4, die Web-Oberfläche.
