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
2. **Gegenüber der letzten Messung (0.5.0, Nacht) ist das Spiel nicht langsamer** (richtiggestellt 2026-12-31, Ticket 367).
   „Ticks bis S3 / S4“ zählt erst ab S1, und S1 wird jetzt früher erreicht. Ab Spielstart (Median, S1 / S3 / S4):

   | Szenario | 0.5.0, Nacht (84d4f5c) | 0.6.0 (af566de) |
   |---|---|---|
   | A | 333 / 383 / 443 | 312 / 382 / 442 |
   | B | 333 / 386 / 449 | 312 / 385 / 448 |
   | C | 333 / 375 / 454 | 312 / 360 / 453 |

   Beide Stände wurden dafür am 2026-12-31 mit ihrem Skript und dem Bericht aus 367 erneut gemessen.
3. **Galaxie 8, Szenario C** scheitert auf beiden Ständen. Neu fliegt das Skript viermal statt einmal von Hand nach S1 (35 statt 12
   Schiffsaktionen), vermutlich weil der Notheimflug das Schiff zurückholt. Nicht untersucht.

## Nicht geprüft

Seltene Besuche, Gouverneursaufgaben über Verbände, Web-Oberfläche.
