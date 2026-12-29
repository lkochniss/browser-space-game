---
title: "Gouverneure"
date: 2026-12-27
description: "Ist-Stand: Gouverneure halten eine Kolonie im Welt-Tick am Leben (T-348)"
---

# Gouverneure (T-348)

Ein Gouverneur ist eine Person aus dem [Kader](crew.md) (`CrewType::GOVERNOR`), die der Spieler einer Kolonie zuweist. Er baut dort
im [Welt-Tick](tick.md#welt-ticks-t-209), was fehlt, und schickt Überschuss auf eigene Planeten mit Mangel. Alle sind gleich gut.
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

| Command | Effekt |
|---------|--------|
| `StartCrewTrainingCommand(playerId, GOVERNOR)` | bildet ihn aus ([crew.md](crew.md#training)) |
| `AssignGovernorCommand(playerId, crewId, planetId)` | legt das Amt an. `GovernorPostRefusedException` mit `GovernorPostRefusal`: `NOT_A_GOVERNOR`, `HOME_PLANET`, `PLANET_TAKEN` |
| `RecallGovernorCommand(playerId, crewId)` | löscht das Amt, die Person ist frei. Begonnene Bauten und Routen laufen weiter. `NOT_IN_OFFICE`, wenn er keines hat |

Fremde Planeten und Personen: `PlanetNotFoundException`, `CrewNotFoundException`. Nicht frei: `CrewNotIdleException`.

## Ein Tick

`WorldTickService` ruft `GovernorStewardService::runTickForPlayer($player, $at)` als letzten Schritt je Spieler, nach Produktion und Verbrauch.

1. Eigene Routen prüfen ([unten](#eigene-routen)).
2. Für jedes Amt einen Plan rechnen (`GovernorPlanner`). Läuft sein Bau noch, ist der Plan leer: höchstens ein Vorhaben gleichzeitig.
3. Je Amt eine Handlung: Vorhaben beauftragen, sonst eine Route suchen (`GovernorExportPlanner`).

IDs neuer Gebäude und Flotten sind `uuid5` aus Amt und Tick-Zeit, die Rechnung nutzt nur die Tick-Zeit: Ein langer Sprung ergibt denselben Stand wie viele kurze.
Ein unerwarteter Fehler steht im Log und hält nur dieses Amt auf. Hat er den `EntityManager` geschlossen, rollt der Tick zurück.

## Was er baut

`GovernorNeed` in dieser Reihenfolge. Er nimmt das erste Vorhaben, das er bezahlen darf. Angefangene Bauten, auch die des Spielers, zählen
als fertig, wenn sie binnen 96 Ticks fertig werden.

| Not | Wann | Vorhaben |
|-----|------|----------|
| `POWER` Strom | Strombilanz negativ oder kein Strom | Hub |
| `SUPPLY` Versorgung | ein [Versorger](population.md) reicht unter 96 Ticks (`SupplyForecastService`), der knappste zuerst | Gebäude dafür |
| `HOUSING` Wohnraum | Einwohner ab 95 % der Grenze und unter 30 frei, oder ein Depot bzw. eine Mine braucht mehr Strom | Hub, vorher Versorger, bis sie 100 Einwohner mehr tragen |
| `STORAGE` Lager | die Förderung von etwas, das hier entsteht, steht wegen vollem Lager. Nicht bei einer Grenze, die der Spieler gesetzt hat | Depot dieser Lagerart, höchstens 3 Stufen je Art |
| `MINING` Förderung | Vorkommen reicht mindestens 96 Ticks | je Vorkommen eine Mine, Eisenerz zuerst. Danach Ausbau, solange der Bestand unter der halben Grenze liegt |

**Neubau oder Ausbau:** Neubau, solange danach 3 Bauplätze frei bleiben, sonst Ausbau der niedrigsten Stufe. Bei Strom und Versorgung nimmt er notfalls auch die letzten Plätze.

**Ausgaben:**

- Je Bau höchstens die Hälfte jedes Bestands: der Bestand muss das Doppelte der Kosten erreichen.
- Ausnahme: Hat die Kolonie kein Gebäude, das Strom erzeugt (auch keins im Bau), darf der erste Hub den ganzen Bestand kosten (`GovernorPlanner::shareOf()`). Eine Gründung
  bringt genau die 25 Kohle mit, die er kostet.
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
| `REFUSED` | die Spielaktion lehnt ab, `cause` ist ihre Exception |

## Überschuss

Nur wenn nichts zu bauen ist. Überschuss ist ein Bestand ab 90 % seiner Lagergrenze, der hier nachkommt (Mine mit Vorkommen, Verarbeitung, oder Versorger über dem Bedarf bei voller Kolonie)
und auf den er nicht selbst spart. Beim Schüttgut ist die Grenze der [Anteil](buildings.md#schüttgut-aufteilen-t-357). Das Eisenerz einer Gründung zählt also nicht.

- **Ziel:** ein eigener Planet, dem die Ware fehlt und den keine offene Route damit beliefert, auch keine pausierte. Es fehlen: Versorger unter 96 Ticks,
  Zutaten der Verarbeitung für unter 96 Ticks, und worauf der Gouverneur dort spart. Versorger bekommt ein Planet mit Gouverneur nur, wenn dieser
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

## Im Web

[Kader](demo.md#web-kader-und-gouverneure-t-348) und Karte des Planeten. `GovernorOverviewService` rechnet die Hinweise beim Laden der Seite mit demselben Planer, sie sind nie gespeichert.
Gezeigt werden höchstens 3 Hinweise zum Bauen und einer zum Überschuss.

## Grenzen

- Ohne Eisenerz und ohne Lieferung schrumpft eine Kolonie auf das, was die Versorger aus der Mitgift tragen, und bleibt dort ([Zahlen](../playthroughs/2026-12-27-4-gouverneure.md)).

## Files

- `src/Governor/Model/GovernorPost.php`, `src/Governor/Repository/GovernorPostRepository.php`
- `src/Governor/Service/{GovernorPostService,GovernorStewardService,GovernorPlanner,GovernorExportPlanner,LocalProduction}.php`
- `src/Governor/Command/{Assign,Recall}GovernorCommand(+Handler).php`
- `src/Governor/ValueObject/*.php`, `src/Governor/Exception/GovernorPostRefusedException.php`
- `src/GameState/Service/GovernorOverviewService.php`, `src/Controller/GovernorController.php`
- Migration `Version20261227000007`

## Geplant

Aufgaben (T-349), Effizienz und Revolte (T-254).
