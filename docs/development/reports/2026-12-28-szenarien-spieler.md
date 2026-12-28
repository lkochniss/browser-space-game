# Spieler- und Schlupfloch-Szenarien, Nacht 2026-12-27/28

Stand: main 53b97fa (nach 343). Ein Tick sind 15 Minuten. Skripte: `var/scen-player/` (wegwerfbar), echte HTTP-Anfragen gegen die Seiten, Speicher-Datenbank, stehende Testuhr.
**[G]** gemessen, **[C]** im Code gelesen, **[A]** abgeleitet. „Fixture“ heißt: Bestand künstlich gesetzt.

## Kurzfassung

Kein Absturz und kein Schlupfloch mit Rohstoffen oder Einwohnern aus dem Nichts. Die Probleme liegen bei Erklärungen, Fallen und zwei Zuständen ohne Ausweg:

| Nr. | Befund | Schwere | Vorschlag |
|---|---|---|---|
| L2 | Ausgestorbene Kolonie bleibt im Web für immer tot und belegt einen von 5 Planetenplätzen | hoch | neu besiedeln oder aufgeben lassen |
| L1 | Schüttgutlager voll mit falschem Erz und Eisen 0: kein Weg heraus (nur mit Fixture erreicht, natürlich blieb Eisen bei 114 stehen) | hoch, selten | Rohstoffe am Planeten abwerfen |
| M1, M2, J, K | Kein Gebäude hat eine Beschreibung. Im Web nutzlos und trotzdem kaufbar: Kunstharz- und Tritiummine auf der Heimat, Tempel, Sondenlabor, Recycling-Anlage, Bergungsschiff, 10 von 28 Forschungen (Kampfschiffe) | hoch | beschreiben, Nutzloses ausblenden |
| S1 | Alle Bauplätze voll: die Meldung nennt das Abreißen nicht | hoch | Text ergänzen |
| J | Zielauswahl auf „Schiffe“ zeigt alle unentdeckten Systeme, Hinfliegen entdeckt nichts, Teleskop ist nach einer Stunde fertig | hoch | nur Entdecktes zeigen, Ankunft entdeckt |
| R2, R3 | Nach Sitzungsende oder mit altem Formular nackte englische Fehlerseite | hoch | Meldung statt Fehlerseite, lange Sitzung |
| N1, N2 | Statusseite mit 7 Kolonien: 685 KB, 539 Formulare, alle Planeten heißen gleich | hoch (spät) | Übersicht je Planet, Namen |
| Q1 | 22 von 37 Befehlen prüfen den Spieler nicht (Ticket 211) | hoch vor Mehrspieler | Ticket 211 |
| M5 | Zwischen Stunde 1 und 10 auf dem Hauptweg nur Warten | mittel | Barren früher |

## M: Neuer Spieler, nur Browser, erste Stunde

Lauf: vom echten Start, ein Spieler, der den Warnungen und Sperrtexten folgt. Galaxien 1 bis 3, gleiche Zahlen in allen drei.

| Zeit (Echtzeit, ohne Vorspulen) | was geht [G] |
|---|---|
| Minute 0 | Labor, Wasseraufbereitung, Agrarkuppel (Bauschlange damit voll) |
| 2 | Grundlagen-Bergbau |
| 6 | Kohle- und Kupfermine, Metallurgie, Fördertechnik vorgemerkt. Eisenerz danach bei 10 |
| 6 bis 45 | **nichts**, warten auf 200 Eisenerz für die Hütte (3 Ticks) |
| 45 | Eisenhütte, Schiffbau und Tier-2-Bergbau vorgemerkt |
| 60 | 71 Einwohner, 11 von 41 Bauten möglich, keiner davon bringt den Spieler weiter als warten |

Weiter mit dem Knopf „+15 min“ [G]: Tier-2-Bergbau wird erst nach gut 10 Stunden Spielzeit fertig (wartet auf Barren), Raumwerft nach 15, Kolonieschiff bestellt nach 19 Stunden: 18 Aktionen, 75 Wartesprünge.
Es gibt in dieser Reihenfolge keine Sackgasse.

