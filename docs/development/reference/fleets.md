---
title: "Fleets"
date: 2026-12-25
description: "Ist-Stand: Fleets"
---

# Fleets

## Status-Machine

`FleetStatus::DOCKED` ↔ `IN_TRANSIT`:

```
DOCKED ──MoveFleet──▶ IN_TRANSIT ──FleetArrival(when arrivedAt ≤ now)──▶ DOCKED (target)
DOCKED ──Disband────▶ (deleted, ships docked at originPlanet)
```

Eine Route mit Zwischenstopps (T-307) liegt quer dazu als eigene Zustandsachse auf der Flotte: `routeDestination` (Endziel), `routeLeg`,
`routeLegs`, `routeFullTank`. Sie ist nur gesetzt, solange die Route läuft:

| Zustand | Status | `routeDestination` | Bedeutung |
|---------|--------|--------------------|-----------|
| Ohne Route | DOCKED / IN_TRANSIT | NULL | wie bisher |
| Etappe läuft | IN_TRANSIT | gesetzt | Ziel der Etappe ist `targetPlanet`, `routeLeg` von `routeLegs` |
| Wartet am Stopp | DOCKED | gesetzt | `isWaitingAtStopover()`: Flotte liegt an `originPlanet`, nächste Etappe fehlt noch Tank oder Bestand |
| Letzte Etappe | IN_TRANSIT | bleibt gesetzt bis zur Ankunft (Abbruch möglich); nur Direktflüge haben NULL | Ankunft am Endziel beendet die Route |

Übergänge: `launch()` setzt die Route, wenn mehr als eine Etappe nötig ist. `continueRoute()` startet die nächste Etappe
bei Ankunft an einem Stopp oder bei jedem Aufruf des wartenden Zustands. `endRoute()` beendet sie (Abbruch, Verlust, Ankunft am Endziel). Ob noch ein Stopp folgt, sagen `isFlyingToStopover()` und `isWaitingAtStopover()`, nicht `routeDestination`.

## CommandFlow (T-017)

