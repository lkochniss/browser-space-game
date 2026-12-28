---
title: "Spielläufe"
date: 2026-12-27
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

## 2026-12-24, Vergleichslauf nach Ticket 301

Gleiches Skript wie im vierten Lauf, unverändert, einmal auf dem Stand davor (5ed9eee) und einmal danach (84f5ae5).
Dritte Spalte: Stand danach, das Skript forscht zusätzlich Fördertechnik (Stufe 1 bis 4 gleich nach Metallurgie,
5 und 6 nach den übrigen Forschungen, Lagergrenzen dafür angehoben). Angegeben ist der mittlere Tick (Median); „x von
y“ zählt die Läufe, die das Ziel erreicht haben. Jeder Lauf hat eine zufällige Galaxie.

| Spielweise, Ziel | vor 301 | nach 301 | nach 301 mit Fördertechnik |
|---|---|---|---|
| **Jeder Tick, ohne Effizienz** (8 Läufe) | | | |
| Hyperantrieb | 263 | 263 | 251 |
| Heimatkolonien 1 / 2 / 3 | 318 / 384 / 441 | 318 / 380 / 435 | 313 / 366 / 432 |
| Zwischenstopp | 556 | 562 | 548 |
| Kolonie dahinter | 787 (730–953) | 791 (713–988) | 775 (709–831) |
| **Jeder Tick, Effizienz nebenher** (4 Läufe) | | | |
| Heimatkolonien 1 / 2 / 3 | 384 / 443 / 497 | 384 / 467 / 510 | 410 / 464 / 503 |
| Zwischenstopp / Kolonie dahinter | 594 / 791 | 602 / 792 | 606 / 756 |
| **Jeder Tick, Effizienz zuerst** (2 Läufe) | | | |
| Heimatkolonien 1 / 2 / 3 | 574 / 642 / 703 | 574 / 642 / 697 | nicht gespielt |
| Zwischenstopp / Kolonie dahinter | 800 / 985 | 766 / 979 | nicht gespielt |
| **Alle 8 Stunden** (4 Läufe) | | | |
| Hyperantrieb | 738 | 738 | 866 (früh) / 738 (spät) |
| Heimatkolonien 1 / 2 / 3 | 707 / 978 / 1058 | 707 / 1026 / 1090 | früh 1155 / 1251 / 1330, spät 707 / 1059 / 1122 |
| Zwischenstopp | 0 von 4 | 1198 (3 von 4) | früh 1419, spät 1239 (je 4 von 4) |
| Kolonie dahinter | 0 von 4 | 1646 (3 von 4) | früh 1694, spät 1570 (je 4 von 4) |
| **Einmal am Tag** (3 Läufe) | | | |
| Hyperantrieb | 1922 | 1922 | 2402 (früh) / 1922 (spät) |
| Heimatkolonien 1 / 2 / 3 | 2786 / 2978 / 3266 | 2786 / 2978 / 3170 | früh 3171 / 3363 / 3555, spät 2978 / 3074 / 3170 |
| Zwischenstopp bis Tick 4000 | 3515 (3 von 3) | 3405 (3 von 3) | früh 3779 (3 von 3), spät 0 von 3 |

„Früh“ und „spät“: Fördertechnik vor dem Schiffbau oder erst nach dem Hyperantrieb.

| Erreichte Stufen | vor 301 | nach 301 | mit Fördertechnik |
|---|---|---|---|
| Effizienz System / FTL, nebenher | 5 / 4–5, später 5 / 5 | gleich | 4 / 3 an Tag 7 |
| Effizienz zuerst | 7 / 6, später 7 / 7 | gleich | – |
| Fördertechnik | – | – | 4 bis Tick 51, 6 bis Tick 277 (jeder Tick); 7 nie |

### Was 301 ändert

- **Fördertechnik hilft dem aktiven Spieler wenig, außer mit größerer Hütte.** Hyperantrieb 12 Ticks früher (3 Stunden),
  Kolonien fast gleich. Mit Hütte Stufe 3 statt 2: Hyperantrieb 222 statt 243 (ohne Fördertechnik vor und nach 301:
  243), erste Kolonie 260 statt 293, Kolonie dahinter 719. Die Hütte (3 Barren je Stufe und Tick) begrenzt das Tempo,
  nicht die Mine: Die Erzlager laufen ohnehin voll.