| Nr. | Befund | Schwere | Vorschlag |
|---|---|---|---|
| M1 | **Kein Gebäude hat eine Beschreibung** [G]. 41 Einträge mit Kosten und Bauzeit, aber nirgends steht, was Hub, Bauhof, Tempel, Offiziersquartier tun. Forschungen haben Beschreibungen | hoch | Ein Satz je Gebäude, wie bei der Forschung |
| M2 | **Nutzlose Bauten ohne Warnung** [G]: Kunstharz- und Tritiummine lassen sich auf der Heimat bauen (80 / 100 Eisen), obwohl es dort kein Vorkommen gibt. 20 Ticks später: kein Rohstoff, kein Hinweis, Anzeige „fertig“. Der Tempel (150 Eisen, 15 Einwohner) hat gar keine Wirkung [C: kein Code liest ihn] | hoch | Minen ohne Vorkommen sperren, Tempel ausblenden, bis er etwas kann |
| M3 | Die Liste zeigt alle 41 Bauten in fester Reihenfolge, Endspiel (Planetenschild) neben Start [G] | mittel | Mögliche zuerst, gesperrte einklappen |
| M4 | Kein Ziel und kein nächster Schritt im Web. Die Ziele gibt es nur in der Konsole (Ticket 207) [C] | hoch | Ziele auf die Statusseite |
| M5 | Zwischen Minute 6 und 45 und zwischen Stunde 1 und 10 gibt es auf dem Hauptweg nichts zu tun [G] | mittel | Tier-2-Bergbau mit weniger Barren oder erste Hütte schneller |
| M6 | Beide Warnungen „reichen nicht für die HUB-Grenze“ bleiben auch nach je einem Versorger stehen [G]. „HUB-Grenze“ wird nirgends erklärt, sonst heißt es „Hub“ | niedrig | „reichen nur für 100 von 225 Einwohnern“ |
| M7 | Forschung ohne Labor: jeder der 28 Einträge zeigt den gleichen Satz zweimal, die echten Voraussetzungen sieht man erst mit Labor, und dann nur die erste fehlende [G] | niedrig | Ein Hinweis oben, Voraussetzungen immer zeigen |
| M8 | Die Startseite zeigt die technische Spieler-ID [G] | niedrig | weglassen |
| M9 | Kolonieflug auf Karg braucht 2883 Nahrung, das Lager fasst 2100 [G]. Die Vorschau erklärt es gut, aber erst wenn das Schiff (150 Barren) gebaut ist | mittel | Vorratsbedarf schon auf der Galaxie-Seite am Planeten zeigen |

Gut: Sperrtexte nennen fast immer Menge und Ausweg (Lagergrenze oder Depot), „je Tick“ und Restzeiten sind klar [G].

## L: Krisen: Lässt sich jeder Zustand wieder verlassen?

| Zustand | Ergebnis |
|---|---|
| Heimat ohne Versorger, 225 Einwohner verhungern [G] | tot nach 3,5 Tagen, einen Tag später 50 neue Siedler samt Notvorrat, auch mehrfach. **Heraus: ja** |
| Heimat mit 5 Einwohnern, alle gebunden, Eisen, Wasser, Nahrung 0 [G, Fixture] | stirbt in 1 h, nach 24 h Siedler, Eisenmine läuft wieder. **ja** |
| Heimat: Schüttgutlager mit Kohle voll, Eisenerz 0 [G, Fixture] | **nein**, siehe L1 |
| Kolonie auf 0 Einwohner gefallen [G] | **nein** im Web, siehe L2 |
| Kolonie auf Karg ohne Sauerstoff und ohne Eisen, 100 Einwohner [G, Fixture] | stirbt in rund einem Tag ganz aus (10 Ticks: −10), Rettung nur mit Eisen oder Sauerstoff per Schiff, danach L2 |
| Schiff verloren | im Web nicht möglich: Schiffe sterben nicht, Kampf gibt es dort nicht [C]. Festsitzende Schiffe: siehe Befunde D1, D2 im Wirtschaftsbericht |

