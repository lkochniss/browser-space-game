# Lager

Jeder [[Planet]] hat fünf Lagerarten. Jede hat ihre eigene Grenze, und jeder [[Rohstoff]] und jedes [[Erzeugnis]] gehört in genau eine davon.

| Lagerart | Inhalt | Platz ohne Depot |
|----------|--------|------------------|
| Wassertank | [[Wasser]] | 2.100 m³ |
| Gasbehälter | [[Sauerstoff]] | 1.000 m³ |
| Kühllager | [[Nahrung]] | 2.520 m³ |
| Schüttgutlager | Erze, [[Rohstoff\|Kohle]], [[Rohstoff\|Silizium]], Kunstharz, [[Trümmer]] | 5.000 m³ |
| Lagerhaus | Barren und andere [[Erzeugnis]]se | 2.000 m³ |

Ist eine Lagerart voll, pausiert nur, was dort hineingehört. Ein volles Schüttgutlager hält also weder Wasser noch Nahrung auf.

Die [[Bevölkerung]] braucht nur Wohnraum und belegt kein Lager. Sie trinkt und isst aber jeden Tick nach der Produktion [[Wasser]] und [[Nahrung]] aus dem Lager. Deshalb bleibt davon am Ende eines Ticks weniger übrig, als das Lager fasst. Braucht ein Schiff beim Start mehr, als so übrig bleibt, reicht Warten nicht: Dann hilft ein Depot, oder man lädt Vorräte ab und startet noch vor dem nächsten Tick (siehe [[Kolonisationsschiff]]).

## Grenzen

In Schüttgutlager und Lagerhaus teilen sich viele Stoffe den Platz. Damit [[Eisenerz]] nicht alles füllt, bevor Kupfer und Silizium Platz finden, hat jeder Stoff eine eigene Grenze. Sie ist ein Anteil seiner Lagerart und wächst mit, wenn man die Lagerart vergrößert.

Für Lagerhaus, Wassertank, Gasbehälter und Kühllager gilt:

- Anfangs liegt die Grenze im Lagerhaus bei 25 % und bei 100 % für Wasser, Sauerstoff und Nahrung.
- Man kann sie für jeden Planeten und jeden Stoff zwischen 0 und 100 % einstellen. Zusammen dürfen die Grenzen mehr als 100 % ergeben. Im Web geschieht das unter „Lagergrenzen ändern“ auf der Planetenkarte.
- Ist die Grenze erreicht, pausieren Hütte oder Versorgungsgebäude. Verloren geht nichts.
- Sie bremst nur die Produktion. Entladen und Erstattungen dürfen darüber hinausgehen, solange die Lagerart Platz hat.

## Schüttgut aufteilen

Das Schüttgutlager teilst du unter allen seinen Stoffen auf. Die Anteile ergeben zusammen immer genau 100 %.

- Am Anfang bekommt Eisenerz 55 %. Die übrigen Stoffe, von denen der Planet ein [[Rohstoffvorkommen|Vorkommen]] hat, teilen sich 45 % zu gleichen Teilen. Alles andere, auch Trümmer, hat 0 %.
- Mehr Platz für einen Stoff heißt weniger für einen anderen. Du setzt darum alle Anteile auf einmal, so oft du willst und kostenlos: in der Konsole mit „Schüttgut aufteilen“, im Web unter demselben Namen auf der Planetenkarte.
- Der Anteil gilt für jeden Weg ins Lager: Mine, Entladen, [[Handel]], [[Recycling-Anlage|Recycling]] und Erstattung. Bei 0 % kommt nichts an.
- Beim Entladen und im Handel bleibt an Bord, was nicht mehr in den Anteil passt. Beim Recycling und bei Erstattungen verfällt es.
- Verkleinerst du einen Anteil, bleibt der Bestand darüber liegen. Er belegt weiter Platz, bis er verbraucht oder abgeworfen ist.
- Nur was ein [[Kolonisationsschiff]] zur Gründung mitbringt, kommt auch ohne Anteil an.

Wer eine Kolonie mit Kohle, Silizium oder Trümmern beliefern will, die sie nicht selbst fördert, gibt dem Stoff dort zuerst einen Anteil. Sonst wartet das Schiff.

## Bestand abwerfen

Ist das Lager mit dem Falschen voll, wirfst du eine Menge davon weg, in jeder Lagerart. Sie ist verloren, zurück gibt es nichts. Konsole und Web fragen vorher nach.

## Zu teuer für das Lager

Kostet etwas mehr, als die Grenze zulässt, muss man sie erhöhen oder ein Depot bauen. Solche Gebäude, Schiffe, Sonden und Forschungen sind im Menü mit „über Lagergrenze“ gekennzeichnet, solange dein Bestand die Kosten nicht deckt. Scheitert der Bau an fehlenden Rohstoffen, nennt die Meldung Rohstoff, Grenze und den nächsten Schritt: Grenze anheben, beim Schüttgut Anteile neu verteilen, oder das Depot der Lagerart ausbauen, wenn auch 100 % nicht reichen. Mit 0 % schaltet man die Produktion eines Stoffs ab, auch die von Wasser oder Nahrung.

## Depot

Ein Depot belegt 2 Bauplätze und schafft je Stufe 1.000 m³ mehr Platz. Beim Bau und bei jedem Ausbau wählt man, welche Lagerart wächst. Ein Depot kann so zum Beispiel auf Stufe 1 den Wassertank und auf Stufe 2 das Schüttgutlager vergrößern. Mehrere Depots sind erlaubt.

Der neue Platz steht erst nach der Fertigstellung bereit. Wer den Bau oder Ausbau abbricht, nimmt auch die Wahl zurück.

## Hauptquartier

Jede Stufe des Hauptquartiers bringt 2.500 m³ für das Schüttgutlager. Die Heimat hat damit von Anfang an 7.750 m³ für Schüttgut: 5.000 Grundlager, 2.500 vom Hauptquartier und 250 von der Eisenmine.

Damit gilt für die Grundgebäude (Hauptquartier, Versorger, Minen und [[Eisenhütte]]): Mit je Vorkommen einer Mine passen ihre Kosten bis Stufe 4 mit der Aufteilung vom Anfang ins Lager, ohne Depot und ohne Umverteilen. Der engste Fall ist die Eisenhütte auf Stufe 4. Sie kostet 338 Kohle zu je 1,8 m³, also rund 608 m³. Kohle hat auf der Heimat 8 %. Mit einer Mine je Vorkommen fasst das Lager 7.850 m³, 8 % davon sind 628 m³: Es passt.

- Andere Gebäude wie [[Raumwerft]] oder [[Teleskop]] können mehr verlangen. Dann verteilst du das Schüttgut neu, baust das Hauptquartier aus oder baust ein Depot.
- Stoffe ohne Vorkommen auf dem Planeten haben anfangs 0 %. Ihnen musst du zuerst einen Anteil geben.
- Eine Kolonie hat anfangs kein Hauptquartier. Bis du dort eins baust, ist das Lager kleiner.
- Ab Stufe 5 verdoppeln sich die Kosten je Stufe. Dann werden Aufteilung und Depots wichtig.

Minen vergrößern nebenbei das Schüttgutlager ein wenig, Hütten und Fabriken das Lagerhaus.

## Fracht

Laderäume von [[Raumschiff]]en und [[Raumstation]]en kennen keine Lagerarten: Dort teilt sich alles einen Raum.
