# Nachtlauf 2026-12-27/28

Stand: `main` 5226e7c. Grundlage für die nächste Tagesplanung.

## Kurz

- Die geplante Warteschlange ist geliefert, bis auf **T-349** (Lieferaufgabe für den Gouverneur): dreimal in der Abnahme gescheitert, nicht gemergt.
- Die Wirtschaftsläufe zeigen keine Verschlechterung, aber zwei Stellen, an denen ein echter Spieler hängen bleibt: **seltene Besuche** und **Transporter, die am Ziel stranden**.
- Vorschlag für den Tag: erst diese Sackgassen (357, 358, 359), dann Gouverneur (352, 349).

## Neu für den Spieler

| Bereich | Was jetzt geht | Ticket |
|---|---|---|
| Handel | Eigene Handelsseite; Routen füllen das Ziel bis zum Sollwert auf, 3 Güter je Richtung, Mindestbestand am Start | 341 |
| Handel | Fracht über Bord werfen, um Platz zu schaffen | 350 |
| Handel | Zerstörte Schiffe nehmen ihre Routen mit | 347 |
| Server | Die Welt läuft im Hintergrund weiter, auch ohne offene Seite (`bin/demo`) | 044 |
| Planeten | Grundvorräte je Planetentyp verschieden ergiebig oder gar nicht möglich; Sauerstoff auf feindlichen Welten | 338 |
| Industrie | Industriekomplex: Welt auf Verarbeitung ausrichten, Rohstoffe per Route | 340, 241 |
| Gouverneur | Hält eine Kolonie selbst am Leben, inklusive Handel; Seite „Kader“ | 348 |
| Bevölkerung | Hunger verbindet keine Arbeiter mehr doppelt; ausgehungerte Kolonien dürfen Strom und Versorger trotzdem bauen | 345 |
| Handel | Die Pause des Spielers gewinnt gegen den Gouverneur | 354 |
| Zeit | Ein langer Zeitsprung ergibt dasselbe wie viele kurze; wartende Flotten fliegen beim nächsten Tick | 346 |
| Kolonisation | Kolonieschiff mit Crew kann gründen | 355 |
| Konsole | Durchgehend deutsch; gewählte Hilfslabore wirken | 343, 356 |

Davor am 27.12. geliefert: 240, 271, 280, 281, 290, 291, 312, 323, 325, 330, 331, 332, 335, 336, 337, 339, 342, 344. Titel und Abnahme stehen in [docs/specs](../../specs/).

## Nicht geliefert: 349 Lieferaufgabe

Der Gouverneur soll „X je Tag an Planet Y“ liefern. Liegt auf dem Zweig `wip/349`, Status `Pending`. Jede Nacharbeit hat einen Fehler behoben und an anderer Stelle einen neuen Stillstand erzeugt (Startschwelle gegen Lagergrenze, gegen Tankvorrat, gegen Laderaum mit Bruchvolumen).

**Vorschlag:** Die Startschwelle vereinfachen statt weiter flicken: Tagesrouten fahren ab 10 % Laderaum oder dem Rest der Tagesmenge. Und zuerst 358 lösen, denn die Route hängt am selben Tankproblem.

## Wirtschaftsläufe

Ausführlich mit allen Tabellen: [Szenarien Wirtschaft](../playthroughs/2026-12-28-1-wirtschaft.md). Läufe A bis C (8 Galaxien) unverändert: A 68/118, B 73/118, C 68/143 Ticks bis zum 3./4. System.

| Schwere | Befund | Ticket |
|---|---|---|
| hoch | Besuch alle 8 oder 24 Stunden: 16 von 16 Spielen hängen, Nebenerze füllen das Lager, Bauplätze voll | 357 |
| hoch | Ab 2 Schritten stranden Transporter, weil die Kolonie den Rückflug betankt; auch 11 von 17 Gouverneursrouten | 358 |
| hoch | Mindestbestand leer gelassen: ab rund 215 Einwohnern fährt die Versorgungsroute nie | 359 |
| mittel | Gouverneur verlangt das Doppelte der Kosten: Hunger neben vollem Eisenlager | 352 |
| mittel | Industriekomplex bringt so viel wie eine zweite Hütte, kostet das Fünffache | 360 |

30 Tage ohne Spieler: niemand stirbt aus. Kolonien ohne Eisen fallen aber auf die Hälfte, ein Gouverneur allein hilft ihnen nicht.