| Command | Service | Effekt |
|---------|---------|--------|
| `CreateFleetCommand(playerId, shipIds)` | `CreateFleetCommandService` | Fleet aggregiert ≥1 Ships am selben Planet (alle DOCKED, isReady), Status=DOCKED, originPlanet gesetzt |
| `MoveFleetCommand(fleetId, targetPlanetId, fullTank = false)` | `MoveFleetCommandService` | Route suchen (T-307, siehe [Zwischenstopps](#zwischenstopps-t-307)); Status→IN_TRANSIT; `arrivedAt = now + travelDuration` der ersten Etappe (slowest-ship-speed via `FleetMovementConfig`); Ziele außerhalb der [Sprungweite](ships.md#antriebe-t-295) werden abgelehnt (T-295); Tanks werden für die erste Etappe und den Rückweg gefüllt (T-306) oder der Flug abgelehnt, zu nicht eigenen Planeten zählt der Heimweg mit ([ships.md](ships.md#tank-und-reichweite-t-287)); laufende Bergungen enden; Ships werden vom origin entkoppelt; ein wartendes Kolonieschiff fliegt danach als normale Flotte |
| `MoveFleetCommandService::preview()` | (kein Command) | Liefert Stopps, Dauer und Verbrauch der Route, ohne etwas zu ändern. Wirft dieselben Ablehnungen wie der Start. Nutzt die Konsole und die Vorschau der Web-Seite `/fleets/{id}/flight` ([demo](demo.md#web-schiffe-und-flotten-t-315)) |
| `AbortFlightCommand(playerId, fleetId)` | `FleetRouteService::abort()` | Beendet eine Route mit Zwischenstopps, siehe [Abbruch](#abbruch-t-307). Kolonieschiffe nutzen `AbortColonyFlightCommand` |
| `DisbandFleetCommand(fleetId)` | `DisbandFleetCommandService` | Fleet=DOCKED, sonst reject. Schiffe bleiben am originPlanet zurück, Fleet entfernt |

## FleetArrivalService (Tick-Loop)

Globaler Service (kein TickProcessor). `WorldTickService` ruft `resolveArrivedFleets($now)` vor jedem Tick und
am Ende des Sprungs auf ([tick.md](tick.md#welt-ticks-t-209)):

- Arbeitet die Ankünfte einzeln ab, früheste zuerst, und flusht nach jeder: die nächste Etappe kann vor anderen Ankünften enden (T-307)
- Pro Fleet: setzt Status=DOCKED, dockt alle Ships an `targetPlanet`, bucht den Verbrauch des Flugs vom Tank ab (T-287, T-295), originPlanet = targetPlanet
- Ist die Ankunft ein Zwischenstopp (`isFlyingToStopover()`) und die Flotte hat Schiffe, dockt sie dort an und startet mit `continueRoute()` zur Ankunftszeit
  weiter oder wartet. Ein großer Zeitsprung verliert so keine Etappe
- Flotten mit `colonyFlight` gründen bei Ankunft eine Kolonie oder kehren um (T-294, [ships.md](ships.md#kolonisation-t-014))
- Danach ruft er `continueRoute()` für alle wartenden Flotten (`findWaitingFleets()`): bei jedem Aufruf wird neu geprüft, ob der Tank reicht
- Returns Anzahl resolved; Zwischenstopps zählen nicht als Ankunft

## Zwischenstopps (T-307)

Liegt das Ziel außer Sprungweite oder außer Tankreichweite, sucht `FlightRouter` eine Route über **eigene Planeten** als Stopps.
Weil nur dort getankt werden darf, ist nur der eigene Planet ein Stopp. Fehlt dort Vorrat, wartet die Flotte, statt abzulehnen. Ausnahme: Kolonieschiffe prüfen den Vorrat schon beim Start, siehe [Kolonieschiffe: versorgte Route](#kolonieschiffe-versorgte-route-t-317).

**Wahl der Route** (`FlightRouter::route()`): Suche über die eigenen Planeten, Ziel eingeschlossen. Schnellste Route nach exakter Dauer,
bei Gleichstand die mit weniger Etappen. Zwischen gleichwertigen Stopps entscheidet der Tankvorrat, dann der Heimatplanet, dann die ID.
Die direkte Strecke ist ein Kandidat wie jede andere. Für Kolonieschiffe gilt eine eigene Suche (`suppliedRoute()`, T-317). Gibt es keine machbare Route, wird mit dem Grund des direkten Flugs abgelehnt, ohne Zustandsänderung.

**Start und Weiterflug** (`FleetRouteService`):

- `launch()` tankt für die erste Etappe und startet. Der Heimweg wird nur am letzten Etappenziel mitgetankt (`routeFullTank` wirkt dort)
- An jedem Zwischenstopp wird die Route ab dort neu gesucht. Verlorene und neue Planeten und neue Antriebe zählen sofort
- Fehlt Tank oder Bestand für die nächste Etappe, wartet die Flotte am Stopp (`DOCKED`, `routeDestination` gesetzt). Bei jedem Aufruf
  von `FleetArrivalService` wird erneut geprüft, sobald der Vorrat da ist, fliegt sie ohne weitere Aktion los
- Die Wartegründe (`waitingReason()`) nennt die Konsole, z. B. welcher Rohstoff fehlt

**Verlorener Stopp:** Ist der Planet nicht mehr eigen und reicht der Tank nicht weiter, fliegt die Flotte zum nächsten eigenen Planeten
(`FlightPlanner::nearestOwnPlanet()`) und bleibt dort, auch mit leerem Tank. Der Halt hat das Spiel gewählt (`retreat()`).
Kolonieschiffe kehren dabei als `RETURNING` zurück.

**Zerstörte Flotte unterwegs:** Hat die Flotte keine Schiffe mehr, endet die Route. Ein Kolonieschiff wird entfernt.

**Kolonieschiffe:** Auch sie fliegen Routen, nach der Regel unten. Wartet ein Kolonieschiff an einem Stopp, ist der Flug dorthin abgerechnet, und Abbruch
endet den Kolonieflug am Stopp (`ColonyFlightService`). Eine Flotte, die von Hand losgeschickt wird, fliegt mit Heimweg (`oneWay: false`).

**Abbruch** (`FleetRouteService::abort()`): nur für Flotten mit Route, keine Kolonieschiffe (dort `AbortColonyFlightCommand`).

- Wartend: die Route endet sofort, die Flotte bleibt am Stopp
- Im Flug: die Route endet am näheren eigenen Planeten, Start oder Ziel der laufenden Etappe. Der Rückweg dauert so lange, wie
  der Flug bisher gedauert hat (`turnBack()`). Abbruch ohne eigenen Planeten an beiden Enden liefert `NoFlightToAbortException`
  und ändert nichts

## Kolonieschiffe: versorgte Route (T-317)

Ein Kolonieschiff fliegt nur los, wenn jeder Stopp der Route Vorrat zum Tanken hat. Das gilt für Vorschau und Start
(`ColonizePlanetCommandService` ruft `FlightRouter::suppliedRoute()`) und für den Weiterflug am Stopp (`FleetRouteService::routeFor()`).

| Fall | Ergebnis |
|------|----------|
| Schnellste Route hat an jedem Stopp genug | Diese Route |
| Sonst: schnellste Route, deren Stopps alle genug haben | Diese Route, auch wenn sie langsamer ist |
| Beim Start keine versorgte Route | `StopoverSuppliesMissingException` (Planet, fehlende Rohstoffe). Nichts ändert sich |
| Ein Stopp wird während des Flugs leer, Schiff steht dort | Andere versorgte Route. Gibt es keine, fliegt das Schiff auf der schnellsten Route weiter, soweit der Tank reicht, und wartet am Stopp ohne Vorrat; reicht er nicht einmal für die nächste Etappe, wartet es dort wie eine normale Flotte |

- Bestand zählt so: Vorrat am Stopp zum Zeitpunkt des Starts (bzw. des Weiterflugs) plus der Tankinhalt, den das Schiff
  von Etappe zu Etappe behält. Spätere Produktion zählt nicht
- Jeder Stopp kommt auf einer Route höchstens einmal vor. Die Suche vergleicht Dauer, Tankinhalt und besuchte Stopps
- Normale Flotten sind unverändert: Start über `route()`, Warten am Stopp wie oben

## Travel-Duration

`FlightPlanner::flight(origin, target, player, speed)`:
- Slowest-Ship-Speed = MIN über alle Ship-Type-Speeds (T-017)
- Grundzeit: 30 min im selben System, sonst 6 h je Schritt (T-293), geteilt durch Tempo × Faktor des Antriebs
  (Systemantrieb bzw. Sternenantrieb samt Effizienz, [ships.md](ships.md#antriebe-t-295))
- Schritte = `SolarSystem::stepsTo()`: größerer Unterschied von `positionX` und `positionY`, schräg zählt wie gerade,
  zwischen zwei Systemen mindestens 1 (auch ohne Position)

Die Karte legt `SystemPlacementService` an: Die fremden Systeme einer neuen Galaxie bilden eine Kette, das n-te liegt n Schritte von
der Heimat und 1 Schritt vom vorigen. Bei 5 Systemen also 1, 2, 3 und 4 Schritte. Jedes ist damit über Kolonien erreichbar, auch
wenn eines dazwischen ausfällt. Eine weitere Galaxie beginnt 2 Schritte rechts vom äußersten System. Alte Spielstände bekommen die Positionen einmal beim Laden
(`DemoSession`): besiedelte Systeme zuerst, dann solche mit Schiffen, laufende Flüge behalten ihre Ankunftszeit.

## Wormhole-Travel-Shortcut (T-017b)

`WormholeRouteDetector::findRoute(originSystem, targetSystem)` prüft, ob ein
Wormhole-Pair zwischen Origin- und Target-System existiert (Wormhole im Origin,
Twin im Target).

Wenn gefunden + Player hat `wormhole.requiredTechSlug` (z.B. `ftl_warp`) auf
Level 1+: Travel-Time × **0.2** (= 5× schneller). `FlightPlanner`
multipliziert die Base-Duration nach den anderen Modifikatoren.

Ohne Tech: Fallback auf normale Inter-System-Reise (Wormhole-Pair existiert
zwar, aber Player kann es nicht nutzen — kein Hard-Block).

**Out of Scope** (Folge-Tickets): Cooldown pro Schiff nach Wormhole-Transit,
Treibstoff-Multiplier ×5 (T-066), Nebel-Detection-Hook (T-074).

## Files

- `src/Fleet/Model/Fleet.php` (Entity, ManyToMany Ships via Ship.fleet_id, originPlanet, arrivedAt, status, consumptionPermille, lastOwnPlanet)
- `src/Fleet/ValueObject/{FleetId,FleetStatus}.php`
- `src/Fleet/Command/{CreateFleet,MoveFleet,DisbandFleet}Command.php` + Handler
- `src/Fleet/Service/FlightPlanner.php` (Flugdauer und Verbrauch mit Antrieb und Wormhole, Sprungweite, Weg zum nächsten eigenen Planeten)
- `src/Fleet/Service/DriveService.php`, `src/Fleet/ValueObject/{Drive,Drives,FlightPlan}.php` (T-295)
- `src/Fleet/Service/FleetMovementConfig.php` (Grundzeit nach Schritten)
- `src/Fleet/ValueObject/ColonyFlight.php` (OUTBOUND, RETURNING)
- `src/SolarSystem/Service/SystemPlacementService.php` (Positionen der Systeme)
- `src/Fleet/Service/FleetArrivalService.php` (Tick-Resolver, public, vom Demo-CLI/T-044 gerufen)
- `src/Fleet/Service/FleetRouteService.php` (Tanken, Start, Weiterflug, Warten, Verlust, Abbruch; T-307; `routeFor()` wählt Kolonie-Routen nach T-317)
- `src/Fleet/Service/FlightRouter.php` (Routensuche über eigene Planeten; T-307; `suppliedRoute()` für Kolonieschiffe, T-317)
- `src/Fleet/Exception/StopoverSuppliesMissingException.php` (Kolonieschiff-Start ohne versorgte Route, T-317)
- `src/Fleet/Service/MoveFleetCommandService.php` (`preview()` für Konsole und Web-Vorschau)
- `src/Fleet/Command/AbortFlightCommand{,Handler}.php`
- `migrations/Version20261224000011.php` (`fleets.route_destination_id`, `route_leg`, `route_legs`, `route_full_tank`)

## Cross-Domain

- **Ship**: 1:N zu Fleet via `Ship.fleet_id`. Ship.isReady-Gate gilt für Create
- **Planet**: originPlanet (FK), Move-Target ist PlanetId
- **POI/SpaceStation**: optional Fleet-Origin (T-185 später)

## Geplant

- **T-017b** Movement-Modifier (Nebel/Wormhole/Treibstoff)
- **T-103** Battle-Resolution-Engine konsumiert Fleets als Side-Aggregat
- **T-044** Tick-Scheduler ersetzt Demo-CLI als Caller von `resolveArrivedFleets()`
