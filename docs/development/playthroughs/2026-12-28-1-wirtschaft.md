---
title: "Wirtschaftsszenarien der Nacht"
date: 2026-12-28
description: "Spiellauf vom 2026-12-28, Version 0.5.0"
version: "0.5.0"
---

# Wirtschaftsszenarien, Nacht 2026-12-27/28

[Version 0.5.0](<../../wiki/versionen/Version 0.5.0.md>) · [alle Läufe](../playthroughs.md)

Stand: main 84d4f5c (nach 347), Kopie `browser-space-game-scen`. Ein Tick sind 15 Minuten, 96 Ticks ein Tag. S0 = Heimatsystem, S1 bis S4 = 1 bis 4 Schritte entfernt.
**Gemessen** heißt: in einem Lauf beobachtet. **Abgeleitet** ist ausdrücklich so markiert. Um 03:18 wechselte die Kopie auf 53b97fa; nur die beiden Gegenproben mit Lagergrenzen in F liefen danach, alles andere auf 84d4f5c. Skripte: `var/scen/` (wegwerfbar).

## Kurzfassung

Keine Regression bei A/B/C. Nichts stirbt aus, aber vier Mechaniken bremsen das Spiel stark:

| Nr. | Befund | Schwere | Vorschlag |
|---|---|---|---|
| D1, D2 | Transporter ab 2 Schritten stranden, weil die Kolonie den Rückflug bezahlen muss. Trifft auch die Routen der Gouverneure (11 von 17) | hoch | Route behält den Rückflugvorrat an Bord |
| D3 | Mindestbestand leer gelassen: ab rund 215 Einwohnern auf der Heimat fährt eine Versorgungsroute nie | hoch | Vorgabe auf die halbe Lagergrenze deckeln |
| F1 | Bei Besuch alle 8 oder 24 Stunden hängen 16 von 16 Spielen: Nebenerze füllen das Lager, alle Bauplätze sind belegt | hoch | Nebenerz-Grenzen senken **und** HQ-Ausbau oder Depot erschwinglich machen (Grenzen allein reichen nicht, gemessen) |
| H2, H3 | Gouverneur verlangt das Doppelte der Kosten: Kolonien hungern neben Eisen, winzige Welten für immer | mittel | Ticket 352 umsetzen |
| G2 | Industriekomplex Stufe 1 bringt so viel wie eine Hütte Stufe 1, kostet aber das Fünffache | mittel | Komplex billiger oder mit eigenem Vorteil |

Schlupflöcher (Rohstoffe aus dem Nichts) sind nicht aufgefallen, gezielt gesucht wurde danach nicht.

## A/B/C: Kolonie-Hüpfen (gemessen, 8 Galaxien, 1000 Ticks)

| Szenario | S3 / S4 erreicht | Ticks bis S3 / S4 (Median) | dokumentiert (338, „nachher“) |
|---|---|---|---|
| A allein | 8 / 6 | 68 / 118 | 68 / 118 |
| B Begleitung | 7 / 7 | 73 / 118 | 73 / 118 |
| C von Hand | 7 / 5 | 68 / 143 | 68 / 143 |

Alle Mediane sind unverändert: keine Regression durch 340 bis 348. Dieselben Galaxien hängen (2 und 4 in A und C, 8 in B und C):

- Galaxie 2 und 4: S1 (Eiswelt / Wüstenwelt) hat bis zum Ende (rund 400 Ticks) keinen Sauerstoff für den Zwischenstopp, 31 bzw. 42 von 200 Einwohnern.
- Galaxie 8, Szenario C: Das Kolonieschiff steht 528 Ticks auf dem Gasriesen S1, es fehlen 5 Nahrung und 5 Sauerstoff. Die hungernden Einwohner verbrauchen, was es bräuchte.
- Galaxie 8, Szenario B: wartet 732 Ticks auf Wasser, Lager der Heimat bei 2062 von 2100 voll. Das Skript baut kein Wasserdepot; ein Spieler kann das.

## D: Versorgung über Handelsrouten je Planetentyp (gemessen)