- **Das neue Antriebstempo ist in den Zielen nicht messbar.** Stufe 5 bringt +56 % statt +18 % (2 Sprünge etwa 44 statt
  59 Ticks), aber gewartet wird auf die Barren für das Schiff, nicht auf den Flug.

### Was 301 nicht ändert oder nicht geprüft ist

- Start, Wassermangel ab Tick 29, gesperrte Heimat und hungernde Kolonien beim Tages-Spieler: unverändert
  (Befunde 1 bis 4 oben).
- Der größere Tank gilt erst mit Warp oder Sprungantrieb. Kein Lauf kam so weit: **ungeprüft**.
- Die 8-Stunden-Zeilen streuen stark. Vor 301 blieben vier Läufe beim HQ-Ausbau hängen (im vierten Lauf einer von
  zwei), das hängt nicht sichtbar an 301; der Unterschied ist kein belegter Gewinn.

### Neue Befunde

1. **Fördertechnik früh bremst seltene Spieler** (mittel). Es gibt nur eine laufende Forschung und keine Warteschlange.
   Vier Stufen von je 1 bis 3 Ticks kosten vier Besuche: Hyperantrieb bei 8 Stunden Abstand 866 statt 738, bei einem Tag
   2402 statt 1922. Vorschlag: Forschungs-Warteschlange mit 3 Plätzen wie beim Bauen.
2. **Stufe 7 passt nicht ins Heimatlager** (mittel). Sie braucht gleichzeitig 1678 Eisenerz und 839 Kohle; das sind 96 %
   des gemeinsamen Schüttgutlagers, für ein Depot ist kein Platz frei. In den Läufen blieb die Kohle bei 522 stehen.
   Vorschlag: Kosten in Barren statt Erz ab Stufe 5, oder Grundlager 8.000 m³.
3. **Ein spürbarer Sprung am Start** braucht die Verarbeitung: Vorschlag: Fördertechnik wirkt auch auf die
   Eisenhütte (mit mehr Erzverbrauch), oder die Hütte liefert 4 statt 3 Barren je Stufe und Tick.

## 2026-12-25, Vergleichslauf nach den Tickets 302 bis 307 und 311

Neues Skript (das des vierten Laufs liegt nicht vor), nur Spielaktionen, echter Start (`ClaimStartPlanetCommand`,
erdähnlich, ohne Demo-Guthaben), keine Fixtures, keine Vorräte von außen. Drei Stände in Kopien: **vorher** 84f5ae5
(nach 301), **Mitte** 1259ab0 (302 bis 306), **jetzt** 676a86a (dazu 307, 308, 311). Jeder Lauf hat eine zufällige
Galaxie, angegeben ist der mittlere Tick (Median). Das Skript spielt nicht gut: Die Werte sind eher Obergrenzen, und
vergleichbar sind nur Spalten dieses Laufs, nicht die Tabellen der früheren Läufe. Fördertechnik forscht es nicht.

| Spielweise (Läufe je Stand), Ziel | vorher | Mitte | jetzt |
|---|---|---|---|
| **Jeder Tick** (8) | | | |
| Hyperantrieb | nie (bis 1100) | 227 | 225 |
| Heimat-Mangel | ab Tick 302 | keiner | keiner |
| Heimat in Tick 672 | 361/375 | 458 bis 475/475 | 475/475 |
| Heimatkolonien 1 / 2 / 3 | keine | 332 / 396 / 442 | 330 / 395 / 432 |
| Erste Kolonie in fremdem System | keine | 514 | 512 |
| **Alle 8 Stunden** (4) | | | |
| Heimat-Mangel | ab Tick 29 | keiner | keiner |
| Heimatkolonien 1 / 2 / 3 | keine (bis 2000) | 707 / 771 / 867 | 707 / 771 / 835 |
| Erste Kolonie in fremdem System | keine | 979 | 995 |
| **Einmal am Tag** (2) | | | |
| Heimat-Mangel | ab Tick 29 (1539 Ticks) | ab Tick 665 (11 Ticks) | ab Tick 665 (8 Ticks) |
| Heimat in Tick 672 | 240/325 | 317/325 | 317/325 |
| Heimatkolonien 1 / 2 / 3 | keine (bis 4000) | 1827 / 2019 / 2211 | 1827 / 2019 / 2211 |

