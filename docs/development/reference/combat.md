---
title: "Combat"
date: 2027-01-01
description: "Ist-Stand: Combat"
---

# Combat

T-103 Foundation Battle-Resolver. PvE-only. PvP wird in einem späteren Epic geöffnet.

Stand: Der Spieler greift in Konsole und Web [Piratennester](#piratennester-t-074) an. Kämpfe gegen Flotten und Planeten
(`StartBattleCommand`) nutzen nur Tests. NPCs greifen nie selbst an.

## Piratennester (T-074)

Ein Nest ist ein POI (`PirateNest`, siehe [poi.md](poi.md#piratenest-t-074)) ohne Schiffe. Werte in `NestStrength`:

| Stärke | Ort | Hülle | Schaden je Runde | Beute (`getLoot()`) | Schrott LOW / MEDIUM / HIGH (`getScrap()`, T-396) |
|--------|-----|-------|------------------|---------------------|------------------------------------------------|
| schwach | Heimatsystem und das nächste andere System des Startclusters | 1500 | 60 | 300 Eisenbarren, 100 Stahl | 30 / 5 / 0 |
| stark | jedes System eines Außenclusters | 12000 | 800 | 3000 Eisenbarren, 1500 Stahl | 200 / 100 / 40 |

`AttackNestCommand(playerId, fleetId, nestId)` wirkt sofort. `AttackNestCommandService::findRefusal()` prüft auch für die
Anzeige. Ablehnungen (`NestAttackRefusedException`) ändern nichts:

| `NestAttackRefusal` | Wann |
|---------------------|------|
| `UNKNOWN_NEST` | keine solche POI |
| `NOT_STANDING` | besiegt und noch nicht zurück |
| `IN_TRANSIT` | Flotte im Flug |
| `NO_FLEET_IN_SYSTEM` | Flotte liegt weder an einem Planeten noch am Rand dieses Systems |
| `NO_WARSHIP` | kein Schiff mit `ShipClass` |

Eine fremde Flotte ergibt `FleetNotFoundException`.

- Sieg: `PirateNest::defeat()` setzt die Rückkehr zufällig 3 bis 5 Tage Spielzeit später (je Sieg neu). Beute und Schrott legt der `BattleResolver` in das [Feld der Schlacht](#schrott-t-396).
  Kampf, Nest und Feld werden gemeinsam gespeichert.
- Niederlage oder Unentschieden: Das Nest bleibt. Seine Hülle zählt nur innerhalb eines Kampfes, der nächste Angriff trifft
  auf die volle.
- `Battle::getAttackerLosses()` nennt verlorene Schiffe und das Schicksal ihrer Captains. Nicht gespeichert, nur für die
  Meldung (`BattleReport`).
- Anzeige: `NestOverviewService`. Konsole und Web siehe [demo.md](demo.md#piratennester-t-074).

## Battle-Entity

`App\Battle\Model\Battle` — persistiert nur End-Resultat (Status + Round-Count
+ Timestamps). Round-by-Round Replay-Log ist T-192 Out-of-Scope.

Felder:

| Feld | Wirkung |
|------|---------|
| `attacker: ?Player` | Angreifer (NULL für NPC-Player) |
| `attackerFleet: ?Fleet` | Fleet die Angriff initiiert |
| `defenderFleet: ?Fleet` | Defender-Fleet ODER |
| `defenderPlanet: ?Planet` | Planet-Defense-Target (mit T-068 Stats) ODER |
| `defenderNest: ?PirateNest` | Piratennest (T-074) |
| `location: ?SolarSystem` | System wo der Battle stattfindet |
| `status: BattleStatus` | RUNNING / ENDED_ATTACKER_WIN / ENDED_DEFENDER_WIN / DRAW |
| `rounds: int` | Anzahl gespielter Rounds (0..10) |

Genau eines der drei Defender-Felder ist gesetzt.

## Round-Engine (BattleResolver)

Synchroner Resolver. Loop bis max 10 Rounds oder eine Seite leer:

1. `attackerDamage = Σ ship.effectiveDamage` über alive Ships (mit Captain-Boost)
2. `defenderDamage = Σ ship.effectiveDamage` + Planet-`turretDamage + aaDamage` (T-068) + Schaden des Nests (T-074)
3. Damage gegen Defender:
   - Wenn `shieldHp > 0`: absorbed first, rest auf Ships
   - Piratennest: alles geht auf seine Hülle
   - Pro alive Ship: `damage_per_ship = floor(remaining / N_alive)`
4. Damage gegen Attacker: gleich, aber ohne Shield-Buffer (asymmetrisch
   zugunsten Defender)
5. Kill-Marker: `Ship.battleCurrentHp <= 0` → `em->remove($ship)`. Besatzung und Passagiere sterben
   (`StockLedger::loseShipPopulation()`: nur die wirklich gebundenen Stellen, `Ship::getPopulationBound()`, T-361),
   ihre Fracht ist weg. Vorher löscht `TradeRouteRepository::removeOf()` alle Routen des Schiffs,
   auch aktive (T-347, siehe [Handel](trade.md#fleet-binding))
6. Captain-Permadeath-Roll pro Killed Ship
7. Increment Round + Win-Check

Round-Limit (10) ohne Sieger → DRAW.

## Nach dem Kampf

- Überlebende Schiffe behalten ihren Schaden in `battleCurrentHp` (T-392), `null` heißt volle Hülle. Der nächste Kampf
  beginnt damit. Reparieren: [ships.md](ships.md#reparatur-t-392).
- Schiffe in Reparatur kämpfen nicht. Eine angreifende Flotte mit einem solchen Schiff wird abgelehnt.
- Eine Flotte ohne Schiffe wird aufgelöst. Wer auch immer eine Flotte löscht: `ForgetRemovedFleet` (Doctrine `preRemove`)
  entfernt vorher alle Verweise aus Kämpfen auf sie. Beendete Kämpfe können also ohne Flotte dastehen.

## Schrott (T-396)

Jedes zerstörte Schiff beider Seiten hinterlässt Schrott nach seiner Klasse (`WreckConfig::scrapOf()`, Mk-Tier egal):

| Schiff | `DEBRIS_LOW` | `DEBRIS_MEDIUM` | `DEBRIS_HIGH` |
|--------|--------------|-----------------|---------------|
| ohne Kampfklasse | 10 | 0 | 0 |
| Fregatte | 20 | 5 | 0 |
| Zerstörer | 30 | 15 | 2 |
| Kreuzer | 40 | 30 | 8 |
| Schlachtschiff | 60 | 50 | 20 |
| Träger | 60 | 50 | 25 |

- `BattleResolver::leaveDebris()` legt am Ende höchstens ein `DebrisField` in `Battle.location` an: Schrott aller zerstörten
  Schiffe, nach einem Sieg über ein Nest dazu dessen Beute und Schrott. Das gilt auch bei Niederlage und Unentschieden.
- Ohne Verluste und ohne besiegtes Nest entsteht kein Feld, ohne `location` auch nicht.
- `Battle::getDebrisField()` ist nicht gespeichert, nur für die Meldung (`BattleReport`).
- Weiter geht es mit Bergung ([ships.md](ships.md)) und [Recycling](resources.md#recycling-mechanik-t-021).

## Captain-Stats + Permadeath

`Ship::effectiveDamage = blueprint.damage × Crew.getStatsMultiplier()`. Captain
L10 = ×1.30 Damage. Crew-Boost ist nur aktiv wenn `Crew.status = ASSIGNED`.

Beim Schiff-Loss:

- `BattleRandomizer::roll() < ship.escapePodSurvivalChance` →
  Captain.unassign() (status=IDLE, assignedShip=null)
- sonst → `Captain.markDead()` (status=DEAD, assignedShip=null)

Pod-Chance per ShipClass-Familie (T-102):
Frigate 30 / Destroyer 50 / Cruiser 65 / Battleship 80 / Carrier 70.

`BattleRandomizer` ist injectable → Tests können mocken (roll=99 = stets fail,
roll=0 = stets survive).

## Defense-Buildings im Battle (T-068 Konsum)

`Planet::getDefenseStats($now)` liefert pro-Round `shieldHp` (live), `turretDamage`,
`aaDamage`, `sensorRange`. Resolver:

- Snapshotted `shieldHp` zu Battle-Start, reduziert ihn pro Round bei Defender-
  Treffer (Shield absorbiert vor Ship-Damage)
- Addiert `turretDamage + aaDamage` zur Defender-Side-Damage-Bilanz
- Wenn `Building.currentHp = 0` (durch Battle-Damage), zählt das Building nicht
  mehr zu `DefenseStats` — `Planet::getDefenseStats` filtert via `isOperational`

Foundation: `shieldHp` wird intern im Resolver tracked, NICHT auf
PLANETARY_SHIELD-Building.currentHp persistiert. T-103-Folge-Ticket (oder T-192
Replay) kann das ergänzen.

## StartBattleCommand

`StartBattleCommand(attackerFleetId, defenderFleetId?, defenderPlanetId?)`:

- Validation:
  - genau eines der beiden Defender-Felder gesetzt
  - Attacker-Fleet non-empty
  - Defender-Fleet non-empty (wenn gesetzt)
  - Ziel gehört nicht dem Angreifer (weder Flotte noch Planet)
  - weder Angreifer noch Verteidiger im Flug (`IN_TRANSIT`); an einem Zwischenstopp liegend zählt nicht als Flug
  - Attacker + Defender im selben SolarSystem; eine Flotte am Systemrand zählt zu diesem System
- Eine Ablehnung wirft `InvalidBattleTargetException` und ändert nichts
- Persist Battle-Entity (status=RUNNING, `startedAt` aus `ClockInterface`)
- Synchron `BattleResolver::resolve($battle)` aufrufen

## Captain-Skill-Trees (T-104b)

4 Spezialisierungen × 5 Tiers (20 Skills total). Captain bekommt 1 Skill-Punkt
pro Level (max 10), Player allokiert frei. Strikt sequenzielle Tier-Lock:
Tier-N braucht (N-1) Punkte im selben Tree. Permanent — kein Re-Spec.

| Tree | Effekt | Tier-1..5 Multi |
|------|--------|------------------|
| `BEAM_MASTER` | Damage in Standoff-Tactic (T-190) | 1.05 / 1.12 / 1.20 / 1.30 / 1.42 |
| `MISSILE_SPECIALIST` | Damage in Flanking-Tactic | 1.05 / 1.12 / 1.20 / 1.30 / 1.42 |
| `SHIELD_TACTICIAN` | Shield-HP in Front-Assault | 1.10 / 1.25 / 1.45 / 1.70 / 2.00 |
| `FLEET_COMMANDER` | Tactic-Counter-Boost auf Flotte | +0.04 / +0.08 / +0.12 / +0.16 / +0.20 |

### Storage

`Crew.skill_allocation` JSON-Column `Map<TreeName.value, int>`. Default `{}`.
Domain-Wrapper `SkillAllocation`-VO mit `getTier()`, `withIncrement()`,
`totalPoints()`.

### Allocate-Command

`AllocateSkillPointCommand(crewId, tree)`:

- `Crew.availableSkillPoints() = level - sum(allocation)` > 0
- `allocation[tree] < MAX_TIER (5)`
- Permanent

Wirft `InsufficientSkillPointsException` / `TierLockViolationException`.

### Read-API (Battle-Konsum, Foundation noch nicht gewired)

- `Crew::getSkillTier(tree): int`
- `Crew::getDamageMultiplier(tree): float` — Caller (T-190) entscheidet welcher
  Tree zur aktuellen Tactic passt
- `Crew::getShieldMultiplier(): float` — Shield-Tactician
- `Crew::getFleetCommanderTier(): int`

T-190/T-103-Folge wiring: BattleResolver iteriert Crew assigned to Ship,
multipliziert `getDamageMultiplier(matchingTree)` mit Ship-Damage. Foundation
T-104b expose nur die API.

### Fleet-Commander-Aura

Pro Flotte zählt EIN FC-Effekt: höchster `getFleetCommanderTier` aller Captains
in der Fleet. Tactic-Counter wird `×(1.3 + 0.04 × maxFcTier)`. Stacking
ausgeschlossen — Foundation Cap 5 Ships/Fleet.

Wiring in T-190 Tactic-RPS.

## Out of Scope (Folge-Tickets)

| Ticket | Scope |
|--------|-------|
| T-190 | Tactic-RPS-System (Front-Assault/Flanking/Hit-Run/Standoff ×1.3/×0.7) |
| T-191 | NPC-AI-Tactic-Heuristik |
| T-192 | Battle-Replay-Log-Persistence (Round-by-Round Events) |
| T-193 | Loot-Drop-Trigger (T-080 Integration) |
| T-088 | Munition-Verbrauch (BALLISTIC_AMMO/WARHEAD/PLASMA_CHARGE) |
| T-104b | _DONE Foundation: Allocation + Read-API; Battle-Wiring T-190-Folge_ |

## Files

- `src/Battle/Model/Battle.php`
- `src/Battle/ValueObject/{BattleId,BattleStatus,BattleLoss,DefenseStats,NestAttackRefusal}.php`
- `src/Battle/Service/{BattleResolver,BattleRandomizer,WreckConfig,StartBattleCommandService,AttackNestCommandService}.php`
- `src/Battle/Command/{StartBattle,AttackNest}Command{,Handler}.php`
- `src/Battle/EventListener/ForgetRemovedFleet.php`
- `src/GameState/Service/NestOverviewService.php`, `src/GameState/ValueObject/{NestStatus,BattleReport}.php`
- `src/Battle/Repository/BattleRepository.php`
- `src/Battle/Exception/InvalidBattleTargetException.php`
- Ship-Erweiterung: `Ship.battleCurrentHp` (T-103 Battle-State zwischen Rounds)

## Cross-Domain

| Domain | Wirkung |
|--------|---------|
| Ship (T-012/T-102) | Schiffe sind die Combat-Units; ShipBlueprint liefert hp/damage |
| Crew (T-104a) | Captain-Stats-Boost + Permadeath-Roll |
| Building (T-068) | Defense-Buildings (Shield/Turret/AA/Sensor) für Planet-Defense |
| Fleet (T-017) | Battle läuft zwischen Fleets im selben System |
| Planet (T-068) | `getDefenseStats` liefert Defender-Stats |