Aufbau: Kolonie (mittel, 50 Siedler, Mitgift einer Gründung) mit Hub und je einem Versorger Stufe 1, kein Ausbau. Route von einer gut ausgebauten Heimat (725 Einwohner, Fixture)
mit den Gütern, die der Typ verbraucht (Zielmenge 1500, Mindestbestand 500 gesetzt). Schiffe geschenkt, kein Raumhafen, 14 Tage. Angegeben: Einwohner am Tag 14 (Grenze 200).

| Typ | ohne Route | S0 klein | S1 klein | S2 klein | S3 klein | S3 mittel | S3 groß |
|---|---|---|---|---|---|---|---|
| Erdähnlich | 105 | 200 | 200 | 105 † | 105 † | 105 † | 105 † |
| Ozeanwelt | 122 | 200 | 200 | 122 † | 122 † | 122 † | 122 † |
| Karg | 31 | 200 | 169 | 108 | 48 | 134 | 185 |
| Vulkanwelt | 26 | 200 | 169 | 112 | 36 | 135 | 187 |
| Eiswelt | 25 | 200 | 193 | 161 | 91 | 174 | 200 |
| Gasriese | 31 | 200 | 167 | 103 | 44 | 126 | 200 |
| Wüstenwelt | 13 | 199 | 154 | 95 | 39 | 110 | 180 |

† Das Schiff sitzt nach der ersten Lieferung für immer fest, siehe Befund D1.

### Befunde

1. **D1, Schiff strandet, Route tot (hoch).** Ab 2 Schritten reicht der Tank nicht für hin und zurück, der Transporter tankt am Ziel nach. Auf Erdähnlich und Ozeanwelt gibt es
   keinen Sauerstoff: 8 von 8 Läufen ab S2 blieben nach **einer** Lieferung stehen (Wartegrund „Vorrat fehlt“, 56 bis 110 Sauerstoff). Mit einem Atmosphärenprozessor Stufe 1 oder mit Sauerstoff
   als dritter Ware läuft die Route (S2, S3 geprüft; Erdähnlich S3 mit Sauerstoff als Ware blieb nach 81 Fahrten doch stehen, weil Wasser fehlte).
2. **D2, Hunger hält das Rettungsschiff fest (hoch).** Dieselbe Falle auf jeder hungernden Kolonie: Die Einwohner verbrauchen das Wasser oder die Nahrung vor dem Tanken. Bei 4 Schritten strandet der kleine
   Transporter bei Eiswelt, Gasriese und Wüstenwelt nach 7 bis 9 Fahrten, die Kolonie fällt auf den Stand ohne Route.
3. **D3, die Vorgabe des Mindestbestands legt Versorgungsrouten lahm (hoch).** Lässt man das Feld leer, gilt der Bedarf der Heimat für 96 Ticks. Ab rund 215 Einwohnern sind das über 2100 Wasser,
   mehr als das Grundlager fasst: 0 Fahrten in 3 Tagen, obwohl die Lager voll sind. Gemessen: 200 Einwohner beim Anlegen 232 Fahrten, 225 Einwohner (Grenze der Start-Heimat) 0 Fahrten.
   Die Seite nennt „am Start liegt nicht mehr als der Mindestbestand“, aber nicht, dass er nie erreichbar ist.
4. **D4, weit entfernt transportiert der kleine Transporter fast nur seinen eigenen Tank** (mittel). Flug nach S3 kostet je Richtung 76 Wasser, Nahrung und Sauerstoff, der Laderaum fasst je 80, davon landen 64.
   Der Tank (96) kommt von der Heimat, die Kolonie zahlt 56 je Rückflug. Netto (abgeleitet) S1 +64, S2 +48, S3 +8, S4 −32 je Fahrt und Gut. Mittel S3 +100, groß S3 +530.
5. **Raumhafen bringt weit draußen wenig** (gemessen): S3 klein Gasriese 44 → 55, Wüste 39 → 50, Eis 91 → 129; groß Eis und Gasriese dauerhaft 200 ohne Mangel.
6. **Eisen schlägt Nahrung klar.** Dieselbe Route mit Eisenerz (1500) und Kohle (200) und ein Gouverneur: alle 7 Typen auf S0 und S1 ohne einen Tick Mangel bei 200, nach 50 bis 150 Fahrten ist die Kolonie autark.
   Auf S3 strandet das Schiff aber bei Eiswelt (104), Wüstenwelt (103), Gasriese (152) und Ozeanwelt (125), Befund D2.

