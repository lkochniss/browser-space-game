---
title: "Discovery (Entdeckung und Erkundung)"
date: 2026-12-31
description: "Ist-Stand: Discovery in zwei Schritten, Teleskop entdeckt, Systemsonde erkundet"
---

# Discovery (Entdeckung und Erkundung)

## Zwei Schritte (T-018, T-363)

| Stufe | Wer setzt sie | Was der Spieler sieht | Ziel für Flug und Kolonie |
|-------|---------------|-----------------------|---------------------------|
| unbekannt | niemand | nichts (Zähler `N unbekannte Systeme`, nur Startcluster) | nein |
| entdeckt | Teleskop (`TelescopeDiscoveryService`), Heimatsystem beim Start, Sternentor Stufe 4 (Außencluster) | Name und Entfernung | nein |
| erkundet | Systemsonde (`ProbeArrivalService`) | Name, Entfernung, Planeten mit Typ, Größe, Vorkommen, besondere Orte | ja |

Nur erkundete Systeme sind Ziele. Unentdeckte stehen in keiner Zielliste.

Das Heimatsystem ist nach dem Claim erkundet (`ClaimStartPlanetCommandService`). Ein System, in dem der Spieler einen Planeten
besitzt, gilt immer als erkundet (`SystemExplorationService::isExplored()`), damit Schiffe dorthin finden.

## PlayerSystemDiscovery-Entity

```
id (DiscoveryId)
player_id (FK)
solar_system_id (FK)
discovered_at (datetime_immutable)
explored_at (datetime_immutable, NULL = nur entdeckt)

UNIQUE(player_id, solar_system_id)
```

Der Eintrag existiert = entdeckt. `explored_at` gesetzt = erkundet (`isExplored()`, `markExplored($at)`).

## Teleskop (`TelescopeDiscoveryService`)

| Methode | Zweck |
|---------|-------|
| `SystemExplorationService::markExplored(player, system)` | Idempotent. Heimatsystem beim Claim (T-363) |
| `runTickForPlayer(player, now?): int` | Pro Tick `N = Σ telescopeLevel` Systeme entdecken |

Auswahl (T-363): die unbekannten Systeme mit den **wenigsten Schritten vom Heimatsystem** (`HomeDistance`, `SolarSystem::stepsTo()`)
zuerst. Bei Gleichstand bleibt die Mischung aus Seed und Tick (`Randomizer`, Scope `telescope:<playerId>`).
Das Tempo (N je Tick) bleibt wie bisher.

`Planet::getTelescopeLevel($now)` aggregiert die wirksame Stufe aller TELESCOPE-Gebäude des Spielers. Siehe [buildings.md](buildings.md).

**Nur Startcluster (T-370):** Teleskop und Zähler der unbekannten Systeme sehen nur Systeme ohne Tor
(`SolarSystemRepository::findInStartClusters()`). Ein [Außencluster](stargate.md#außencluster-t-370) wird nur über das eigene
Sternentor entdeckt. Er taucht vorher in keiner Liste und keinem Zähler auf, der eines anderen Spielers nie.

## Erkundung (`SystemExplorationService`, T-363)

| Methode | Zweck |
|---------|-------|
| `isExplored(player, system)` | eigener Planet oder `explored_at` gesetzt |
| `assertExplored(player, target)` | Wirft `SystemNotExploredException` für Planet oder System in nicht erkundetem System. Aufgerufen in `MoveFleetCommandService::find()` und `ColonizePlanetCommandService::plan()` |
| `exploredSystems(player)` | erkundete Systeme (Discovery mit `explored_at` plus eigene Planeten) |
| `markExplored(player, system, at)` | entdeckt das System, falls nötig, und setzt `explored_at`. Speichert nicht selbst |

Die Prüfung steckt in den Spielaktionen, damit Web, Konsole, Vorschau und Vorschläge dieselbe Regel haben.

## Sichtbarkeit

`GalaxyOverviewService`: entdecktes, nicht erkundetes System liefert nur Name und Entfernung plus Sonden-Status und
Startauswahl. Erst erkundete Systeme liefern Planeten und Besitzer. Außensysteme stehen hinter den Startsystemen, ihre
Entfernung beginnt mit „Außencluster,“ (`HomeDistance::label()`, Web und Konsole), die Karte trägt `data-cluster` (T-370). `GalaxyOverviewService::isVisible()` gilt für Planeten.

Die Konsole zeigt Planeten nur für erkundete Systeme. `Planet kolonisieren` listet keine Planeten unentdeckter oder
nicht erkundeter Systeme.

## Alte Spielstände (T-363)

`ExploredSystemsUpgrade::statements()` läuft einmal je Spielstand:

- Systeme mit eigenem Planeten, eigenem Schiff (Flotte oder Station) oder Flugziel (Ziel, Zwischenstopp, Route) werden erkundet
- alle anderen entdeckten bleiben nur entdeckt
- Laufende Flüge kommen an

Es läuft in der Migration `Version20261230000002` (Daten) und bei `DemoSession` beim Laden. Die Spalte `explored_at` legt
`Version20261230000001` per Schema-API an, getrennt davon, weil die Spalte beim Ausführen der Daten schon da sein muss.

## Files

- `src/Discovery/Model/PlayerSystemDiscovery.php`
- `src/Discovery/Repository/PlayerSystemDiscoveryRepository.php` (`findByPlayer`, `findOneFor`, `isDiscovered`)
- `src/Discovery/Service/{TelescopeDiscoveryService,SystemExplorationService,ExploredSystemsUpgrade}.php`
- `src/Discovery/Exception/{SystemNotDiscoveredException,SystemNotExploredException,SystemAlreadyExploredException}.php`
- `src/Discovery/ValueObject/DiscoveryId.php`, `src/Common/Doctrine/Type/DiscoveryIdType.php`

## Cross-Domain

- **Building/TELESCOPE**: Quelle der Entdeckung (N je Tick)
- **Probe**: Quelle der Erkundung ([probes.md](probes.md))
- **Fleet und Planet**: Flug- und Kolonieziele prüfen `assertExplored` ([fleets.md](fleets.md), [planets.md](planets.md))
- **Tick**: Teleskop und Ankunft der Sonden laufen im Welt-Tick ([tick.md](tick.md))
- **Demo-CLI und Web**: Galaxie-Filter, Menü `Sonde losschicken` ([demo.md](demo.md))

## Geplant

- T-087 Fog-of-War: POI-Entdeckung, Tier-Levels
- Teleskop-Tempo nach dem ersten Spieltest
