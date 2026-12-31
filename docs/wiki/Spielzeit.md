# Spielzeit

Die Spielzeit läuft wie die echte Zeit weiter, auch wenn das Spiel geschlossen ist. Bau, [[Forschung]], Flüge und das Training der Crew werden also auch fertig, während niemand spielt.

In der Demo kann die Zeit zusätzlich vorgespult werden. Im Browser geht das auf der Statusseite um 15 Minuten, 1 Stunde, 4 Stunden oder 1 Tag, die Konsole erlaubt auch andere Werte. Die Statusseite zeigt, wie lange ein laufender Bau oder Abriss noch dauert. Der Vorsprung bleibt nach dem Beenden erhalten und gilt für Konsole und Browser gemeinsam. Beispiel: Nach einer Stunde Vorspulen geht die Spieluhr dauerhaft eine Stunde vor. Zurückdrehen lässt sie sich nicht, und Vorspulen geht um mindestens eine Sekunde und höchstens 7 Tage auf einmal. Wird die Demo zurückgesetzt, zeigt die Uhr wieder die echte Zeit. Zurücksetzen geht in der Konsole unter „Demo zurücksetzen“ und im Browser unten auf der Statusseite unter „Neues Spiel“. Im Browser tippst du zur Bestätigung „neu“ ein. Der alte Spielstand ist danach gelöscht.

Scheitert in der Demo-Konsole eine Aktion, wird nichts halb gespeichert und es geht mit dem letzten gespeicherten Stand weiter. Eine Ausnahme ist das Vorspulen: Die Spieluhr bleibt vorgestellt, auch wenn ein [[Tick]] danach scheitert. Fertige Ticks bleiben gespeichert, der gescheiterte wird danach nachgeholt. Bei einem unerwarteten Fehler nennt die Meldung zusätzlich, was wo schiefging.

[[Rohstoff]]e und [[Bevölkerung]] ändern sich pro [[Tick]]. Je 15 Minuten läuft ein Tick, ein Sprung um einen Tag bringt also 96.

## Die Welt läuft bei Abwesenheit weiter

Ticks laufen von selbst, für alle Spieler, auch wenn niemand etwas tut oder die Seite geschlossen ist. Eingestellte [[Handel]]srouten liefern weiter, Minen fördern, Forschung wird fertig. Genauso läuft der Verbrauch weiter: Ohne genug Wasser und Nahrung hungert die [[Bevölkerung]] auch über Nacht. Vor einer längeren Pause lohnt sich also ein Blick auf die Vorräte. Anhalten lässt sich die Welt nicht.

War das Spiel selbst abgeschaltet, werden die verpassten Ticks beim nächsten Start der Reihe nach nachgeholt. Währenddessen kann man schon spielen, eine Aktion wartet höchstens einen Moment. Auch das Vorspulen holt offene Ticks mit nach, höchstens 8 Tage auf einmal. Bleiben welche offen, nennt eine Meldung ihre Zahl.