**Rettung gestrandeter Schiffe (gemessen, 3 Läufe, Einzelfahrten mit je 150 des fehlenden Guts nach 6 Tagen):** Erdähnlich S2 kommt nicht frei (Sauerstoff ist da, nun fehlt Wasser), der Gasriese fährt eine Runde und hängt wieder, nur die
Wüstenwelt läuft weiter. Die Rettungsschiffe bleiben ebenfalls dort. Sicherer Ausweg, wenn auf der Kolonie noch Eisen liegt: zuerst Versorger bauen (abgeleitet). Ohne Eisen bleibt nur eine große Lieferung.

Ladung aus Eisen, knappem Versorger und Sauerstoff mit Gouverneur auf S3 (gemessen, 14 Tage): groß hält alle 7 Typen auf 200 ohne Mangel; klein nur Erdähnlich, Karg und Vulkanwelt
(Gasriese 62, Wüste 84, Eis 104, Ozean 124); mittel scheitert bei Gasriese (121), Wüste (115) und Eis (102).

### Route im echten Spiellauf (gemessen, Szenario A mit gekauftem kleinen Transporter Heimat → S1/S3, bis Tick 1400)

Galaxien 2 und 4 (sonst ohne S4): S1 wächst von 31 auf 190 bzw. 42 auf 166 bis 178 Einwohner. **S4 wird trotzdem nie erreicht**: Die wachsende Bevölkerung verbraucht jede Lieferung, der Zwischenstopp hat
nie Sauerstoff für das Kolonieschiff. In Galaxie 2 wartet es 531 Ticks am Stopp. Mit Mindestbestand 800 verzögert die Route S3 außerdem (Tick 810 statt 561 und 647 statt 559), sie nimmt den Siedlern das Wasser weg; mit 2000 kaum (581, 564).
Die Route nach S3 strandet in beiden Galaxien nach 7 bis 11 Fahrten (Befund D2).

**Vorschläge:** (a) Routen behalten die Rückflugvorräte an Bord oder laden sie an der Quelle mit, statt sie der Kolonie zu nehmen; behebt D1, D2 und D4 zugleich. (b) Vorgabe des Mindestbestands auf höchstens die Hälfte
der Lagergrenze deckeln und warnen, wenn er über dem Lager liegt (D3). (c) Anlegen einer Route ab S2 zu einem Ziel ohne Sauerstoffquelle mit Hinweis. (d) Hafenreserve: einen einstellbaren Vorrat, den die Einwohner nicht verbrauchen.

## F: Seltene Besuche (gemessen, Szenario A, 8 Galaxien, 3000 Ticks = 31 Tage)

| | jeder Tick | alle 8 Stunden | alle 24 Stunden |
|---|---|---|---|
| Raumwerft | 72 | 192 | 576 |
| 1. Heimatkolonie | 108 bis 200 | 289 (8 / 8) | 769 (8 / 8) |
| 2. Heimatkolonie | 153 bis 295 (8 / 8) | 385 (**2 / 8**) | 1057 (**2 / 8**) |
| 3. Heimatkolonie, Hyperantrieb, fremdes System | Hyperantrieb 205 bis 378, S1 263 bis 465 (8 / 8) | **0 / 8** | **0 / 8** |

Niemand stirbt aus: Die Heimat fällt bei täglichem Besuch bis 205 von 225 Einwohnern, Kolonien bleiben bei 200 (Gasriese 61).

### Befund F1: Volles Schüttgutlager sperrt das Eisen aus (hoch)

16 von 16 Spielen hängen am selben Punkt, meist über 1600 bis 2500 Ticks. Die sechs Erze teilen sich das Lager; alle Nebenerze laufen zwischen den Besuchen bis an ihre Grenze voll, Eisen
kommt nur noch auf 655 (Grenze 35 % wären 1063). Nachgerechnet ist das Lager auf den m³ voll. Der nächste Schritt kostet 800 Eisen (Versorger Stufe 4) oder 1600 (HQ 4). Alle 22 Bauplätze sind belegt, ein Depot braucht 2.

