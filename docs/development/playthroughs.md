---
title: "Spielläufe"
date: 2026-12-24
description: "Simulierte Partien, Befunde und offene Punkte"
---

# Spielläufe

Simulierte Partien in einer Kopie des Stands, nie auf dem Demo-Spielstand. Ein Tick sind 15 Minuten.

## Ziel

Eine Kolonie überlebt mehrere Tage und gründet Kolonien im eigenen System. Der Start ist immer erdähnlich; die
Planetentypen werden nur als Kolonie verglichen (User, 2026-12-24). Auftrag in Ticket 276, Typvergleich in
Ticket 277.

## 2026-12-24, erster Lauf (Planetentyp TERRAN)

| Befund | Ticket |
|---|---|
| HUB-Ausbau schaltete den Strom ab, die Kolonie starb | 214 (erledigt) |
| Eine Farm trug nur etwa 55 Einwohner | 264 (erledigt) |
| Ohne Versorger nach 3 Stunden tot | 265 (erledigt) |
| Erste Bauschritte warteten je 2,5 Stunden | 266 (erledigt) |
| Atmosphärenprozessor ohne Nutzen | 243 (offen) |

## 2026-12-24, zweiter Lauf nach 264 bis 266

| Lauf vom echten Start | Einwohner dauerhaft |
|---|---|
| Ausbau bis zum HUB | 204 |
| Je ein Versorger | 102 |
| Je zwei Wasseraufbereiter und Farmen | 202 |
| Ohne Versorger | tot nach 32 Stunden |

Offen: Wasser ist der Engpass (Ticket 278); nach wenigen Tagen gibt es nichts mehr zu tun (Ticket 279).

## 2026-12-24, dritter Lauf: 7 Tage mit Kolonien

Skript-Spieler nur mit Spielaktionen, je ein Lauf. Fixture, weil es das im Spiel nicht gibt: Die Kolonieplaneten
(Größe mittel, Vorkommen nach Typ) wurden dem Heimatsystem hinzugefügt. Hütte einmal ausgebaut.

**Heimat (erdähnlich):** 346 von 350 Einwohnern nach 672 Ticks, kein Mangel. Kolonieschiff fertig in Tick 330,
erste Kolonie in Tick 334 (Tag 3,5). Mit Hütte Stufe 1 erst um Tick 600 bis 640.

| Kolonietyp | Einwohner 2 Tage nach Gründung | in Tick 672 (höchstens) | erster Mangel | lebt | in Tick 672 mit Eisenlieferung* |
|---|---|---|---|---|---|
| Erdähnlich | 196 | 196 (196) | keiner | ja | nicht nötig |
| Karg | 195 | 195 (195) | keiner | ja | nicht nötig |
| Vulkanwelt | 195 | 195 (195) | keiner | ja | nicht nötig |
| Eiswelt | 134 | 103 (193) | Nahrung, Tick 468 | ja | 193 |
| Ozeanwelt | 153 | 121 (196) | Nahrung, Tick 483 | ja | 196 |
| Gasriese | 156 | 102 (190) | Wasser, Tick 493 | ja | 190 |
| Wüstenwelt | 102 | 66 (194) | Wasser, Tick 435 | ja | 135 |

\* Gegenprobe: Transporter mit künstlich gefüllten Bordvorräten, dreimal 250 Eisen. Ohne diese Fixture stirbt er
beim Anflug.

**Mehrere Kolonien:** Erdähnlich, karg und Vulkanwelt standen in den Ticks 334, 484 und 634. Die vierte scheiterte:
In Tick 784 fehlte Wasser (843 von 960), in Tick 881 starb das wartende Kolonieschiff samt Besatzung.

### Befunde nach Schwere

1. **Schiffe sterben ohne Sauerstoff, Wasser oder Nahrung am Liegeplatz.** Bordvorräte starten bei 0 und werden nie
   gefüllt. Kolonien haben keinen Sauerstoff: Der Transporter starb in Tick 537 bei der Ankunft. Die Heimat hat nur
   die 100 vom Start: In Tick 881 starb das Kolonieschiff (Sauerstoff 0). Vorschlag: Angedockte Schiffe verbrauchen
   nichts; Bordvorräte (je 30) werden beim Start gefüllt und nur im Flug verbraucht.
