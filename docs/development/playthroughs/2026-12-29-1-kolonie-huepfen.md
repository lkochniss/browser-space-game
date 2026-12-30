---
title: "Kolonie-Hüpfen nach 358 und 349"
date: 2026-12-29
description: "Spiellauf vom 2026-12-29, Version 0.6.0"
version: "0.6.0"
---

# Kolonie-Hüpfen nach 358 und 349

2026-12-29 · [Version 0.6.0](<../../wiki/versionen/Version 0.6.0.md>) · [alle Läufe](../playthroughs.md)

Stand af566de, Skript `tests/Playthrough/run.php`, Szenarien A, B, C in den Galaxien 1 bis 8. Zum Vergleich lief dasselbe Skript auf
4678108 (Stand vor den Tickets 358 und 349).

| Szenario | S3 erreicht | S4 erreicht | Ticks bis S3 | Ticks bis S4 | Vorrat je Rohstoff | Aktionen Schiffe / alle |
|---|---|---|---|---|---|---|
| A | 8 von 8 | 6 von 8 | 75 | 127 | 357 | 3 / 34 |
| B | 7 von 8 | 7 von 8 | 80 | 132 | 618 | 7 / 42 |
| C | 7 von 8 | 5 von 8 | 75 | 144 | 357 | 8 / 43 |

## Befunde

1. **358 und 349 ändern die Kennzahlen nicht.** Alle Mediane sind auf beiden Ständen gleich.
2. **Gegenüber der letzten Messung (0.5.0, Nacht) ist das Spiel langsamer** (A: 68 / 118, B: 73 / 118, C: 68 / 143). Die Änderung liegt
   zwischen jener Messung und 4678108, in dieser Zeit kamen unter anderem 353 und 357. Die Ursache ist nicht untersucht (Ticket 367).
3. **Galaxie 8, Szenario C** scheitert auf beiden Ständen. Neu fliegt das Skript viermal statt einmal von Hand nach S1 (35 statt 12
   Schiffsaktionen), vermutlich weil der Notheimflug das Schiff zurückholt. Nicht untersucht.

Nachtrag 2026-12-30: Befund 2 ist falsch. Die Ticks zählen erst ab S1; ab Spielstart ist das Spiel nicht langsamer ([Lauf 2026-12-30](2026-12-30-1-kolonie-huepfen.md)).

## Nicht geprüft

Seltene Besuche, Gouverneursaufgaben über Verbände, Web-Oberfläche.