**Gegenprobe** (Titan- und Kupfermine abgerissen, Schüttgutdepot gebaut): Galaxie 3 und 4 gründen danach in Tick 1025 die 2. Kolonie und hängen dann wieder (1233 von 1600 Eisen, wieder volles Lager, über 2900 Ticks).
Bei Tagesbesuch kommen Galaxie 1 und 3 bis zur 3. Kolonie (Tick 2881), Galaxie 1 erreicht S1 in Tick 3560. Es gibt also einen Ausweg, auch im Web (Abriss seit 336), aber nichts weist darauf hin.
Zum Teil liegt es am Skript: Es verbaut Eisen in Minen „um Platz zu schaffen“ und senkt keine Lagergrenzen. Ein aufmerksamer Mensch kommt weiter.

**Gegenprobe mit niedrigeren Grenzen** (gemessen, Kupfer, Silizium, Aluminium und Titan ab Start auf 8 %, 16 Spiele): Das **allein löst nichts**. Eisen steigt auf 966 statt 655, HQ 2 und 3 werden gebaut, dann warten alle 16 Spiele auf
HQ 4 (1600 Eisen, Grenze 966, 23 von 24 Plätzen belegt). 2. Heimatkolonie weiter 2 von 8, 3. Kolonie und Hyperantrieb 0 von 8.

**Beides zusammen** (Grenzen 8 % und in Tick 896 bzw. 2400 bis 2496 Titan- und Kupfermine abgerissen, 5 Spiele bis Tick 4000): Alle 5 besiedeln das Heimatsystem ganz und haben den Hyperantrieb (8 Stunden: Tick 992 bis 1024,
täglich: 2688 bis 2784). Danach fehlt die Entdeckung von S1. Das liegt vermutlich am Test: Ohne Kupfermine fehlt das Kupfer fürs Teleskop (abgeleitet).

Die Sperre hat also zwei Teile: Nebenerze im Lager **und** volle Bauplätze, deren Ausweg (HQ 4) mehr kostet, als ohne Depot ins Lager passt.

**Vorschlag:** (a) Vorgabegrenzen der Nebenerze senken (heute zusammen mit Eisen 119 %). (b) Zusätzlich Platz schaffen: HQ-Ausbau, der immer ins Grundlager passt, oder Depot mit einem Bauplatz. (c) Hinweis an der Ablehnung: „Nebenerze füllen das Lager,
reiß eine Mine ab, die du nicht mehr brauchst“. Nur (a) mit freien Plätzen ist gemessen, (b) und (c) nicht.

## G: Industriewelt mit Lieferung über Routen (gemessen)

Kolonie (groß, 400 Einwohner, Raumhafen, Eisenhütte Stufe 4, keine Minen, Fixture), ein Transporter bringt Erz und Kohle hin und Barren zurück, 14 Tage. Barren je Tick auf der Heimat (letzte 7 Tage), die Heimat verbraucht sie alle 6 Stunden:

| Entfernung, Schiff | ohne Komplex | Stufe 1 | Stufe 4 |
|---|---|---|---|
| S0 klein | 12,0 | 15,0 | 17,2 |
| S0 mittel, groß | 12,0 | 15,0 | 24,0 |
| S1 klein / mittel | 3,4 / 6,2 | 3,4 / 6,1 | 3,4 / 6,1 |
| S1 groß | 12,1 | 15,2 | 17,5 |
| S2 klein / mittel / groß | 2,1 / 4,3 / 11,3 | 2,1 / 4,3 / 11,2 | 2,1 / 4,3 / 11,2 |
| S3 klein / mittel / groß | 1,7 / 3,2 / 8,8 | 1,7 / 3,2 / 8,7 | 1,7 / 3,2 / 8,7 |

Stufe 2 und 3 (S0 groß): 18,0 und 21,0. Wüste, Eis und Vulkan liefern bei Stufe 1 dasselbe wie Erdähnlich (15,0). Keine Route stand still, niemand hungerte.

