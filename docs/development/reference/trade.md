---
title: "Trade"
date: 2026-12-27
description: "Ist-Stand: Trade"
---

# Trade

T-110 Foundation Auto-Transport zwischen eigenen Planeten via TradeRoutes.
Cross-Player-Trade (Auction-House) = T-111, kein Scope hier.

Stand (T-290): Routen laufen in jedem [Welt-Tick](tick.md#welt-ticks-t-209) und nur dort. Weder Web noch Konsole können sie bisher
anlegen oder anzeigen (Web: T-341).

## TradeRoute-Entity

`App\Trade\Model\TradeRoute` — bindet ein Schiff dauerhaft an eine Loop
zwischen zwei eigenen Planeten.

| Feld | Wirkung |
|------|---------|
| `owner: Player` | Player (intra-player) |
| `sourcePlanet`, `targetPlanet: Planet` | Endpunkte |
| `boundShip: Ship` | gebundenes Schiff (1:1) |
| `outboundResource`, `outboundQty` | Hinflug-Cargo |
| `returnResource?`, `returnQty?` | Rückflug-Cargo (NULL = One-Way Fixed) |
| `status: TradeRouteStatus` | ACTIVE / SINGLE_TRIP / PAUSED / CANCELLED |
| `currentLeg: TradeRouteLeg` | AT_SOURCE / GOING_TO_TARGET / AT_TARGET / GOING_TO_SOURCE |
| `lastTripAt`, `tripCounter` | History. Jede Lieferung am Ziel und jede Rückkehr zählt einmal, eine volle Runde also 2 |
| `pauseReason` (Spalte `pause_reason`) | T-290: `TradeRoutePauseReason`, warum die Route pausiert. NULL, solange sie läuft, und bei Pausen von vorher |
| `outboundDelivered` (Spalte `outbound_delivered`) | T-290: Die Hinfracht dieser Runde ist abgeladen und gezählt. Verhindert, dass Warten am Ziel weiterzählt. Wird beim Abflug vom Ziel gelöscht (`startReturn()`) |
| `singleTrip` (Spalte `single_trip`) | T-240: Art der Route. Bleibt beim Pausieren erhalten, `resume()` stellt daraus `SINGLE_TRIP` oder `ACTIVE` wieder her |
| `resendFleet` (Spalte `resend_fleet`) | T-312: Route fortgesetzt, die Flotte muss noch zum Ziel der laufenden Etappe. Wird gelöscht, sobald die Flotte dort ist |

## Trip-Modi

| Modus | Verhalten |
|-------|-----------|
| `ACTIVE` (Fixed-Route) | source→target→source-Loop bis Cancel. Return optional |
| `SINGLE_TRIP` | One-Way source→target. Ship bleibt am Target. Route auto-cancels nach Outbound-Delivery |
| `PAUSED` | Processor skipped. Ship parkt an aktuellem Planeten oder bleibt in Transit (kein Halt mitten im Flug) |
| `CANCELLED` | Terminal. Ship aus Fleet entfernt + Solo-Fleet gelöscht, aber nur, wenn die Flotte an einem eigenen Planeten liegt (T-335). Sonst bleibt das Schiff in seiner Flotte |

## State-Machine (TradeRouteProcessor)

`TradeRouteProcessor::runTick($now)` ist ein globaler Tick-Service. `WorldTickService` ruft ihn in jedem Tick nach Ankünften,
Bergung und fälligem Bauabschluss, vor Produktion und Verbrauch: was eine Route abliefert, zählt schon in diesem Tick.
Pro Tick + Route: Loop bis State stabil (max 5 Iterations/Route). Reihenfolge der Routen: nach ID.

- **Tick-Zeit:** `$now` geht bis in `MoveFleetCommandService` (`__invoke`, `preview`, `tankDemand`) durch. Beim Nachholen steht die Uhr
  schon am Ende des Sprungs. Darum ergibt ein Sprung über N Ticks denselben Stand wie N einzelne.
- **Fehler:** Eine Exception pausiert nur ihre Route, die übrigen und der Tick laufen weiter. Unerwartete stehen im Log. Ausnahme: Hat
  ein Datenbankfehler den `EntityManager` geschlossen, wird sie weitergeworfen und der Tick zurückgerollt.

```
AT_SOURCE        → load outbound + MoveFleet → GOING_TO_TARGET
GOING_TO_TARGET  → wait for Fleet.DOCKED at target
AT_TARGET        → unload outbound (nur, wenn die Flotte am eigenen Ziel liegt, T-335)
                   Fracht noch an Bord → bleibt in AT_TARGET (T-240)
                   alles abgeladen → recordOutboundDelivery (einmal je Lieferung, T-290)
                   Single-Trip → CANCEL
                   has return → load return + Move → GOING_TO_SOURCE
                   no return → Move empty → GOING_TO_SOURCE
GOING_TO_SOURCE  → wait for Fleet.DOCKED at source
                   unload return (if any) → AT_SOURCE → loop
```

Loop-Mode: Wenn `AT_TARGET` → unload → load return → Move, dann ist
`GOING_TO_SOURCE` der neue Stand. Im selben Tick kann der Processor diese
Transitions chainen wenn alle Bedingungen erfüllt sind.

Graceful stops (kein State-Change, kein Throw):

- Source-Resource leer → Route bleibt in AT_SOURCE
- Tank und Bestand decken den Flug nicht (T-287) → Route wartet in AT_SOURCE bzw. AT_TARGET, ohne zu laden. Ist die
  Fracht Wasser, Nahrung oder Sauerstoff, geht der [Bedarf](ships.md#tank-und-reichweite-t-287) des Tanks vor
- Target-Volume voll (T-240) → abgeladen wird, was passt, der Rest bleibt an Bord. Die Route wartet in AT_TARGET, die Flotte liegt
  am Ziel, und lädt in jedem Tick nach, sobald Platz ist. Erst wenn die Hinfracht ganz abgeladen ist, zählt der Trip, die Route fährt
  zurück bzw. die Einzelfahrt endet. Ohne Raumhafen geht eine Teilmenge nur in ganzen Fünfern ab (`CargoLanding::wholeLots()`,
  4 kommen an): häppchenweises Nachladen verliert so nicht mehr als die 20 % aus T-331. Gilt nur für das Ziel: passt die Rückfracht an der Quelle nicht, läuft die Route weiter
  und der Rest bleibt an Bord. Solange die Route an der Quelle liegt, versucht sie jeden Tick, ihn abzuladen (T-290)
- Laden füllt bis zur eingestellten Menge auf, was schon an Bord ist, zählt mit (T-290): Reste wachsen nicht von Fahrt zu Fahrt
- Raumhafen (T-331): Das Ziel nimmt die Fracht nicht an (kein Raumhafen, Rohstoff landet nicht), Route wartet am Start, ohne zu laden
- Rückfracht, die die Quelle nicht annimmt → wird am Ziel nicht geladen, das Schiff fliegt leer zurück und die Fracht bleibt dort liegen
- Raumhafen verschwindet erst während der Fahrt → am Ziel bzw. bei der Rückkehr wird nichts entladen, die Route wartet, die Fracht bleibt an Bord
- Flotte kommt nicht mehr an, weil ihr Flug abgebrochen oder ein Zwischenstopp verloren wurde (T-307: Flotte DOCKED ohne
  `routeDestination`) → `PAUSED` (`TradeRoute::pause()`), kein Throw. Wieder aufgenommen wird nur durch `ResumeRouteCommand`
- Fortgesetzt, aber die Flotte liegt abseits der Etappe (T-312, `resend_fleet`) → kein Laden, kein Pausieren. Sobald die Flotte
  liegt und der Vorrat für den Flug reicht, schickt der Processor sie zum Ziel der Etappe. Reicht der Vorrat nicht, wartet die Route
  (`waitingCause()` nennt den Grund)
- Quelle gehört dem Spieler nicht mehr (T-290) → kein Laden, `PAUSED` mit `PLANET_LOST`
- Return-Resource am Target leer → Route bleibt in AT_TARGET
- Flotte liegt nicht am Ziel, obwohl die Route dort wartet (T-335: der Spieler hat sie woanders hingeschickt) → kein Entladen. Im Flug
  bleibt die Route in AT_TARGET, liegt die Flotte woanders ohne Route, `PAUSED`

## Pausengründe (T-290)

`TradeRoute::pause()` verlangt einen Grund. Pausiert die Route schon, bleibt der erste stehen. `resume()` und `cancel()` löschen ihn.
Den deutschen Satz liefert `RefusalText::forPausedRoute()`.

| Grund | Wann |
|-------|------|
| `PLAYER` | `PauseRouteCommand` |
| `FLEET_ELSEWHERE` | Flug abgebrochen oder Flotte woanders hingeschickt |
| `PLANET_LOST` | Flotte liegt richtig, der Planet gehört dem Spieler nicht mehr |
| `DRIVE_MISSING` | Flug in ein anderes System ohne passenden Antrieb |
| `OUT_OF_RANGE` | Sprungweite oder Tank reicht nicht, auch nicht mit Zwischenstopps |
| `ERROR` | unerwarteter Fehler, Einzelheiten im Log |

## Fleet-Binding

Beim Route-Create wird das Schiff in eine **dedizierte Solo-Fleet** gewrappt
(direkt im Service ohne `CreateFleetCommand`-Validation-Stack). Cancel-Route
detached das Ship aus dieser Fleet, aber nur, wenn die Fleet an einem eigenen Planeten liegt (T-335). Im Flug und am [Systemrand](fleets.md#abschnitte-und-systemrand-t-333) bleibt die Fleet, damit das Schiff ankommt; auf fremdem oder freiem Planeten bleibt sie, damit das Schiff nicht festsitzt. Ist die Fleet danach leer, wird sie removed. An einem eigenen Planeten danach auflösen.

Ship-Lock-Validation:

- `Ship.getFleet() === null` (kein Manual-Move parallel)
- `TradeRouteRepository::findByShip(ship) === null` (keine 2. Route)

## Commands

| Command | Effekt |
|---------|--------|
| `CreateFixedRouteCommand` | Erzeugt ACTIVE-Route + Solo-Fleet |
| `CreateSingleTripCommand` | Erzeugt SINGLE_TRIP-Route + Solo-Fleet |
| `PauseRouteCommand` | status → PAUSED |
| `ResumeRouteCommand` | PAUSED → ACTIVE bzw. SINGLE_TRIP, je nach Art der Route (sonst No-op, T-240). Liegt die Flotte abseits der Etappe, wird `resendFleet` gesetzt (T-312) |
| `CancelRouteCommand` | terminal; detached Ship + cleanup Fleet |

## Validation (Create)

- Source ≠ Target
- Source.player == playerId && Target.player == playerId
- Ship.player == playerId
- Ship.getFleet() === null (kein Double-Binding)
- Ship docked an Source
- Frachtvolumen des Schiffs reicht für outboundQty
- Das Ziel ist mit diesem Schiff erreichbar (T-290), Route wie bei jedem Flug über `FlightRouter`. Sonst `InterSystemTravelLockedException`,
  `JumpRangeExceededException` oder `FlightOutOfRangeException`. Fehlt nur Vorrat, wird die Route angelegt und wartet am Start

Exceptions: `InvalidTradeRouteException`, `ShipAlreadyBoundException`,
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
- `src/Trade/ValueObject/{TradeRouteId,TradeRouteStatus,TradeRouteLeg,TradeRoutePauseReason}.php`
- `src/Trade/Service/{CreateTradeRouteCommandService,TradeRouteProcessor}.php`
- `src/Trade/Command/{Create*,Pause,Resume,Cancel}*.php`
- `src/Trade/Repository/TradeRouteRepository.php`
- `src/Trade/Exception/*.php`
- Migration `Version20260624000005`
- Migration `Version20261227000002` (`trade_routes.resend_fleet`, T-312)
- Migration `Version20261227000003` (`trade_routes.single_trip`, T-240)
- Migration `Version20261227000004` (`trade_routes.pause_reason`, `trade_routes.outbound_delivered`, T-290)

## Cross-Domain

| Domain | Wirkung |
|--------|---------|
| Ship (T-012) | Ship.fleet wird durch Solo-Fleet gesetzt; Lock-Check |
| Fleet (T-017) | TradeRouteProcessor ruft `MoveFleetCommandService` mit der Tick-Zeit; FleetArrivalService materialisiert Ankünfte |
| Planet (T-177) | Volume-Cap je Lagerart (T-257) clampt Unload-Quantity via `maxAddableQuantity`: der Rest bleibt an Bord, anders als beim Entladen von Hand verfällt nichts (T-213) |
| Resource (T-002) | Umladen via `StockLedger` |
