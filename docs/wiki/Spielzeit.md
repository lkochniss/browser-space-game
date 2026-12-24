Die Spielzeit läuft wie die echte Zeit weiter, auch wenn das Spiel geschlossen ist. Bau, [[Forschung]], Flüge und das Training der Crew werden also auch fertig, während niemand spielt.

In der Demo kann die Zeit zusätzlich vorgespult werden. Im Browser geht das auf der Statusseite um 15 Minuten, 1 Stunde, 4 Stunden oder 1 Tag, die Konsole erlaubt auch andere Werte. Die Statusseite zeigt, wie lange ein laufender Bau oder Abriss noch dauert. Der Vorsprung bleibt nach dem Beenden erhalten und gilt für Konsole und Browser gemeinsam. Beispiel: Nach einer Stunde Vorspulen geht die Spieluhr dauerhaft eine Stunde vor. Zurückdrehen lässt sie sich nicht, und Vorspulen geht um mindestens eine Sekunde und höchstens 7 Tage auf einmal. Wird die Demo zurückgesetzt, zeigt die Uhr wieder die echte Zeit.

Scheitert in der Demo-Konsole eine Aktion, wird nichts halb gespeichert und es geht mit dem letzten gespeicherten Stand weiter. Eine Ausnahme ist das Vorspulen: Die Spieluhr bleibt vorgestellt, auch wenn ein [[Tick]] danach scheitert. Fertige Ticks bleiben gespeichert, der gescheiterte wird beim nächsten Vorspulen nachgeholt. Bei einem unerwarteten Fehler nennt die Meldung zusätzlich, was wo schiefging.

[[Rohstoff]]e und [[Bevölkerung]] ändern sich pro [[Tick]]. Je 15 Minuten läuft ein Tick, ein Sprung um einen Tag bringt also 96.

Zurzeit löst nur das Vorspulen Ticks aus. Dabei werden auch die Ticks nachgeholt, die seit dem letzten Mal durch die echte Zeit fällig wurden, zum Beispiel über Nacht. Nach sehr langer Pause geschieht das in Portionen von 8 Tagen: Eine Meldung nennt die noch offenen Ticks, das nächste Vorspulen macht weiter. **Geplant:** Ticks laufen von selbst.
