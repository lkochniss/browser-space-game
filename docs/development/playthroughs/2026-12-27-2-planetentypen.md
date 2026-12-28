---
title: "Planetentypen mit Versorgungsfaktoren"
date: 2026-12-27
description: "Spiellauf vom 2026-12-27, Version 0.4.0"
version: "0.4.0"
---

# Planetentypen mit Versorgungsfaktoren

2026-12-27 · [Version 0.4.0](<../../wiki/versionen/Version 0.4.0.md>) · [alle Läufe](../playthroughs.md)

## Neue Kolonie je Typ, nur eigene Versorger

Echte Gründung mit den Vorräten des Kolonieschiffs, danach sofort HUB und je ein Versorger Stufe 1 (ohne Atemluft auch ein
Atmosphärenprozessor), 700 Ticks (gut 7 Tage) ohne Besuch, Ausbau und Lieferung. **Kein Typ stirbt aus.**

| Kolonietyp | erster Mangel (Tick nach Gründung) | Einwohner dauerhaft | es begrenzt |
|---|---|---|---|
| Erdähnlich | Wasser, 211 | 100 | Wasser |
| Ozeanwelt | Nahrung, 267 | 120 | Nahrung |
| Gasriese | Nahrung, 129 | 30 | Nahrung |
| Karg | Nahrung, 123 | 30 | Sauerstoff |
| Eiswelt | Nahrung, 121 | 25 | Nahrung |
| Vulkanwelt | Nahrung, 119 | 25 | Nahrung |
| Wüstenwelt (25 % Wasser) | Wasser, 113 | 13 | Wasser |

Die Tests dazu: `ColonyProvisionsTest` (Einwohner dauerhaft), `ColonySuppliesTwoDaysTest` (kein Mangel in den ersten 110 Ticks).
Die Wüstenwelt hält sich, hat mit 13 Einwohnern aber kaum freie Leute: Ohne Lieferung oder Passagiere kommt sie aus eigener Kraft nicht mehr hoch.

## Kolonie-Hüpfen vorher und nachher

`php tests/Playthrough/run.php`, Galaxien 1 bis 8, höchstens 1000 Ticks. Das Skript baut jetzt auch Sauerstoff aus und auf Kolonien zuerst den
knappsten Versorger; ein Teil der Unterschiede kommt daher. Die Mediane zählen nur Galaxien, die das Ziel erreichen, „nachher“ also teils andere.

| Szenario | | S3 / S4 erreicht | Ticks bis S3 / S4 | Flug nach S3 / S4 | Vorrat je Rohstoff | Aktionen Schiffe / alle |
|---|---|---|---|---|---|---|
| A | vorher | 8 / 8 | 71 / 123 | 20 / 29 | 357 | 3 / 17 |
| A | nachher | 8 / 6 | 68 / 118 | 20 / 29 | 357 | 3 / 32 |
| B | vorher | 7 / 7 | 71 / 127 | 17 / 25 | 618 | 7 / 25 |
| B | nachher | 7 / 7 | 73 / 118 | 17 / 25 | 618 | 7 / 43 |
| C | vorher | 7 / 7 | 71 / 105 | 20 / 28 | 357 | 4 / 22 |
| C | nachher | 7 / 5 | 68 / 143 | 20 / 9 | 357 | 8 / 38 |

## Befunde

1. **Eine Kolonie ohne Eisen auf feindlicher Welt taugt nicht mehr als Tankstelle** (mittel). Galaxien 2 (S1 Eiswelt) und 4 (S1 Wüstenwelt): S4 bleibt in A und C
   unerreicht, S1 hat nie genug Sauerstoff für den Zwischenstopp. Die Kolonien leben (31 bis 61 von 200 Einwohnern), brauchen aber Lieferungen. Kein Ende ohne Ausweg:
   Mit einem kleinen Transporter als Begleitung (B) klappt S4 in beiden Galaxien. Das Skript nutzt keine Handelsrouten.
2. **Galaxie 8 hing schon vorher** in B und C (S1 Gasriese). Mit 338 unverändert, die Ursache liegt nicht an den Faktoren.
3. **Mit Eisen tragen auch feindliche Welten 200 Einwohner.** Karge Welten hatten nie Mangel, Vulkanwelten in 1 von 29 Fällen. Eiswelten, Gasriesen und Wüstenwelten haben kein
   Eisen: In 22 von 40 Kolonien kam es zu Mangel, ausgestorben ist keine.

## Nicht geprüft

Versorgung solcher Kolonien durch Handelsrouten, Besuche nur einmal am Tag mit Ausbau.