1. **L1, Lager voll mit dem falschen Erz sperrt das Eisen für immer (hoch, aber selten).** Rohstoffe auf einem Planeten lassen sich nicht wegwerfen. Mit 3020 Kohle und 0 Eisen
   brachten weder Kohlegrenze 0 % noch Eisengrenze 100 % ein einziges Eisen (20 Ticks). Der Abriss der Kohlemine lässt zwar 84 Kohle verfallen, verkleinert aber das Lager um genau so viel. Übrig bleiben zwei nutzlose Bauten (Aluminium- und Kupferraffinerie).
   Auf natürlichem Weg wird es sehr eng, aber nicht ganz zu [G]: Kohle- und Kupfergrenze auf 100 % gesetzt (dazu rät der Hinweis „Grenze anheben“ selbst), danach Eisen ausgegeben:
   Das Eisen fällt auf 114 und bleibt 180 Ticks lang genau dort, alle 22 Plätze belegt. Heraus kommt man mit Bauten, die Kohle verbrauchen (Hub) oder einem Depot, solange noch 50 bis 100 Eisen da sind.
   *Vorschlag:* Rohstoffe am Planeten abwerfen (wie beim Schiff), oder Eisen einen festen Lageranteil geben. Behebt auch F1 aus dem Wirtschaftsbericht.
2. **L2, eine ausgestorbene Kolonie bleibt für immer tot und belegt einen Planetenplatz (hoch).** Nach 260 Ticks weiter 0 Einwohner. Selbst mit 500 von allem im Lager (Fixture) sind Versorger und Mine „zu wenig freie Bevölkerung: 5 nötig, 0 frei“, nur der Hub geht.
   Ein neues Kolonieschiff wird abgelehnt („gehört schon einem Spieler“), aufgeben kann man den Planeten nicht, Passagiere laden kann nur die Konsole. Bei 5 Planeten am Anfang ist ein Fünftel weg.
   Die Karte zeigt 0/200 ohne jede Erklärung oder Warnung. *Vorschlag:* Kolonieschiff auf eigene leere Planeten zulassen, dazu „Kolonie aufgeben“ und ein Hinweis „ausgestorben“.
3. **L3, die tote Heimat erklärt sich nicht** (mittel) [G]: angezeigt wird nur „Arbeitermangel: 0 von 50“. Dass nach 96 Ticks neue Siedler kommen, steht nur in der Doku. *Vorschlag:* „Neue Siedler in 14 h“.
   Ein Schiff mit leerem Tank an einer leeren Kolonie im Heimatsystem kommt frei [G]: zweiter Transporter bringt 25 je Vorrat (20 kommen an), beide fliegen heim.
4. **L4, 0,5 Tage Vorwarnung reichen nicht für Abwesende** (niedrig) [G]: Die Vorratswarnung gibt es nur auf der Statusseite; wer nicht hinsieht, verliert alle. Folge aber mild, siehe oben.

## I: Schlupflöcher

**Kein Schlupfloch mit Rohstoffen oder Einwohnern aus dem Nichts gefunden.** Zwei Wege:

- **Zufallsklicker** [G]: 14 Spiele (Seeds 1 bis 4 je 350 Schritte, 11 bis 17 und 20 bis 22 je 900) auf allen sechs Seiten, mit vollständig erforschtem, reichem Start (Fixture), auch gesperrten Knöpfen, unsinnigen Zahlen und Doppelabsendung in einem Viertel der Fälle. Nach jeder Aktion wurden
  Lager, Fracht, Tanks und Kolonievorräte aller Planeten und die Einwohner summiert: nie mehr als vorher (Bauabbruch ausgenommen), nie negativ, kein Serverfehler (500).
- **Gezielte Schleifen**, je 12 Runden gegen einen Vergleichslauf [G]: Bau/Abbruch (−25 Eisen je Hub), Bau/Ausbau/Abriss (nur Verlust), Flotte starten/abbrechen, Handelsroute anlegen/beenden, Kolonieflug abbrechen (nur 1 Runde, danach fehlte Nahrung): kein Gewinn.

Was trotzdem ein Vorteil ist:

