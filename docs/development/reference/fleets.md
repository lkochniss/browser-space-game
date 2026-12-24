---
title: "Fleets"
date: 2026-12-24
description: "Ist-Stand: Fleets"
---

# Fleets

## Status-Machine

`FleetStatus::DOCKED` ↔ `IN_TRANSIT`:

```
DOCKED ──MoveFleet──▶ IN_TRANSIT ──FleetArrival(when arrivedAt ≤ now)──▶ DOCKED (target)
DOCKED ──Disband────▶ (deleted, ships docked at originPlanet)
```

## CommandFlow (T-017)

| Command | Service | Effekt |
|---------|---------|--------|
| `CreateFleetCommand(playerId, shipIds)` | `CreateFleetCommandService` | Fleet aggregiert ≥1 Ships am selben Planet (alle DOCKED, isReady), Status=DOCKED, originPlanet gesetzt |
| `MoveFleetCommand(fleetId, targetPlanetId)` | `MoveFleetCommandService` | Status→IN_TRANSIT; `arrivedAt = now + travelDuration` (slowest-ship-speed via `FleetMovementConfig`); Tanks werden gefüllt oder der Flug abgelehnt, zu nicht eigenen Planeten zählt der Heimweg mit ([ships.md](ships.md#tank-und-reichweite-t-287)); laufende Bergungen enden; Ships werden vom origin entkoppelt |
| `DisbandFleetCommand(fleetId)` | `DisbandFleetCommandService` | Fleet=DOCKED, sonst reject. Schiffe bleiben am originPlanet zurück, Fleet entfernt |

## FleetArrivalService (Tick-Loop)

Globaler Service (kein TickProcessor). `WorldTickService` ruft `resolveArrivedFleets($now)` vor jedem Tick und
am Ende des Sprungs auf ([tick.md](tick.md#welt-ticks-t-209)):

- Sucht alle Fleets mit `IN_TRANSIT && arrivedAt <= $now`
- Pro Fleet: setzt Status=DOCKED, dockt alle Ships an `targetPlanet`, bucht die Ticks des Flugs vom Tank ab (T-287), originPlanet = targetPlanet
- Returns Anzahl resolved

## Travel-Duration

`FleetMovementConfig::computeDuration(originPlanet, targetPlanet, ships)`:
- Slowest-Ship-Speed = MIN über alle Ship-Type-Speeds (T-017)
- Distance: aktuell konstant per Inter-System-Hop (Foundation, T-160 macht echte Galaxy-Map)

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

- `src/Fleet/Model/Fleet.php` (Entity, ManyToMany Ships via Ship.fleet_id, originPlanet, arrivedAt, status)
- `src/Fleet/ValueObject/{FleetId,FleetStatus}.php`
- `src/Fleet/Command/{CreateFleet,MoveFleet,DisbandFleet}Command.php` + Handler
- `src/Fleet/Service/FlightPlanner.php` (Flugdauer mit FTL und Wormhole, Weg zum nächsten eigenen Planeten)
- `src/Fleet/Service/FleetMovementConfig.php` (Speed pro ShipType, Distance-Stub)
- `src/Fleet/Service/FleetArrivalService.php` (Tick-Resolver, public, vom Demo-CLI/T-044 gerufen)

## Cross-Domain

- **Ship**: 1:N zu Fleet via `Ship.fleet_id`. Ship.isReady-Gate gilt für Create
- **Planet**: originPlanet (FK), Move-Target ist PlanetId
- **POI/SpaceStation**: optional Fleet-Origin (T-185 später)

## Geplant

- **T-017b** Movement-Modifier (Nebel/Wormhole/Treibstoff)
- **T-103** Battle-Resolution-Engine konsumiert Fleets als Side-Aggregat
- **T-044** Tick-Scheduler ersetzt Demo-CLI als Caller von `resolveArrivedFleets()`
