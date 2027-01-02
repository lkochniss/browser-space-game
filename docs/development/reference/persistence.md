---
title: "Persistence"
date: 2026-12-31
description: "Ist-Stand: Persistence"
---

# Persistence

Doctrine ORM 3.x klassisch + Custom UUID-Types. MySQL 8 (Prod), In-Memory SQLite (Tests).

## Mapping

Attribute-Mapping über ganz `src/`, Entities liegen unter `src/<Domain>/Model/`.
Vollständige Liste: `bin/console doctrine:mapping:info --env=demo`. Je Entity gibt es einen UUID-Type
(`config/packages/doctrine.yaml`, 18 Types). Ausnahmen: `Common\Model\WorldClock` und `Tick\Model\WorldTicks` (`world_clock`, `world_ticks`, je eine Zeile,
Integer-ID), gelesen und geschrieben per DBAL in `StoredClock` und `WorldTickStore`.

## Custom Doctrine Types

`src/Common/Doctrine/Type/AbstractUuidType.php` — Basis. `getStringTypeDeclarationSQL([length: 36, fixed: true])` ergibt `CHAR(36)` auf MySQL und SQLite.

Beispiele:

| Name | Klasse | VO |
|------|--------|----|
| `player_id` | `PlayerIdType` | `Player\ValueObject\PlayerId` |
| `planet_id` | `PlanetIdType` | `Planet\ValueObject\PlanetId` |
| `building_id` | `BuildingIdType` | `Building\ValueObject\BuildingId` |
| `resource_id` | `ResourceIdType` | `Resource\ValueObject\ResourceId` |
| `resource_deposit_id` | `ResourceDepositIdType` | `Resource\ValueObject\ResourceDepositId` |
| `governor_post_id` | `GovernorPostIdType` | `Governor\ValueObject\GovernorPostId` |
| `stargate_id` | `StargateIdType` | `Stargate\ValueObject\StargateId` |

Registriert in `config/packages/doctrine.yaml` (`dbal.types`).

## Aggregate-Pattern

`Planet`/`Player` setzen Inverse-Seite über Helper:

```php
$planet->addBuilding($b);   // → $b->setPlanet($planet)
$planet->addResource($r);
$planet->addDeposit($d);
$player->claimPlanet($p);   // → $p->setPlayer($player)
```

Konstruktor von Building/Resource/ResourceDeposit ist Planet-frei (`setPlanet()`-Pattern). Begründung siehe `../adr/index.md`.

## Repositories

`src/<Domain>/Repository/<Entity>Repository.php` — extends `ServiceEntityRepository<Entity>`. Auto-wired via `repositoryClass: ...` Attribut auf Entity.

## Migrations

Pfad: `migrations/`. Namespace: `DoctrineMigrations`.

Initial-Migration `Version20260618000001` ist handgeschrieben (Schema-API). Folge-Migrations via:

```bash
bin/console doctrine:migrations:diff   # braucht laufenden MySQL
bin/console doctrine:migrations:migrate
```

**Jüngste Migrationen** (T-279, T-349, T-358, T-361, T-363, T-370, T-074, T-397, T-405, T-406):