„Vorher" scheitert dieses Skript daran, dass Versorger-Ausbauten immer mehr Arbeiter banden (frei: 1 bis 2
Einwohner). Das behebt 304. Das Skript des Vergleichslaufs nach 301 baute sparsamer und kam dort auf Kolonien in
Tick 318 / 380 / 435 (jeder Tick).

**Erste Kolonie ist viel früher möglich:** Für Flüge im Heimatsystem braucht es keinen Hyperantrieb. Wer das
Kolonieschiff vor die Antriebsforschung zieht, gründet in Tick 162 bis 167 (Tag 1,7) statt in Tick 330 (2 Läufe).

**Kolonietypen (jetzt):** Alle sieben Typen wurden als Heimatkolonie gespielt (zufällig erzeugt, ohne Fixture).
Bei Besuch in jedem Tick hatten 2 Tage nach Gründung alle 200 von 200, keine hatte Mangel. Bei Besuch alle 8 Stunden
ebenso. Beim Tages-Spieler hatte jede Heimatkolonie ab etwa 110 Ticks nach Gründung Mangel (2 Tage nach Gründung 90
bis 124 Einwohner), alle lebten weiter.

### Die erste Stunde (aufmerksamer Spieler, ein Blick je Minute)

| Minute | Echter Start | Demo-Start (mit Guthaben) |
|---|---|---|
| 0 | Wasser, Nahrung, Sauerstoff bauen (Bau-Queue voll, Eisen 0) | dasselbe |
| 1 bis 5 | nichts, Warten auf Eisen (50 je Tick) | Labor (90 s), ab Minute 3 Forschung Bergbau |
| 5 bis 15 | nichts | Minute 7 Kohlemine, Minute 15 Metallurgie fertig |
| 15 bis 60 | nichts; Labor (200 Eisen) erst in Minute 60 | Warten auf Eisen für die Hütte (Minute 45), Schiffbau in Minute 58 |
| 60 bis 240 | Bergbau 94, Kohlemine 106, Metallurgie 248, Hütte 361 | Warten auf Eisenbarren (Fortgeschrittener Bergbau: 150, in Minute 240 erst 39) und Eisen (Werft 500) |

Vorher (84f5ae5) lagen die Meilensteine beim echten Start ähnlich (Labor 105, Bergbau 109, Metallurgie 308,
Hütte 390), beim Demo-Start deutlich später (Bergbau 64 statt 7, Hütte 255 statt 46). **311 wirkt, aber beim echten
Start wartet man jetzt auf den 15-Minuten-Tick statt auf die Bauzeit.**

### Befunde nach Schwere