| Nr. | Befund | Schwere | Vorschlag |
|---|---|---|---|
| I1 | **Verhungern löscht die Arbeiterbindung** [G]: Krankenhaus und Kulturzentrum banden 50 Leute, nach Aussterben und Neubesiedlung sind 197 von 197 frei, die Gebäude laufen weiter. Bei einer gut ausgebauten Heimat sind das Hunderte freie Leute für Schiffe, für 4 bis 5 Tage Hunger [A]. In der Doku steht es als Absicht | niedrig | Stellen nach der Neubesiedlung wieder füllen, Überlebensbauten bleiben ausgenommen |
| I2 | **Forschung wird aus den Lagern aller Planeten bezahlt** [C: `StockLedger::debitPlayer`], ohne Transport, auch aus Systemen, die nur mit Überlichtflug erreichbar sind | mittel (Regel klären) | nur Planeten mit Labor, oder als Regel im Wiki nennen |
| I3 | Versorger laufen auch mit 0 Einwohnern voll [G: ausgestorbene Kolonie, Wasser 360 → 650] | niedrig | beabsichtigt, hilft bei der Rettung |

## J: Erkundung

- **Teleskop** [G, 3 Galaxien]: deckt je Stufe ein System je Tick auf. Es gibt nur 4 unbekannte Systeme, nach **einer Stunde ist alles entdeckt**. Danach ist das Gebäude (2 Bauplätze, 10 Einwohner) für immer nutzlos, Stufe 2 (300 Eisen, 400 Silizium) bringt höchstens 30 Minuten. Nichts sagt dem Spieler, dass er es abreißen kann.
- **Sonden** [C, bestätigt]: Nur das Bauen selbst benutzt Sonden, kein Tick, keine Seite, keine Forschung liest sie. Im Web gibt es keinen Bauknopf, das **Sondenlabor lässt sich dort aber bauen** (200 Eisen, 100 Silizium, 50 Kupfer) und wird von Astronomie beworben. Reine Falle.
- **Orte** [G]: Asteroidenfelder, Nebel, Wurmlöcher und Trümmerfelder existieren in der Galaxie, die Galaxie-Seite zeigt keinen davon.
- **Bergungsschiff und Recycling-Anlage** [G, C]: im Web baubar, aber es gibt keine Seite zum Bergen, also nie Trümmer. Zweite Falle.

- **Der Nebel ist löchrig (hoch für die Mechanik)** [G]: Die Zielauswahl auf „Schiffe“ listet von Anfang an **alle** Systeme mit Planetentyp, Größe, Entfernung und Besitz, auch unentdeckte (4 von 4), dort lässt sich mit Hyperantrieb auch hinfliegen. Das Teleskop verrät also nichts Neues.
- **Hinfliegen entdeckt nichts** [G]: Ein Transporter stand am Planeten eines unentdeckten Systems, die Galaxie-Seite meldete weiter „Unbekannte Systeme: 4“. Kolonisieren geht erst mit Teleskop. *Vorschlag:* Ankunft entdeckt das System, die Zielauswahl zeigt nur entdeckte.

Schwere: Fallen hoch (Rohstoffe des Neulings), Teleskop mittel. *Vorschlag:* im Web nur anbieten, was dort benutzbar ist; Teleskop: Entdeckung über Stunden je Schritt Entfernung strecken oder ihm danach eine Aufgabe geben (Orte, Flotten sehen).

## K: Forschung

- **Alle 28 Forschungen sind erreichbar** [G, Rohstoffe als Fixture, Reihenfolge und Voraussetzungen echt]. Die Heimat hat Vorkommen für alles außer Kunstharz und Tritium; Mk III braucht Verbundstoff, also eine Ozeanwelt [C].
- **Nutzlos im Web: 10 von 28** (alle Kampfschiff-Forschungen) [G]. Die Seite Schiffe bietet kein Kampfschiff an, die Konsole auch nicht. Kosten zusammen 4000 Barren, 1250 Chips. **Hoch**: „Schaltet die Kampfschiffklasse frei“ stimmt für den Spieler nicht. *Vorschlag:* ausblenden.
- **Recycling-Verfahren**: siehe J, im Web ohne Nutzen. Wasserstoff-Antrieb hat selbst keine Wirkung, das steht ehrlich da.
- **Logistik-Optimierung hebt auch das Planetenlimit** (5 → 6 → 7 → 8) [G]. Die Beschreibung nennt nur gleichzeitige Bauten. **Mittel**, denn das ist der einzige Weg zu mehr Kolonien. Die harte Grenze 10 im Code ist mit 3 Stufen nie erreichbar.
- Englische Namen (Frigate, Destroyer, Carrier Mk II) in deutscher Oberfläche (niedrig).

