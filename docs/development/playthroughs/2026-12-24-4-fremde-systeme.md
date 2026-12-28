---
title: "Vierter Lauf: fremde Systeme"
date: 2026-12-24
description: "Spiellauf vom 2026-12-24, Version 0.2.0"
version: "0.2.0"
---

# Vierter Lauf: fremde Systeme

2026-12-24 · [Version 0.2.0](<../../wiki/versionen/Version 0.2.0.md>) · Stand b3d4b88 · [alle Läufe](../playthroughs.md)

Skript-Spieler nur mit Spielaktionen, immer erdähnlicher Start, keine Fixtures, keine Vorräte von außen. Damit sind
die früheren Punkte „Heimatsystem" und „fremde Systeme" geprüft. Ein Tag sind 96 Ticks.

**Ergebnis:** Wer jeden Tick handelt, erreicht alle Ziele: 7 Tage ohne Mangel auf der Heimat, drei Kolonien im
Heimatsystem (2 Tage nach Gründung 200 von 200), Hyperantrieb, eine versorgte Kolonie 1 bis 2 Sprünge entfernt und
von dort eine weitere 3 bis 4 Sprünge entfernt. Wer nur alle 8 oder 24 Stunden handelt, kommt deutlich schlechter
durch.

| Spielweise (Läufe) | Hyperantrieb | Heimatkolonien | Zwischenstopp | Kolonie dahinter | Effizienz Tag 7 (System / FTL) |
|---|---|---|---|---|---|
| Jeder Tick, ohne Effizienz (8) | 263 | 318 / 368–404 / 426–445 | 506–573 | 688–921 | 0 / 0 |
| Jeder Tick, Effizienz nebenher (4) | 263 | 384–398 / 427–461 / 490–507 | 582–615 | 780–1003 | 5 / 4–5 |
| Jeder Tick, Effizienz zuerst (2) | 263 | 574 / 624–637 / 683–684 | 795–808 | 985–1013 | 7 / 6 |
| Alle 8 Stunden (2) | 738 | 707 / 994–1026 / 1058–1090 | 1182 (1 Lauf) | 1500 (1 Lauf) | 0 / 0 |
| Einmal am Tag (1) | 1922 | 2786 / 2978 / 3266 | 3515 | nicht bis 4000 | 0 / 0 |

Die seltenen Spielweisen reißen in Notlagen eine Mine ab (Befund 1). Ohne diese Regel blieb der 8-Stunden-Spieler
bei 308 Einwohnern und einer Heimatkolonie stehen. Das Skript ist kein guter Spieler; die unteren Zeilen sind eher
die Untergrenze.

## Zeitstrahl (ein Lauf, Effizienz nebenher)

| Tick | Meilenstein |
|---|---|
| 172 / 264 | Silizium- und Aluminiummine abgerissen (Plätze) |
| 263 | Hyperantrieb |
| 336–338 | Titan-, Uran- und Kupfermine abgerissen (freie Einwohner für das Schiff) |
| 349 / 384 | erstes Kolonieschiff fertig / Heimatkolonie 1 |
| 443 / 505 | Heimatkolonie 2 / 3 |
| 582 | Zwischenstopp gegründet, 1 Sprung |
| 641 | Transporter fertig |
| 691–715 | Transporter bringt Kohle zum Zwischenstopp |
| 780 | Kolonie 3 Sprünge entfernt, gestartet vom Zwischenstopp |

Forschung, mit dem, worauf sie gewartet hat (Ticks):

| Forschung | fertig | gewartet auf | Kosten |
|---|---|---|---|
| Bergbau | 14 | Labor 13 | 100 Eisenerz |
| Metallurgie | 26 | Eisenerz 7, Kohle 4 | 200 Eisenerz, 100 Kohle |
| Schiffbau | 65 | Hütte 5, Barren 33 | 100 Barren, 100 Kupfer |
| Fortgeschrittener Bergbau | 116 | Barren 49 | 150 Barren, 150 Kupfer |
| Wasserstoffantrieb | 146 | Werft 29 | 80 Barren, 60 Silizium |
| Ionenantrieb | 179 | Laborstufe 2: 20, Barren 12 | 120 Barren, 80 Kupfer |
| Fusionsantrieb | 212 | Barren 32 | 200 Barren, 80 Titan |
| Hyperantrieb | 263 | Barren 49 | 300 Barren, 80 Uran |
| Logistik 1 (Planetenlimit) | 287 | Barren 23 | 150 Barren, 100 Kupfer |
| Systemantrieb 1 / FTL 1 | 340 / 344 | Barren für das Schiff zurückgelegt | 20 Barren |
| Systemantrieb 2 / FTL 2 | 350 / 355 | Barren 2–3 | 32 Barren |
| Systemantrieb 3 / FTL 3 | 365 / 374 | Barren 6–7 | 52 Barren |
| Systemantrieb 4 / FTL 4 | 438 / 502 | Barren 17–21, Schiff 39–43 | 82 Barren |
| Systemantrieb 5 / FTL 5 | 576 / 715 | Barren 23–37, Schiff 45–95, Titan 1 | 132 Barren |
| Systemantrieb 6 | offen | Barren, Kupfer (Mine abgerissen) | 210 Barren |