1. **Der Komplex lohnt sich nur im Heimatsystem, sonst höchstens mit großem Transporter bis S1** (mittel). Ab S2 begrenzt ein Schiff die Kette, jede Stufe bringt 0. Mehrere Schiffe je Kolonie sind nicht geprüft.
2. **Eine zweite Eisenhütte Stufe 1 bringt dasselbe wie der Komplex Stufe 1** (hoch als Balancing): gemessen beide 15,0 je Tick. Sie kostet 200 Eisenerz und 100 Kohle, der Komplex 500 Barren (= 1000 Erz und 500 Kohle) und
   200 Silizium, dazu den Raumhafen (500 / 100). Abgeleitet: Der Komplex rechnet sich erst, wenn die Bauplätze voll sind oder die Hütten zusammen etwa 16 bis 20 Stufen haben. Heute ist er am Anfang immer die schlechtere Wahl.
3. Rückzahlung der Stufen bei Hütte 4 (abgeleitet, je +3 Barren je Tick): 167, 333, 667, 1333 Ticks. Stufe 3 (2000 Barren) braucht ein Lagerhausdepot, Stufe 4 (4000) vier Depotstufen.
4. **Ohne Verbrauch steht die Kette** nach rund einem Tag: 1300 Barren auf der Heimat, danach 0 je Tick.

**Vorschläge:** Stufe 1 auf +50 % oder 250 Barren, oder Boni, die eine Hütte nicht bringt (weniger Kohle je Barren, weniger Arbeiter). Stufen linear statt verdoppelt verteuern.

## E: 30 Tage abwesend (gemessen, Galaxien 1, 2, 3, 4, 5, 7, je 6 Varianten)

Sieben Tage in jedem Tick gespielt (Szenario A), dann 2880 Ticks keine Aktion, danach wieder 1 bis 3 Tage gespielt. Gouverneure und kleine Transporter sind Fixtures (geschenkt).

- **Niemand stirbt aus.** Heimat (375 bis 475) und alle Kolonien mit Eisen (200) bleiben in jeder Variante voll. Nach der Rückkehr spielt das Skript normal weiter, keine Sackgasse.
- Schwach sind 13 Kolonien ohne Eisen. Im Mittel hatten sie vor der Abwesenheit 119 Einwohner:

| Variante | Mittel der 13 nach 30 Tagen | davon voll (200) | Routen am Ende ohne Flugvorrat |
|---|---|---|---|
| nichts | 60 | 0 | – |
| nur Gouverneure | 60 | 0 | – |
| Routen Heimat → jede Kolonie, Mindestbestand 500 | 106 | 3 | 3 von 34 |
| dieselben Routen, Mindestbestand leer (Vorgabe) | 62 | 0 | 7 von 34 |
| Gouverneure und Routen (500) | 106 | 3 | 3 von 34 |
| Gouverneure, je ein kleiner Transporter auf den Eisenkolonien | 99 | 3 | **11 von 17** |

1. **Ein Gouverneur allein hilft einer hungernden Kolonie ohne Eisen nicht** (mittel): In allen 6 Galaxien dieselben Zahlen wie ohne. Dort liegen 50 Eisenerz, ein Versorger kostet 100.
2. **Die eigenen Routen der Gouverneure stranden aus demselben Grund (D1, D2)**: 11 von 17 stehen am Ende ohne Flugvorrat, meist nach 1 bis 3 Fahrten. Im Heimatsystem funktionieren sie (Gasriese 61 → 200 in Galaxie 2 und 4).
3. **Die leere Vorgabe macht Routen wirkungslos (D3), auch im echten Spielstand**: 62 statt 106.
4. **Sauerstoff der Heimat ist der Engpass**: In Galaxie 2 fällt er mit drei Routen von 3168 auf 559, danach bekommt die Eiswelt S1 nichts mehr (119 → 42).
5. Volle Kolonien und Lager wachsen 30 Tage lang nicht weiter. Abwesenheit kostet nichts, bringt aber nach den ersten Tagen auch nichts mehr (abgeleitet aus gleichen Beständen vorher und nachher).