## N: Spätes Spiel

**6 bis 10 Kolonien gibt es im echten Spiel kaum:** höchstens 8 Planeten je Spieler, und die Galaxie hat in Galaxie 1 überhaupt nur 8 (4 daheim, 4 fremde Systeme mit je einem) [G]. Mit 7 Kolonien ist sie voll. Gemessen mit Fixture (Kolonien im Heimatsystem, je ein Gouverneur, mittlerer Transporter und Route mit 2 Waren), Speicher-DB, andere Läufe parallel, also eher obere Werte:

| Kolonien | Tick | Statusseite | Schiffe | Handel | Forschung |
|---|---|---|---|---|---|
| 1 | 24 ms | 152 ms, 188 KB, 146 Formulare | 37 ms | 26 ms | 62 ms |
| 4 | 54 ms | 286 ms, 449 KB, 353 Formulare | 61 ms | 32 ms | 84 ms |
| 7 | 79 ms | 390 ms, **685 KB, 539 Formulare, rund 4300 Textzeilen** | 60 ms | 43 ms | 92 ms |

1. **N1, die Statusseite zeigt alles von allen Planeten untereinander** (hoch für das späte Spiel): keine Übersicht, kein Sprung zu einem Planeten, nach jeder Aktion lädt alles neu. *Vorschlag:* Übersicht mit einer Zeile je Planet (Einwohner, Warnungen, Bau), Details auf eigener Seite.
2. **N2, Planeten haben keine Namen** (mittel): sieben Karten heißen „Sol-DBB6“, unterscheidbar nur an Typ und Größe, sonst an vier Zeichen wie #0EE1. *Vorschlag:* Umbenennen oder „Sol-DBB6 III“.
3. **N3, Aufwand des Spielers** [G]: 14 Klicks auf Knöpfe für Gouverneure und Routen, dazu je Route rund 6 Felder und das Umschalten des Startplaneten. Danach läuft es ohne Zutun: nach einem Tag 5 von 7 Kolonien voll, Karg 150 und Eis 156 schwankend, 12 Warnzeilen auf der Statusseite, davon viele Dauerwarnungen „HUB-Grenze“.
4. **Ladezeiten sind unkritisch** bis zu dieser Größe. Viele Spieler: ein Tick kostet je großem Spieler rund 80 ms, 900 s Taktlänge reichen rechnerisch für rund 10.000 solcher Spieler, bei SQLite ohne Reserve [A].

## R: Ungeduldiger Spieler (Doppelklick, Zurück, zwei Tabs, alte Formulare)

Gemessen: jede Aktion zweimal mit demselben Formular abgeschickt, dazu Formulare auf Dinge, die es nicht mehr gibt.

| Aktion doppelt | Ergebnis |
|---|---|
| Tempel, Flotte bilden, Flug starten, Kolonieflug, Handelsroute, Bauabbruch, Abriss | nur einmal, danach verständliche Ablehnung |
| **Agrarkuppel, Hub und andere mehrfach erlaubte Bauten, Schiffbau, Laden, Abwerfen, Vormerken, Zeit vorspulen** | **zweimal ausgeführt und bezahlt** |
| Flotte zweimal auflösen, Kolonieschiff nach der Gründung erneut starten | nackte englische Fehlerseite „404 An Error Occurred: Not Found“ ohne Weg zurück |
| Aktion nach verlorener Sitzung | nackte Seite „403 An Error Occurred: Forbidden“ |

