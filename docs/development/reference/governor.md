---
title: "Gouverneure"
date: 2026-12-29
description: "Ist-Stand: Gouverneure halten eine Kolonie im Welt-Tick am Leben (T-348) und liefern täglich eine Menge (T-349)"
---

# Gouverneure (T-348, T-349)

Ein Gouverneur ist eine Person aus dem [Kader](crew.md) (`CrewType::GOVERNOR`), die der Spieler einer Kolonie zuweist. Er baut dort
im [Welt-Tick](tick.md#welt-ticks-t-209), was fehlt, und schickt Überschuss auf eigene Planeten mit Mangel. Der Spieler kann ihm eine [Lieferung je Tag](#aufgabe-liefern-t-349) auftragen. Alle sind gleich gut.
Er nutzt dieselben Spielaktionen wie der Spieler, reißt nichts ab, baut keine Schiffe und forscht nicht.

## Amt

`App\Governor\Model\GovernorPost`, Tabelle `governor_posts`:

| Feld | Wirkung |
|------|---------|
| `governor` (`crew_id`, unique) | Person, im Amt `CrewStatus::ASSIGNED` |
| `planet` (`planet_id`, unique) | Kolonie |
| `since` | im Amt seit |
| `project` (`project_id`) | Gebäude, an dem er gerade baut. `getRunningProject($now)` liefert NULL, sobald es steht |
| `report` (JSON) | seine letzten 5 Taten (`GovernorDeed`), neueste zuerst |
| `task` (JSON, nullable) | T-349: seine Aufgabe (`GovernorTask`), höchstens eine |

| Command | Effekt |
|---------|--------|
| `StartCrewTrainingCommand(playerId, GOVERNOR)` | bildet ihn aus ([crew.md](crew.md#training)) |
| `AssignGovernorCommand(playerId, crewId, planetId)` | legt das Amt an. `GovernorPostRefusedException` mit `GovernorPostRefusal`: `NOT_A_GOVERNOR`, `HOME_PLANET`, `PLANET_TAKEN` |
| `RecallGovernorCommand(playerId, crewId)` | löscht das Amt, die Person ist frei. Begonnene Bauten und Routen laufen weiter. `NOT_IN_OFFICE`, wenn er keines hat |
| `SetGovernorTaskCommand(playerId, crewId, targetId, resource, perDay)` | T-349: legt die Aufgabe an oder ändert sie. `GovernorTaskRefusedException` mit `GovernorTaskRefusal`: `SAME_PLANET`, `INVALID_AMOUNT` (4 bis 1.000.000), `NOT_PRODUCIBLE` (Trümmer) |
| `ClearGovernorTaskCommand(playerId, crewId)` | T-349: löscht sie, ohne Aufgabe ohne Wirkung |

Fremde Planeten und Personen: `PlanetNotFoundException`, `CrewNotFoundException`. Nicht frei: `CrewNotIdleException`.

## Ein Tick

`WorldTickService` ruft `GovernorStewardService::runTickForPlayer($player, $at)` als letzten Schritt je Spieler, nach Produktion und Verbrauch.

1. Eigene Routen prüfen ([unten](#eigene-routen)).
2. Für jedes Amt einen Plan rechnen (`GovernorPlanner`). Läuft sein Bau noch oder wartet ein Auftrag in der [Bau-Queue](buildings.md#bau-queue-t-365), ist der Plan leer: höchstens ein Vorhaben gleichzeitig.
3. Je Amt eine Handlung, die erste mögliche: Vorhaben fürs Überleben, Route seiner Aufgabe anlegen, anderes Vorhaben, Route für Überschuss (`GovernorExportPlanner`).

IDs neuer Gebäude und Flotten sind `uuid5` aus Amt und Tick-Zeit, die Rechnung nutzt nur die Tick-Zeit: Ein langer Sprung ergibt denselben Stand wie viele kurze.
Ein unerwarteter Fehler steht im Log und hält nur dieses Amt auf. Hat er den `EntityManager` geschlossen, rollt der Tick zurück.

## Was er baut

`GovernorNeed` in dieser Reihenfolge. Er nimmt das erste Vorhaben, das er bezahlen darf. Angefangene Bauten, auch die des Spielers, zählen
als fertig, wenn sie binnen 96 Ticks fertig werden.

| Not | Wann | Vorhaben |
|-----|------|----------|
| `POWER` Strom | Strombilanz negativ oder kein Strom | Hub |
| `SUPPLY` Versorgung | ein [Versorger](population.md) reicht unter 96 Ticks (`SupplyForecastService`), der knappste zuerst | Gebäude dafür |
| `TASK` Aufgabe | T-349: die Erzeugung reicht nicht für die Tagesmenge | [siehe unten](#aufgabe-liefern-t-349) |
| `HOUSING` Wohnraum | Einwohner ab 95 % der Grenze und unter 30 frei, oder ein Depot bzw. eine Mine braucht mehr Strom | Hub, vorher Versorger, bis sie 100 Einwohner mehr tragen |
| `STORAGE` Lager | die Förderung von etwas, das hier entsteht, steht wegen vollem Lager. Nicht bei einer Grenze, die der Spieler gesetzt hat | Depot dieser Lagerart, höchstens 3 Stufen je Art |
| `MINING` Förderung | Vorkommen reicht mindestens 96 Ticks | je Vorkommen eine Mine, Eisenerz zuerst. Danach Ausbau, solange der Bestand unter der halben Grenze liegt |

Er reiht nie in die Bauschlange ein. Er beginnt einen Bau nur, wenn kein Auftrag wartet und ein Bauplatz frei ist (T-365).

**Neubau oder Ausbau:** Neubau, solange danach 3 Bauplätze frei bleiben, sonst Ausbau der niedrigsten Stufe. Bei Strom und Versorgung nimmt er notfalls auch die letzten Plätze.

**Ausgaben:**

- Je Bau höchstens die Hälfte jedes Bestands: der Bestand muss das Doppelte der Kosten erreichen.
- Ausnahme: Hat die Kolonie kein Gebäude, das Strom erzeugt (auch keins im Bau), darf der erste Hub den ganzen Bestand kosten (`GovernorPlanner::shareOf()`). Eine Gründung
  bringt genau die 25 Kohle mit, die er kostet.
- Ausnahme (T-349): Für seine Aufgabe darf er den ganzen Bestand ausgeben, der nicht für Versorger zurückliegt.
- Fehlt es dafür an Rohstoffen oder Einwohnern, bleibt das Doppelte der Kosten für das wichtigere Vorhaben liegen. Weniger Wichtiges darf
  nur ausgeben, was darüber liegt. Ausnahme: die Mine für genau diesen Rohstoff.
- Fördert auf der Kolonie nichts Eisenerz, ist es endlich. Dann bleibt vor Wohnraum, Depots und Minen so viel liegen, wie die Versorger bis zur
  Einwohnergrenze noch kosten.
- Neben Depots und Minen bleiben 20 Einwohner frei, für den nächsten Versorger. Sie sterben bei Hunger zuerst. Solange mehr [Stellen offen](population.md#offene-stellen-nach-hunger-t-345) als Einwohner da sind, baut er Strom und Versorger trotzdem, alles andere ist mit `NO_WORKERS` blockiert (T-345).

Auf einer [Industriewelt](buildings.md#industriekomplex-t-340) baut er keine Minen.

## Schüttgut (T-357)

Er verteilt keine Anteile und wirft nichts ab. Hat der Spieler die Anteile selbst gesetzt, gilt ein kleiner Anteil als Absicht: Für diesen
Stoff baut er erst dann ein Depot, wenn das ganze Schüttgutlager zu 90 % voll ist (`GovernorPlanner::isIntended()`), bei 0 % nie.
Lieferziele misst er an `Planet::getDeliverableQuantity()`: Was am Ziel keinen Anteil hat, liefert er nicht.

## Was ihn aufhält

`GovernorBlocker(need, reason, project, resource, required, limit, cause)`, deutsch über `RefusalText::forGovernor()`:

| `GovernorBlockerReason` | Bedeutung |
|-------|-----------|
| `SAVING` | Bestand unter dem Doppelten der Kosten, beim ersten Hub unter den Kosten |
| `STORAGE_TOO_SMALL` | das Doppelte passt nie ins Lager oder unter die Grenze |
| `RESERVED` | der Bestand gehört einem wichtigeren Vorhaben |
| `NO_WORKERS` | zu wenige freie Einwohner |
| `NO_TRANSPORTER` | Überschuss und Abnehmer, aber kein freier Transporter |
| `NO_DEPOSIT` | T-349: kein Vorkommen, das noch 96 Ticks reicht, und kein Rezept |
| `MISSING_INPUT` | T-349: eine Zutat fehlt und entsteht hier nicht |
| `NO_SPACEPORT` | T-349: die Ware landet am Ziel nur mit Raumhafen |
| `ROUTE_ENDED` | T-349: der Spieler hat die Route dieser Aufgabe mit diesem Schiff beendet |
| `TARGET_LOST` | T-349: das Ziel gehört dem Spieler nicht mehr |
| `SOURCE_LOW` | T-349: gestern kam etwas an, aber zu wenig, und über dem Mindestbestand liegt weniger als eine Schiffsladung |
| `TARGET_FULL` | T-349: ebenso, am Ziel ist weniger Platz als für eine Schiffsladung oder die Tagesmenge |
| `REST_TOO_SMALL` | T-349: ebenso, es fehlte weniger als 10 % des Laderaums, dafür allein startet die Route nicht am selben Tag |
| `SHIP_TOO_SLOW` | T-349: ebenso, aber hier liegt genug und dort ist Platz: ein größeres Schiff hülfe |
| `REFUSED` | die Spielaktion lehnt ab, `cause` ist ihre Exception |

## Überschuss

Nur wenn nichts zu bauen ist. Überschuss ist ein Bestand ab 90 % seiner Lagergrenze, der hier nachkommt (Mine mit Vorkommen, Verarbeitung, oder Versorger über dem Bedarf bei voller Kolonie)
und auf den er nicht selbst spart. Beim Schüttgut ist die Grenze der [Anteil](buildings.md#schüttgut-aufteilen-t-357). Die Ware seiner Aufgabe ist nie Überschuss. Das Eisenerz einer Gründung zählt also nicht.

- **Ziel:** ein eigener Planet, dem die Ware fehlt und den keine offene Route damit beliefert, auch keine pausierte. Es fehlen: Versorger unter 96 Ticks,
  Zutaten der Verarbeitung für unter 96 Ticks (mit Forschung und Industriekomplex gerechnet, T-349), und worauf der Gouverneur dort spart. Versorger bekommt ein Planet mit Gouverneur nur, wenn dieser
  Strom oder Versorger selbst nicht bauen kann. Der dringendste Planet zuerst, bis zu 3 Waren.
- **Schiff:** ein fertiger, leerer Transporter ohne Flotte und Route, der hier liegt, das Ziel erreicht und dessen Tank der Bestand deckt.
  Die Prüfung rechnet Hin- und Rückflug wie beim Anlegen einer Route (`RoundTripPlanner`, `ShipTankService::assertRoundTripStocked()`, T-358), siehe [trade.md](trade.md#anlegen-reichweite-prüfen-t-358).
- **Mengen:** Mindestbestand und Zielmenge sind 75 % der jeweiligen Lagergrenze, bei Versorgern am Ziel höchstens 2 Spieltage, an der Quelle mindestens einer.
- **Tank:** Fehlt nur ein Vorrat, den die Kolonie nicht erzeugt (Sauerstoff auf Welten mit Atemluft), baut er erst einen Versorger dafür (`GovernorNeed::EXPORT`).

### Eigene Routen

Die ID einer Route ist `uuid5` aus Amt, Schiff und Ziel (`GovernorExportPlanner::routeId()`). Sie startet nach derselben [Regel](trade.md#startregel-t-353) wie jede andere. An der ID erkennt er sie wieder:

- Beendet der Spieler sie, legt er sie in dieser Amtszeit mit diesem Schiff nicht wieder an.
- Wird an der Quelle ein Versorger knapp, pausiert er sie am Start (`TradeRoutePauseReason::GOVERNOR`), denn der Tank zehrt am selben Vorrat. Reicht er wieder, fährt sie weiter.
- Pausen des Spielers fasst er nicht an, auch wenn er die Route vorher selbst angehalten hatte (T-354, [trade.md](trade.md#pausengründe-t-290)). Nach der Abberufung setzt niemand eine von ihm pausierte Route fort, das macht der Spieler auf der Seite Handel.

## Aufgabe: Liefern (T-349)

`GovernorTask(id, resource, targetPlanetId, perDay)`: so viel soll je Spieltag am Ziel **ankommen**. Ein Spieltag sind 96 Ticks ab Mitternacht UTC.
Es gibt nur diese Art. Eine unerfüllbare Aufgabe wird angenommen: er tut, was geht, und die Karte nennt den Grund.

**Erzeugen:** `GovernorTaskSupplyService::check()` vergleicht die Erzeugung bei vollem Strom und voller Belegschaft mit der Tagesmenge plus 10 %,
dem Verlust bei der Landung ohne Raumhafen und dem eigenen Verbrauch (Einwohner bis zur Grenze, andere Raffinerien). Reicht sie nicht, folgt er dem Rezept bis zu den Vorkommen.
Eine Raffinerie baut er nur aus, wenn ihre Zutaten reichen, die erste Stufe immer.

`GovernorPlanner::taskWishes()` stellt davor, was das Vorhaben braucht: Strom und Einwohner (`growth()`), die Mine für sein Baumaterial, zuerst Eisenerz.
Ist einer der drei Tankvorräte unter 200 oder unter dem Bedarf einer Fahrt, und bleiben davon je Tag weniger als 400 oder als der Bedarf aller Fahrten eines Tages übrig, kommt dessen
Versorger zuerst, auch Sauerstoff auf Welten mit Atemluft. Den Bedarf schätzt `GovernorTaskPlanner::fuel()` mit dem direkten Hin- und Rückflug (T-358), die Routensuche wäre für jeden Tick zu teuer.
Ist die Ware selbst Tankvorrat, zählt er zur Menge, die entstehen soll.

**Verschicken:** Eine [Route mit Tagesmenge](trade.md#routen-mit-tagesmenge-t-349), nie mehr als eine. `GovernorTaskPlanner::findShip()` nimmt den freien Transporter mit
dem größten Laderaum, der das Ziel samt Rückflugvorrat erreicht (`RoundTripPlanner`). Ware der Aufgabe (bis zur Tagesmenge) und übriger Flugvorrat dürfen an Bord sein. Mindestbestand (`GovernorPlanner::deliveryReserve()`, jeden Tick ohne laufenden Bau neu gesetzt):

- was für Versorger und für die Vorhaben der Aufgabe zurückliegt, nicht aber für Wohnraum, Depots und andere Minen
- bei Versorgern der Verbrauch von 96 Ticks. Deckt die Erzeugung ihn, höchstens die halbe Lagergrenze, sonst bliebe bei kleinem Lager nie etwas übrig
- von Material, das hier nicht gefördert wird, das für einen Hub und eine Eisenmine

**Route und Aufgabe:** Die ID der Route ist `uuid5` aus Amt, Aufgabe und Schiff. Wiedererkannt wird sie an Quelle, Ziel, Ware und Tagesmenge, deshalb übernimmt ein
Nachfolger mit derselben Aufgabe sie samt Zähler.

| Änderung | Wirkung |
|----------|---------|
| nur die Menge | Aufgabe und Route bleiben. Eine kleinere Menge hält nicht auf, was schon unterwegs ist: die Ladung kommt noch an |
| Ware oder Ziel | neue Aufgabe, die alte Route läuft aus |
| löschen | die Route läuft aus: das Schiff fliegt nach Hause und ist frei, auch von einem vollen Ziel. Hat der Spieler die Route pausiert, bleibt sie [pausiert](trade.md#routen-mit-tagesmenge-t-349) |
| Spieler beendet die Route | mit diesem Schiff legt er sie für diese Aufgabe nicht wieder an (`ROUTE_ENDED`) |
| Abberufung | die Aufgabe ist weg, die Route fährt weiter wie jede andere |
| Versorger an der Quelle knapp | Route pausiert wie [oben](#eigene-routen) |

**Anzeige:** `GovernorTaskStatus`, gerechnet beim Laden der Karte. Erreicht heißt: heute oder gestern kam an, was von der Menge ankommen kann (ohne Raumhafen
nur Vielfache von 4). Ist die Menge heute da, stehen keine Gründe. Kein Ziel, kein Schiff, kein Raumhafen und eine pausierte Route stehen sonst immer da, die übrigen Gründe
nur, wenn es gestern zu wenig war: Gründe des Plans (`GovernorPlan::$taskBlockers`), Wartegrund der Route, zuletzt, wenn das Schiff unterwegs ist, `REST_TOO_SMALL`, `TARGET_FULL`, `SOURCE_LOW` oder `SHIP_TOO_SLOW`.

**Laufzeit:** Die Aufgabe rechnet den Flug nur direkt (`GovernorTaskPlanner::fuel()`, `RoundTripPlanner` nur beim Anlegen und Abfliegen). Eine volle Routensuche je Tick wäre zu teuer; keine Zahlen auf dieser Seite, sie veralten.

## Im Web

[Kader](demo.md#web-kader-und-gouverneure-t-348) und Karte des Planeten. `GovernorOverviewService` rechnet die Hinweise beim Laden der Seite mit demselben Planer, sie sind nie gespeichert.
Gezeigt werden höchstens 3 Hinweise zum Bauen und einer zum Überschuss.

## Grenzen

- Ohne Eisenerz und ohne Lieferung schrumpft eine Kolonie auf das, was die Versorger aus der Mitgift tragen, und bleibt dort ([Zahlen](../playthroughs/2026-12-27-4-gouverneure.md)).

## Files

- `src/Governor/Model/GovernorPost.php`, `src/Governor/Repository/GovernorPostRepository.php`
- `src/Governor/Service/{GovernorPostService,GovernorStewardService,GovernorPlanner,GovernorExportPlanner,LocalProduction,GovernorTaskService,GovernorTaskPlanner,GovernorTaskSupplyService}.php`
- `src/Governor/Command/{Assign,Recall}GovernorCommand(+Handler).php`, `{Set,Clear}GovernorTaskCommand(+Handler).php`
- `src/Governor/ValueObject/*.php`, `src/Governor/Exception/{GovernorPostRefusedException,GovernorTaskRefusedException}.php`
- `src/GameState/Service/GovernorOverviewService.php`, `src/Controller/GovernorController.php`
- Migration `Version20261227000007`, `Version20261229000002` (`task`, dazu `trade_routes.daily`)

## Geplant

Effizienz und Revolte (T-254).
