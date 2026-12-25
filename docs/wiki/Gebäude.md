Ein Gebäude wird auf einem [[Planet]]en gebaut und braucht dafür Zeit. Erst wenn es fertig ist, wirkt es. Ein Neubau bringt bis dahin weder Lagerplatz noch Boni.

Die Bauzeit ist beim Neubau kurz: eine Eisenmine ist nach 10 s fertig, ein Versorger nach 30 s, ein Forschungslabor nach 90 s und das HQ nach 2 min.

Die Bauzeit eines Ausbaus in Sekunden ist `min(Basis / 30 × 3^N, Basis × 2^N)`, wobei N die aktuelle Stufe ist (beim Neubau N = 0). Jeder Ausbau dauert bis Stufe 10 dreimal so lang wie der vorige, aber nie länger als das Doppelte. Ab dem Ausbau auf Stufe 10 wächst die Bauzeit nur noch mit dem Faktor 2 je Stufe.

Während eines Ausbaus arbeitet das Gebäude auf der alten Stufe weiter: Es produziert, liefert und verbraucht Strom, verteidigt und kann genutzt werden wie zuvor. Lagerplatz und Boni (zum Beispiel das [[Bevölkerung]]slimit) bleiben ebenfalls erhalten. Die neue Stufe gilt erst nach der Fertigstellung. Auch der Ausbau des einzigen [[Hub]]s oder Versorgers lässt also weder den Strom noch die Versorgung ausfallen.

Ausbauen lässt sich nur ein fertiges Gebäude. Solange es noch gebaut oder ausgebaut wird, muss man warten.

Jede Stufe kostet doppelt so viele [[Rohstoff]]e wie die vorige, braucht aber nur so viele Arbeitskräfte wie der Neubau. Eine Eisenmine bindet also je Stufe 5 Einwohner.

Einen laufenden Bau oder Ausbau kann man abbrechen. Dabei gibt es die Hälfte der [[Rohstoff]]e zurück (was nicht ins [[Lager]] passt, verfällt) und die gebundenen Arbeitskräfte werden wieder frei. Ein abgebrochener Neubau verschwindet, ein abgebrochener Ausbau bleibt auf der bisherigen Stufe. Schneller fertig wird durch einen Abbruch nichts.

Ein fertiges Gebäude kann man abreißen, um den Bauplatz neu zu belegen. Der Abriss dauert halb so lange wie der Bau der aktuellen Stufe und belegt einen Platz in der Bauschlange. Ab dem Start wirkt das Gebäude nicht mehr. Am Ende werden Bauplatz und Arbeitskräfte frei, und es gibt die Hälfte aller für das Gebäude bezahlten [[Rohstoff]]e zurück (was nicht ins [[Lager]] passt, verfällt). Verkleinert der Abriss das Lager, verfällt auch der Bestand, der nicht mehr hineinpasst; das Spiel meldet den Verlust. Die geschenkten Startgebäude bringen für ihre Gratis-Stufen nichts. Das HQ, der letzte [[Hub]] und die letzte Eisenmine lassen sich nicht abreißen. Ein Gebäude im Bau oder Ausbau bricht man stattdessen ab; ein begonnener Abriss lässt sich nicht stoppen.