1. **R1, Doppelklick kauft doppelt** (mittel): zwei Transporter, zwei Kuppeln. Bauten lassen sich für 50 % abbrechen, **Schiffe gar nicht**: Es gibt weder Abbrechen noch Verschrotten, ihre Besatzung bleibt gebunden [C]. *Vorschlag:* Knopf nach dem Absenden sperren und je Formular einen Einmal-Schlüssel, dazu Schiffsbau abbrechen.
2. **R2, abgelaufene Sitzung** (hoch für ein Spiel, in dem man wartet): Das Token hängt an der PHP-Sitzung. Einstellungen im Container [G]: Sitzungen dürfen nach 24 Minuten Ruhe gelöscht werden (Zufall, 1 % je Anfrage), der Keks endet mit dem Browser. Bei einem Spieler selten, bei vielen fast sicher [A]. Dann führt der nächste Klick
   im offenen Tab auf die nackte 403-Seite, die Aktion ist weg. *Vorschlag:* statt 403 zurück auf die Seite mit „Seite war veraltet, bitte noch einmal“, Sitzung auf Tage verlängern.
3. **R3, 404 bei veralteten Formularen** (mittel): gleiche Lösung, Meldung statt Fehlerseite. Eigene deutsche Fehlerseiten mit Navigation fehlen ganz.
4. Zurück-Taste und Neuladen nach einer Aktion sind sicher: Nach jeder Aktion wird umgeleitet (303). Ausnahme: abgelehnte Handelsrouten antworten direkt (422), Neuladen fragt dann nach erneutem Senden [C].
5. Zwei gleichzeitige Anfragen laufen dank Weltsperre nacheinander [C, nicht mit echter Gleichzeitigkeit gemessen].

## S: Verschwender (gemessen, 6 Spiele, echter Start)

200 Ticks lang kauft jemand wahllos bis zu drei der gerade möglichen Bauten oder Ausbauten je Tick (45 bis 61 Käufe), danach will er zur Raumwerft.

| Danach | Ergebnis |
|---|---|
| Zustand | 6 von 6: alle 22 Plätze belegt, keine Mine außer Eisen (und nutzlosen), 182 bis 579 Einwohner, Wasser oder Nahrung auf 0, in 3 Spielen 0 freie Leute |
| Vernünftig weiterspielen: erst Versorger, dann nutzlose und doppelte Bauten abreißen | **6 von 6 erreichen die Raumwerft** nach 112 bis 193 Ticks (28 bis 48 Stunden), 11 bis 15 Abrisse |
| Nur dem Plan folgen, je Sperre einen offensichtlich nutzlosen Bau abreißen, Hunger ignorieren | **0 von 6** in 700 Ticks, vier davon mit über 2000 Eisen im Lager |

1. **S1, keine echte Sackgasse, aber der Ausweg wird verschwiegen (hoch).** Die Meldung lautet „Zu wenig Bauplätze … Bau vorhandene Gebäude aus oder besiedle einen größeren Planeten“. Abreißen, der einzige Weg, fehlt darin. *Vorschlag:* „… oder reiße ein Gebäude ab“, dazu Anzeige „ohne Nutzen hier“ (siehe M2).
2. **S2, Plätze der Bauten werden nirgends gezeigt** (mittel): Labor und Raumwerft belegen 3, Depot und Teleskop 2 [C], die Bauliste nennt nur Kosten und Zeit [G]. Der Spieler merkt erst an der Ablehnung, dass die Raumwerft nicht mehr passt. *Vorschlag:* „Belegt 3 Plätze“ in die Kostenzeile.
3. Eisen selbst ist nie weg: Die Eisenmine vom Start lässt sich nicht als letzte abreißen [G].

## Q: Zwei Spieler (ohne Login, über die Dienste)

| Prüfung | Ergebnis [G] |
|---|---|
| Web mit fremden Planeten-IDs (Bauen, Schiff, Lagergrenze, Gouverneur) | 404, sauber |
| Dienst: Spieler A baut auf Bs Planet | **angenommen** |
| Dienst: Schiff eines anderen beladen | **angenommen** |
| Dienst: Lagergrenze (Befehl trägt den Spieler) | abgelehnt |
| Beide schicken ein Kolonieschiff auf denselben Planeten | beide Starts angenommen, wer zuerst ankommt bekommt ihn, das andere Schiff kehrt samt Vorräten heim. Nichts geht verloren |