Gewartet wird fast nur auf Barren; Forschungsdauer (1 bis 15 Ticks) spielt keine Rolle.

**Was die Effizienz in Woche 1 bringt:** Realistisch ist Stufe 5 je Baum neben der Expansion, 7/7 wenn man sie
vorzieht (FTL 7 in Tick 914; die Kolonie dahinter kommt dann 1 bis 3 Tage später). Aus den Formeln:

| Stufe | Tempo | Verbrauch | Flug über 2 Sprünge (ohne Forschung 69 Ticks, 69 Vorräte) |
|---|---|---|---|
| 5 | +18 % | −8 % | etwa 59 Ticks, 64 Vorräte |
| 7 | +23 % | −13 % | etwa 56 Ticks, 60 Vorräte |

Für die Ziele dieses Laufs ändert das nichts: 2 Sprünge passen auch ohne Forschung in die Reichweite von 96.
Stufe 8 kostet 537 Barren, mehr als die Vorgabe-Grenze im Lager (350 mit Hütte 2).

## Befunde nach Schwere

1. **Die Heimat kann sich sperren** (hoch). Alle 19 Plätze belegt, Versorger-Ausbau bindet immer mehr Einwohner
   (Aufbereiter 4 auf 5: 80 frei nötig), Kolonieschiff braucht 50. Beleg 8-Stunden-Lauf: 308 von 475, Wasser leer,
   8 frei, Schiff blockiert (22 von 50). Nur ein Abriss hilft, das Spiel sagt es nicht. Vorschlag: Ausbau von
   Versorgern bindet je Stufe fest 10 Einwohner; die Meldung nennt den Abriss als Ausweg.
2. **Seltene Spieler haben früh Mangel** (hoch). Bei 8 oder 24 Stunden Abstand fehlt auf der Heimat ab Tick 29
   (7 Stunden) Wasser. Vorschlag: Start mit zweitem Wasseraufbereiter oder Wasser für 96 Ticks.
3. **Kolonien brauchen Pflege innerhalb eines Tages** (mittel, teils Skript). Beim Tages-Spieler hatten alle vier
   Kolonien Mangel, 2 Tage nach Gründung 87 bis 153 Einwohner. Keine starb. Vorschlag: Kolonie startet mit fertigem
   Aufbereiter und Kuppel, oder Mitgift für 192 statt 96 Ticks.
4. **Wüsten-Kolonie im Heimatsystem hungert später** in einzelnen Läufen (mittel): 159 von 200 ab etwa Tick 800.
   Zusatzeisen reicht nur für die ersten Versorger. Vorschlag: +600 statt +400 Eisen.
5. **Konsole: Fracht laden geht nur auf Transporter**, nicht auf das Kolonieschiff (`chooseTransportShip`), obwohl
   der Sprung vom Zwischenstopp davon leben kann (niedrig).
6. **Konsole: Kolonisieren listet alle freien Planeten**, auch in unentdeckten Systemen; das Teleskop ist dafür
   unnötig (niedrig). Vorschlag: nur entdeckte Systeme.
7. **Planetenlimit 5** greift beim zweiten fremden Ziel (niedrig): Logistik 1 ist billig, braucht aber Kupfer, dessen
   Mine man oft schon abgerissen hat.

## Was nach einer Woche fehlt

Bei regelmäßigem Spiel ist an Tag 7 alles voll: Heimat 475 von 475, Kolonien 200 von 200, Lager am Anschlag.
Hyperantrieb steht an Tag 2,7. Es bleiben Stufen der Effizienz und teure Endforschungen (Antimaterie, Warp,
Sprungantrieb) ohne neues Ziel. Damit täglich etwas Neues passiert (Ticket 279):

- Rohstoffe, die es nur auf bestimmten Planetentypen gibt, und etwas, das sie braucht.
- Aufgaben für Kolonien über 200 Einwohner hinaus; bisher baut man dort nichts mehr.
- Eine Senke für volle Lager (Handel, größere Schiffe, Ausbau je Kolonie).
- Ziele jenseits von 4 Sprüngen: die Galaxie endet mit 4 fremden Systemen.

## Nicht geprüft

Andere Planetengrößen, Läufe über 42 Tage, gezielt gewählte Kolonietypen (Ticket 277).