1. **Kolonieschiff wartet für immer am Zwischenstopp** (hoch, seit 307). Die Stopp-Kolonie hat keinen Sauerstoff,
   der Atmosphärenprozessor kostet 100 Eisen, ohne Eisenvorkommen ist das Zusatzeisen dann meist verbaut (50 übrig).
   Jeder Tick, 8 Läufe: 7 Flüge hingen bis Tick 1100. Gegenprobe mit 12 Läufen: 8 warteten, 7 wurden abgebrochen,
   6 Schiffe kamen heim, 1 saß fest („missing 42 oxygen").
2. **Beim echten Start 45 Minuten ohne Aktion** (hoch), siehe oben.
3. **Die Heimat hat zu wenig Plätze für die Werft** (mittel). Mit HQ Stufe 1 sind 17 bis 18 Plätze belegt, die Werft
   braucht 3. Jeder Lauf musste Minen abreißen (bis zu 6 Abrisse).
4. **Tages-Spieler: Kolonien hungern nach gut einem Tag** (mittel), siehe Kolonietypen. Wie Befund 3 des vierten Laufs.
5. **Kolonieschiff wartet lange auf Barren** (niedrig): mit Forschung zuerst im Mittel gut 200 Ticks je Lauf.
   T-321: Preis 150 Barren. Wartezeit nach fertiger Werft: 0 Ticks, wenn zuerst das Schiff gebaut wird (vorher 22);
   148 Ticks, wenn zuerst Antriebe erforscht werden (130 Forschung, 18 Barren; vorher 178).
6. **Vorräte für Kolonien sammeln sich langsam** (niedrig): Bei 475 Einwohnern und einem Aufbereiter Stufe 5 bleiben
   2 Wasser je Tick übrig; Stufe 6 kostet 3200 Eisen. Ausweg: zweiter Aufbereiter, dafür oft ein Abriss nötig.

### Test

`tests/Integration/SevenDaySurvivalE2ETest.php` spielt vom echten Start einen festen Bauplan (ein Blick je Tick, Eisenerz-
Grenze auf 35 %): Heimat lebt nach 672 Ticks, die Kolonie im Heimatsystem lebt 192 Ticks nach Gründung.

### Nicht geprüft

Kolonien in fremden Systemen bei seltenem Besuch über Zwischenstopps, gezielt gewählte Kolonietypen und -größen
(Ticket 277), Fördertechnik in diesem Skript, Tanken nach Bedarf (306) einzeln.

## 2026-12-27, Spielszenarien fürs Kolonie-Hüpfen (Ticket 330, Stand 3a376d9)

Erster Lauf der festen Szenarien, wiederholbar mit `php tests/Playthrough/run.php` ([Handbuch](HANDBOOK.md#befehle)). Echter Start, nur
Spielaktionen, ein Blick je Tick, Galaxien 1 bis 8. Zwei Läufe lieferten dieselben Zahlen.

Bis zur ersten Kolonie im Nachbarsystem (S1, Planet 2) sind alle Spiele gleich: Heimatsystem besiedelt, Hyperantrieb, S1 in Tick 257 bis
365. Ab da zählen Ticks, Vorrat und Aktionen. Ziel sind S3 und danach S4 (3 und 4 Schritte von der Heimat). S2 bleibt frei.

| Szenario | So reist das Kolonieschiff |
|---|---|
| A | allein von der Heimat, das Spiel wählt die Zwischenstopps |
| B | wie A, dazu ein kleiner Transporter mit je 80 Wasser, Nahrung und Sauerstoff |
| C | von Hand zu einem eigenen Planeten auf dem Weg, dort tanken und die Vorräte der Siedler laden, dann weiter. Geht das nicht, wie A |

**Ergebnis (Median über 8 Galaxien):**

| Szenario | S3 / S4 erreicht | Ticks bis S3 | Ticks bis S4 | Flug nach S3 / S4 | Vorrat je Rohstoff | Aktionen Schiffe / alle |
|---|---|---|---|---|---|---|
| A | 8 / 8 | 67 | 134 | 19 / 24 | 310 | 3 / 17 |
| B | 8 / 8 | 69 | 137 | 17 / 24 | 598 | 7 / 27 |
| C | 8 / 8 | 67 | 118 | 19 / 24 | 321 | 3 / 23 |

Vorrat: Wasser, Nahrung und Sauerstoff für alle Flüge (je so viel), aus Tanks und Fracht, ohne die Vorräte der Siedler.

**Je Galaxie** (Ticks bis S3 / S4, † = mindestens ein Flug von Hand):

| Galaxie | S1, S3, S4 | A | B | C | Vorrat A | Vorrat B | Vorrat C | Aktionen Schiffe A / B / C |
|---|---|---|---|---|---|---|---|---|
| 1 | Erdähnlich, Vulkanwelt, Ozeanwelt | 73 / 108 | 75 / 114 | 73 / 80 † | 321 | 620 | 321 | 3 / 7 / 7 |
| 2 | Karg, Vulkanwelt, Karg | 62 / 142 | 65 / 146 | 62 / 142 | 299 | 598 | 299 | 3 / 7 / 3 |
| 3 | Ozeanwelt, Karg, Ozeanwelt | 78 / 124 | 81 / 130 | 78 / 103 † | 299 | 592 | 321 | 3 / 7 / 8 |
| 4 | Gasriese, Vulkanwelt, Vulkanwelt | 72 / 139 | 73 / 146 | 72 / 139 | 369 | 618 | 369 | 3 / 7 / 3 |
| 5 | Erdähnlich, Karg, Vulkanwelt | 76 / 133 | 78 / 137 | 76 / 133 | 295 | 582 | 295 | 3 / 7 / 3 |
| 6 | Erdähnlich, Gasriese, Wüstenwelt | 56 / 138 | 59 / 146 | 56 / 92 † | 295 | 590 | 313 | 3 / 7 / 8 |
| 7 | Erdähnlich, Eiswelt, Ozeanwelt | 53 / 103 | 53 / 104 | 53 / 103 | 343 | 598 | 343 | 3 / 7 / 3 |
| 8 | Wüstenwelt, Eiswelt, Wüstenwelt | 59 / 135 | 60 / 137 | 59 / 135 | 375 | 630 | 375 | 3 / 7 / 3 |

**Woran es hing** (Ticks je Spiel, Summe über S3 und S4, gemittelt über die Spiele):

| Grund | A | B | C |
|---|---|---|---|
| Wasser und Nahrung für die Siedler | 80 | 85 | 63 |
| letzter Flug läuft | 25 | 23 | 22 |
| S4 außer Reichweite, bis S3 steht | 11 | 0 | 10 |
| Zwischenstopp ohne Vorrat (Sauerstoff) | 9 | 0 | 9 |
| Versorger-Ausbau der Heimat, wartet auf Eisen | 0 | 15 | 0 |

**Erreichbar von der Heimat, wenn das Schiff nach S3 startet** (Zahl der Galaxien, nur Flug und Zwischenstopps):

| Ziel | allein direkt | mit Begleitung direkt | allein mit Stopps | mit Begleitung und Stopps |
|---|---|---|---|---|
| S2 | 8 | 8 | 8 | 8 |
| S3 | 3 | 8 | 8 | 8 |
| S4 | 0 | 0 | 2 | 8 |

### Was die Szenarien zeigen

- **Begleitung bringt Reichweite, keine Zeit.** Mit Transporter ist S3 immer direkt erreichbar (Median 17 statt 19 Ticks Flug) und S4, bevor S3 steht. Trotzdem
  ist B 2 bis 3 Ticks langsamer: Gewartet wird auf Wasser und Nahrung der Siedler, nicht auf die Reichweite. Dafür kostet B fast das Doppelte
  an Vorrat, 80 Barren je Flug und 4 Aktionen mehr.
- **Von Hand lohnt sich, wenn es geht.** In den 3 Galaxien mit Flug von Hand steht S4 21 bis 46 Ticks früher: Planet 2 hat die Vorräte schon,
  die Heimat müsste sie erst wieder ansammeln.
- **Von Hand geht es selten** (3 von 16 Zielen). Meist fasst das Lager der Kolonie (2100) die Vorräte für karge, Vulkan- und Wüstenwelten oder
  Eiswelten nicht, oder ihr fehlt Eisenerz (mehr als 3 kleine Transporter voll). Das Skript baut dort kein Depot.

### Befunde nach Schwere

1. **Heimat ohne Ausweg im Web** (hoch). Mit HQ Stufe 3 und 24 von 24 belegten Plätzen, ohne Depot und Werft, geht außer Bauabbrüchen (Rückerstattung auch über die Grenze) nichts mehr: HQ Stufe 4 kostet
   1600 Eisenerz und 800 Kohle, die Grenzen lagen bei 1001 und 508. Gegenprobe über 4000 Ticks: unverändert. Abriss und Lagergrenzen gibt es
   nur in der Konsole, dort hilft ein Abriss. Ohne Werft gibt es im Web nie ein Kolonieschiff.
2. **Kolonieschiff wartet ewig auf Wasser, das Lager scheint zu reichen** (hoch, erledigt mit 337: die Grenze gilt minus Verbrauch eines Ticks, die Meldung nennt das Depot). Eine Wüstenwelt im Heimatsystem braucht 3075 Wasser, das Lager
   mit einem Depot fasst 3100. Nach jedem Tick trinken die Einwohner aber 38, höchstens liegen 3062 da. Der Hinweis auf das Depot fehlt, weil
   3075 unter 3100 liegt. Ein Entwurf des Skripts hing so in 2 von 8 Galaxien über 1200 Ticks. Ausweg: noch ein Depot.
3. **Volle Kolonien sammeln nichts mehr an** (mittel). Zwei Aufbereiter der Stufe 1 liefern 20 Wasser, 200 Einwohner einer erdähnlichen Kolonie
   trinken 20. Wer dort Vorräte entnimmt, bekommt sie ohne weiteren Ausbau nie zurück. Szenario C baut deshalb mehr Versorger.
4. **Schüttgut verdrängt die Kohle** (niedrig). In der Gegenprobe zu Befund 1 blieb Kohle bei 216 von 508 stehen, weil die übrigen Erze das
   gemeinsame Lager füllten.
5. **Die schnellste Route zeigt manchmal mehr Ticks als die direkte** (niedrig). Galaxie 5: S2 direkt 11, mit Stopp 12 Ticks. Verglichen werden Sekunden,
   angezeigt wird je Etappe aufgerundet.

### Nicht geprüft

Seltene Besuche (alle 8 Stunden, täglich), mittlere und große Transporter, Routenwahl nach Überschuss, Depots auf Planet 2.

## 2026-12-27, Planetentypen mit Versorgungsfaktoren (Ticket 338)

### Neue Kolonie je Typ, nur eigene Versorger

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

### Kolonie-Hüpfen vorher und nachher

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

### Befunde

1. **Eine Kolonie ohne Eisen auf feindlicher Welt taugt nicht mehr als Tankstelle** (mittel). Galaxien 2 (S1 Eiswelt) und 4 (S1 Wüstenwelt): S4 bleibt in A und C
   unerreicht, S1 hat nie genug Sauerstoff für den Zwischenstopp. Die Kolonien leben (31 bis 61 von 200 Einwohnern), brauchen aber Lieferungen. Kein Ende ohne Ausweg:
   Mit einem kleinen Transporter als Begleitung (B) klappt S4 in beiden Galaxien. Das Skript nutzt keine Handelsrouten.
2. **Galaxie 8 hing schon vorher** in B und C (S1 Gasriese). Mit 338 unverändert, die Ursache liegt nicht an den Faktoren.
3. **Mit Eisen tragen auch feindliche Welten 200 Einwohner.** Karge Welten hatten nie Mangel, Vulkanwelten in 1 von 29 Fällen. Eiswelten, Gasriesen und Wüstenwelten haben kein
   Eisen: In 22 von 40 Kolonien kam es zu Mangel, ausgestorben ist keine.

### Nicht geprüft

Versorgung solcher Kolonien durch Handelsrouten, Besuche nur einmal am Tag mit Ausbau.

## 2026-12-27, Industriewelt an einer Handelsroute (Ticket 340)

`IndustrialWorldTest`, mit Spielaktionen: Eine erdähnliche Kolonie im Heimatsystem baut den Raumhafen, reißt ihre letzte Eisenmine ab, bekommt
500 Barren und 200 Silizium mit zwei Einzelfahrten und baut den Industriekomplex Stufe 1. Danach pendelt ein großer Transporter: Eisenerz
(Zielmenge 1000) und Kohle (500) hin, Barren zurück. Fixture: ausgebaute Heimat (Versorger, Kohlemine und Hub), Kolonie mit
Eisenhütte Stufe 4 und 300 Einwohnern, Bestände für den Bau, geschenkte Schiffe. Die Heimat verbraucht die Barren alle 6 Stunden.

| 3 Tage (288 Ticks) | ohne Komplex | mit Komplex Stufe 1 |
|---|---|---|
| Barren hergestellt | 3444 | 4305 (+25 %) |
| Barren auf der Heimat angekommen | 3408 | 4260 (+25 %) |
| Fahrten (hin und zurück einzeln) | 192 | 192 |
| Minen auf der Kolonie | 0 | 0 |

### Befunde

1. **Ohne Atmosphärenprozessor bleibt die Route nach 71 Fahrten stehen** (niedrig). Eine erdähnliche Kolonie braucht selbst keinen Sauerstoff, der Transporter
   tankt ihn dort aber für den Rückweg. Die Seite Handel nennt den Grund, ein Atmosphärenprozessor Stufe 1 löst es. Steht im Spielerwiki.
2. **Volles Barrenlager auf der Heimat bremst** (niedrig). Wer die Barren nicht verbraucht, hat nach einem Tag 1300 dort liegen (Lagerhaus ohne Depot), dann stockt die Kette.

### Nicht geprüft

Stufen 2 bis 4 mit Route (je Stufe geprüft in `RefinementBonusTest`), Kolonien in fremden Systemen, Typvergleich (277).

## 2026-12-27, 30 Tage nur mit Gouverneuren (Ticket 348)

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

### Befunde

1. **Welten ohne Eisenerz bleiben klein, sterben aber nicht** (niedrig). Die Mitgift reicht für 3 bis 6 Versorger. Wegen der Hälfte-Regel bleiben 150 Eisenerz liegen, der Bericht nennt sie.
   Eine Vulkanwelt mit einem kleinen Transporter bringt einen Gasriesen, der 5 Tage gehungert hat, in 5 Tagen über 190 Einwohner.
2. **Den ersten Hub konnte der Gouverneur nicht bauen** (behoben). Eine Gründung hat 25 Kohle, er kostet 25, ausgeben durfte er die Hälfte. Der erste Hub darf jetzt den ganzen Bestand kosten.
3. **Ein Transporter von einer erdähnlichen Kolonie oder Ozeanwelt käme nie los** (behoben). Dort entsteht kein Sauerstoff für den Tank, der Gouverneur baut jetzt den Versorger dafür.

### Nicht geprüft

Verbände aus vielen Kolonien und Transportern in fremden Systemen, sehr kleine und gigantische Planeten über 30 Tage.

## 2026-12-28, Lieferaufgaben der Gouverneure (Ticket 349)

`GovernorTaskWorldTickTest`: frisch gegründete Kolonien mittlerer Größe mit 50 Siedlern, der Mitgift einer Gründung und einem kleinen Transporter. Der Spieler gibt dem Gouverneur eine Aufgabe
und tut 10 Tage nichts. Bergbau ist erforscht. Die ersten vier Zeilen prüft der Test, die letzte stammt aus einem einmaligen Lauf mit derselben Ausgangslage, dort war auch Metallurgie erforscht.

| Kolonie | Aufgabe je Tag | Ergebnis |
|---|---|---|
| Vulkanwelt | 1000 Eisenerz | ab Tag 1 erfüllt, 200 Einwohner |
| Erdähnlich | 300 Wasser | ab Tag 1 erfüllt, 200 Einwohner |
| Karg | 300 Sauerstoff | ab Tag 1 erfüllt, 200 Einwohner |
| Karg | 4000 Eisenerz oder Sauerstoff, je mit kleinem, mittlerem und großem Transporter | spätestens ab Tag 4 erfüllt, wenn das Ziel es verbraucht. Sonst begrenzt dessen Lager |
| Vulkanwelt | Eisenbarren, Stahl | nichts, die Karte nennt die fehlende Kohle |

### Befunde

1. **Die Lieferung ließ die Kolonie knapp werden** (behoben). Die Flüge zehrten am Tankvorrat, die Route hielt dann an. Der Gouverneur baut jetzt zuerst Versorger mit Überschuss für den Tank.
2. **Wasser aus einer Kolonie mit kleinem Lager kam nie los** (behoben). Der Vorrat für einen Tag war so groß wie das Lager. Deckt die Erzeugung den Verbrauch, genügt jetzt das halbe Lager.
3. **Welten ohne Eisenerz sterben mit und ohne Aufgabe auf dieselbe Größe zurück** (niedrig, aus Ticket 348). 150 Eisenerz bleiben liegen, weil ein Versorger 100 kostet und der Gouverneur nur die Hälfte ausgeben darf.

4. **Mit großen Transportern kam nach drei Tagen nichts mehr an** (behoben, aus der QA). Sie warteten auf einen halb vollen Laderaum, so viel gibt das Lager der Kolonie nie her. Die Grenze richtet sich jetzt danach, was möglich ist.
5. **Sauerstoff für eine Kolonie in Not kam nie in voller Menge an** (behoben, aus der QA). Das Schiff startete bis zu 48-mal am Tag mit 2 bis 4 Einheiten und verbrauchte den Überschuss selbst. Jetzt sind es anfangs bis zu 17 Flüge für 1000 Sauerstoff, danach 1 bis 2, und die Menge kommt an.

### Nicht geprüft

Aufgaben über Systemgrenzen, Raffinerien über mehrere Stufen im langen Lauf, viele Gouverneure mit demselben Ziel.