2. **Das Heimatsystem hat nur den Startplaneten** (5 von 5 neuen Spielen). Kolonien im eigenen System sind unmöglich;
   in fremden Systemen lassen sie sich ohne FTL-Forschung nicht beliefern. Vorschlag: drei freie Planeten ins
   Heimatsystem, davon mindestens zwei mit Eisen.
3. **Kolonien ohne Eisen sind Sackgassen.** Der Hub hebt das Limit auf 200, je ein Versorger trägt 66 bis 100.
   Ausbau kostet Eisen, das es dort nicht gibt. Vorschlag: Die Kolonisation liefert so viele Versorger-Bausätze
   (je 100 Eisen), wie das Limit braucht: Eis und Ozean +100 Eisen, Gasriese +200, Wüste +400.
4. **Kolonien mit Eisen haben nach den drei Pflichtbauten 0 Eisen.** Wer die Agrarkuppel vor der Mine (50) baut, kann
   nie eine Mine bauen. Vorschlag: 50 Eisen zusätzlich mitgeben.
5. **Wohnraum kann sich selbst sperren.** Gebäude binden Einwohner dauerhaft, auch der Hub. Mit Hütte Stufe 3:
   Tick 283, Hub-Ausbau braucht 20 freie Leute, 11 sind frei, Limit 350. Ausweg nur durch Abriss. Vorschlag: Hub
   kostet keine Bevölkerung.
6. **Bevölkerung erreicht das Limit nie** (346/350, 196/200): Das Wachstum wird auf 0 gerundet. Die fehlenden freien
   Leute verschärfen Befund 5. Vorschlag: unter dem Limit mindestens 1 je Tick.
7. **Eisenbarren bestimmen das Tempo.** Forschung und Kolonieschiff brauchen 550 Barren, die Hütte liefert 1 je Tick
   und Stufe (5,7 Tage auf Stufe 1). Vorschlag: 3 Barren je Tick und Stufe.
8. **Vorräte für die Kolonie sammeln sich kaum an:** Versorgung knapp über dem Verbrauch, das wartende Schiff isst
   mit. Vierte Kolonie: Wasser 843 von 960. Befund 1 entschärft das.

## Noch nicht geprüft

- Andere Planetengrößen als mittel.
- Kolonien länger als 3,5 Tage (bis Tick 672).
- Kolonien in fremden Systemen.

## Umgesetzt nach dem dritten Lauf (Tickets 283 bis 286)

| Befund | Änderung |
|---|---|
| 2 | Drei freie Planeten im Heimatsystem, mindestens zwei mit Eisen, auch in alten Spielständen (283) |
| 3, 4 | 50 Zusatzeisen je Kolonie, Eis und Ozean +100, Gasriese +200, Wüste +400 (284) |
| 5, 6 | HUB bindet keine Bevölkerung, unter dem Limit mindestens 1 Wachstum je Tick (285) |
| 7 | 3 Eisenbarren je Stufe und Tick (286) |
| 1, 8 | Schiffe verbrauchen im Hafen nichts, sie tanken beim Abflug, keines stirbt mehr (287) |

Kein neuer Spiellauf nach diesen Änderungen.

Neu: Für Gasriese (500) und Wüste (700 Eisen) reicht die Vorgabe-Grenze von 400 Eisenerz am Heimatplaneten
nicht; der Spieler muss sie anheben.

## 2026-12-24, vierter Lauf: bis in fremde Systeme (Stand b3d4b88)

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

### Zeitstrahl (ein Lauf, Effizienz nebenher)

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

### Befunde nach Schwere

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

### Was nach einer Woche fehlt

Bei regelmäßigem Spiel ist an Tag 7 alles voll: Heimat 475 von 475, Kolonien 200 von 200, Lager am Anschlag.
Hyperantrieb steht an Tag 2,7. Es bleiben Stufen der Effizienz und teure Endforschungen (Antimaterie, Warp,
Sprungantrieb) ohne neues Ziel. Damit täglich etwas Neues passiert (Ticket 279):

- Rohstoffe, die es nur auf bestimmten Planetentypen gibt, und etwas, das sie braucht.
- Aufgaben für Kolonien über 200 Einwohner hinaus; bisher baut man dort nichts mehr.
- Eine Senke für volle Lager (Handel, größere Schiffe, Ausbau je Kolonie).
- Ziele jenseits von 4 Sprüngen: die Galaxie endet mit 4 fremden Systemen.

### Nicht geprüft

Andere Planetengrößen, Läufe über 42 Tage, gezielt gewählte Kolonietypen (Ticket 277).
