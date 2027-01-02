# Bergungsschiff

Ein [[Raumschiff]], das [[Asteroidenfeld]]er und [[Trümmerfeld]]er abbaut. Es birgt Asteroidenfelder mit 5 Einheiten je Minute und Trümmerfelder mit 50 und lädt seine Beute mit jedem [[Tick]] in den eigenen Frachtraum. Bergung startest und beendest du in der Konsole oder im Browser auf der Seite Schiffe: unter „Bergung“ wählst du beim Planeten, an dem das Schiff liegt, Feld und Rohstoff. Ein bergendes Schiff zeigt dort beides und den Knopf „Bergung beenden“. Ist der Laderaum voll oder gibt es im System nichts zu bergen, lässt sich nichts starten, und der Grund steht da. Die Seite Galaxie zeigt für jedes erkundete System die Felder mit ihrem Inhalt.

Beim Bergen verbraucht es je Tick 1 [[Wasser]], 1 [[Nahrung]] und 1 [[Sauerstoff]] aus dem Tank. Gefüllt wird er beim Abflug und zu Beginn der Bergung, wenn das Schiff an einem deiner [[Planet]]en liegt: für bis zu 48 Ticks Arbeit und den Rückweg. Ist er leer, endet die Arbeit, das Schiff bleibt erhalten. Liegt es nicht an einem deiner Planeten, endet die Arbeit schon früher, damit der Vorrat für den Heimweg bleibt. Ein Abflug beendet die Bergung.

Stoppst du die Bergung, fliegt das Schiff ab oder wechselst du Ziel oder Rohstoff, bekommst du den Ertrag bis zu diesem Moment, begrenzt durch Feld, Frachtraum und Tank. Jeder angebrochene Tick kostet den vollen Vorrat.

## Vorschau und Grenze

Bevor du startest, siehst du, wie viel die Bergung höchstens in den Frachtraum bringt und wie viel Platz im [[Lager]] deines Heimatplaneten frei ist. Passt ein Stoff nicht ganz hinein, warnt dich die Vorschau mit dem Stoff und der fehlenden Menge. Die Warnung hält dich nicht auf, du kannst trotzdem starten. Der Tank ist dabei nicht eingerechnet.

Du kannst die Bergung begrenzen, damit nichts verfällt und im Feld bleibt, was du gerade nicht brauchst:

| Grenze | Wirkung |
|--------|---------|
| Ohne Grenze | Die Bergung läuft, bis Feld, Frachtraum oder Tank erschöpft sind. Standard |
| Menge | Das Schiff birgt höchstens so viele Einheiten und hört dann auf |
| Dauer | Das Schiff birgt Stunden lang Spielzeit und hört dann auf, auch wenn du lange nicht gespielt hast |

Was nicht mehr geborgen wird, bleibt im Feld. Die laufende Grenze siehst du am Schiff.

Einen Pendelauftrag gibt es ohne Warnung und ohne Grenze.

Ist die Bergung fertig, entlädst du das Schiff an einem eigenen Planeten wie einen Transporter. [[Trümmer]], Barren und Stahl brauchen dort einen [[Raumhafen]].

## Zwei Größen

| Schiff | Frachtraum | Kosten | Besatzung | Bauzeit | Forschung |
|--------|------------|--------|-----------|---------|-----------|
| Bergungsschiff | 500 m³ | 250 Eisenbarren, 50 Aluminiumerz | 25 | 45 min | keine |
| Großes Bergungsschiff | 2.000 m³ | 750 Eisenbarren, 150 Aluminiumerz | 75 | 2 h 15 min | Schwere Bergung |

Beide bergen und fliegen gleich schnell und haben den gleichen Tank. Das große spart Fahrten.

## Pendeln: ein Feld von selbst leer räumen

Mit einem Pendelauftrag räumt ein Bergungsschiff ein Feld allein leer. Du wählst Schiff, Feld und einen eigenen Zielplaneten: in der Konsole mit „Pendelbergung starten“, im Browser auf der Seite Schiffe unter „Pendelbergung“. Das Feld darf in jedem erkundeten [[Sonnensystem]] liegen.

Das Schiff fliegt zum Feld, birgt alle Stoffe, bringt sie zum Zielplaneten, entlädt und kehrt zurück, bis das Feld leer ist. Es fliegt heim, sobald der Laderaum voll ist oder im Feld nichts mehr liegt. Liegt der Zielplanet im System des Felds, entfällt der Flug. Jeder Schritt beginnt mit einem [[Tick]], auch wenn du nicht spielst.

Geht es nicht weiter, wartet das Schiff, und der Grund steht in der Konsole unter „Status“ und im Browser auf der Seite Schiffe:

- **Vorrat fehlt:** Der Abflugplanet braucht genug [[Wasser]], [[Nahrung]] und [[Sauerstoff]] für Flug, Arbeit und Heimweg.
- **Zu weit oder kein Antrieb:** Dir fehlt [[Antriebstechnologie]] oder ein eigener Planet dazwischen zum Tanken.
- **Lager voll:** Entladen wird, was passt. Der Rest bleibt an Bord, bis im [[Lager]] Platz ist.
- **Kein [[Raumhafen]]:** Barren, Bauteile und [[Trümmer]] bleiben an Bord. Von Erz geht ohne Raumhafen wie immer ein Fünftel verloren.

Sobald der Grund behoben ist, macht es von selbst weiter. Solange es pendelt, wirft es keine Fracht ab, um nach Hause zu kommen.

Mit „Pendelbergung beenden“ oder „Pendeln beenden“ hörst du jederzeit auf. Schiff und Fracht bleiben erhalten, ein laufender Flug geht zu Ende. Steuerst du das Schiff selbst (Flug, Bergung, Flotte auflösen), endet das Pendeln auch. Pendeln kann ein Schiff nur allein, nicht mit anderen in einer [[Flotte]].
