---
title: "Spielläufe"
date: 2026-12-31
description: "Index der simulierten Partien und Leistung je Version"
---

# Spielläufe

Simulierte Partien in einer Kopie des Stands, nie auf dem Demo-Spielstand. Ein Tick sind 15 Minuten. Jeder Lauf hat eine
eigene Seite und gehört zu einer Version des [Changelogs](../wiki/Changelog.md).

## Leistung je Version

Nur Reihen mit gleichem Skript und gleichen Bedingungen sind vergleichbar. Weniger Ticks ist schneller.

Versionen werden über die Werte **ab Spielstart** verglichen (Spalte „Ab Spielstart S1 / S3 / S4“ des Berichts), also über die
erste Tabelle. „Ticks bis S3 / S4“ zählen ab S1 und zeigen allein nicht, ob ein Ziel früher oder später erreicht wird.

### Kolonie-Hüpfen (`tests/Playthrough/run.php`, Galaxien 1 bis 8, Median)

Ticks ab Spielstart bis S1 / S3 / S4. Median über die Galaxien, in denen alle drei Szenarien das Ziel erreichen:

| Version, Stand | A | B | C |
|---|---|---|---|
| [0.5.0, Nacht](playthroughs/2026-12-28-1-wirtschaft.md) | 333 / 383 / 443 | 333 / 386 / 449 | 333 / 375 / 454 |
| [0.6.0](playthroughs/2026-12-29-1-kolonie-huepfen.md) | 312 / 382 / 442 | 312 / 385 / 448 | 312 / 360 / 453 |
| [0.7.0, Skript mit Sonden](playthroughs/2026-12-30-1-kolonie-huepfen.md) | 276 / 347 / 405 | 276 / 350 / 411 | 276 / 329 / 416 |
| [0.8.0, andere Galaxien seit 369](playthroughs/2026-12-31-2-kolonie-huepfen.md) | 297 / 363 / 413 | 297 / 365 / 420 | 297 / 356 / 412 |

Für 0.4.0 wurden diese Werte nicht gemessen.

Ticks ab S1 (in Klammern: Galaxien, die S3 / S4 erreichen):

| Version, Stand | A: Ticks bis S3 / S4 (erreicht) | B | C |
|---|---|---|---|
| [0.4.0, erster Lauf](playthroughs/2026-12-27-1-kolonie-huepfen.md) | 67 / 134 (8 / 8) | 69 / 137 (8 / 8) | 67 / 118 (8 / 8) |
| [0.4.0, mit Versorgungsfaktoren](playthroughs/2026-12-27-2-planetentypen.md) | 68 / 118 (8 / 6) | 73 / 118 (7 / 7) | 68 / 143 (7 / 5) |
| [0.5.0, Nacht](playthroughs/2026-12-28-1-wirtschaft.md) | 68 / 118 (8 / 6) | 73 / 118 (7 / 7) | 68 / 143 (7 / 5) |
| [0.6.0](playthroughs/2026-12-29-1-kolonie-huepfen.md) | 75 / 127 (8 / 6) | 80 / 132 (7 / 7) | 75 / 144 (7 / 5) |
| [0.7.0, Skript mit Sonden](playthroughs/2026-12-30-1-kolonie-huepfen.md) | 75 / 130 (8 / 6) | 77 / 136 (7 / 7) | 75 / 124 (7 / 5) |

### Sternentor (`run.php --scenario=T`, Galaxien 1 bis 8, Besuch alle 8 h)

| Version, Stand | Stufe 1 / 2 / 3 / 4 fertig, Spieltag (Median) | Stufe 4 zwischen Tag 12 und 16 |
|---|---|---|
| [0.8.0, Mengen aus Ticket 371](playthroughs/2026-12-31-1-sternentor.md) | 9,1 / 10,6 / 11,5 / 13,5 | 8 von 8 |

### Seltene Besuche (8 Galaxien, 31 Spieltage): Spiele mit Heimatkolonien, Hyperantrieb und S1

| Version, Stand | alle 8 h | alle 24 h |
|---|---|---|
| [0.5.0, vor Ticket 357](playthroughs/2026-12-28-1-wirtschaft.md) | 2 von 8 | 0 von 8 |
| [0.5.0, nach Ticket 357](playthroughs/2026-12-28-3-seltene-besuche.md) | 8 von 8 | 8 von 8 |

Die Skript-Läufe aus 0.2.0 und 0.3.0 nutzen verschiedene Wegwerfskripte; ihre Zahlen stehen unten nur als Anhalt.

## Alle Läufe

### [Version 0.8.0](<../wiki/versionen/Version 0.8.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2027-01-01 | [Piratennest nebenbei (A, P, Q)](playthroughs/2027-01-01-1-piraten.md) | erster Sieg Tick 514, S4 kaum später; Militär ab Werft: S4 6 Tage später |
| 2026-12-31 | [Wiki-Bot bis Sternentor Stufe 1 (380)](playthroughs/2026-12-31-3-wiki-bot.md) | Ziel nur mit Wiki erreicht, 4 Tickets |
| 2026-12-31 | [Kolonie-Hüpfen nach dem Sternentor](playthroughs/2026-12-31-2-kolonie-huepfen.md) | S1 später (297 statt 276), S4 in 8 von 8 |
| 2026-12-31 | [Sternentor bis Stufe 4 (371)](playthroughs/2026-12-31-1-sternentor.md) | Stufe 4 in 8 von 8 Galaxien an Tag 13,1 bis 14,9 |