- `Version20270102000002` (T-406): Tabelle `field_respawns` (vorgemerkte Asteroidenfelder, Fälligkeit, System), siehe [POI](poi.md#neuentstehen-t-406)
- `Version20270102000001` (T-405): `ships.salvage_amount_left`, `ships.salvage_until` (NULL: keine Grenze)
- `Version20270101000003` (T-397): `ships.shuttle_field_id`, `ships.shuttle_planet_id` (NULL: kein Pendelauftrag)
- `Version20270101000002` (T-074): `pois.nest_strength`, `pois.nest_returns_at`, `battles.defender_nest_id`
| Migration | Inhalt |
|-----------|--------|
| `Version20261231000004` | `solar_systems.gate_system_id` (CHAR(36), NULL: Startcluster; Index, FK auf `solar_systems`), T-370, siehe [stargate.md](stargate.md#außencluster-t-370) |
| `Version20261231000003` | Tabelle `stargates` (eine Zeile je Spieler), T-279, siehe [stargate.md](stargate.md#alte-spielstände) |
| `Version20261231000002` | `ships.population_bound` (integer, NULL: ganze Besatzung am Heimatplaneten gebunden), T-361 |
| `Version20261231000001` | `planets.ruined_at` (datetime, NULL: keine Ruine), `planets.ruin_days` (integer, Tage seit dem Aussterben), `buildings.condition_percent` (integer, NULL = 100), T-361. Alte leere Kolonien werden beim ersten Laden nachgerüstet (`abandonExtinctColonies()`, [Ruine](planets.md#ruine-t-361)) |
| `Version20261230000002` | Datenmigration: markiert Systeme mit eigenem Planeten, Schiff oder Flugziel als erkundet (`ExploredSystemsUpgrade`). Eigene Migration, weil sie die Spalte der vorigen braucht, T-363 |
| `Version20261230000001` | `player_system_discoveries.explored_at` (datetime, NULL: nur entdeckt), `probes.target_system_id`, `launched_by_id`, `arrives_at` (NULL ohne Start), T-363 |
| `Version20261229000002` | `governor_posts.task` (json, NULL: keine Aufgabe), `trade_routes.daily` (json, NULL: keine Tagesmenge), T-349. Bestehende Zeilen haben beide NULL |
| `Version20261229000001` | `fleets.return_supplies` (integer, NULL ohne Handelsroute: Rückflugvorrat je Schiff), `fleets.stranded_since` (datetime, NULL: die Flotte sitzt nicht fest), T-358. Bestehende Flotten haben beide NULL. Eine alte Flotte, die festsitzt, beginnt ihren Tag im ersten Welt-Tick nach der Migration |
| `Version20261228000001` | `trade_routes.last_departure_at` (datetime, NULL ohne Abflug), T-353 |
| `Version20261227000001` | `fleets.route_stops` (json, NULL ohne Wahl), `fleets.route_changed` (boolean), T-332 |
| `Version20261225000001` | `fleets.origin_rim_id`, `target_rim_id`, `route_rim_id` (FK auf `solar_systems`, Index), `planets.orbit` |
| `Version20261225000002` | Umlaufbahnen für vorhandene Planeten; Flotten an oder auf dem Weg zu nicht eigenen Planeten bekommen 54 von jedem Vorrat in den Tank |
| `Version20261225000003` | entfernt `fleets.last_own_planet_id`. Eigene Migration, sonst hielte Doctrine Löschen plus Anlegen für ein Umbenennen |

Ältere Demo-Spielstände bekommen die Spalten beim Laden nachgerüstet (siehe [demo.md](demo.md#aufbau-und-schutz-des-spielstands-t-250)).

**Kaputt (Stand 2026-12-24):** `doctrine:migrations:migrate` bricht ab, weil keine Migration die Tabellen
`active_research` und `player_research` anlegt. Tests und Demo bauen das Schema mit `SchemaTool` und merken es
nicht (siehe [Bug-Tickets](../../specs/bugs/index.md)).

## Tests

- **In-Memory SQLite** in `.env.test` (`DATABASE_URL="sqlite:///:memory:"`)
- `tests/Integration/IntegrationTestCase` boot-et Kernel und erzeugt Schema via `SchemaTool::createSchema(metadata)` pro Test
- Persistence-Tests in `tests/Persistence/`

## Wichtig

- Kein `setBuildings/setResources/setResourceDeposits/setPlanets`-Wholesale-Setter mehr — würde Doctrine `PersistentCollection` brechen. Stattdessen `addX()`/Collection-Methoden.
- `ClaimStartPlanetCommandService` persistiert + flusht nach Aggregat-Aufbau.
- `ResourceProductionProcessor` mutiert in-memory; `WorldTickService` umschließt jeden Welt-Tick mit `EntityManagerInterface::wrapInTransaction()`, eine Transaktion je Tick (T-209). Saubere Variante via Domain-Events (T-057) ist zukünftig möglich.
