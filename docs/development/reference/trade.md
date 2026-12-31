---
title: "Trade"
date: 2026-12-31
description: "Ist-Stand: Trade"
---

# Trade

T-110 Foundation Auto-Transport zwischen eigenen Planeten via TradeRoutes.
Cross-Player-Trade (Auction-House) = T-111, kein Scope hier.

Stand (T-290): Routen laufen in jedem [Welt-Tick](tick.md#welt-ticks-t-209) und nur dort. Angelegt und
verwaltet werden sie auf der Web-Seite [Handel](demo.md#web-handel-t-341) (T-341), die Konsole kennt sie nicht.

## TradeRoute-Entity

`App\Trade\Model\TradeRoute` — bindet ein Schiff dauerhaft an eine Loop
zwischen zwei eigenen Planeten.

| Feld | Wirkung |
|------|---------|
| `owner: Player` | Player (intra-player) |
| `sourcePlanet`, `targetPlanet: Planet` | Endpunkte |
| `boundShip: Ship` | gebundenes Schiff (1:1) |
| `outboundGoods`, `returnGoods` (JSON) | T-341: je Richtung bis zu 3 `RouteGood` (Ware, Zielmenge, Mindestbestand). Rückfracht darf leer sein. Eine Einzelfahrt hat genau eine Ware mit fester Menge |
| `status: TradeRouteStatus` | ACTIVE / SINGLE_TRIP / PAUSED / CANCELLED |
| `currentLeg: TradeRouteLeg` | AT_SOURCE / GOING_TO_TARGET / AT_TARGET / GOING_TO_SOURCE |
| `lastTripAt`, `tripCounter` | History. Jede Lieferung am Ziel und jede Rückkehr zählt einmal, eine volle Runde also 2 |
| `lastDepartureAt` (Spalte `last_departure_at`) | T-353: Letzter Abflug von der Quelle, NULL ohne einen (auch bei Routen von vorher). `startOutbound()` setzt ihn |
| `pauseReason` (Spalte `pause_reason`) | T-290: `TradeRoutePauseReason`, warum die Route pausiert. NULL, solange sie läuft, und bei Pausen von vorher |
| `outboundDelivered` (Spalte `outbound_delivered`) | T-290: Die Hinfracht dieser Runde ist abgeladen und gezählt. Verhindert, dass Warten am Ziel weiterzählt. Wird beim Abflug vom Ziel gelöscht (`startReturn()`) |
| `singleTrip` (Spalte `single_trip`) | T-240: Art der Route. Bleibt beim Pausieren erhalten, `resume()` stellt daraus `SINGLE_TRIP` oder `ACTIVE` wieder her |
| `resendFleet` (Spalte `resend_fleet`) | T-312: Route fortgesetzt, die Flotte muss noch zum Ziel der laufenden Etappe. Wird gelöscht, sobald die Flotte dort ist |
| `daily` (JSON, nullable) | T-349: nur bei [Routen mit Tagesmenge](#routen-mit-tagesmenge-t-349): `day`, `landed`, `before`, was am letzten Liefertag und am Tag davor ankam; `aboard` ist die beim Abflug geplante Menge, mehr wird am Ziel nicht entladen |

## Trip-Modi

| Modus | Verhalten |
|-------|-----------|
| `ACTIVE` (Fixed-Route) | source→target→source-Loop bis Cancel. Füllt das Ziel auf ([Füllen](#was-eine-route-lädt-t-341)), Rückfracht optional |
| `SINGLE_TRIP` | One-Way source→target. Ship bleibt am Target. Route auto-cancels nach Outbound-Delivery |
| `PAUSED` | Processor skipped. Ship parkt an aktuellem Planeten oder bleibt in Transit (kein Halt mitten im Flug) |
| `CANCELLED` | Terminal. Ship aus Fleet entfernt + Solo-Fleet gelöscht, aber nur, wenn die Flotte an einem eigenen Planeten liegt (T-335). Sonst bleibt das Schiff in seiner Flotte |

## State-Machine (TradeRouteProcessor)

`TradeRouteProcessor::runTick($now)` ist ein globaler Tick-Service. `WorldTickService` ruft ihn in jedem Tick nach Ankünften,
Bergung und fälligem Bauabschluss, vor Produktion und Verbrauch: was eine Route abliefert, zählt schon in diesem Tick.
Pro Tick + Route: Loop bis State stabil (max 5 Iterations/Route). Reihenfolge der Routen: nach ID.

- **Tick-Zeit:** `$now` geht bis in `MoveFleetCommandService` (`planFlight`, `launch`) durch. Beim Nachholen steht die Uhr
  schon am Ende des Sprungs. Darum ergibt ein Sprung über N Ticks denselben Stand wie N einzelne.
- **Fehler:** Eine Exception pausiert nur ihre Route, die übrigen und der Tick laufen weiter. Unerwartete stehen im Log. Ausnahme: Hat
  ein Datenbankfehler den `EntityManager` geschlossen, wird sie weitergeworfen und der Tick zurückgerollt.

```
AT_SOURCE        → 10 % Laderaum oder Tagesflug fällig? sonst warten (T-353)
                   load outbound + MoveFleet → GOING_TO_TARGET
GOING_TO_TARGET  → wait for Fleet.DOCKED at target
AT_TARGET        → unload outbound (nur, wenn die Flotte am eigenen Ziel liegt, T-335)
                   Fracht noch an Bord → bleibt in AT_TARGET (T-240)
                   alles abgeladen → recordOutboundDelivery (einmal je Lieferung, T-290)
                   Single-Trip → CANCEL
                   Rückfracht laden, was da ist, sonst leer → Move → GOING_TO_SOURCE (T-341)
GOING_TO_SOURCE  → wait for Fleet.DOCKED at source
                   unload return (if any) → AT_SOURCE → loop
```

Loop-Mode: Wenn `AT_TARGET` → unload → load return → Move, dann ist
`GOING_TO_SOURCE` der neue Stand. Im selben Tick kann der Processor diese
Transitions chainen wenn alle Bedingungen erfüllt sind.

Graceful stops (kein State-Change, kein Throw):

- Weniger als 10 % ladbar und noch kein Tag vorbei, oder nichts ladbar (T-353) → Route bleibt in AT_SOURCE, ohne zu laden
- Tank und Bestand decken den Flug nicht (T-287) → Route wartet in AT_SOURCE bzw. AT_TARGET, ohne zu laden. Ist die
  Fracht Wasser, Nahrung oder Sauerstoff, geht der [Bedarf](ships.md#tank-und-reichweite-t-287) des Tanks vor
- Kein Weg, dessen Zwischenstopps das Schiff versorgen (T-379) → ebenso warten, Grund `SUPPLIES`, keine Pause, siehe [Tankstopps](#tankstopps-t-379)
- Target-Volume voll (T-240) → abgeladen wird, was passt, der Rest bleibt an Bord. Die Route wartet in AT_TARGET, die Flotte liegt
  am Ziel, und lädt in jedem Tick nach, sobald Platz ist. Erst wenn die Hinfracht ganz abgeladen ist, zählt der Trip, die Route fährt
  zurück bzw. die Einzelfahrt endet. Ohne Raumhafen geht eine Teilmenge nur in ganzen Fünfern ab (`CargoLanding::wholeLots()`,
  4 kommen an): häppchenweises Nachladen verliert so nicht mehr als die 20 % aus T-331. Gilt nur für das Ziel: passt die Rückfracht an der Quelle nicht, läuft die Route weiter
  und der Rest bleibt an Bord. Ausnahme (T-341): Wird am Ziel ein anderer Versorger der Route knapp, von dem die nächste Fahrt etwas brächte, fährt sie
  mit dem Rest zurück und holt ihn (`TradeRouteLoadPlanner::isTargetShort()`), was zu viel ist, lädt sie dort ab. Solange die Route an der Quelle liegt, versucht sie jeden Tick, ihn abzuladen (T-290)
- Laden füllt bis zur geplanten Menge auf, was schon an Bord ist, zählt mit (T-290): Reste wachsen nicht von Fahrt zu Fahrt
- Raumhafen (T-331): Das Ziel nimmt die Fracht nicht an (kein Raumhafen, Rohstoff landet nicht), Route wartet am Start, ohne zu laden
- Rückfracht, die die Quelle nicht annimmt → wird am Ziel nicht geladen, das Schiff fliegt leer zurück und die Fracht bleibt dort liegen
- Raumhafen verschwindet erst während der Fahrt → am Ziel bzw. bei der Rückkehr wird nichts entladen, die Route wartet, die Fracht bleibt an Bord
- Flotte kommt nicht mehr an, weil ihr Flug abgebrochen oder ein Zwischenstopp verloren wurde (T-307: Flotte DOCKED ohne
  `routeDestination`) → `PAUSED` (`TradeRoute::pause()`), kein Throw. Wieder aufgenommen wird nur durch `ResumeRouteCommand`
- Fortgesetzt, aber die Flotte liegt abseits der Etappe (T-312, `resend_fleet`) → kein Laden, kein Pausieren. Sobald die Flotte
  liegt und der Vorrat für den Flug reicht, schickt der Processor sie zum Ziel der Etappe. Reicht der Vorrat nicht, wartet die Route
  (`waitingCause()` nennt den Grund)
- Quelle gehört dem Spieler nicht mehr (T-290) → kein Laden, `PAUSED` mit `PLANET_LOST`
- Flotte liegt nicht am Ziel, obwohl die Route dort wartet (T-335: der Spieler hat sie woanders hingeschickt) → kein Entladen. Im Flug
  bleibt die Route in AT_TARGET, liegt die Flotte woanders ohne Route, `PAUSED`

## Was eine Route lädt (T-341)

`TradeRouteLoadPlanner::plan()` rechnet je Richtung die Mengen beim Abflug aus (`RouteLoad`), ohne etwas zu ändern. Je Ware das Kleinste aus:

- Zielmenge minus Bestand am Ziel. Was andere Routen gerade bringen, zählt nicht mit
- freier Lagerplatz am Ziel, Waren derselben Lagerart teilen ihn sich
- Bestand an der Quelle minus Mindestbestand minus [Tankbedarf](ships.md#tank-und-reichweite-t-287). Der Tank geht vor und darf den
  Mindestbestand unterschreiten

Passt nicht alles in den Laderaum: zuerst Wasser, Nahrung und Sauerstoff, dann Listenreihenfolge. Reicht er nicht einmal für die Versorger,
teilen sie ihn im Verhältnis ihrer Mengen. Ohne Raumhafen am Ziel gehen nur ganze Fünfer mit (`CargoLanding::wholeLots()`).

Fracht der Route, die an der Quelle nicht von Bord kann (Lager voll, kein Raumhafen) und am Ziel nicht gebraucht wird, belegt den Laderaum
(`RouteLoad::$stuck`). Geladen wird nur in den Rest. Bleibt nichts Nützliches, startet die Route nicht und nennt `HOLD_FULL`.

### Startregel (T-353)

Eine Regel für alle Routen, auch die der [Gouverneure](governor.md#eigene-routen) (`isWorthTheTrip()`). Eins davon genügt:

- die Hin- oder die Rückfracht füllt mindestens 10 % des Laderaums (`MIN_LOAD`, gerechnet in m³)
- der letzte Abflug ist mindestens `TradeRoute::DAILY_TRIP_TICKS` = 96 Ticks her, oder es gab noch keinen (`isDailyTripDue()`), und in einer
  der beiden Richtungen ist mindestens 1 Stück ladbar (ohne Raumhafen am Ziel ein Los von 5). Dann fliegt alles mit, was ladbar ist

Ist nichts ladbar, fliegt sie nicht. Eine Sonderregel für knappe Versorger oder kleine Zielmengen gibt es nicht mehr: gelegentliche fast leere
Flüge sind gewollt, Kleinstflüge in jedem Tick nicht. Gezählt wird jeder Abflug von der Quelle, auch der mit mehr als 10 %. Eine neue Route fliegt
sofort, sobald etwas ladbar ist. Pausen gehen vor, der Tagesflug wird mit dem ersten Tick nach dem Fortsetzen nachgeholt.

Bleibt ohne Raumhafen am Ziel von einem kleinen freien Laderaum nach dem Teilen je Ware weniger als ein Los, fährt die erste Ware allein,
von der ein Los hineinpasst (`firstWholeLot()`). Sonst stünde die Route trotz ladbarer Ware für immer.

**Mindestbestand:** Ohne Angabe der Bedarf der Einwohner für 96 Ticks am Ladeort (Wasser, Nahrung, ohne Atemluft auch Sauerstoff,
T-338), sonst 0. Er wird beim Anlegen festgeschrieben und wächst nicht mit der Bevölkerung. Routen von vor T-338 behalten für
Sauerstoff 0: Holen sie ihn von einer Welt ohne Atemluft, muss man sie neu anlegen.
T-359: Die Vorgabe ist höchstens die halbe Lagergrenze der Quelle (abgerundet, `TradeRouteLoadPlanner::defaultReserve()`); eine eigene Angabe bleibt, auch 0.

### Rückflugvorrat (T-358)

Die Quelle gibt den Vorrat für Hin- und Rückflug mit. Am Ziel wird nichts getankt und nichts entnommen. Was Tank und Laderaum für den
Rückflug brauchen, bleibt bis zum Abflug vom Ziel an Bord (`Fleet::getReturnSupplies()`, `RouteSupplies`). Was nicht in den Tank passt,
belegt Laderaum. Je Rohstoff wird in ganzen m³ gerechnet, aufgerundet plus 1 m³ Luft.

Die Planung liegt in `RoundTripPlanner::plan()` (nur lesend, ohne Fracht an Bord, `RoundTrip`). Die letzte Etappe zum Ziel und die erste
zurück müssen zusammen in Tank und Laderaum passen. An Zwischenstopps wird wie bei jedem Flug getankt. Passt der Vorrat für die Rückfahrt
nicht neben die Ware, oder fehlt einem Stopp hin oder zurück etwas (T-379), sucht die Planung einen anderen, langsameren Weg über eigene
Planeten (`detour()`). Gibt es keinen, wirft sie `StopoverSuppliesMissingException`, wenn nur ein Stopp ohne Vorrat im Weg ist, sonst
`FlightOutOfRangeException`.

### Tankstopps (T-379)

Eine Route tankt nur an Stopps, die jeden Vorrat, der dem Schiff dort fehlt, **haben oder herstellen**. Einzelne Flüge von Hand warten wie bisher.

| Regel | Verhalten |
|-------|-----------|
| Haben | Bestand des Stopps |
| Herstellen | Ertrag je Tick größer als der Verbrauch der Einwohner dort. Dann zählt bis zu Lagergrenze minus ein Tick Verbrauch (`StopoverSupplyService::available()`) |
| Zählt nicht | Waren an Bord und Lieferungen anderer Routen |
| Abflugort | Fehlt nur dort Vorrat, gilt der Weg trotzdem, die Route wartet am Start (`RoundTripPlanner::assertStopsCovered()`) |
| Wahl | Die schnellste Route, wenn ihre Stopps reichen, sonst die schnellste versorgte (`FlightRouter::tradeRoute()`, `tradeShortage()`) |
| Kein Weg | Anlegen wird abgelehnt, eine laufende Route wartet. Die Meldung nennt den ersten unversorgten Stopp der schnellsten Route und was fehlt |
| Am Stopp | Das Schiff plant an jedem Stopp neu nach derselben Regel (`FleetRouteService::nextRoute()`). Gibt es keinen versorgten Weg mehr, plant es wie jede Flotte und wartet dort, bis hin zum [Notheimflug](fleets.md#notheimflug-t-358) |

### Planung je Abflug

`TradeRouteDepartures::prepare()` und `check()` nehmen je Abflug eine Art (`RouteDeparture`):

| Art | Wann | Vorrat |
|-----|------|--------|
| `ROUND_TRIP` | Abflug von der Quelle, Route mit Ziel | Hin- und Rückflug (`RoundTripPlanner`), Rückflugvorrat wird an die Flotte gegeben |
| `ONE_WAY` | Einzelfahrt, oder nachgeschickte Flotte, die nicht am Ziel liegt | wie ein Flug von Hand, Heimweg-Regel gilt, Stopps nach [Tankstopps](#tankstopps-t-379) |
| `WAY_BACK` | Abflug vom Ziel zur Quelle, und nachgeschickte Flotte, die am Ziel liegt | nur, was an Bord ist (`RouteSupplies::$aboard`). Der Kolonie wird nichts genommen |

Eine Einzelfahrt endet nach der Lieferung, es gibt keinen Rückflug. Nachgeschickte Flotten nehmen dem Ziel ebenfalls nichts.

**Einzelfahrten** laden ihre feste Menge, ohne Startgrenze, Mindestbestand und Blick auf das Ziel.

**Planung je Abflug:** `TradeRouteDepartures` plant jeden Flug einmal (`RoundTripPlanner` bzw. `MoveFleetCommandService::planFlight()`, dann `launch()`) und merkt
sich bei Flügen ohne Zwischenstopp den Bedarf. Der Merkeintrag gilt je Flotte, Ziel und Art. Eine wartende Route sucht den Weg erst neu, wenn der Bestand reicht oder sich Forschung,
Planeten, Tank oder Fracht ändern. Hängt der Weg am Vorrat von Stopps (`FlightRoute::$dependsOnStops`, auch bei direktem Weg), wird nichts gemerkt.
Fehlt nur an Stopps etwas (T-379), merkt sie sich den Stand samt dem, was die möglichen Stopps hergeben (bis zu einem vollen Tank), und sucht
erst wieder, wenn er sich ändert. Während einer Bergung wird nichts gemerkt. Der gemerkte Stand muss jede Eingabe der Planung enthalten, auch Laderaum, Waren, Abflugort (auch ein Systemrand) und die Zahl der Systeme; fehlt eine, steht die Route ohne Meldung. 672 Ticks mit 10 Routen dauern so unter 10 s, davon rund 5,5 s ohne jede Route.

### Anlegen: Reichweite prüfen (T-358)

`CreateTradeRouteCommandService` plant Routen mit fester Strecke und Tagesmenge mit `RoundTripPlanner`, Einzelfahrten mit
`FlightRouter::tradeRoute()`. Wirft die Planung `FlightOutOfRangeException` oder `StopoverSuppliesMissingException` (T-379), wird die Route
nicht angelegt (siehe [Validation](#validation-create)). Fehlt nur am Start Vorrat, wird sie angelegt und wartet dort
(`InsufficientShipSuppliesException`).

## Routen mit Tagesmenge (T-349)

Nur [Gouverneure](governor.md#aufgabe-liefern-t-349) legen sie an (`CreateTradeRouteCommandService::createDaily()`). Eine Ware, keine Rückfracht, `isDaily()` ist wahr.

- **Zielmenge** heißt hier: so viel darf je Spieltag (96 Ticks ab Mitternacht UTC) am Ziel ankommen, egal was dort liegt. Gezählt wird beim Abladen nach dem Verlust ohne Raumhafen
  (`recordLanded()`), geladen höchstens der Rest des Tages. So kommt auch über Mitternacht nie mehr an.
- **Start** nach der einen [Startregel](#startregel-t-353), ohne eigene Grenze. Geladen wird je Fahrt, was über Mindestbestand und Flugvorrat liegt, höchstens der Rest des Tages.
  Bliebe danach weniger als 10 % des Laderaums übrig, nimmt die Fahrt etwas weniger mit, soweit beide lohnen (`withDeliverableRest()`). Sonst fehlt der Rest an diesem Tag.
- **Abgeladen** wird je Fahrt höchstens, was beim Abflug geplant war (`daily.aboard`, `getDeliverable()`). Nahm die Quelle einen Rest nicht zurück, bleibt der Überhang an Bord und zählt bei der nächsten Fahrt.
- Ist die Menge erreicht, wartet sie mit `RouteGoodBlocker::DAY_DONE`.
- **Tagesmenge 0** (`isEnding()`): die Route läuft aus. Das Schiff lädt nichts mehr, fliegt nach Hause, und die Route endet dort (`EndTradeRouteService::phaseOut()`). Kann es am Ziel nicht abladen, wartet es nicht, sondern bringt den Rest zurück. Passt er auch an der Quelle nicht ins Lager, bleibt er im frei gewordenen Schiff.
  Eine vom Spieler pausierte Route bleibt pausiert, bis er sie fortsetzt oder beendet. Liegt ihr Schiff leer an der Quelle, endet sie sofort.
- Eine neue Route für dieselbe Strecke und Ware zählt weiter, was die alte heute gebracht hat (`continueCountOf()`).

## Wartegründe (T-341)

`TradeRouteProcessor::waiting()` nennt für eine laufende Route den Grund, ohne etwas zu ändern (`TradeRouteWait`), NULL heißt: sie macht
weiter. Den Satz liefert `RefusalText::forWaitingRoute()`.

Bedingungen, an denen `advance()` stehen bleibt, stehen nur einmal da und gelten für Tick und Anzeige: `refusalToLeave()` ([Startregel](#startregel-t-353)),
`restAtTarget()` (Rest bleibt an Bord), `refused()` (Raumhafen fehlt), `TradeRouteDepartures` (Vorrat) und
`Planet::getRouteUnloadQuantity()` (was abgeladen wird, ohne Raumhafen in ganzen Losen). Eine neue Bedingung gehört dorthin, sonst steht
die Route ohne Grund still. Der Test `test_a_route_without_progress_always_has_a_reason` prüft das über viele Lagerstände.

Bei `HOLD_FULL`, `UNLOAD_STORAGE_FULL` und `UNLOAD_NEEDS_SPACEPORT` und Rohstoffen an Bord verlinkt die Seite Handel auf
[Fracht abwerfen](ships.md#cargo-t-178--universal-volume-cargo) (T-350); danach fährt die Route mit dem nächsten Tick weiter. Wird die
Hinfracht am Ziel abgeworfen, zählt die Fahrt als Lieferung, eine Einzelfahrt endet.

| Grund | Wann |
|-------|------|
| `FLEET_AWAY` | Route in AT_SOURCE, die Flotte liegt woanders. Sie wartet, bis der Spieler sie zurückschickt |
| `FLEET_UNDERWAY` | Die Flotte ist auf einem anderen Flug |
| `SUPPLIES` | Vorrat für den Flug fehlt, auch an einem Zwischenstopp. T-379: oder kein Weg hat versorgte [Tankstopps](#tankstopps-t-379); der Satz nennt Stopp und fehlenden Vorrat |
| `NOTHING_TO_LOAD` | Keine Ware lieferbar, je Ware ein `RouteGoodBlocker` (Zielmenge erreicht, Tagesmenge erreicht, Lager voll, Raumhafen fehlt, Quelle leer, ohne Raumhafen weniger als ein Los von 5) |
| `TOO_LITTLE` | Weniger als 10 % des Laderaums, und der letzte Abflug ist noch keinen Tag her |
| `HOLD_FULL` | Fracht belegt den Laderaum: fremde oder eigene, die nicht von Bord kann (dann mit Ware und Menge) |
| `UNLOAD_STORAGE_FULL` | Am Ziel passt nicht die ganze Fracht ins Lager. Auch, wenn es häppchenweise abladen kann, weil Verbrauch Platz schafft |
| `UNLOAD_NEEDS_SPACEPORT` | Das Schiff wartet mit Fracht an Bord, die ohne Raumhafen nicht landet |

## Pausengründe (T-290)

`TradeRoute::pause()` verlangt einen Grund. Pausiert die Route schon, bleibt der erste stehen. Ausnahme (T-354): `PLAYER` löst `GOVERNOR` ab, sonst setzte der Gouverneur fort, was der Spieler angehalten hat. Die Seite Handel bietet deshalb auch dann „Pausieren“ an. `resume()` und `cancel()` löschen ihn. T-361: `PLANET_LOST` löst ebenfalls eine Gouverneurspause ab. Aussterben pausiert alle offenen Routen von oder zu der Kolonie mit diesem Grund. Fortsetzen (`ResumeRouteCommandHandler`) geht nur, wenn beide Planeten noch dem Spieler gehören (`TradeRouteRefusal::PLANET_NOT_OWNED`).
Den deutschen Satz liefert `RefusalText::forPausedRoute()`.

| Grund | Wann |
|-------|------|
| `PLAYER` | `PauseRouteCommand` |
| `FLEET_ELSEWHERE` | Flug abgebrochen oder Flotte woanders hingeschickt |
| `PLANET_LOST` | Flotte liegt richtig, der Planet gehört dem Spieler nicht mehr |
| `DRIVE_MISSING` | Flug in ein anderes System ohne passenden Antrieb |
| `OUT_OF_RANGE` | Sprungweite oder Tank reicht nicht, auch nicht mit Zwischenstopps |
| `HOLD_TOO_SMALL` | T-366: Der Laderaum reicht nicht für den Vorrat des Rückflugs. Der Tank ist nicht schuld. Der Satz steht in `RefusalText::forPausedRoute()` |
| `GOVERNOR` | T-348: Der [Gouverneur](governor.md#eigene-routen) der Quelle hält seine Route an, weil dort ein Versorger knapp ist. Er setzt sie selbst fort |
| `ERROR` | unerwarteter Fehler, Einzelheiten im Log |

## Fleet-Binding

Beim Route-Create wird das Schiff in eine **dedizierte Solo-Fleet** gewrappt
(direkt im Service ohne `CreateFleetCommand`-Validation-Stack). Cancel-Route
detached das Ship aus dieser Fleet, aber nur, wenn die Fleet an einem eigenen Planeten liegt (T-335). Im Flug und am [Systemrand](fleets.md#abschnitte-und-systemrand-t-333) bleibt die Fleet, damit das Schiff ankommt; auf fremdem oder freiem Planeten bleibt sie, damit das Schiff nicht festsitzt. Ist die Fleet danach leer, wird sie removed. An einem eigenen Planeten danach auflösen.

Die Zeile einer beendeten Route bleibt und zeigt weiter auf das Schiff. Wer ein Schiff löscht, löscht vorher mit `TradeRouteRepository::removeOf()` seine Routen, auch aktive, sonst lehnt MySQL das Löschen ab.
Das tun die Koloniegründung (T-341) und der [Kampf](combat.md) (T-347). Die leere Flotte bleibt nach einem Kampf stehen.

Ship-Lock-Validation:

- `Ship.getFleet() === null` (kein Manual-Move parallel)
- `TradeRouteRepository::findByShip(ship) === null` (keine 2. Route)

## Commands

| Command | Effekt |
|---------|--------|
| `CreateFixedRouteCommand(playerId, shipId, sourceId, targetId, outbound, return = [])` | Erzeugt ACTIVE-Route + Solo-Fleet. `outbound` und `return` sind Listen von `RouteGood` |
| `CreateSingleTripCommand` | Erzeugt SINGLE_TRIP-Route + Solo-Fleet |
| `PauseRouteCommand` | status → PAUSED |
| `ResumeRouteCommand` | PAUSED → ACTIVE bzw. SINGLE_TRIP, je nach Art der Route (sonst No-op, T-240). Liegt die Flotte abseits der Etappe, wird `resendFleet` gesetzt (T-312) |
| `CancelRouteCommand` | terminal; detached Ship + cleanup Fleet (`EndTradeRouteService::end()`) |

## Validation (Create)

- Source ≠ Target
- Source.player == playerId && Target.player == playerId
- Ship.player == playerId
- Ship.getFleet() === null (kein Double-Binding)
- Ship docked an Source, fertig gebaut (`ShipNotReadyException`) und ein Transporter (T-341). Ältere Routen anderer Schiffe laufen weiter
- 1 bis 3 Waren hin, 0 bis 3 zurück, keine doppelt, keine in beide Richtungen (T-341)
- Zielmenge ab 1, Mindestbestand ab 0, beide höchstens 1.000.000.000 (T-341)
- Einzelfahrt: Frachtvolumen des Schiffs reicht für die Menge
- Das Ziel ist mit diesem Schiff erreichbar (T-290), Hin- und Rückflug mit Rückflugvorrat (T-358, `RoundTripPlanner`). Sonst `InterSystemTravelLockedException`,
  `JumpRangeExceededException` oder `FlightOutOfRangeException`. `FlightOutOfRangeException` auch dann, wenn nach dem Vorrat für den Rückflug kein Platz für Ware bleibt. Fehlt nur am Start Vorrat, wird die Route angelegt und wartet dort
- T-379: Es gibt einen Weg mit versorgten [Tankstopps](#tankstopps-t-379). Sonst `StopoverSuppliesMissingException` mit Planet und fehlendem Vorrat

Gouverneure (T-348) rufen `createFixed()` und `createDaily()` (T-349) im Welt-Tick mit Tick-Zeit und festen IDs für Route und Flotte auf.

Exceptions: `InvalidTradeRouteException` (Grund in `TradeRouteRefusal`), `ShipAlreadyBoundException`,
`TradeRouteNotFoundException`.

## Out of Scope (Folge-Tickets)

| Ticket | Scope |
|--------|-------|
| T-195 | Munition/Supplies Refill am Source-Planet (für Pirat-Threat-Zonen) |
| T-095 | Auto-Production-Routing (Threshold-getriggerte Routes) |
| T-111 | Auction-House Cross-Player-Trade |
| T-105 | Fuel-Verbrauch pro Route |

## Files

- `src/Trade/Model/TradeRoute.php`
- `src/Trade/ValueObject/{TradeRouteId,TradeRouteStatus,TradeRouteLeg,TradeRoutePauseReason,TradeRouteRefusal,TradeRouteWait,TradeRouteWaitReason,RouteGood,RouteGoodBlocker,RouteLoad}.php`
- `src/Trade/Service/{CreateTradeRouteCommandService,TradeRouteProcessor,TradeRouteLoadPlanner,TradeRouteDepartures,EndTradeRouteService}.php`
- `src/Trade/Command/{Create*,Pause,Resume,Cancel}*.php`
- `src/Trade/Repository/TradeRouteRepository.php`
- `src/Trade/Exception/*.php`
- Migration `Version20260624000005`
- Migration `Version20261227000002` (`trade_routes.resend_fleet`, T-312)
- Migration `Version20261227000003` (`trade_routes.single_trip`, T-240)
- Migration `Version20261227000004` (`trade_routes.pause_reason`, `trade_routes.outbound_delivered`, T-290)
- Migration `Version20261227000005` (`outbound_goods`, `return_goods` statt fester Mengen, T-341: aus der Menge wird die Zielmenge, Mindestbestand 0)
- Migration `Version20261228000001` (`trade_routes.last_departure_at`, T-353)
- Migration `Version20261229000001` (`fleets.return_supplies`, `fleets.stranded_since`, T-358: Rückflugvorrat der Flotte und Beginn des Festsitzens, siehe [fleets.md](fleets.md#notheimflug-t-358))
- `src/Trade/Service/{RoundTripPlanner,StrandedFleetService}.php`, `src/Trade/ValueObject/{RoundTrip,RouteSupplies,RouteDeparture}.php` (T-358)
- `src/Fleet/Service/{FlightRouter,StopoverSupplyService}.php` (Tankstopps der Routen, T-379)
- Migration `Version20261229000002` (`trade_routes.daily`, `governor_posts.task`, T-349)

## Cross-Domain

| Domain | Wirkung |
|--------|---------|
| Ship (T-012) | Ship.fleet wird durch Solo-Fleet gesetzt; Lock-Check |
| Fleet (T-017) | TradeRouteProcessor ruft `MoveFleetCommandService` mit der Tick-Zeit; FleetArrivalService materialisiert Ankünfte |
| Planet (T-177) | Volume-Cap je Lagerart (T-257), bei Schüttgut der Anteil (T-357), clampt Unload-Quantity via `maxAddableQuantity`: der Rest bleibt an Bord, anders als beim Entladen von Hand verfällt nichts (T-213) |
| Resource (T-002) | Umladen via `StockLedger` |
