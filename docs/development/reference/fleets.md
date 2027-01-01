---
title: "Fleets"
date: 2026-12-31
description: "Ist-Stand: Fleets"
---

# Fleets

## Status-Machine

`FleetStatus::DOCKED` ↔ `IN_TRANSIT`:

```
DOCKED ──MoveFleet──▶ IN_TRANSIT ──FleetArrival(when arrivedAt ≤ now)──▶ DOCKED (Planet oder Rand)
DOCKED ──Disband────▶ (deleted, ships docked at originPlanet; mit Schiffen nur auf eigenem Planeten, T-335)
```

Start, Ziel und Endziel sind ein Planet **oder ein Sonnensystem, das dann für seinen Rand steht** (T-333):
`Fleet::getOrigin()`, `getTarget()`, `getDestination()` liefern `Planet|SolarSystem`. In der Datenbank sind es je zwei Spalten
(`originPlanet`/`originRim`, `targetPlanet`/`targetRim`, `routeDestination`/`routeRim`), höchstens eine gesetzt.

## Abschnitte und Systemrand (T-333)

Ein Flug ist eine Liste von Abschnitten (`FlightPlan::$segments`, `FlightSegment`), siehe [ADR](../adr/index.md):

| `FlightSegmentKind` | Strecke | Antrieb | Vorrat | Grundzeit |
|---------------------|---------|---------|--------|-----------|
| `IN_SYSTEM` | Planet zu Planet im selben System | System | 2 | 4 min |
| `TO_RIM` | Planet zum Rand seines Systems | System | 4 bis 16 | 8 bis 32 min, nach Umlaufbahn |
| `JUMP` | Rand zu Rand, je Sprung in [Sprungweite](ships.md#antriebe-t-295) | Stern | 24 je Schritt | 48 min je Schritt |
| `TO_PLANET` | Rand zum Planeten | System | 4 bis 16 | 8 bis 32 min, nach Umlaufbahn |

- Planet in ein anderes System: `TO_RIM`, ein oder mehrere `JUMP`, `TO_PLANET`, auch im Heimatsystem. Die Flotte fliegt durch, ohne an
  den Rändern zu halten. Flüge zwischen Planeten desselben Systems bleiben `IN_SYSTEM`
- **Vorrat und Zeit** (`FleetMovementConfig`): Die Länge eines Abschnitts steht als Vorrat bei Tempo 1 da, die Dauer folgt daraus mit
  einer einzigen Konstante, `SECONDS_PER_SUPPLY = 120`. Wer Flüge schneller oder langsamer machen will, ändert nur sie: Verbrauch,
  Reichweite und Tanks bleiben gleich. Beides wird durch Tempo × Antrieb geteilt. Ein Flug dauert mindestens 60 s
- Vorrat zum Rand (`getRimSupplies()`): `4 + 2 × (7 − Bahn)`, also 4 (Bahn 7, außen) bis 16 (Bahn 1, innen). Sternenantriebe ändern sie nicht. [Umlaufbahn](planets.md#umlaufbahn-t-333)
- Der Verbrauch wird je Abschnitt auf ganze Einheiten aufgerundet, die Dauer erst am Ende auf ganze Sekunden gerundet
- Ohne Sternenantrieb ist nur der Rand des eigenen Systems erreichbar (Planet zu Rand hat keinen Sprung)
- **Halt am Rand:** Ist das Ziel ein System, endet der Flug dort (`DOCKED`, Schiffe ohne `planet`, `isAtRim()`). Dort wird nichts
  verbraucht, nicht getankt und nicht versorgt. Von dort geht es mit `MoveFleetCommand` weiter, die Sprungweite zählt neu je Sprung.
  Ein Flug zu einem Rand braucht wie zu jedem nicht eigenen Ziel den [Heimweg](ships.md#heimweg)
- **Weg vom Rand:** `AbortFlightCommand` führt zum nächsten eigenen Planeten, auch mit leerem Tank ([Abbruch](#abbruch-t-307))
- **Nur erkundete Ziele:** Ziel, Zwischenstopp und Route in einem nicht erkundeten System lehnt `MoveFleetCommandService::find()` ab (`SystemNotExploredException`, T-363), siehe [discovery.md](discovery.md#erkundung-systemexplorationservice-t-363)
- **Laufende Flüge** aus alten Spielständen behalten Ziel, Ankunft und Verbrauchssatz

**Flugdauer** von der Heimat (Bahn 5) mit Hyperraum- und Wasserstoffantrieb, ohne Effizienz. Zelle: h:min / Vorrat je Schiff:

| Schiff (Tempo) | im System | 1 Schritt, Bahn 7 | Bahn 4 | Bahn 1 | 2 Schritte, Bahn 7 | Bahn 4 | Bahn 1 |
|----------------|-----------|-------------------|--------|--------|--------------------|--------|--------|
| `GENERIC` (1,0) | 0:04 / 2 | 1:12 / 36 | 1:24 / 42 | 1:36 / 48 | 2:00 / 60 | 2:12 / 66 | 2:24 / 72 |
| `COLONY_SHIP` (0,7) | 0:06 / 3 | 1:43 / 53 | **2:00 / 62** | 2:17 / 70 | 2:51 / 87 | 3:09 / 96 | 3:26 / 104 |
| `TRANSPORT_SMALL` (1,2) | 0:03 / 2 | 1:00 / 31 | 1:10 / 36 | 1:20 / 41 | 1:40 / 51 | 1:50 / 56 | 2:00 / 61 |
| `TRANSPORT_MEDIUM` (0,9) | 0:04 / 3 | 1:20 / 41 | 1:33 / 48 | 1:47 / 54 | 2:13 / 68 | 2:27 / 75 | 2:40 / 81 |
| `TRANSPORT_LARGE` (0,6) | 0:07 / 4 | 2:00 / 61 | 2:20 / 71 | 2:40 / 81 | 3:20 / 101 | 3:40 / 111 | 4:00 / 121 |
| `SALVAGE`, `SALVAGE_LARGE` (0,8) | 0:05 / 3 | 1:30 / 45 | 1:45 / 53 | 2:00 / 60 | 2:30 / 75 | 2:45 / 83 | 3:00 / 90 |

Verbucht wird die Ankunft im nächsten Welt-Tick, ein Flug im System also nach höchstens einem Tick. Eine Handelsroute
braucht je Strecke mindestens einen Tick: ankommen, ausladen und neu starten geschieht im selben Tick (T-290). Vorrat je Strecke bleibt gleich, weitere Routen fahren aber öfter
und verbrauchen damit je Tag mehr als vor T-333.

Eine Route mit Zwischenstopps (T-307) liegt quer dazu als eigene Zustandsachse auf der Flotte: `routeDestination` (Endziel), `routeLeg`,
`routeLegs`, `routeFullTank`. Sie ist nur gesetzt, solange die Route läuft:

| Zustand | Status | `routeDestination` | Bedeutung |
|---------|--------|--------------------|-----------|
| Ohne Route | DOCKED / IN_TRANSIT | NULL | wie bisher |
| Etappe läuft | IN_TRANSIT | gesetzt | Ziel der Etappe ist `targetPlanet`, `routeLeg` von `routeLegs` |
| Wartet am Stopp | DOCKED | gesetzt | `isWaitingAtStopover()`: Flotte liegt an `originPlanet`, nächste Etappe fehlt noch Tank oder Bestand |
| Letzte Etappe | IN_TRANSIT | bleibt gesetzt bis zur Ankunft (Abbruch möglich); nur Direktflüge haben NULL | Ankunft am Endziel beendet die Route |

Übergänge: `launch()` setzt die Route, wenn mehr als eine Etappe nötig ist. `continueRoute()` startet die nächste Etappe
bei Ankunft an einem Stopp oder im Welt-Tick, solange sie wartet. `endRoute()` beendet sie (Abbruch, Verlust, Ankunft am Endziel). Ob noch ein Stopp folgt, sagen `isFlyingToStopover()` und `isWaitingAtStopover()`, nicht `routeDestination`.

## Notheimflug (T-358)

Wer aus Mangel an Vorrat nicht wegkommt, sitzt fest. Hält das `STRANDED_TICKS` = 96 Ticks an (ein Spieltag), fliegt die Flotte leer heim
(`StrandedFleetService`, `FleetRouteService::flyHomeEmpty()`). Gilt für Routen und für Flüge von Hand.

| Regel | Wert |
|------|------|
| Ziel | Eigene Quelle der Handelsroute zuerst. Sonst: frisch gebildet (`departed_at` NULL) oder schon notgeflogen → Heimatplanet. Alle anderen → nächster eigener Planet (`FlightPlanner::nearestOwnPlanet()`). Ohne Ziel wartet die Flotte weiter |
| Tempo | halbes Tempo (`EMERGENCY_SLOWDOWN` = 2) |
| Verbrauch | keiner: `consumption_permille` = 0 markiert den Notheimflug (`Fleet::isEmergencyFlight()`) |
| Fracht | verfällt (`stock->jettison`). Passagiere und die Vorräte der Siedler bleiben an Bord und fliegen mit |
| Lohnt sich nie | ein leerer Flug kostet Fracht und doppelte Zeit, ein versorgter ist immer besser |

**Ausnahme (T-397):** Schiffe mit [Pendelauftrag](ships.md#pendelbergung-t-397) sitzen nie fest, sie warten mit ihrer Fracht.

**Festsitzen:** Beginn in `Fleet::getStrandedSince()`, gesetzt im ersten Welt-Tick, in dem die Flotte festsitzt, und zurückgesetzt, sobald
sie nicht mehr festsitzt. Festsitzen heißt:

- Die Route wartet am Stopp oder in AT_SOURCE auf Vorrat (`SUPPLIES`), oder die Flotte wartet am Zwischenstopp auf Vorrat (`waitingCause()`)
- Oder die Flotte ist gestrandet, weil Tank, Bestand und Fracht nicht bis zum nächsten eigenen Planeten reichen (`cannotLeave()`)

**Nicht festsitzend (Ausnahmen):**

- Zu Hause: eine Flotte mit Route an der Quelle der Route, ohne Route am Heimatplaneten
- Nie geflogen: Flotte zu Hause ohne Abflug (`departed_at` NULL)
- Schon in Sicherheit: zu Hause, nach einem Notheimflug
- Keine Schiffe, oder ein Schiff birgt gerade

„Nie geflogen“ und „Schon in Sicherheit“ gelten nur zu Hause (Quelle der Route oder Heimatplanet). An einer leeren eigenen Kolonie, die nicht
die Heimat ist, sitzen frisch gebildete und notgeflogene Flotten fest. Sie fliegen dann zum Heimatplaneten, damit sie nicht zwischen zwei
leeren Kolonien pendeln.

**Warnung:** Solange eine Flotte festsitzt und ein Ziel hat, zeigen `/fleets` (Zeile „Sitzt fest“) und die Konsole (Flottenansicht) die
Restzeit bis zum Notheimflug und den Hinweis, dass die Fracht an Bord verfällt. Kommt die Flotte weg, verschwindet die Warnung.
(`StrandedFleetService::secondsUntilEmergencyFlight()`)

Die Prüfung läuft im Welt-Tick nach `retryWaitingFleets()`, siehe [tick.md](tick.md#tick-reihenfolge-ist-stand). Wer nach einem Tag immer noch
festsitzt, fliegt. Ein Schiff, das nicht mehr festsitzt, verliert den Beginn wieder.

## CommandFlow (T-017)

| Command | Service | Effekt |
|---------|---------|--------|
| `CreateFleetCommand(playerId, shipIds)` | `CreateFleetCommandService` | Fleet aggregiert ≥1 Ships am selben Planet (alle DOCKED, isReady), Status=DOCKED, originPlanet gesetzt |
| `MoveFleetCommand(fleetId, targetId, fullTank = false)`, `targetId` = `PlanetId` oder `SolarSystemId` (Rand) | `MoveFleetCommandService` | Route suchen (T-307, siehe [Zwischenstopps](#zwischenstopps-t-307)); Status→IN_TRANSIT; `arrivedAt = now + travelDuration` der ersten Etappe (slowest-ship-speed via `FleetMovementConfig`); Ziele außerhalb der [Sprungweite](ships.md#antriebe-t-295) werden abgelehnt (T-295); Tanks werden für die erste Etappe und den Rückweg gefüllt (T-306) oder der Flug abgelehnt, zu nicht eigenen Planeten zählt der Heimweg mit ([ships.md](ships.md#tank-und-reichweite-t-287)); laufende Bergungen werden gutgeschrieben (T-342) und enden; Ships werden vom origin entkoppelt; ein wartendes Kolonieschiff fliegt danach als normale Flotte |
| `MoveFleetCommandService::preview()` | (kein Command) | Liefert Stopps, Abschnitte (`FlightRoute::segments()`), Dauer, Verbrauch und den [Anteil aus der Fracht](#versorgung-durch-transporter-t-328) der Route, ohne etwas zu ändern. Wirft dieselben Ablehnungen wie der Start. Nutzt die Konsole und die Vorschau der Web-Seite `/fleets/{id}/flight` ([demo](demo.md#web-schiffe-und-flotten-t-315)) |
| `AbortFlightCommand(playerId, fleetId)` | `FleetRouteService::abort()` | Beendet eine Route mit Zwischenstopps, einen Flug zu oder von einem Rand oder das Warten dort, siehe [Abbruch](#abbruch-t-307). Kolonieschiffe nutzen `AbortColonyFlightCommand` |
| `DisbandFleetCommand(fleetId)` | `DisbandFleetCommandService` | Fleet=DOCKED, sonst reject. Mit Schiffen nur auf einem eigenen Planeten: am Rand `FleetAtRimException`, auf fremdem oder freiem Planeten `FleetNotAtOwnPlanetException` (T-335, siehe [Festsetzen verhindern](#festsetzen-verhindern-t-335)). Schiffe bleiben am originPlanet zurück, Fleet entfernt. Eine leere Flotte lässt sich überall auflösen |

## Festsetzen verhindern (T-335)

Ein Schiff ohne Flotte fliegt nie wieder: Eine neue Flotte braucht einen eigenen Planeten. Deshalb gehen die Wege, die Schiffe aus
einer Flotte lösen oder Vorrat abladen, nur dort, wo das Schiff wieder losfliegen kann. `Fleet::isAtOwnPlanet()` ist die eine Regel
dafür: Flotte DOCKED und ihr `originPlanet` gehört dem Spieler. Einen eigenen Befehl zum Herausnehmen einzelner Schiffe gibt es nicht.

| Weg | Auf eigenem Planeten | Auf fremdem oder freiem Planeten, am Rand |
|-----|----------------------|-------------------------------------------|
| `DisbandFleetCommand` | Flotte wird aufgelöst | mit Schiffen abgelehnt, nichts ändert sich. Leere Flotte: erlaubt |
| `CancelRouteCommand` (Handelsroute) | Schiff verlässt seine Solo-Flotte, leere Flotte wird gelöscht | Route endet, das Schiff bleibt in der Flotte, bis sie an einem eigenen Planeten liegt |
| `UnloadCargoCommand` | wie bisher, Stationen eingeschlossen | abgelehnt (`UnloadNotAtOwnPlanetException`), die Fracht bleibt an Bord |
| Handelsroute entlädt am Ziel | nur wenn die Flotte dort liegt | kein Entladen, siehe [Trade](trade.md#state-machine-traderouteprocessor) |
| Kolonieflug endet am Stopp | Schiffe verlassen die Flotte | Flotte bleibt bestehen (`ColonyFlightService::settleAt()`) |

Die Ablehnungen nennt die Konsole auf Deutsch aus `RefusalText` (Auflösen, Entladen und Laden), die Web-Seite über dieselbe Stelle.
Die Flottenseite zeigt statt des Knopfs "Auflösen" einen Hinweis, wenn Schiffe auf einem fremden oder freien Planeten liegen.

## FleetArrivalService (Tick-Loop)

Globaler Service (kein TickProcessor). `DueOrderService` ruft `resolveArrivedFleets($now)` zu jeder
fälligen Ankunftszeit auf, am Anfang jedes Ticks und am Ende des Sprungs ([tick.md](tick.md#fällige-aufträge-t-346)):

- Arbeitet die Ankünfte einzeln ab, früheste zuerst, und flusht nach jeder: die nächste Etappe kann vor anderen Ankünften enden (T-307)
- Pro Fleet: setzt Status=DOCKED, dockt alle Ships an `targetPlanet` (am Rand ohne Planet), bucht den Verbrauch des Flugs vom Tank und, was er nicht deckt, aus der
  [Fracht der Transporter](#versorgung-durch-transporter-t-328) ab (T-287, T-295, T-328), Start wird das Ziel
- Ist die Ankunft ein Zwischenstopp (`isFlyingToStopover()`) und die Flotte hat Schiffe, dockt sie dort an und startet mit `continueRoute()` zur Ankunftszeit
  weiter oder wartet. Ein großer Zeitsprung verliert so keine Etappe
- Flotten mit `colonyFlight` gründen bei Ankunft eine Kolonie oder kehren um (T-294, [ships.md](ships.md#kolonisation-t-014))
- Wartende Flotten rührt er nicht an. Das macht `retryWaitingFleets($player, $at)` einmal je Welt-Tick nach der Produktion: `continueRoute()` für jede
  aus `findWaitingFleets($player)`, Abflug zur Tick-Zeit (T-346). Zwischen zwei Ticks startet keine, auch wenn der Vorrat schon da ist
- Returns Anzahl resolved; Zwischenstopps zählen nicht als Ankunft

## Zwischenstopps (T-307)

Liegt das Ziel außer Sprungweite oder außer Reichweite (Tanks und [Fracht der Transporter](#versorgung-durch-transporter-t-328)), sucht `FlightRouter` eine Route über **eigene Planeten** als Stopps.
Weil nur dort getankt werden darf, ist nur der eigene Planet ein Stopp. Fehlt dort Vorrat, wartet die Flotte, statt abzulehnen. Ausnahmen: Kolonieschiffe prüfen den Vorrat schon beim Start, siehe [Kolonieschiffe: versorgte Route](#kolonieschiffe-versorgte-route-t-317). Handelsrouten stoppen nur, wo das Schiff versorgt werden kann, siehe [Trade: Tankstopps](trade.md#tankstopps-t-379).

**Wahl der Route** (`FlightRouter::route()`): Suche über die eigenen Planeten, Ziel eingeschlossen. Schnellste Route nach exakter Dauer,
bei Gleichstand die mit weniger Etappen. Zwischen gleichwertigen Stopps entscheidet der Tankvorrat, dann der Heimatplanet, dann die ID.
Reicht die Fracht für alle Etappen der
schnellsten Route zusammen nicht, wird eine andere gesucht, auf der sie reicht. Die direkte Strecke ist ein Kandidat wie jede andere. Für Kolonieschiffe gilt eine eigene Suche (`suppliedRoute()`, T-317). Gibt es keine machbare Route, wird mit dem Grund des direkten Flugs abgelehnt, ohne Zustandsänderung.

**Start und Weiterflug** (`FleetRouteService`):

- `launch()` rechnet laufende Bergungen ab (T-342), tankt für die erste Etappe und startet. Reicht der Vorrat nach der Abrechnung nicht, ändert sich nichts. Eine Etappe enthält alle ihre Abschnitte; Zwischenstopps sind nur eigene Planeten, nie Ränder. Der Heimweg wird nur am letzten Etappenziel mitgetankt (`routeFullTank` wirkt dort)
- An jedem Zwischenstopp wird die Route ab dort neu gesucht. Verlorene und neue Planeten und neue Antriebe zählen sofort. Fliegt die Flotte für ihre Handelsroute, gilt dabei weiter die [Tankstopp-Regel](trade.md#tankstopps-t-379) (T-379)
- Fehlt Tank, Bestand und Fracht für die nächste Etappe, wartet die Flotte am Stopp (`DOCKED`, `routeDestination` gesetzt). Jeder
  Welt-Tick prüft erneut (T-346). Ist der Vorrat da, fliegt sie mit diesem Tick ohne weitere Aktion los
- Die Wartegründe (`waitingReason()`) nennt die Konsole, z. B. welcher Rohstoff fehlt. Ist das Lager eines eigenen Stopps nach Verbrauch zu klein, nennt der Grund auch dort das Depot (T-337)

**Verlorener Stopp:** Ist der Planet nicht mehr eigen und reichen Tank und Fracht nicht weiter, fliegt die Flotte zum nächsten eigenen Planeten
(`FlightPlanner::nearestOwnPlanet()`) und bleibt dort, auch mit leerem Tank. Der Halt hat das Spiel gewählt (`retreat()`).
Kolonieschiffe kehren dabei als `RETURNING` zurück.

**Zerstörte Flotte unterwegs:** Hat die Flotte keine Schiffe mehr, endet die Route. Ein Kolonieschiff wird entfernt.

**Kolonieschiffe:** Auch sie fliegen Routen, nach der Regel unten. Wartet ein Kolonieschiff an einem Stopp, ist der Flug dorthin abgerechnet, und Abbruch
endet den Kolonieflug am Stopp (`ColonyFlightService`). Verliert eine Kolonieflotte unterwegs ihr Kolonieschiff, bleiben die Begleiter am Stopp als normale Flotte. Eine Flotte, die von Hand losgeschickt wird, fliegt mit Heimweg (`oneWay: false`).

**Abbruch** (`FleetRouteService::abort()`): für Flotten mit Route oder am bzw. auf dem Weg zum oder vom Rand (`canLeaveRim()`, T-333),
keine Kolonieschiffe (dort `AbortColonyFlightCommand`).

Ohne Route (T-333):

| Lage | Wirkung |
|------|---------|
| Liegt am Rand | Flug zum nächsten eigenen Planeten, auch mit leerem Tank |
| Im Flug vom Rand, oder von einem eigenen Planeten zu einem Rand | Umkehr zum Start |
| Im Flug von fremdem oder freiem Planeten zu einem Rand | keine Umkehr, erst nach Ankunft am Rand |

Mit Route:

- Wartend: die Route endet sofort, die Flotte bleibt am Stopp
- Im Flug: die Route endet am näheren eigenen Planeten, Start oder Ziel der laufenden Etappe. Der Rückweg dauert so lange, wie
  der Flug bisher gedauert hat (`turnBack()`). Abbruch ohne eigenen Planeten an beiden Enden liefert `NoFlightToAbortException`
  und ändert nichts
- Die Rückkehr klappt immer. Verbraucht wird erst aus den Tanks, dann aus der Fracht; reicht beides nicht, ist danach alles leer

## Routenvorschläge zur Wahl (T-332)

Bis zu drei Routen zur Wahl, die schnellste zuerst. Der Spieler wählt eine, sonst gilt die schnellste wie bisher.

| Name (`RouteName`) | Regel |
|--------------------|-------|
| `FASTEST` (Schnellste) | exakte Dauer, bei Gleichstand weniger Stopps (wie `route()`) |
| `SURPLUS` (Größter Überschuss) | der knappste Stopp behält nach dem Tanken den meisten Vorrat, bei Gleichstand die schnellere. Nur Routen mit höchstens 2 Stopps mehr als die mit den wenigsten (Ausgangswert ist die schnellste, auch wenn sie mehr hat) |
| `FEWEST_STOPS` (Wenigste Stopps) | minimale Zahl der Etappen, bei Gleichstand die schnellere |

- `FlightRouter::suggestions()` liefert die Routen. Eine Route mit gleichen Stopps erscheint einmal, mit allen ihren Namen (`FlightRoute::$names`).
  Ohne Zwischenstopp gibt es nur die direkte Route, dann fragt niemand.
- Je Stopp stehen die getankten Mengen (`FlightRoute::$refuels`, `StopRefuel`) für die **ganze Flotte** mit dem **heutigen** Bestand.
  `isShort()`: der Bestand reicht heute nicht, die Flotte wartet dort
- Vorschlag und Start prüfen dasselbe: `MoveFleetCommandService::suggestions()` bzw. `ColonizePlanetCommandService::suggestions()`
  (Kolonieschiff: nur versorgte Routen). Eine Route, die der Start ablehnen würde, fehlt in der Liste
- **Start mit Wahl:** `MoveFleetCommand::$stops` und `ColonizePlanetCommand::$stops` (Planeten-IDs in Flugrichtung). `NULL` heißt keine Wahl
  (an jedem Stopp neu suchen), `[]` der direkte Flug. `FleetRouteService::chosenRouteFor()` prüft genau diese Stopps über
  `FlightRouter::via()`. Geht die Wahl beim Start nicht, wird mit `RouteUnavailableException` abgelehnt, ohne Änderung
- **Gespeichert** an der Flotte: `routeStops` (IDs der Stopps nach der laufenden Etappe, NULL ohne Wahl) und `routeChanged`
  (die gewählte Route ging auf dem letzten Flug nicht mehr). Der Weiterflug nach jedem Stopp (`FleetRouteService::nextRoute()`) nimmt
  die gewählte Route, solange sie geht
- **Unmöglich unterwegs:** Geht die gewählte Route nicht mehr, fliegt die Flotte die beste übliche Route (wie ohne Wahl) und
  `routeChanged` wird gesetzt. Die Anzeige nennt das. Das Flag bleibt bis zum nächsten Start stehen
- **Kolonieschiff:** Fehlt unterwegs Vorrat, sucht es zuerst eine andere versorgte Route mit denselben Regeln wie oben; geht keine, bleibt
  es bei der gewählten und wartet
- **Web:** Die Vorschau (`templates/fleet/_route_choice.html.twig`) zeigt eine Radio-Gruppe `stops`, Vorauswahl die schnellste.
  Der Wert sind die Planeten-IDs mit Komma, leer für den direkten Flug, `ChosenStops::fromRequest()`. Fehlt das Feld, ist es keine Wahl
- **Konsole:** `InteractiveDemoCommand::chooseRoute()` fragt `Route` mit Auswahl, Vorgabe die schnellste. Die Konsole zeigt je Route Stopps und Mengen

## Versorgung durch Transporter (T-328)

Transporter (klein, mittel, groß) versorgen alle Schiffe ihrer Flotte unterwegs mit Wasser, Nahrung und Sauerstoff aus ihrer Fracht.
Der Spieler belädt nur, umgetankt wird nichts.

| Regel | Verhalten |
|-------|-----------|
| Wer gibt ab | Nur Transporter. Fracht anderer Schiffe (auch des Kolonieschiffs) zählt nicht |
| Reihenfolge | Jedes Schiff leert erst seinen Tank. Was danach fehlt, nimmt die Flotte den Transportern der Reihe nach aus der Fracht. Der Rest bleibt an Bord |
| Welche Fracht | Alles Wasser, Nahrung und Sauerstoff an Bord, auch Handelsware: sie kann im Flug verbraucht werden |
| Nachladen | An Stopps werden nur die Tanks aus dem Planetenbestand gefüllt, die Fracht nie. Sie muss für alle Etappen reichen (`FlightRoute::$laterCargo` hält den Anteil späterer Etappen zurück) |
| Fehlender Bestand | Was der Abflugplanet nicht hergibt oder die Tanks nicht fassen, darf aus der Fracht kommen. Reicht auch das nicht, lehnt der Start ab, ohne etwas zu ändern |
| Heimweg | Der [Heimweg](ships.md#heimweg) darf durch Fracht gedeckt sein, sie bleibt dafür an Bord |
| Sprungweite | Fracht verlängert sie nicht |
| Tempo | Das langsamste Schiff bestimmt es, auch wenn es ein Transporter ist |
| Bergen | Zählt nur den eigenen Tank |
| Buchung | Bei Ankunft, Umkehr und Abbruch (`StockLedger::burnSupplies()`). Im Flug zeigen Status und Seite Schiffe die Fracht schon abzüglich des bisherigen Verbrauchs (`FleetSupplies::cargoAt()`) |

`FleetSupplies` ist die einzige Stelle, die Tanks und Fracht zusammen rechnet. Die Vorschau (`FlightRoute::$cargoUse`, `$cargoHome`)
nennt, was bis zum Ziel aus der Fracht kommt und was für den Heimweg bleiben muss, mit den heutigen Beständen.

## Kolonieschiffe: versorgte Route (T-317)

Ein Kolonieschiff fliegt nur los, wenn jeder Stopp der Route Vorrat zum Tanken hat, soweit die Fracht der Begleiter die Lücke nicht deckt.
Gerechnet wird für die ganze Flotte aus Kolonieschiff und Begleitern (T-328). Das gilt für Vorschau und Start
(`ColonizePlanetCommandService` ruft `FlightRouter::suppliedRoute()`) und für den Weiterflug am Stopp (`FleetRouteService::routeFor()`).

| Fall | Ergebnis |
|------|----------|
| Schnellste Route hat mit Stopps und Fracht immer genug | Diese Route |
| Sonst: schnellste Route, bei der es immer reicht | Diese Route, auch wenn sie langsamer ist |
| Beim Start keine versorgte Route | `StopoverSuppliesMissingException` (Planet, fehlende Rohstoffe). Nichts ändert sich. Passt der Rohstoff nach Verbrauch nicht ins Lager des Stopps, nennt die Meldung das Depot (`tooSmall`, T-337) |
| Ein Stopp wird während des Flugs leer, Schiff steht dort | Andere versorgte Route. Gibt es keine, fliegt das Schiff auf der schnellsten Route weiter, soweit der Tank reicht, und wartet am Stopp ohne Vorrat; reichen Tank und Fracht nicht einmal für die nächste Etappe, wartet es dort wie eine normale Flotte |

- Bestand zählt so: Vorrat am Stopp zum Zeitpunkt des Starts (bzw. des Weiterflugs) plus Tankinhalt und Fracht, die die Flotte
  von Etappe zu Etappe behält. Spätere Produktion zählt nicht
- Der Verbrauch der Bevölkerung am Stopp (T-337) geht in die Wahl der Route nicht ein. Er wirkt nur in der Meldung: Der Stopp
  gilt als zu klein, wenn seine Lagerart nach einem Tick Verbrauch den Bedarf nicht mehr zugleich fasst (`StorageRoomService::tooSmall()`).
  Die Route wird dann trotzdem abgelehnt, wie bei jedem fehlenden Vorrat
- Jeder Stopp kommt auf einer Route höchstens einmal vor. Die Suche vergleicht Dauer, Tankinhalt und besuchte Stopps
- Von Hand geschickte Flotten sind unverändert: Start über `route()`, Warten am Stopp wie oben. Handelsrouten: [Tankstopps](trade.md#tankstopps-t-379)

## Travel-Duration

`FlightPlanner::flight(origin, target, player, speed)` liefert die [Abschnitte](#abschnitte-und-systemrand-t-333):
- Slowest-Ship-Speed = MIN über alle Ship-Type-Speeds (T-017)
- Grundzeit je Abschnitt, geteilt durch Tempo × Faktor des Antriebs
  (Systemantrieb bzw. Sternenantrieb samt Effizienz, [ships.md](ships.md#antriebe-t-295))
- Schritte = `SolarSystem::stepsTo()`: größerer Unterschied von `positionX` und `positionY`, schräg zählt wie gerade,
  zwischen zwei Systemen mindestens 1 (auch ohne Position). Systeme ohne Position dienen nicht als Zwischensystem eines Sprungs

**Außencluster (T-370):** In einen [Außencluster](stargate.md#außencluster-t-370) und hinaus führt der Weg nur über sein Tor, das
Heimatsystem des Spielers. Von dort ist jedes Außensystem 1 Schritt entfernt, so weit wie das nächste Nachbarsystem. Von einer
Kolonie aus zählen die Schritte bis zum Tor plus 1. Innerhalb eines Außenclusters gilt die Entfernung der Positionen. Sonden rechnen
ebenso.

**Sternentor (T-279):** Nach der fertigen [Stufe 3](stargate.md#stufen) dauern neue Flüge 80 % der Zeit, abgerundet (`Rounding::floor`),
in Vorschau und Flug gleich. Das gilt für alles, was `DriveService` liest. Laufende Flüge behalten ihre Ankunft, der Vorrat je Flug bleibt,
Sonden sind nicht schneller. Die Flugdauern oben gelten ohne diese Verkürzung.

Die Karte legt `SystemPlacementService` an: Die fremden Systeme einer neuen Galaxie bilden eine Kette, das n-te liegt n Schritte von
der Heimat und 1 Schritt vom vorigen. Bei 5 Systemen also 1, 2, 3 und 4 Schritte. Jedes ist damit über Kolonien erreichbar, auch
wenn eines dazwischen ausfällt. Eine weitere Galaxie beginnt 2 Schritte rechts vom äußersten System,
Außencluster liegen als Block links von allem (T-370). Alte Spielstände bekommen die Positionen einmal beim Laden
(`DemoSession`): besiedelte Systeme zuerst, dann solche mit Schiffen, laufende Flüge behalten ihre Ankunftszeit.

## Wormhole-Travel-Shortcut (T-017b)

`WormholeRouteDetector::findRoute(originSystem, targetSystem)` prüft, ob ein
Wormhole-Pair zwischen Origin- und Target-System existiert (Wormhole im Origin,
Twin im Target).

Wenn gefunden + Player hat `wormhole.requiredTechSlug` (z.B. `ftl_warp`) auf
Level 1+: Travel-Time × **0.2** (= 5× schneller). `FlightPlanner`
multipliziert die Dauer des betroffenen Sprungs (nicht die Wege zum und vom Rand), je Sprung geprüft.

Ohne Tech: Fallback auf normale Inter-System-Reise (Wormhole-Pair existiert
zwar, aber Player kann es nicht nutzen — kein Hard-Block).

**Out of Scope** (Folge-Tickets): Cooldown pro Schiff nach Wormhole-Transit,
Treibstoff-Multiplier ×5 (T-066), Nebel-Detection-Hook (T-074).

## Ruine (T-361)

Stirbt die Kolonie aus, an der eine Flotte liegt ([planets.md](planets.md#ruine-t-361)):

- Fertige Schiffe ohne Flotte, die dort angedockt sind, kommen in eine neue angedockte Flotte am Planeten (`ColonyRuinService::evacuateShips()`). Die ID ist aus Planet und Zeitpunkt abgeleitet, ein langer Sprung ergibt also denselben Stand wie viele kurze. Die Schiffe gehören weiter dem Spieler.
- Flotten in einer Route bleiben in der Route. Stopps und Ziele zählen nur, solange sie dem Spieler gehören (`FleetRouteService`, `FlightRouter`).
- Nicht fertige Schiffe und Sonden im Bau fallen ohne Rückgabe weg. Fertige Sonden bleiben.

## Files

- `src/Fleet/Model/Fleet.php` (Entity, ManyToMany Ships via Ship.fleet_id, Planet oder Rand als Start/Ziel/Endziel, arrivedAt, status, consumptionPermille, `isAtOwnPlanet()` T-335)
- `src/Fleet/ValueObject/{FlightSegment,FlightSegmentKind}.php` (T-333)
- `src/SolarSystem/Service/PlanetOrbitService.php` (Umlaufbahnen, T-333)
- `src/Fleet/Exception/FleetAtRimException.php`, `FleetNotAtOwnPlanetException.php` (T-335)
- `src/Fleet/ValueObject/{FleetId,FleetStatus}.php`
- `src/Fleet/Command/{CreateFleet,MoveFleet,DisbandFleet}Command.php` + Handler
- `src/Fleet/Service/FlightPlanner.php` (Abschnitte, Flugdauer und Verbrauch mit Antrieb und Wormhole, Sprungkette, Weg zum nächsten eigenen Planeten)
- `src/Fleet/Service/DriveService.php`, `src/Fleet/ValueObject/{Drive,Drives,FlightPlan}.php` (T-295)
- `src/Fleet/Service/FleetMovementConfig.php` (Grundzeit nach Schritten und Umlaufbahn)
- `src/Fleet/ValueObject/ColonyFlight.php` (OUTBOUND, RETURNING)
- `src/SolarSystem/Service/SystemPlacementService.php` (Positionen der Systeme)
- `src/Ship/ValueObject/FleetSupplies.php` (Tanks und Fracht einer Flotte zusammen, T-328)
- `src/Ship/Service/ShipTankService.php` (prüft und füllt mit Fracht-Anteil), `src/Resource/Service/StockLedger.php` (`burnSupplies()`)
- `src/Fleet/ValueObject/FlightRoute.php` (`laterCargo`, `cargoUse`, `cargoHome`)
- `src/Fleet/Service/FleetArrivalService.php` (Tick-Resolver, public, vom Demo-CLI/T-044 gerufen)
- `src/Fleet/Service/FleetRouteService.php` (Tanken, Start, Weiterflug, Warten, Verlust, Abbruch; T-307; `routeFor()` wählt Kolonie-Routen nach T-317)
- `src/Fleet/Service/FlightRouter.php` (Routensuche über eigene Planeten; T-307; `suppliedRoute()` für Kolonieschiffe, T-317)
- `src/Fleet/Exception/StopoverSuppliesMissingException.php` (Kolonieschiff-Start ohne versorgte Route, T-317)
- `src/Fleet/Service/MoveFleetCommandService.php` (`planFlight()`, `assertReady()`, `tankDemand()` und `launch()` für Handelsrouten, die zwischen Planen und Start laden, T-341; `preview()` für Konsole und Web-Vorschau, `suggestions()` T-332)
- `src/Fleet/ValueObject/RouteName.php` (Schnellste, Größter Überschuss, Wenigste Stopps; T-332), `src/Fleet/ValueObject/StopRefuel.php` (T-332)
- `src/Fleet/Exception/RouteUnavailableException.php` (gewählte Route beim Start unmöglich, T-332)
- `src/Controller/ChosenStops.php` (Formularfeld `stops`, T-332)
- `templates/fleet/_route_choice.html.twig` (Auswahl der Route, T-332)
- `migrations/Version20261227000001.php` (`fleets.route_stops`, `route_changed`, T-332)
- `src/Fleet/Command/AbortFlightCommand{,Handler}.php`
- `migrations/Version20261224000011.php` (`fleets.route_destination_id`, `route_leg`, `route_legs`, `route_full_tank`)
- `migrations/Version20261225000001.php` bis `…003.php` (Rand-Spalten, `planets.orbit`, `last_own_planet_id` entfällt)

## Cross-Domain

- **Ship**: 1:N zu Fleet via `Ship.fleet_id`. Ship.isReady-Gate gilt für Create
- **Planet**: originPlanet (FK), Move-Target ist PlanetId oder SolarSystemId
- **SolarSystem**: Rand als Start, Ziel oder Endziel (FK)
- **POI/SpaceStation**: optional Fleet-Origin (T-185 später)

## Geplant

- **T-017b** Movement-Modifier (Nebel/Wormhole/Treibstoff)
- **T-103** Battle-Resolution-Engine konsumiert Fleets als Side-Aggregat
