---
title: "Player + Galaxy-Bootstrap"
date: 2026-12-31
description: "Ist-Stand: Player + Galaxy-Bootstrap"
---

# Player + Galaxy-Bootstrap

## Player-Aggregat

```
Player
 ├ id (PlayerId, UUID)
 ├ bubbleStatus: PlayerBubbleStatus (T-150, default BUBBLE)
 └ planets: Collection<Planet>   (1:N, Player.claimPlanet)
```

Player ist Aggregat-Wurzel für Planeten. Resources/Buildings/Pop hängen am
Planet, nicht am Player.

Höchstzahl der Planeten: 5, dazu `logistics_1` und [Sternentor](stargate.md) Stufe 1, siehe [planets.md](planets.md#planet-cap-pro-player-t-101).

## Bubble-Schutz (T-150)

Newbie-Schutz: jeder Player startet in `PlayerBubbleStatus::BUBBLE` und
verlässt diese Tutorial-Phase automatisch, sobald er den 2. Planeten
koloniert hat (`ColonyFlightService::arrive()`).

Foundation-Flag: bestehende Services können `$player->isInBubble()` lesen.
Skip-Effekte (Pirate-Spawn, Auction, Galaxy-Map-Filter, Notifications) und
Catch-Up-Mining-Multiplier sind in T-197 ausgelagert (warten auf
T-074/T-075/T-111/T-160/T-161).

Migration `Version20260622000003` setzt bestehende Player mit >= 2 Planeten
direkt auf EXITED (Backfill).

## Player-Background (T-122)

Pro Player optional `PlayerBackground` aus 5 Werten (40k-Imperial-Flavor):
- `IMPERIAL_NOBILITY` — +5% Reputation, -2% Mining
- `COMMON_BORN` — +5% Mining, -2% Reputation
- `TECH_ADEPT` — +5% RP, -2% Pop-Wachstum
- `VETERAN_PILOT` — +5% Schiff-Speed/Crit, -2% Pop-Wachstum
- `FRONTIER_BORN` — +5% Sonden-Range/Discovery, -2% Trade-Income

Default `NULL` = noch nicht gewählt (alle Multi ×1.0). Wahl via
`SetPlayerBackgroundCommand` (Demo-CLI Action "Herkunft wählen") ist **PERMANENT**
— `Player::setBackground()` wirft `BackgroundAlreadySetException` bei Re-Spec.

Foundation-only: Multiplier-Hooks (Mining/Rep/RP/Pop/Ship/Probe/Trade) folgen
in T-196. Onboarding-UI in T-046. Demo-CLI deckt Wahl-Flow interim ab.

Migration `Version20260622000005` fügt das nullable `background`-Feld.

## Player-Stats Foundation (T-096)

3 Lifetime-Counter direkt auf `Player` (pragmatisch — separate Entity wäre
Overengineering für 3 ints):

| Counter | Hook |
|---------|------|
| `statsBuildingsBuilt` | `BuildBuildingCommandService` nach Erfolg (Initial-Build, nicht Upgrade) |
| `statsPlanetsColonized` | `ColonyFlightService` bei Ankunft |
| `statsShipsBuilt` | `BuildShipCommandService` nach Erfolg |

Migration `Version20260622000006`. Tick-basierte Counter (Resource-Mining-Total),
Battle-Counters, FactionRep-Lifetime und XP-Aggregation folgen in T-188.

Demo CLI zeigt die Counter heute noch nicht im Status — Polish-Folge möglich.

## Bootstrap: ClaimStartPlanet (T-007 + T-008 + T-085 + T-018)

`ClaimStartPlanetCommand(playerId, planetId)` → `ClaimStartPlanetCommandService`:

1. **Player anlegen** + claim Start-Planet (TERRAN/MEDIUM, hardcoded für Onboarding)
2. **Start-Planet seeden**, siehe [Startausstattung](#startausstattung)
3. **Galaxy generieren** (T-007): 5 SolarSystems
   - System 0 = Start-System (enthält Start-Planet)
   - System 1-4 = random PlanetType+Size (ein System garantiert OCEAN, eines ICE oder VOLCANIC, siehe [planets.md](planets.md#generierung)), eigener seedRandomPlanet
4. **POIs spawnen**:
   - **AsteroidFields** (T-020): 0-2 pro System, 1-3 FINITE-Resources, 200.000-500.000 Amount je Rohstoff
   - **Nebulae** (T-022): 30% Chance pro System, Concealment 3-9
   - **Wormhole-Pair** (T-085): 1 Paar zwischen 2 random Systems, FTL-Tier-2-Lock
5. **Persistieren** (`em->flush`)
6. **T-018**: `SystemExplorationService::markExplored($player, $homeSystem)`, Heimat-System sofort erkundet (T-363)

## Startausstattung

`ClaimStartPlanetCommandService::seedStartPlanet()` (T-222):

| Was | Wert |
|-----|------|
| Gebäude, sofort fertig | HQ L1, HUB L1, IRON_MINE L5 (T-266) |
| Bevölkerung | 50 (Obergrenze 225) |
| Bestand | 600 IRON_ORE (T-318, vorher 300), 1.950 WATER und FOOD (T-305), 100 OXYGEN, COAL / COPPER_ORE / SILICON / ALUMINUM_ORE / TITANIUM_ORE / URANIUM_ORE 0 |
| Schüttgut-Anteile | IRON_ORE 55 % (2.131 Einheiten), COAL, COPPER_ORE und SILICON je 8 %, ALUMINUM_ORE, TITANIUM_ORE und URANIUM_ORE je 7 % (T-357) |
| Vorkommen | 5.256.000 IRON_ORE (T-318, vorher 3.504.000), 5.256.000 COAL, 2.803.200 COPPER_ORE, 2.102.400 SILICON, klein: 280.320 ALUMINUM_ORE, 140.160 TITANIUM_ORE, 70.080 URANIUM_ORE (T-292, siehe [planets.md](planets.md#laufzeit-der-vorkommen-t-255)) |

- Die 600 IRON_ORE reichen für `water_reclaimer`, `agri_dome` und `atmospheric_processor` (je 100). Diese
  baut der Spieler selbst. Ohne sie reicht der Startvorrat 96 Ticks (Bedarf 1.920, die Bevölkerung wächst dabei auf 225, T-305).
- Der HUB liefert den Strom (75), ohne ihn fördert die Eisenmine nichts. Sie verbraucht auf Stufe 5 15 davon.
- Die Start-Mine (Stufe 5) fördert 75 IRON_ORE je Tick (150 Eisen in 30 Minuten), bis zum Anteil von 2.131
  (55 % von 7.750 m³, Eisenerz 2 m³). Vom Start aus sind die drei Versorger und das `RESEARCH_LAB` aus dem Startvorrat
  bezahlbar (500 von 600 Erz), ohne Förderung. Ihr Vorkommen reicht bei Stufe 5 zwei Jahre.
- Ihr Ausbau auf L6 kostet 675 IRON_ORE (T-364) und 5 freie Bevölkerung und passt in den Startanteil. Eine zweite Eisenmine (50 IRON_ORE) ist billiger.
  Die Voraussetzung `IRON_MINE` L2 für `metallurgy` erfüllt die Start-Mine ohne Ausbau.
- Zu jedem Vorkommen gehört eine Bestandszeile, sonst bricht der Tick mit der passenden Mine ab.
  `StockLedger::createDeposit()` legt sie an (T-262).
- Die Kupfermine braucht `basic_mining`, die Siliziummine `advanced_mining`. Damit ist `RESEARCH_LAB` L2
  (300 IRON_ORE, 150 SILICON, 75 COPPER_ORE) vom Start aus erreichbar (T-252).
- Die Vorkommen reichen für Jahre (T-255) und sind im Einstieg kein Engpass.
- **Bekannte Lücke:** Der Weg ist eng. Nachgespielt ist er mit zwei Wasser- und zwei Nahrungsgebäuden. Ein Depot ist
  nicht nötig: Wasser und Nahrung haben eigene Lager (T-257), und jedes Erz füllt höchstens
  seinen [Anteil am Schüttgutlager](buildings.md#schüttgut-aufteilen-t-357). Dort pausiert die Mine,
  das Vorkommen bleibt erhalten (T-213).
- Die Kohlemine braucht `basic_mining`. Das `RESEARCH_LAB` L1 (200 IRON_ORE) und die Forschung (100 IRON_ORE)
  sind aus dem Startvorrat bzw. der Eisenförderung bezahlbar (T-251).
- Spielstände von vorher werden nicht nachgerüstet, außer mit Uran ([planets.md](planets.md#laufzeit-der-vorkommen-t-255)).

### Weg zur zweiten Kolonie (T-262)

Aluminium- und Titanmine (`advanced_mining`) liefern die Erze für die Werft. Nachgespielt in
`StartPlanetPlayableTest`. Eng ist dabei:

- Die Werft kostet 500 IRON_ORE. Das passt in den Eisen-Anteil. Auch ihre 200 ALUMINUM_ORE passen in den
  Startwert von 7 % (271), der Ausbau auf L2 (300) nicht mehr. Für [Grundgebäude](buildings.md#grundgebäude-bis-stufe-4-passen-ins-lager-t-364) reicht die Startaufteilung bis Stufe 4.
- Die 22 Bauplätze (MEDIUM 18 plus 4 für die Heimat, T-319) reichen für eine Minimalbelegung. Eine zweite Farm braucht HQ L2.
- Für die Besatzung braucht es freie Bevölkerung. Die Versorger müssen mehr erzeugen als die Bevölkerung am Limit verbraucht.

## Files

- `src/Player/Model/Player.php` (Entity)
- `src/Player/ValueObject/PlayerId.php`
- `src/Player/ValueObject/PlayerBubbleStatus.php` (T-150)
- `src/Player/ValueObject/PlayerBackground.php` (T-122)
- `src/Player/Command/SetPlayerBackgroundCommand.php` + Handler + Service (T-122)
- `src/Player/Exception/{BackgroundAlreadySetException,PlayerNotFoundException}.php`
- `src/Player/Repository/PlayerRepository.php`
- `src/Player/Command/{CreateNewPlayerCommand,...}.php`
- `src/Player/Service/{CreateNewPlayerService,...}.php`
- `src/Planet/Service/ClaimStartPlanetCommandService.php` (zentral, da Galaxy + Player + Planet zusammen)
- `src/Common/Doctrine/Type/PlayerIdType.php`

## Cross-Domain

- **Planet**: 1:N Ownership; Planet.player ManyToOne
- **SolarSystem**: Galaxy-Container, Foundation-Layer
- **POI**: alle POIs hängen an SolarSystem aus Galaxy-Init
- **Discovery (T-018)**: Initial-Hook für Heimat-System
- **Faction (T-073)**: Reputation-Anker, aktuell nicht aktiv genutzt

## Galaxy-Konstanten

| Konstante | Wert | Quelle |
|-----------|------|--------|
| `START_GALAXY_SYSTEM_COUNT` | 5 | T-007 |
| Freie Planeten im Heimatsystem | 3, die ersten 2 aus TERRAN, BARREN, VOLCANIC (mit Eisen) | T-283 |
| `START_POPULATION` | 50 | T-004 |
| `RENEWABLE_START_AMOUNT` | 100 W/F/O | T-001 |
| `START_DEPOSITS` | IRON_ORE, COAL, COPPER_ORE, SILICON; Menge aus `ResourceProductionConfig::getDepositAmount()` | T-255 |
| `START_IRON_STOCK` | 600 | T-222, T-318 |
| `ASTEROID_FIELD_MAX_PER_SYSTEM` | 2 | T-020 |
| `NEBULA_SPAWN_CHANCE_PERCENT` | 30 | T-022 |
| `WORMHOLE_PAIRS_PER_GALAXY` | 1 | T-085 |

## Heimatsystem (T-283)

`HomeSystemPlanetService::fill()` füllt das Heimatsystem auf vier Planeten auf (besiedelte zählen mit, es
wächst also nichts nach). Typ des dritten Planeten und alle Größen sind zufällig. Aufgerufen beim Claim und,
für alte Spielstände, beim Laden (`DemoSession::findPlayer()`, nur `demo`/`test`). Die übrigen vier Systeme
haben je einen Planeten.

## Geplant

- **T-036** User-Entity (Account, Player wird Spielfigur)
- **T-043** Trennung User und Player
- **T-196** Wirkung der Herkunft
- **T-197** Wirkung des Bubble-Schutzes
