---
title: "30 Tage nur mit Gouverneuren"
date: 2026-12-27
description: "Spiellauf vom 2026-12-27, Version 0.5.0"
version: "0.5.0"
---

# 30 Tage nur mit Gouverneuren

2026-12-27 · [Version 0.5.0](<../../wiki/versionen/Version 0.5.0.md>) · [alle Läufe](../playthroughs.md)

`GovernorThirtyDaysTest`: je Planetentyp eine Kolonie mittlerer Größe mit 50 Siedlern und der Mitgift einer Gründung. Der Spieler setzt einen
Gouverneur ein, baut nichts und tut 30 Tage (2880 Ticks) nichts. Keine Schiffe, keine Forschung.

| Planetentyp | Einwohner nach 30 Tagen (Grenze 200) |
|---|---|
| Erdähnlich, Karg, Vulkanwelt | 200 |
| Ozeanwelt | 125 |
| Gasriese | 52 |
| Wüstenwelt | 40 |
| Eiswelt | 26 |

Ohne Gouverneur sind alle Kolonien nach 5 Tagen leer.

## Befunde

1. **Welten ohne Eisenerz bleiben klein, sterben aber nicht** (niedrig). Die Mitgift reicht für 3 bis 6 Versorger. Wegen der Hälfte-Regel bleiben 150 Eisenerz liegen, der Bericht nennt sie.
   Eine Vulkanwelt mit einem kleinen Transporter bringt einen Gasriesen, der 5 Tage gehungert hat, in 5 Tagen über 190 Einwohner.
2. **Den ersten Hub konnte der Gouverneur nicht bauen** (behoben). Eine Gründung hat 25 Kohle, er kostet 25, ausgeben durfte er die Hälfte. Der erste Hub darf jetzt den ganzen Bestand kosten.
3. **Ein Transporter von einer erdähnlichen Kolonie oder Ozeanwelt käme nie los** (behoben). Dort entsteht kein Sauerstoff für den Tank, der Gouverneur baut jetzt den Versorger dafür.

## Nicht geprüft

Verbände aus vielen Kolonien und Transportern in fremden Systemen, sehr kleine und gigantische Planeten über 30 Tage.