### [Version 0.7.0](<../wiki/versionen/Version 0.7.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2026-12-30 | [Kolonie-Hüpfen nach 364 und 363](playthroughs/2026-12-30-1-kolonie-huepfen.md) | A: S3 in 75, S4 in 130 Ticks ab S1; ab Spielstart schneller |

### [Version 0.6.0](<../wiki/versionen/Version 0.6.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2026-12-29 | [Kolonie-Hüpfen nach 358 und 349](playthroughs/2026-12-29-1-kolonie-huepfen.md) | A: S3 in 75, S4 in 127 Ticks ab S1; ab Spielstart nicht langsamer als 0.5.0: S1 / S3 / S4 312 / 382 / 442 statt 333 / 383 / 443 |

### [Version 0.5.0](<../wiki/versionen/Version 0.5.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2026-12-28 | [Seltene Besuche (357)](playthroughs/2026-12-28-3-seltene-besuche.md) | 8 h und 24 h: 8 von 8 erreichen Kolonien, Hyperantrieb, S1 (vorher 2 und 0) |
| 2026-12-28 | [Nacht: Spieler und Schlupflöcher (I bis N, Q bis T)](playthroughs/2026-12-28-2-spieler.md) | kein Absturz, nichts aus dem Nichts |
| 2026-12-28 | [Nacht: Wirtschaft (A bis H)](playthroughs/2026-12-28-1-wirtschaft.md) | A/B/C unverändert; seltene Besuche hängen 16 von 16 |
| 2026-12-27 | [30 Tage nur mit Gouverneuren](playthroughs/2026-12-27-4-gouverneure.md) | alle Typen leben, 26 bis 200 Einwohner |

### [Version 0.4.0](<../wiki/versionen/Version 0.4.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2026-12-27 | [Industriewelt an einer Route](playthroughs/2026-12-27-3-industriewelt.md) | Komplex Stufe 1: +25 % Barren |
| 2026-12-27 | [Planetentypen](playthroughs/2026-12-27-2-planetentypen.md) | kein Typ stirbt aus |
| 2026-12-27 | [Kolonie-Hüpfen A bis C](playthroughs/2026-12-27-1-kolonie-huepfen.md) | A: S3 in 67, S4 in 134 Ticks |

### [Version 0.3.0](<../wiki/versionen/Version 0.3.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2026-12-25 | [Vergleich 302 bis 311](playthroughs/2026-12-25-vergleich-302-bis-311.md) | Hyperantrieb Tick 225, Heimatkolonien 330 / 395 / 432 |

### [Version 0.2.0](<../wiki/versionen/Version 0.2.0.md>)

| Datum | Lauf | Kernzahl |
|---|---|---|
| 2026-12-24 | [Vergleich 301](playthroughs/2026-12-24-5-vergleich-301.md) | Heimatkolonien 318 / 380 / 435 |
| 2026-12-24 | [Vierter Lauf: fremde Systeme](playthroughs/2026-12-24-4-fremde-systeme.md) | Hyperantrieb Tick 263 |
| 2026-12-24 | [Dritter Lauf: 7 Tage](playthroughs/2026-12-24-3-sieben-tage.md) | erste Kolonie Tick 334 |
| 2026-12-24 | [Zweiter Lauf: Versorger](playthroughs/2026-12-24-2-versorger.md) | 204 Einwohner dauerhaft |
| 2026-12-24 | [Erster Lauf](playthroughs/2026-12-24-1-erster-lauf.md) | ohne Versorger nach 3 Stunden tot |

## Ziel der Läufe

Eine Kolonie überlebt mehrere Tage und gründet Kolonien im eigenen System. Der Start ist immer erdähnlich; die
Planetentypen werden nur als Kolonie verglichen (User, 2026-12-24). Auftrag in Ticket 276, Typvergleich in
Ticket 277.

## Lauf 2027-01-01 nach Bauschlange (A, B, C, Galaxien 1 bis 8)

Median in Ticks ab Spielstart, S1 / S3 / S4: A 257 / 328 / 367, B 257 / 328 / 369, C 257 / 328 / 364 (0.8.0: 297 / 363 /
413, 297 / 365 / 420, 297 / 356 / 412). C erreicht S3 und S4 nur in 6 von 8 Galaxien (401). Ursachen nicht untersucht.

## Lauf 2027-01-01 nach mehr Wasser (278)

Median ab Spielstart, S1 / S3 / S4: A 255 / 322 / 364, B 255 / 322 / 364, C 255 / 322 / 358 (davor 257 / 328 / 367,
257 / 328 / 369, 257 / 328 / 364). C weiter nur in 6 von 8 Galaxien (401).

## Abschlusslauf 2027-01-01 (nach 362, 376, 278, 396, 397)

Median ab Spielstart, S1 / S3 / S4: A, B 255 / 322 / 364, C 255 / 322 / 358 (6 von 8 Galaxien, 401), P (Militär ab
Raumwerft) 862 / 926 / 984, Q (Militär nach den Heimatkolonien) 256 / 333 / 375. Keine Verluste in P und Q.

Nach der Korrektur am Handflug (401): C 255 / 322 / 341, S3 in 8 und S4 in 7 von 8 Galaxien.
