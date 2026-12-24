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
