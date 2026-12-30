---
title: "Kolonie-Hüpfen nach 364 und 363"
date: 2026-12-30
description: "Spiellauf vom 2026-12-30, Version 0.7.0"
version: "0.7.0"
---

# Kolonie-Hüpfen nach 364 und 363

2026-12-30 · [Version 0.7.0](<../../wiki/versionen/Version 0.7.0.md>) · [alle Läufe](../playthroughs.md)

Stand bad7c68, Skript `tests/Playthrough/run.php`, Szenarien A, B, C in den Galaxien 1 bis 8. Das Skript baut seit 363 auch
ein Sondenlabor und schickt Sonden, die Zahlen sind deshalb nur eingeschränkt mit 0.6.0 vergleichbar.

| Szenario | S3 erreicht | S4 erreicht | Ticks bis S3 (ab S1) | Ticks bis S4 (ab S1) | S1 / S3 / S4 ab Spielstart |
|---|---|---|---|---|---|
| A | 8 von 8 | 6 von 8 | 75 | 130 | 276,5 / 338 / 395 |
| B | 7 von 8 | 7 von 8 | 77 | 136 | 276,5 / 350 / 411 |
| C | 7 von 8 | 5 von 8 | 75 | 124 | 276,5 / 329 / 416 |

Die Werte ab Spielstart sind aus der Ausgabe nachgerechnet (Median, bei gerader Anzahl Mittel der beiden mittleren).

## Befunde

1. **Dieselben Ziele erreicht** wie mit 0.6.0.
2. **Ab Spielstart schneller:** Auf dem Stand nach 357 waren es A 312 / 371 / 428,5, B 312 / 385 / 448, C 312 / 360 / 453.
3. **Richtigstellung zu 2026-12-29:** „Langsamer als 0.5.0“ kam von der Zählung ab S1. Ab Spielstart war der Stand nach 357
   im Median nicht langsamer (Ticket 367).

## Nicht geprüft

Seltene Besuche, Gouverneursaufgaben, Web-Oberfläche.
