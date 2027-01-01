---
title: "Glossar (Deutsch → Code)"
date: 2026-12-31
description: "Spielbegriffe und ihre Namen im Code"
---

# Glossar (Deutsch → Code)

Oberfläche und Wiki sind deutsch, der Code ist englisch. Die deutschen Namen liefert `getLabel()` an `ResourceType`,
`BuildingType`, `ShipType`, `PlanetType`, `PlanetSize` und `StorageKind`.

## Welt und Kolonie

| Deutsch | Code |
|---------|------|
| Sonnensystem, Rand | `SolarSystem`, Rim (`origin_rim_id`, `target_rim_id`) |
| Startcluster, Außencluster (hinter dem Tor) | `ClusterKind::START`, `OUTER`, `SolarSystem::getGateSystem()` |
| Planet, Umlaufbahn | `Planet`, `orbit` |
| Bevölkerung, Arbeitskräfte | `Population`, `Workforce` |
| Gebäude, Bauplatz, Bauschlange | `Building`, Slot, Build Queue |
| Bauauftrag (laufend oder wartend) | `BuildOrder`, `BuildJob` (`BUILD`, `UPGRADE`, `DEMOLISH`) |
| Rohstoff, Erzeugnis | `ResourceType` mit `ResourceCategory` `FINITE`, `RENEWABLE`, `REFINED`, `DEBRIS` |
| Vorkommen | `ResourceDeposit` |
| Lager, Schüttgutlager, Lagerhaus | `StorageKind`, `BULK`, `WAREHOUSE` |
| Versorger | Renewable-Producer (`WATER_RECLAIMER`, `AGRI_DOME`, `ATMOSPHERIC_PROCESSOR`) |
| Industriewelt | `INDUSTRIAL_COMPLEX` |
| Heimat | `Planet::isHomePlanet()` |

## Raumfahrt und Spiel

| Deutsch | Code |
|---------|------|
| Schiff, Flotte | `Ship`, `Fleet` |
| Transporter, Kolonieschiff, Bergungsschiff | `ShipType` `TRANSPORT_*`, `COLONY_SHIP`, `SALVAGE`, `SALVAGE_LARGE` |
| Kampfschiff | `ShipClass` |
| Antrieb | `PropulsionType`, `Drive` |
| Sternentor, Stufe | `Stargate`, `StargateStage` ([stargate.md](stargate.md)) |
| Handelsroute, Zielmenge, Mindestbestand | `TradeRoute`, `RouteGood` |
| Fracht abwerfen, Bestand abwerfen | `JettisonCargoCommand`, `DiscardStockCommand` |
| Forschung, Fördertechnik | `ResearchNode`, `MiningResearch` |
| Gouverneur, Captain, Kader | `CrewType::GOVERNOR`, `CrewType::CAPTAIN`, `Crew` |
| Herkunft | `PlayerBackground` |
| Besondere Orte | POI: `AsteroidField`, `DebrisField`, `Nebula`, `Wormhole`, `SpaceStation` |
| Entdeckt, erkundet | `PlayerSystemDiscovery` ohne / mit `explored_at`, `SystemExplorationService` |
| Systemsonde | `ProbeType::SYSTEM`, Orbital- und Tiefenscan-Sonde (`ORBITAL`, `DEEP_SCAN`) sind nicht baubar |
| Tick, Spielzeit | `WorldTickStore`, `ClockInterface` |