1. **Q1, 22 von 37 Spielbefehlen kennen den handelnden Spieler nicht** (hoch vor Mehrspieler, heute ohne Folge): Bauen, Ausbauen, Abbrechen, Abreißen, Schiffbau, Laden, Entladen, Flotte bewegen und auflösen, Kolonisieren, Routen pausieren und beenden, Crew. Der Schutz steht nur in den Web-Controllern. Bekannt als Ticket 211.
2. **Q2, jeder Spieler bekommt seine eigene kleine Galaxie** (5 Systeme) in dieselbe Karte, die zweite Heimat lag 3 Schritte entfernt [G]. Der Zweite kann die drei freien Planeten im Heimatsystem des Ersten besiedeln [G: Start angenommen]. *Vorschlag:* Heimatsystem schützen, wenigstens in der Anfangsphase.
3. **Q3, das Verlustrisiko eines Wettlaufs ist unsichtbar** (niedrig): Die Vorschau sagt nicht, dass ein anderer schneller sein kann.
4. „Unbekannte Systeme“ zählt die Systeme aller Spieler (9 statt 4) und verrät damit neue Mitspieler [G]. Das Web zeigt immer den ersten Spieler [G].

## T: Ein Spieljahr in Ticks (gemessen, 35.040 Ticks, Heimat plus Kolonie auf Karg, Start echt, Kolonie Fixture)

- **Läuft durch**: 11,7 ms je Tick am Ende gegen 12,9 am ersten Tag, Speicher konstant 43 MB, kein Fehler, Statusseite danach 142 ms. Keine wachsenden Tabellen spürbar.
- **Nach rund 7 Tagen steht die Welt still**: Von Tag 30 bis Tag 365 ändert sich kein einziger Bestand mehr (Heimat 202 Einwohner, Kolonie 62). Wer nichts baut, für den passiert ein Jahr lang nichts, auch kein Untergang.
- Vorkommen werden kaum angetastet (Eisen −682 von 5,25 Mio), weil volle Lager die Minen anhalten.
- Bei dauerndem Verbrauch reichen Titan (140.160), Uran (70.080) und Aluminium (280.320) der Heimat mit einer Mine Stufe 5 ohne Fördertechnik jeweils rund 73 Tage [A]. Danach braucht es Kolonien mit diesen Vorkommen. Kein Hinweis im Web zeigt den Rest eines Vorkommens an.
- Nachholen nach langer Pause: ein Jahr wären hier rund 7 Minuten Rechenzeit, bei 8 Planeten rund 45 Minuten [A aus N]. Ein Aufruf bucht höchstens 768 Ticks, der Rest folgt nach und nach [C].

## Nicht geprüft

- Echter Browser: Aussehen, Handy, Tastatur, JavaScript (Countdown, Aufklapp-Merker). Die Anfragen gingen direkt an die Anwendung.
- Echte Gleichzeitigkeit (zwei Anfragen im selben Moment) und die Datei-Datenbank der Demo, damit auch echte Ladezeiten dort.
- Konsole: Bergung, Sondenbau, Passagiere, Kampf nur im Code gelesen, nicht gespielt.
- Schlupflöcher über Ticks hinweg nur in den genannten Schleifen. Der Zufallsklicker summiert je Aktion, nicht je Tick. Dabei nur wenige erfolgreiche Kolonieflüge (5) und Flugabbrüche (2 plus 1 Kolonieflug) in den ersten vier langen Spielen. Gouverneur und Lagergrenzen im Zusammenspiel nicht gezielt.
- K: ob alle Forschungen mit der echten Wirtschaft in vernünftiger Zeit bezahlbar sind. N: Weg vom echten Start bis 7 Kolonien, fremde Systeme. T: ein Jahr mit Routen, Gouverneuren und Flotten.
- Verlassen gestrandeter Flotten in fremden Systemen (siehe Wirtschaftsbericht D2), Stromausfall als Krise.
- Vorschläge sind nicht ausprobiert.