## H: Gouverneur über 30 Tage je Planetentyp (gemessen, 1 Lauf je Zeile)

Kolonie im Heimatsystem, 50 Siedler, Mitgift einer Gründung, kein Gebäude, der Spieler tut 2880 Ticks nichts. Einwohner am Tag 30 (ab Tag 5 praktisch konstant), Grenze 200:

| Typ | ohne Gouverneur | nur Gouverneur (winzig / mittel / riesig) | + Eisen und Kohle von der Heimat | + Versorger von der Heimat | + Vulkanwelt mit Gouverneur und kleinem Transporter |
|---|---|---|---|---|---|
| Erdähnlich | 0 | 200 / 200 / 200 | 200 | 200 | 200 |
| Karg | 0 | **123** / 200 / 200 | 200 | 200 | 200 |
| Vulkanwelt | 0 | **102** / 200 / 200 | 200 | 200 | 200 |
| Ozeanwelt | 0 | 125 / 125 / 120 | 200 | 200 | 200 |
| Gasriese | 0 | 51 / 52 / 50 | 200 | 200 | 200 |
| Wüstenwelt | 0 | 43 / 40 / 42 | 200 | 200 (971 Ticks Wassermangel) | 200 |
| Eiswelt | 0 | 25 / 26 / 26 | 200 | 200 | 200 |

Die Werte für „mittel“ entsprechen dem Lauf aus Ticket 348 (200, 125, 52, 40, 26). Neu sind die Größen und die Lieferungen.

1. **Jede Lieferung im Heimatsystem hebt jeden Typ auf 200**, egal ob Eisen, Versorger oder von selbst durch den Gouverneur der Vulkanwelt. Mit Eisen wird die Kolonie unabhängig (Route steht danach still), mit Versorgern
   bleibt sie es nicht (rund 2850 Fahrten in 30 Tagen, der Gouverneur baut kaum weiter).
2. **Die Hälfte-Regel lässt hungern, obwohl Eisen da ist** (mittel, Ticket 352). Auf Ozean, Gasriese, Wüste und Eis bleiben 150 Eisenerz liegen, ein Versorger kostet 100. Ozeanwelt: Eine zweite Agrarkuppel trüge 200 statt 125 (abgeleitet).
3. **Winzige Welten stecken trotz Eisenmine fest** (mittel, neu). Karg und Vulkan winzig halten 637 Eisenerz, mehr lässt die Grenze nicht zu. Versorger Stufe 3 kostet 400, der Gouverneur verlangt 800. Er kommt nie weiter, ein Spieler könnte sofort bauen.
   Auch das löst 352, wenn Überlebensbauten den ganzen Bestand kosten dürfen.
4. **Über 200 Einwohner geht kein Gouverneur.** Volle Kolonien stehen ab Tag 5 still, obwohl Eisen da ist (mittel und riesig 631 bis 637). Riesige Welten bringen nichts mehr als mittlere.

## Nicht geprüft

- Mehrere Schiffe je Route oder Kolonie in fremden Systemen, Effizienzforschung und Warp (verkleinern den Flugvorrat), Rückfracht außer Barren.
- Industriekomplex mit anderen Raffinerien als der Eisenhütte, mit Gouverneur und auf dem Weg vom echten Start; Hütte, Komplex und Einwohner waren Fixture.
- Gouverneure in fremden Systemen allein über 30 Tage, kleine und große Planeten (nur winzig, mittel, riesig).
- F nur mit Szenario A und einem Skript, das von sich aus keine Lagergrenzen senkt. B und C bei seltenem Besuch fehlen, ebenso F mit Routen oder Gouverneur.
- Gezielte Suche nach Schlupflöchern, Kampf und Piraten, Web-Oberfläche.
- Die Heimat in D, G und H ist reicher als im echten Spiel (725 Einwohner, Versorger Stufe 8 bis 12). D und H sind je ein Lauf auf einer Galaxie.
- Die Vorschläge sind nicht im Code ausprobiert, nur die Lagergrenzen aus F1 mit Spielaktionen.
