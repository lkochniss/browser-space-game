---
title: "Kolonie-Huepfen nach dem Sternentor"
date: 2026-12-31
description: "A bis C auf dem Stand 0.8.0 und Vergleich vor und nach Ticket 369"
version: "0.8.0"
---

# Kolonie-Hüpfen nach dem Sternentor

Version: [0.8.0](<../../wiki/versionen/Version 0.8.0.md>). Stand nach Ticket 371. Skript:
`tests/Playthrough/run.php`, Szenarien A, B, C.

## Werte ab Spielstart (S1 / S3 / S4, Median in Ticks)

| Galaxien | Stand | A | B | C |
|---|---|---|---|---|
| 1 bis 8 | 0.7.0 (vor 369) | 276 / 347 / 405 | 276 / 350 / 411 | 276 / 329 / 416 |
| 1 bis 8 | 0.8.0 | 297 / 363 / 413 | 297 / 365 / 420 | 297 / 356 / 412 |
| 9 bis 40, 31 Galaxien | vor 369 | 275 / 326 / 397 | 275 / 329 / 410 | 275 / 354 / 404 |
| 9 bis 40, 29 Galaxien | direkt nach 369 | 297 / 342 / 405 | 297 / 345 / 417 | 297 / 324 / 411 |

## Ergebnis

1. Die Änderung kommt allein aus Ticket 369: Direkt davor gleichen die Werte 0.7.0, direkt danach dem heutigen Stand.
2. Die erste Kolonie kommt rund 22 Ticks (5,5 Stunden) später. S4 ist 6 bis 8 Ticks später, S3 je nach Szenario früher
   oder später (Ticket 382).
3. S4 wird in den Galaxien 1 bis 8 jetzt überall erreicht (vorher 8 / 7 / 5 von 8).
4. Die Galaxien sind nicht dieselben: 369 ändert die Erzeugung, ein Seed ergibt eine andere Welt.
5. Einzelne Partien in Szenario C werden nie fertig (Galaxie 23 vor 369; 19, 36, 37 danach, Ticket 381).

## Nicht geprüft

Ob 370 und 371 die Werte für die Galaxien 9 bis 40 ändern (für 1 bis 8 sind sie gleich wie direkt nach 369).

## Nachlauf nach 270, 359, 368, 379, 383 und 385

A, B und C (Galaxien 1 bis 8) und das Sternentor (T) ergeben dieselben Werte wie oben und wie auf der Seite zum Sternentor.

## Nachlauf nach 381, 384, 386, 391, 204 und 207

A, B, C (Galaxien 1 bis 8) und T ergeben erneut dieselben Werte. Die Ursache der nie fertigen Partien lag im Skript
(Ticket 381, behoben).
