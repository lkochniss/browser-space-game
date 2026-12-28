Ein Gebäude wird auf einem [[Planet]]en gebaut und braucht dafür Zeit. Erst wenn es fertig ist, wirkt es. Ein Neubau bringt bis dahin weder Lagerplatz noch Boni.

Die Bauzeit ist beim Neubau kurz: eine Eisenmine ist nach 10 s fertig, ein Versorger nach 30 s, ein Forschungslabor nach 90 s und das HQ nach 2 min.

Am Anfang dauert jeder Ausbau dreimal so lang wie der vorige, bis einschließlich Stufe 9. Ab dem Ausbau auf Stufe 11 verdoppelt sich die Zeit nur noch je Stufe. In Sekunden: `min(B / 30 × 3^N, B × 2^N)`, mit N als aktueller Stufe (beim Neubau 0) und B als dem Dreißigfachen der Neubauzeit (Eisenmine: B = 300).

Während eines Ausbaus arbeitet das Gebäude auf der alten Stufe weiter: Es produziert, liefert und verbraucht Strom, verteidigt und kann genutzt werden wie zuvor. Lagerplatz und Boni (zum Beispiel das [[Bevölkerung]]slimit) bleiben ebenfalls erhalten. Die neue Stufe gilt erst nach der Fertigstellung. Auch der Ausbau des einzigen [[Hub]]s oder Versorgers lässt also weder den Strom noch die Versorgung ausfallen.

Ausbauen lässt sich nur ein fertiges Gebäude. Solange es noch gebaut oder ausgebaut wird, muss man warten. Manche Gebäude haben gar keinen Ausbau, etwa der [[Raumhafen]], den es nur in Stufe 1 gibt. Der Industriekomplex geht nur bis Stufe 4, siehe [[Industriewelt]].

Das Kulturzentrum lässt Minen mehr fördern und Hütten, Raffinerien und Fabriken mehr herstellen: 2 % je Stufe, höchstens 20 %. Die Verarbeitung braucht dafür nicht mehr [[Rohstoff]]e, bei 20 % werden aus dem Erz für 100 [[Eisenbarren]] also 120.

Die Ausbauten auf Stufe 2, 3 und 4 kosten je das 1,5-Fache des vorigen Schritts, ab Stufe 5 verdoppeln sich die Kosten je Stufe. Das Hauptquartier kostet zum Beispiel 200 [[Eisenerz]] und 100 [[Kohle]] als Neubau, dann 300 und 150, 450 und 225, 675 und 338, und auf Stufe 5 schon 1.350 und 675. Bis Stufe 4 passt mit einem Hauptquartier jedes Gebäude, das nur Erze, Kohle und Silizium kostet, ohne Depot ins Lager, siehe [[Lager]].

Jede Stufe braucht nur so viele Arbeitskräfte wie der Neubau. Eine Eisenmine bindet also je Stufe 5 Einwohner. Fehlen Arbeitskräfte, fördern und verarbeiten die Gebäude nur anteilig, siehe [[Bevölkerung]].

Einen laufenden Bau oder Ausbau kann man abbrechen. Dabei gibt es die Hälfte der [[Rohstoff]]e zurück (was nicht ins [[Lager]] passt, verfällt) und die gebundenen Arbeitskräfte werden wieder frei. Ein abgebrochener Neubau verschwindet, ein abgebrochener Ausbau bleibt auf der bisherigen Stufe. Schneller fertig wird durch einen Abbruch nichts.

Ein fertiges Gebäude kann man abreißen, um den Bauplatz neu zu belegen. Der Abriss dauert halb so lange wie der Bau der aktuellen Stufe und belegt einen Platz in der Bauschlange. Ab dem Start wirkt das Gebäude nicht mehr. Ist die Zeit um, werden Bauplatz und Arbeitskräfte frei, und es gibt die Hälfte aller für das Gebäude bezahlten [[Rohstoff]]e zurück (was nicht ins [[Lager]] passt, verfällt). Das wird verbucht, sobald das Spiel wieder geladen wird oder man die nächste Bauaktion macht, nicht erst beim nächsten [[Tick]]. Verkleinert der Abriss das Lager, verfällt auch der Bestand, der nicht mehr hineinpasst; das Spiel meldet den Verlust. Die geschenkten Startgebäude bringen für ihre Gratis-Stufen nichts. Im Web steht „Abreißen“ bei jedem fertigen Gebäude. Die Rückfrage nennt Rückgabe, Dauer und den Lagerplatz, der verloren geht, und zeigt einen Grund, falls der Abriss gerade nicht geht. Das HQ, der letzte [[Hub]] und die letzte Eisenmine lassen sich nicht abreißen. Nur auf einer Kolonie mit fertigem [[Raumhafen]] darf auch die letzte Eisenmine weg. Der Raumhafen einer [[Industriewelt]] bleibt stehen, solange dort der Industriekomplex steht. Ein Gebäude im Bau oder Ausbau bricht man stattdessen ab; ein begonnener Abriss lässt sich nicht stoppen.

Jeder [[Planet]] hat eine feste Zahl Bauplätze. Ein Gebäude belegt je nach Art einen bis sechs Plätze, und wenn kein Platz mehr frei ist, muss man erst etwas abreißen. Der Heimatplanet hat vier Plätze mehr als seine Größe vorgibt, und ein Ausbau des HQ bringt ab Stufe 2 ein paar weitere dazu. Die Raumwerft passt so ohne Abriss auf die Heimat. Die Anzeige zeigt die Zahl, die gerade gilt.

Ohne [[Raumhafen]] auf einem Planeten kommt beim Entladen nur ein Teil der Fracht an, siehe dort.