## Spieler- und Schlupfloch-Läufe

Ausführlich: [Szenarien Spieler](../playthroughs/2026-12-28-2-spieler.md). Kein Absturz, keine Verdopplung von Rohstoffen oder Menschen (14 Zufallspartien, gezielte Schleifen).

| Schwere | Befund | Ticket |
|---|---|---|
| hoch | Ausgestorbene Kolonie ist im Web endgültig verloren und belegt einen Platz | 361, 189 |
| hoch | Volles Lager mit dem falschen Erz und 0 Eisen hat keinen Ausweg (nur künstlich erzeugt) | 357 |
| hoch | Wirkungslose Käufe ohne Warnung: Minen ohne Vorkommen, Tempel, Sondenlabor, 10 von 28 Forschungen; kein Gebäude hat eine Beschreibung | 362 |
| hoch | **Sonden haben keine Wirkung.** Die Zielliste zeigt unentdeckte Systeme, das Teleskop deckt alles binnen einer Stunde auf | 363 |
| hoch | „Plätze voll“ erwähnt das Abreißen nicht | 357 |
| hoch | Verlorene Sitzung oder alte Seite ergibt eine nackte englische 403/404-Seite | noch ohne Ticket |
| hoch | 22 von 37 Aktionen prüfen den handelnden Spieler nicht (wichtig vor dem Mehrspieler) | 211 |
| hoch | Statusseite mit 7 Kolonien: 685 KB, 539 Formulare, gleiche Planetennamen | noch ohne Ticket |
| mittel | Erste Stunde: von Minute 6 bis 45 nichts zu tun; erstes Kolonieschiff nach rund 19 Spielstunden | 279 |
| mittel | Doppelklick kauft zweimal; Schiffe lassen sich nicht zurückgeben | noch ohne Ticket |

Ein Spieljahr (35 040 Ticks) läuft sauber, aber ab Tag 30 ändert sich kein Bestand mehr: Dem Spiel fehlt dann ein Ziel.

Nicht geprüft: echter Browser mit Layout und JavaScript, gleichzeitige Anfragen, Konsolen-Aktionen wie Bergung und Kampf, der Weg vom echten Start bis 7 Kolonien.

## Balancing: Vorschläge

1. **357:** Grenzen der Nebenerze senken **und** HQ-Ausbau oder Depot erschwinglich machen (nur Grenzen senken reicht nicht, nachgemessen). Dazu ein Hinweis in der Ablehnung.
2. **358:** Die Route behält den Rückflugvorrat an Bord, statt ihn der Kolonie zu nehmen. Löst auch die Verluste weit draußen.
3. **359:** Vorgabe des Mindestbestands auf die halbe Lagergrenze deckeln.
4. **352:** Überlebensbauten dürfen den ganzen Bestand kosten.
5. **360:** Komplex billiger machen oder mit eigenem Vorteil (weniger Kohle je Barren).
6. **362:** Minen ohne Vorkommen sperren, Tempel ausblenden, je Gebäude ein Satz Beschreibung.

## Vor dem Ausprobieren

- Der laufende Demo-Container hat **keine** Hintergrundschleife. Dafür mit `bin/demo` neu starten. Beim ersten Start holt die Welt alle verpassten Ticks nach, inklusive Verbrauch und Hunger: vorher `var/demo.db` sichern.
- MySQL-Migrationen laufen nicht durch (225) und sind für keine der neuen Spalten auf MySQL geprüft.
- Die Testsuite hat rund 2530 PHP- und 42 JS-Tests und braucht 3 bis 4 Minuten; das Handbuch nennt noch alte Zahlen.

## Weitere offene Entwürfe aus der Nacht

351 (Ausbeutebonus durch Takten der Lagergrenze), 353 (normale Routen fliegen bei knappem Ziel mit Kleinstladungen).

## Vorschlag für die Tagesplanung

1. 358 und 359 (Routen verlässlich machen), dann 349 mit einfacher Startschwelle neu.
2. 357 (seltene Besuche): erst gemeinsam über die Zahlen reden.
3. 352 und 353.
4. 362 und 361 (nichts Nutzloses kaufen, nichts endgültig verlieren).
5. Erkundung: Sonden mit Wirkung, gezielte Suche statt Teleskop, das alles aufdeckt (363); danach Forschung und Schiffsbau im Web (202, 203).
