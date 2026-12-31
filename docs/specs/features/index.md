---
title: "Feature-Tickets"
date: 2026-12-24
description: "Ticket-Index features: Status und Abhängigkeiten"
---

# Feature-Tickets

| File | Type | Epic | Domain | Status | Blocked By | Summary |
|------|------|------|--------|--------|------------|---------|
| [001-renewable-resources.md](001-renewable-resources.md) | Feature | Foundation: Resources | Resource | Done | None | WATER/FOOD/OXYGEN als ResourceType; Start-Amount 100; Base-Werte gesetzt |
| [002-finite-resources-extend.md](002-finite-resources-extend.md) | Feature | Foundation: Resources | Resource | Done | None | 6 Erze + 6 Mines + Base-Werte gestaffelt; canProduce-Bug gefixt |
| [003-erzeugnis-eisenbarren.md](003-erzeugnis-eisenbarren.md) | Feature | Foundation: Resources | Resource | Done | T-002 | ResourceCategory + IRON_BAR + IRON_SMELTER + Refinement-Tick (2:1:1) (T-167 Status-Sync) |
| [004-population-entity.md](004-population-entity.md) | Feature | Foundation: Population | Planet | Done | None | Embeddable Population (total/assigned/cap) auf Planet + Migration |
| [005-population-consumption.md](005-population-consumption.md) | Feature | Foundation: Population | Planet | Done | T-001, T-004 | Pop-Verbrauch W/F + Logistic Growth + Mangel-Kill (free first) |
| [006-hub-building.md](006-hub-building.md) | Feature | Foundation: Buildings | Building | Done | T-004 | HUB BuildingType + Cap +50/Level + Auto-Recalc in addBuilding |
| [007-sonnensystem-domain.md](007-sonnensystem-domain.md) | Feature | Foundation: Galaxy | SolarSystem | Done | None | SolarSystem-Entity + Planet→System + 5-System-Galaxy beim Claim |
| [008-planet-types-sizes.md](008-planet-types-sizes.md) | Feature | Foundation: Planet Types | Planet | Done | None | 5 Sizes + 7 Types + Consumption-Multi + Type-basierte Deposits |
| [009-building-cost-construction.md](009-building-cost-construction.md) | Feature | Foundation: Buildings | Building | Done | T-004 | BuildingCost + BuildBuildingCommand + Pop-Bindung; Echtzeit-Stub |
| [010-building-upgrade.md](010-building-upgrade.md) | Feature | Foundation: Buildings | Building | Done | T-009 | UpgradeBuildingCommand + 2^level Skalierung + Cap-Recalc |
| [011-raumwerft.md](011-raumwerft.md) | Feature | Ships & Fleet | Building | Done | T-009 | SHIPYARD BuildingType + Cost/Duration + Planet::getShipyardLevel/hasShipyard |
| [012-raumschiff-base.md](012-raumschiff-base.md) | Feature | Ships & Fleet | Ship | Done | T-001, T-011 | Ship-Foundation + BuildShipCommand + ShipSupplyProcessor; ShipType-Stub GENERIC |
| [013-sonde-types.md](013-sonde-types.md) | Feature | Exploration & Probes | Probe | Done | T-012 | Probe-Domain (SYSTEM/ORBITAL/DEEP_SCAN) + PROBE_LAB Building + BuildProbeCommand |
| [014-kolonisationsschiff.md](014-kolonisationsschiff.md) | Feature | Ships & Fleet | Ship | Done | T-007, T-012 | COLONY_SHIP + ColonizePlanetCommand mit Pop-Transfer + ShipCostConfig-Refactor |
| [015-transportschiff.md](015-transportschiff.md) | Feature | Ships & Fleet | Ship | Done | T-012 | 3 Transport-Klassen + CargoManifest Embeddable + Load/Unload/DockCommands |
| [015b-station-cargo-transfer.md](015b-station-cargo-transfer.md) | Feature | Ships & Fleet | Ship | Done | T-015, T-023 | Ship.station-Field + LoadCargo/UnloadCargo branch für Station-Storage; Pop-Transfer skip |
| [015c-station-pop-transfer.md](015c-station-pop-transfer.md) | Feature | Ships & Fleet | Ship | Done | T-015b, T-185 | Pop-Transfer Ship ↔ Station via station.populationOnStation; Cap-Check defer T-185 |
| [016-bergungsschiff.md](016-bergungsschiff.md) | Feature | Ships & Fleet | Ship | Done | T-012, T-020 | ShipType::SALVAGE + Echtzeit-Salvage (50 Units/min) für AsteroidField + Field-Cleanup |
| [017-flotte-movement.md](017-flotte-movement.md) | Feature | Ships & Fleet | Fleet | Done | T-007, T-012 | Persistent-Fleet + Wallclock-Movement (Slowest-Ship-Speed) + FleetArrivalService; Magic-Dock-Cleanup |
| [017b-fleet-movement-modifiers.md](017b-fleet-movement-modifiers.md) | Feature | Ships & Fleet | Fleet | Done | T-017, T-022, T-085 | Wormhole-Travel ×0.2 wenn Pair zw. Systemen + Player hat Wormhole-Tech; Fallback ohne Tech = normal |
| [018-teleskop-discovery.md](018-teleskop-discovery.md) | Feature | Exploration & Probes | Probe | Done | T-007, T-019 | TELESCOPE-Building + PlayerSystemDiscovery + Tick-Reveal; Demo-Galaxy-Overview filtert auf entdeckte |
| [019-poi-system.md](019-poi-system.md) | Feature | POI System | POI | Done | T-007 | POI-Foundation (STI) + 7 PoiTypes + SolarSystem.pois |
| [020-asteroidenfeld.md](020-asteroidenfeld.md) | Feature | POI System | POI | Done | T-019 | AsteroidField POI-Subtype (STI) + Galaxy-Spawn 0-2 pro System mit FINITE-Erzen |
| [021-truemmerfeld-recycling.md](021-truemmerfeld-recycling.md) | Feature | POI System | POI | Done | T-019, T-103 | DebrisField POI + DEBRIS-ResourceTypes + RECYCLING_PLANT + RecyclingProcessor; Spawn via killShip + Fixture |
| [022-nebel-poi.md](022-nebel-poi.md) | Feature | POI System | POI | Done | T-019 | Nebula POI-Subtype (STI) + concealmentLevel + 30%-Galaxy-Spawn |
| [023-raumstation.md](023-raumstation.md) | Feature | POI System | POI | Done | T-007, T-011, T-019 | SpaceStation POI (max 1/System, Shipyard-L3-Gate, Storage 100k); Maintenance/Übernahme = T-185 |
| [185-station-maintenance-takeover.md](185-station-maintenance-takeover.md) | Feature | POI System | POI | Draft | T-023, T-005 | Station-Maintenance-Tick + Pop-Mortality + ABANDONED-State + ClaimAbandonedStationCommand |
| [024-raumschlacht.md](024-raumschlacht.md) | Feature | Combat & Battle | Ship | Won't Fix | T-017, T-021, T-073 | Abgelöst durch T-103 (T-167 Cleanup) |
| [025-forschung-framework.md](025-forschung-framework.md) | Feature | Research & Tech-Tree | Research | Done | None | Wallclock-Forschung Foundation: Node + Active/PlayerResearch + RESEARCH_LAB-Building + Demo-Action + Stub-Nodes |
| [025b-multi-lab-research-boost.md](025b-multi-lab-research-boost.md) | Feature | Research & Tech-Tree | Research | Done | T-025 | Auto-Aggregator (geometric decay 0.5); wird durch T-025c-Opt-In-Modell ersetzt |
| [025c-multi-lab-opt-in-with-cost.md](025c-multi-lab-opt-in-with-cost.md) | Feature | Research & Tech-Tree | Research | Done | T-025, T-025b | Opt-In Multi-Lab beim StartResearch: Geometric-Decay-Bonus + Flat/Quadratic-Cost-Penalty; JSON-Persistence frozen-at-start |
| [026-antriebstechnologie-tree.md](026-antriebstechnologie-tree.md) | Feature | Research & Tech-Tree | Research | Done | T-025 | 7 Antriebs-Nodes + Inter-System-Travel-Lock (ftl_hyperdrive); PropulsionType/Fuel via Folge |
| [026b-wormhole-tech-validation.md](026b-wormhole-tech-validation.md) | Feature | Research & Tech-Tree | Research | Won't Fix | T-026, T-085 | Durch T-017b absorbiert (Fallback-Semantik statt Hard-Block, User-Decision) |
| [026c-propulsion-type-field.md](026c-propulsion-type-field.md) | Feature | Ships & Fleet | Ship | Done | T-026 | Ship.propulsion (7 types) + research-gate beim Build + Speed-Multiplier-Stack mit ShipType |
| [027-planetologie-research.md](027-planetologie-research.md) | Feature | Research & Tech-Tree | Research | Draft | T-013, T-025 | Planetologie-Forschung (Sondendetails + Terraform-Gate) |
| [034-web-layer-bootstrap.md](034-web-layer-bootstrap.md) | Feature | Web Layer & Auth | User | Done | None | Web-Grundgerüst: Controller, Layout, Startseite in der Demo-Umgebung |
| [035-frontend-stack.md](035-frontend-stack.md) | Feature | Web Layer & Auth | User | Done | 034 | Frontend-Stack: AssetMapper und Tailwind, Stimulus vorbereitet |
| [036-user-entity-registration.md](036-user-entity-registration.md) | Feature | Web Layer & Auth | User | Draft | None | User-Entity + Registrierung |
| [037-login-logout-security.md](037-login-logout-security.md) | Feature | Web Layer & Auth | User | Draft | T-036 | Login/Logout via Symfony Security |
| [038-email-verification.md](038-email-verification.md) | Feature | Web Layer & Auth | User | Draft | T-036, T-040 | E-Mail-Verifizierung nach Registrierung |
| [039-password-reset.md](039-password-reset.md) | Feature | Web Layer & Auth | User | Draft | T-036, T-040 | Passwort-Reset Flow |
| [040-mailer-setup.md](040-mailer-setup.md) | Feature | Web Layer & Auth | User | Draft | None | Mailer (Mailpit Dev, SMTP Prod) |
| [041-user-profile-settings.md](041-user-profile-settings.md) | Feature | Web Layer & Auth | User | Draft | T-037 | User-Settings (E-Mail/Passwort ändern, Präferenzen) |
| [042-account-deletion-gdpr.md](042-account-deletion-gdpr.md) | Feature | Web Layer & Auth | User | Draft | T-041, T-043 | Account-Löschung + Datenexport (DSGVO) |
| [043-user-vs-player-separation.md](043-user-vs-player-separation.md) | Feature | Web Layer & Auth | User | Draft | T-036 | User (Account) ≠ Player (Spielfigur) Trennung |
| [044-tick-scheduler.md](044-tick-scheduler.md) | Feature | Web Layer & Auth | Tick | Done | 341 | Hintergrundlauf bucht fällige Ticks, Routen und Produktion laufen auch ohne Spieleraktion |
| [045-game-dashboard.md](045-game-dashboard.md) | Feature | Game UI | UI | Done | 035, 198 | Statusseite der Demo: Planet, Rohstoffe, Bevölkerung, Gebäude |
| [046-onboarding-flow.md](046-onboarding-flow.md) | Feature | Web Layer & Auth | User | Draft | T-037, T-043 | Erstanmeldung → Spielername + Start-Planet |
| [047-in-game-notifications.md](047-in-game-notifications.md) | Feature | Game UI | UI | Draft | T-043, T-045 | In-Game Benachrichtigungen (Glocken-Icon) |
| [048-security-hardening.md](048-security-hardening.md) | Feature | Web Layer & Auth | Common | Draft | None | Health-Check + Security-Headers + Rate-Limit |
| [049-dev-fixtures.md](049-dev-fixtures.md) | Feature | Web Layer & Auth | Common | Draft | T-036, T-043 | Doctrine Fixtures (Demo-User + Welt) — User-Teil blockiert von T-036 |
| [049a-world-fixtures.md](049a-world-fixtures.md) | Feature | Foundation: Galaxy | SolarSystem | Done | None | doctrine-fixtures-bundle + WorldFixture (5 Systems, deterministische POIs); User defer in T-049 |
| [050-legal-pages.md](050-legal-pages.md) | Feature | Web Layer & Auth | UI | Draft | None | Impressum / Datenschutz / ToS / Cookie-Banner |
| [051-logging-monitoring.md](051-logging-monitoring.md) | Feature | Web Layer & Auth | Common | Draft | None | Monolog-Channels + optional Sentry |
| [052-allianz-system.md](052-allianz-system.md) | Feature | Multiplayer | User | Draft | T-043, T-024 | Allianzen (Multiplayer) |
| [053-in-game-chat.md](053-in-game-chat.md) | Feature | Multiplayer | User | Draft | T-043, T-052 | DM + Allianz-Chat (Multiplayer) |
| [054-public-profile-leaderboard.md](054-public-profile-leaderboard.md) | Feature | Multiplayer | User | Draft | T-043 | Public Profile + Leaderboard |
| [055-admin-panel.md](055-admin-panel.md) | Feature | Web Layer & Auth | User | Draft | T-037 | EasyAdmin für User + Game-State |
| [056-i18n-setup.md](056-i18n-setup.md) | Feature | Web Layer & Auth | Common | Draft | None | DE/EN-Übersetzung Setup |
| [057-domain-events-foundation.md](057-domain-events-foundation.md) | Feature | Web Layer & Auth | Common | Draft | None | Messenger + Domain-Event-Bus + Outbox-Pattern |
| [061-storage-system.md](061-storage-system.md) | Feature | Storage Vision | Planet | Done | None | Storage-Cap live-computed (Base+Building); 6 Storage-Bldgs; Cap-Stop Production |
| [062-realtime-construction.md](062-realtime-construction.md) | Feature | Foundation: Buildings | Building | Done | T-009 | Wall-Clock Bauzeit + isReady-Gates + ConstructionCompletionProcessor |
| [063-planet-bonus-system.md](063-planet-bonus-system.md) | Feature | Foundation: Planet Types | Planet | Done | T-008 | Planet-Type-Boni (Mining-Multi pro Resource je Type) |
| [064-construction-speed-boost.md](064-construction-speed-boost.md) | Feature | Research & Tech-Tree | Research | Done | T-062, T-025, T-026 | construction_speed_1 (3 Levels) reduziert Bauzeit multiplikativ; Stack mit T-063 Planet-Type |
| [064b-construction-hub-building.md](064b-construction-hub-building.md) | Feature | Building System | Building | Done | T-064 | CONSTRUCTION_HUB Building (unique, slot-size 2); ×1.10/Level lokaler Speed-Multi, stackt mit T-063 + T-064 |
| [065-energy-system.md](065-energy-system.md) | Feature | Energy System | Building | Done | T-006, T-009 | Power-Net pro Planet — Hub-Reaktor + Power-Plants vs Consumer |
| [066-treibstoff-resource.md](066-treibstoff-resource.md) | Feature | Storage Vision | Resource | Draft | T-002, T-003 | H2 + Promethium als Fuel-Resources (isFuel-Flag); blocked by T-177 |
| [067-erzeugnis-tree-erweiterung.md](067-erzeugnis-tree-erweiterung.md) | Feature | Resources Tier-2/3 | Resource | Done | T-003 | Tier-2-Erzeugnisse (3 Bars + 5 Compounds) + 2 neue FINITE Erze + Snapshot-Single-Step-Cascade; Volume-Tabelle erweitert. T-072 superseded |
| [068-defense-buildings.md](068-defense-buildings.md) | Feature | Combat & Battle | Building | Done | T-065, T-067 | Shield/Turret/Sensor/AA für Planet-Defense; blocked by T-103 |
| [069-research-lab-tier.md](069-research-lab-tier.md) | Feature | Research & Tech-Tree | Research | Done | T-025, T-025c | ResearchNode.requiredLabLevel + Tier-Gate-Validation; Tier-1/2/3-Mapping; LabLevelTooLowException |
| [070-pop-qol-buildings.md](070-pop-qol-buildings.md) | Feature | Pop QoL | Building | Done | T-005, T-006, T-172 | 4 QoL-Foundation: Hospital +20 Pop/Lvl + Cultural-Center +2%/Lvl Mining/Refinement; Effekte in T-186 |
| [186-pop-qol-effects-extension.md](186-pop-qol-effects-extension.md) | Feature | Pop QoL | Building | Draft | T-070, T-005 | Hospital-Mangel-Tod + University-RP-Multi + Temple-Loyalty + Power-Consumption (Folge zu T-070) |
| [071-power-plants.md](071-power-plants.md) | Feature | Energy System | Building | Draft | T-065 | Solar/Fusion/Antimaterie-Reactor (3 Tiers) |
| [072-erzeugnis-production-buildings.md](072-erzeugnis-production-buildings.md) | Feature | Resources Tier-2/3 | Building | Won't Fix | T-067 | Durch T-067 abgedeckt; AI-Foundry gehört zu T-115 |
| [073-npc-faction-foundation.md](073-npc-faction-foundation.md) | Feature | NPC Factions | Faction | Done | None | Faction-Domain + lazy Reputation + 4 Seeds (Pirate/Renegade/Xenos/MerchantGuild); Migration + 4 Test-Suiten |
| [074-pirate-encounter-spawn.md](074-pirate-encounter-spawn.md) | Feature | NPC Factions | Faction | Draft | T-073, T-007, T-017 | Pirat-Random-Encounters in Systemen, Threat-skaliert |
| [075-renegade-xenos-outposts.md](075-renegade-xenos-outposts.md) | Feature | NPC Factions | POI | Draft | T-073, T-019 | Statische POI-Threats (Renegade-Stronghold/Xenos-Hive/Wormhole-Gate) |
| [076-galaxy-events.md](076-galaxy-events.md) | Feature | Galaxy Events | SolarSystem | Draft | T-007, T-019 | Limited-Time-Galaxy-Events (Warp-Storm, Anomalie, Invasion, Friedensfest) |
| [077-world-boss-raid-target.md](077-world-boss-raid-target.md) | Feature | NPC Factions | Faction | Draft | T-052, T-103, T-074, T-075 | Allianz-PvE-Bosse mit Multi-Player-Damage-Tracking |
| [078-faction-quest-storylines.md](078-faction-quest-storylines.md) | Feature | NPC Factions | Faction | Draft | T-073, T-120 | Faction-Story-Quests mit Reputation-Gates (separate von Onboarding/Daily) |
| [079-spy-heist-infiltration.md](079-spy-heist-infiltration.md) | Feature | NPC Factions | Faction | Draft | T-131, T-080 | Spy-Erweiterung — Heist + Long-Term-Infiltration (PvE-only) |
| [080-loot-system.md](080-loot-system.md) | Feature | NPC Factions | Faction | Draft | T-073, T-103 | Drop-Tabellen pro Faction, Resource/Tech-Fragment/Blueprint/Cosmetic |
| [081-heimat-schutz-anti-crush.md](081-heimat-schutz-anti-crush.md) | Feature | Game Balance | Planet | Done | T-007 | Heimat-Foundation: planets.is_home_planet flag + Auto-Mark beim Start-Claim; Effekte in T-187 |
| [187-home-protection-effects.md](187-home-protection-effects.md) | Feature | Game Balance | Planet | Draft | T-081, T-103, T-080 | Vault/Pop-Loss-Cap/Shield-Cooldown/Sensor-Warning (Hooks für T-103 Battle + T-080 Loot + T-068 Defense + T-161 Notif) |
| [082-interactive-demo-cli.md](082-interactive-demo-cli.md) | Feature | Demo CLI | Demo | Done | T-001, T-023, T-073, T-085, T-016, T-017, T-019, T-020, T-022, T-151 | Sandbox-CLI `app:demo:run` mit Choice-Menü für alle Game-Actions + Time-Travel |
| [082b-demo-cli-ux-polish.md](082b-demo-cli-ux-polish.md) | Feature | Demo CLI | Demo | Done | T-082 | Galaxy-Overview + Cost-Preview + Demo-Buff (Hub L1, 300 W/F/O) + Wormhole-Garantie |
| [082c-demo-goals.md](082c-demo-goals.md) | Feature | Demo CLI | Demo | Done | T-082b, T-021, T-014 | 5 fixe Demo-Goals (Hub L2, Mines, Recycling, Debris, 2. Planet) als On-Demand-Check |
| [082d-demo-action-log.md](082d-demo-action-log.md) | Feature | Demo CLI | Demo | Done | T-082, T-082b, T-082c | DemoActionLogger + StateSnapshotter + Export-Menu (JSONL, vollständige Snapshots, Backup-on-Reset) |
| [082e-demo-start-resource-buff.md](082e-demo-start-resource-buff.md) | Feature | Demo CLI | Demo | Done | T-082b | Start-Buff: 3000 IRON_ORE + 800 COAL + 400 CU + 300 SI + 200 IRON_BAR + 1500 W/F/O |
| [084-galactic-council.md](084-galactic-council.md) | Feature | Endgame | Faction | Draft | T-052, T-121, T-130 | Endgame-Influence-Voting auf Crusade-Targets / Galaxy-Boni |
| [085-wormhole-poi.md](085-wormhole-poi.md) | Feature | POI System | POI | Done | T-019 | Wormhole POI-Subtype mit Pair-Verlinkung + Galaxy-Pair-Spawn (Foundation) |
| [086-black-hole-poi.md](086-black-hole-poi.md) | Feature | POI System | POI | Draft | T-019, T-027 | Schwarzes-Loch + Antimaterie-Harvest (Tech-gated) |
| [087-fog-of-war.md](087-fog-of-war.md) | Feature | Exploration & Probes | Probe | Draft | T-018, T-007, T-013, T-019 | Player-spezifische Discovery-Levels (UNKNOWN/METADATA/SCANNED) |
| [088-combat-munition.md](088-combat-munition.md) | Feature | Combat & Battle | Resource | Ready | T-067, T-103, T-102, T-178 | BALLISTIC_AMMO/WARHEAD/PLASMA_CHARGE Verbrauch im Battle |
| [089-luxury-civilian-goods.md](089-luxury-civilian-goods.md) | Feature | Resources Tier-2/3 | Resource | Draft | T-005, T-067 | Pop-Tier-Layer (Working/Middle/Upper) + Civilian-Goods |
| [090-medicine-bio-resources.md](090-medicine-bio-resources.md) | Feature | Resources Tier-2/3 | Resource | Draft | T-005, T-070 | BIOMASS/PHARMA/VACCINE/CYBERNETIC-IMPLANT |
| [091-tier3-combat-components.md](091-tier3-combat-components.md) | Feature | Resources Tier-2/3 | Resource | Draft | T-067, T-115, T-102 | TARGETING_COMPUTER/REACTIVE_ARMOR/PLASMA_COIL/ECM/WARP_DRIVE_CORE |
| [092-rare-exotic-resources.md](092-rare-exotic-resources.md) | Feature | Resources Tier-2/3 | Resource | Draft | T-115, T-080, T-086 | XENOS_ARTIFACT/WARP_CRYSTAL/DARK_MATTER/VOID_ESSENCE/ANCIENT_DATA_CORE |
| [093-alliance-raumstation.md](093-alliance-raumstation.md) | Feature | Multiplayer | POI | Draft | T-023, T-052 | Allianz-Raumstation pro System (Repair/Trade/Defense-Hub) |
| [094-build-queue.md](094-build-queue.md) | Feature | Building System | Building | Done | T-009, T-062 | Parallel-Slot-Model (max 3); Cancel/Refund/Hub-Bonus/Forschungs-Slots deferred |
| [094b-build-queue-cancel-refund.md](094b-build-queue-cancel-refund.md) | Feature | Building System | Building | Done | T-094 | CancelBuildCommand: Initial=Delete, Upgrade=Level-1; 50% Resource + 100% Pop Refund |
| [094c-build-queue-slot-extensions.md](094c-build-queue-slot-extensions.md) | Feature | Building System | Building | Done | T-094, T-025 | HQ-Level +1 Parallel-Slot pro Lvl-5 (Cap 8); Logistics-Forschung in T-094d split |
| [094d-build-queue-logistics-research.md](094d-build-queue-logistics-research.md) | Feature | Building System | Building | Done | T-094, T-094c, T-025 | logistics_1 (3 Lvl, +1 Slot/Lvl) + BuildQueueCapCalculator; HQ+Logistics stack, Hard-Cap 8 |
| [095-auto-production-routing.md](095-auto-production-routing.md) | Feature | Trade & Economy | Trade | Draft | T-110 | Threshold-getriggerte Auto-Trade-Routes — Folge T-110 |
| [096-player-history-stats.md](096-player-history-stats.md) | Feature | Player Progression | Player | Done | T-014, T-009, T-012 | Stats-Foundation: 3 Player-Counter (buildings/planets/ships) + Hooks in 3 Command-Services; Tick-/Battle-Counters in T-188 |
| [188-stats-extension.md](188-stats-extension.md) | Feature | Player Progression | Player | Draft | T-096, T-103, T-080 | Resource-Mining-Total + Battle-Counters + FactionRep-Lifetime + XP-Aggregation (Folge zu T-096) |
| [097-pop-tier-buildings.md](097-pop-tier-buildings.md) | Feature | Pop QoL | Building | Draft | T-005, T-070, T-089, T-090 | GENEBANK/CLONING_VAT/CIVIC_CENTER/AGRI_DOME/WATER_RECLAIMER/ATMOSPHERIC_PROCESSOR |
| [097a-renewable-production-buildings.md](097a-renewable-production-buildings.md) | Feature | Pop QoL | Building | Done | T-009, T-061, T-062 | 3 Tier-0 Producer (WATER_RECLAIMER, AGRI_DOME, ATMOSPHERIC_PROCESSOR) + Processor; Pop-Survival selbsttragend |
| [098-specialist-tracks.md](098-specialist-tracks.md) | Feature | Player Progression | Player | Draft | T-025, T-046 | 5 Specialist-Tracks PERMANENT (+30%/-10% + Branch-Lock) |
| [099-threat-skalierung.md](099-threat-skalierung.md) | Feature | NPC Factions | Faction | Draft | T-074, T-075, T-096 | PlayerScore → PvE-Encounter-Difficulty-Adaptiv |
| [100-trade-hub-buildings.md](100-trade-hub-buildings.md) | Feature | Trade & Economy | Building | Blocked | T-110, T-111, T-112, T-177 | MARKETPLACE/SPACEPORT/CUSTOMS_HOUSE/WAREHOUSE/BAZAAR; blocked by T-177 |
| [101-planet-cap-per-player.md](101-planet-cap-per-player.md) | Feature | Game Balance | Planet | Done | T-014, T-094d | Planet-Cap Foundation: BASE 5 + logistics_1 Bonus, HARD_CAP 10; Colonize-Cap-Check; Demo-Status N/M |
| [189-planet-abandon-mechanic.md](189-planet-abandon-mechanic.md) | Feature | Game Balance | Planet | Draft | T-101 | Planet-Abandon-Mechanik (Folge zu T-101) — Resources/Buildings reset + Slot frei |
| [102-ship-classes-foundation.md](102-ship-classes-foundation.md) | Feature | Combat & Battle | Ship | Done | T-011, T-012, T-067, T-104a | 5 Combat × 3 Mk + 4 Spezial-Klassen, hohe Cost, Captain-Required |
| [103-battle-resolution-engine.md](103-battle-resolution-engine.md) | Feature | Combat & Battle | Ship | Done | T-102, T-068 | Round-based Auto-Resolution + Tactic-Counter (RPS-light) |
| [190-tactic-rps-system.md](190-tactic-rps-system.md) | Feature | Combat & Battle | Ship | Draft | T-103 | — |
| [191-npc-ai-tactic-heuristik.md](191-npc-ai-tactic-heuristik.md) | Feature | Combat & Battle | Ship | Draft | T-190 | — |
| [192-battle-replay-persistence.md](192-battle-replay-persistence.md) | Feature | Combat & Battle | Ship | Draft | T-103 | — |
| [193-loot-trigger-hook.md](193-loot-trigger-hook.md) | Feature | Combat & Battle | Ship | Draft | T-103, T-080 | — |
| [104a-crew-foundation.md](104a-crew-foundation.md) | Feature | Combat & Battle | Ship | Done | T-009, T-070 | Akademie + Officer-Quarters + Captain-Crew-Type |
| [104b-captain-skill-trees.md](104b-captain-skill-trees.md) | Feature | Combat & Battle | Ship | Done | T-104a, T-103 | Beam-Master/Missile-Spec/Shield-Tactician/Fleet-Commander |
| [194-other-crew-roles.md](194-other-crew-roles.md) | Feature | Combat & Battle | Ship | Ready | T-104a, T-110 | Forscher/Engineer/Diplomat (Lab-Boost/Maintenance/Reputation) |
| [105-ship-maintenance.md](105-ship-maintenance.md) | Feature | Ships & Fleet | Ship | Blocked | T-066, T-102, T-005, T-178, T-179 | Treibstoff + Crew-Versorgung; Stranding bei Mangel; blocked by T-178 |
| [106-diplomatic-buildings.md](106-diplomatic-buildings.md) | Feature | Resources Tier-2/3 | Building | Draft | T-073, T-052, T-194 | EMBASSY/COMM_ARRAY/CULTURAL_MISSION/INTELLIGENCE_HQ/TRANSLATOR_BUREAU |
| [107-manufacturing-buildings.md](107-manufacturing-buildings.md) | Feature | Resources Tier-2/3 | Building | Draft | T-067, T-088, T-089, T-090, T-091, T-115 | Bündel: ~20 Manufacturing-Buildings (Munition/Civilian/Bio/Tier-3-Combat/Tier-3-Resources) |
| [108-specialty-mining-buildings.md](108-specialty-mining-buildings.md) | Feature | Resources Tier-2/3 | Building | Draft | T-002, T-019, T-020, T-066 | ASTEROID_DRONE/DEEP_DRILL/ATMOSPHERIC_HARVESTER/ICE_DRILLER/VOLCANIC_TAPPER/LUNAR_PROCESSOR |
| [109-tier3-containment-storage.md](109-tier3-containment-storage.md) | Feature | Storage Vision | Building | Blocked | T-115, T-092, T-177, T-061 | ANTIMATTER_CONTAINMENT/AI_CORE_VAULT/ADAMANTIUM_DEPOT/VOID_CONTAINER/ARTIFACT_VAULT; blocked by T-177 |
| [110-trade-routes.md](110-trade-routes.md) | Feature | Trade & Economy | Trade | Done | T-015, T-014 | Auto-Transport eigene Planeten — Schiff-bound Routes |
| [195-route-refill-logic.md](195-route-refill-logic.md) | Feature | Trade & Economy | Trade | Draft | T-110, T-088, T-105 | — |
| [111-auction-house.md](111-auction-house.md) | Feature | Trade & Economy | Trade | Draft | T-110, T-073 | Galaxy-weit Auction + Lieferzeit via Transportschiff |
| [112-hybrid-pricing.md](112-hybrid-pricing.md) | Feature | Trade & Economy | Trade | Draft | T-111, T-073, T-007, T-023 | Need-Based-Pricing + Statische Handelsposten (Inventory-bound, nicht-übernehmbar) |
| [113-black-market.md](113-black-market.md) | Feature | Trade & Economy | Trade | Draft | T-131, T-073 | Renegade-Rep-Path → illegale Tech + Tier-3-Resources |
| [114-roving-trader-ships.md](114-roving-trader-ships.md) | Feature | Trade & Economy | Ship | Draft | T-112, T-073, T-007 | NPC-Trader-Schiffe Spawn/Despawn-Cycle (magic-spawn, kein Echtzeit-Movement) |
| [115-tier-3-resources.md](115-tier-3-resources.md) | Feature | Resources Tier-2/3 | Resource | Draft | T-067, T-086 | Plasteel/Adamantium/Plasma-Cell/AI-Core/Antimaterie |
| [116-mega-structures-foundation.md](116-mega-structures-foundation.md) | Feature | Mega Structures | Mega | Draft | T-115, T-027, T-052 | Genesis-Forge first; Allianz-built; Single-Use-Terraform |
| [117-alliance-research-community-goal.md](117-alliance-research-community-goal.md) | Feature | Multiplayer | Research | Draft | T-069, T-052, T-098 | Direkt-Donate-RP-an-Tech, kein zentraler Pool |
| [118-region-trade-arbitrage.md](118-region-trade-arbitrage.md) | Feature | Trade & Economy | Trade | Draft | T-112, T-114, T-007 | Galaxy-Trade-Regionen (Core/Civilian/Border/Frontier) mit Need-Profilen + Pricing-Bias |
| [119-mega-dyson-sphere.md](119-mega-dyson-sphere.md) | Feature | Mega Structures | Mega | Draft | T-116, T-115 | Mega-Folge: Dyson-Sphäre Power-Bonus |
| [120-quest-engine-onboarding.md](120-quest-engine-onboarding.md) | Feature | Quests & Engagement | Quest | Draft | T-046, T-073 | Quest-Engine-Foundation + 10 Onboarding-Quests |
| [121-crusade-system.md](121-crusade-system.md) | Feature | Endgame | Crusade | Draft | T-077, T-052, T-076 | 6-Wochen-Cycle, World-Boss + Top-3-Title (KEIN Mandate) |
| [122-player-background.md](122-player-background.md) | Feature | Player Progression | Player | Done | T-073 | Background-Foundation: 5-Enum + nullable Field + permanent Setter + Demo-CLI Action; Effect-Resolver in T-196 |
| [196-background-effect-resolver.md](196-background-effect-resolver.md) | Feature | Player Progression | Player | Draft | T-122, T-073 | 7 Multiplier-Hooks (Mining/Rep/RP/Pop/Ship/Probe/Trade) + Stack-Reihenfolge mit T-098 |
| [123-player-xp-career.md](123-player-xp-career.md) | Feature | Player Progression | Player | Draft | T-096 | Level 1-100, asymptotischer XP-Cost, Skill-Slot-Reservation |
| [124-mega-wormhole-generator.md](124-mega-wormhole-generator.md) | Feature | Mega Structures | Mega | Draft | T-116, T-085 | Mega-Folge: Künstliches Wurmloch zwischen 2 frei-gewählten Systems |
| [125-mega-stargate.md](125-mega-stargate.md) | Feature | Mega Structures | Mega | Draft | T-116, T-124 | Mega-Folge: Stargate-Network für Multi-Endpoint-Travel |
| [126-skill-slot-implementation.md](126-skill-slot-implementation.md) | Feature | Player Progression | Player | Draft | T-123 | Skill-Pick-Mechanik pro Player-Level (Folge T-123) |
| [127-tech-mining-industry-branch.md](127-tech-mining-industry-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-002, T-067, T-115 | Tech-Branch Mining/Industrie (5 Tier × 2 Nodes = 10) |
| [128-tech-shipbuilding-branch.md](128-tech-shipbuilding-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-011, T-102, T-091 | Tech-Branch Schiffbau (Mark-Tier-Unlock + Klassen-Lock) |
| [129-tech-energy-branch.md](129-tech-energy-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-065, T-066, T-071 | Tech-Branch Energie (Solar→Fusion→Antimatter→Zero-Point) |
| [130-alliance-treaties.md](130-alliance-treaties.md) | Feature | Multiplayer | User | Draft | T-052, T-121, T-110 | Crusade-Coalition + Resource-Federation MVP |
| [131-spy-system-foundation.md](131-spy-system-foundation.md) | Feature | NPC Factions | Faction | Draft | T-073, T-075, T-194 | Spy-Network + Recon/Sabotage gegen NPC-Outposts (PvE-only) |
| [132-alliance-research-pact.md](132-alliance-research-pact.md) | Feature | Multiplayer | Research | Draft | T-130, T-117 | Cross-Alliance-Research-Donation (Treaty-Folge zu T-130) |
| [133-alliance-defense-coalition.md](133-alliance-defense-coalition.md) | Feature | Multiplayer | User | Draft | T-130, T-153, T-068 | Joint-Defense gegen Outpost-Threats (Treaty-Folge zu T-130) |
| [134-tech-cybernetics-branch.md](134-tech-cybernetics-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-069, T-090, T-091 | Tech-Branch Kybernetik (AI-Core/Neural-Network/Cybernetic-Singularity) |
| [135-tech-diplomacy-branch.md](135-tech-diplomacy-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-073, T-194, T-106 | Tech-Branch Diplomatie (Embassy/Treaties/Pax-Imperialis) |
| [136-tech-logistics-branch.md](136-tech-logistics-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-094, T-110, T-101 | Tech-Branch Logistik (Bau-Queue/Trade-Routes/Planet-Cap-Skalierung) |
| [137-tech-defense-branch.md](137-tech-defense-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-068, T-081 | Tech-Branch Defense (Shield/Turret/Fortress-Doctrine) |
| [138-tech-xenobiology-branch.md](138-tech-xenobiology-branch.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-073, T-090, T-092 | Tech-Branch Xenobiologie (Xenos-Loot/Hybrid-Genetics/Genetic-Renaissance) |
| [139-tech-tree-master-design.md](139-tech-tree-master-design.md) | Feature | Research & Tech-Tree | Research | Draft | T-025, T-026, T-027, T-127, T-128, T-129, T-134, T-135, T-136, T-137, T-138 | Meta-Ticket: alle 10 Tech-Branches + Branch-Lock-Konsistenz |
| [140-daily-weekly-quests.md](140-daily-weekly-quests.md) | Feature | Quests & Engagement | Quest | Draft | T-120, T-096 | 3 Daily + 1 Weekly Quest-Generierung adaptiv |
| [141-achievement-system.md](141-achievement-system.md) | Feature | Quests & Engagement | Player | Draft | T-096 | 100+ Achievements, NUR Cosmetic (Title/Banner) |
| [142-login-streak.md](142-login-streak.md) | Feature | Quests & Engagement | Player | Draft | T-037 | 7-Tage-Cycle Login-Belohnung, Cycle wiederholt |
| [143-cosmetics-inventory-system.md](143-cosmetics-inventory-system.md) | Feature | Player Progression | Player | Draft | T-141, T-080 | Title/Banner/Frame/Schiff-Skin/Building-Skin Equip-Slots |
| [150-bubble-protection.md](150-bubble-protection.md) | Feature | Game Balance | Player | Done | T-014 | Bubble-Foundation: PlayerBubbleStatus + Auto-Exit nach 2. Planet-Claim; Effekte+CatchUp in T-197 |
| [197-bubble-effects-and-catchup.md](197-bubble-effects-and-catchup.md) | Feature | Game Balance | Player | Draft | T-150, T-074 | Bubble-Skip-Effekte in T-074/T-075/T-111/T-160 + Catch-Up-Mining-Multiplier 14d ×1.5 |
| [151-soft-cap-diminishing-returns.md](151-soft-cap-diminishing-returns.md) | Feature | Game Balance | Common | Done | T-005, T-009, T-061 | SoftCapConfig (Pop/Building-Lvl/Stockpile) + 3 Hook-Stellen |
| [152-inactivity-protection.md](152-inactivity-protection.md) | Feature | Game Balance | Player | Draft | T-037, T-074 | 7d/30d/90d-Stages + Vacation-Welcome-Pack |
| [153-alliance-rescue.md](153-alliance-rescue.md) | Feature | Multiplayer | User | Draft | T-052, T-105 | Stranded-Rescue + Defense-Reinforcement zwischen Allianz-Members |
| [160-galaxy-map.md](160-galaxy-map.md) | Feature | Game UI | UI | Draft | T-034, T-035, T-087 | Interaktive Map (SVG-MVP, Stimulus-controlled, Fog-of-War) |
| [161-notifications.md](161-notifications.md) | Feature | Game UI | UI | Draft | T-034, T-047 | In-Game-Bell + optional PWA-Web-Push |
| [162-build-templates.md](162-build-templates.md) | Feature | Game UI | Building | Draft | T-094, T-034 | Build-Templates speichern/applizieren auf neue Planeten |
| [163-strategy-forecast-dashboard.md](163-strategy-forecast-dashboard.md) | Feature | Game UI | UI | Draft | T-045 | Resource-Forecast/Build-ETAs/ROI-Calculator/Threat-Indicator |
| [164-battle-replay-ui.md](164-battle-replay-ui.md) | Feature | Game UI | UI | Draft | T-103 | Battle-Replay (Table-MVP, Animated-Folge) |
| [165-settings-personalization.md](165-settings-personalization.md) | Feature | Game UI | UI | Draft | T-041 | UI-Theme/Default-Tactic/Galaxy-Filter/Notification-Prefs |
| [166-animated-battle-replay.md](166-animated-battle-replay.md) | Feature | Game UI | UI | Draft | T-164, T-103 | Animated-Battle-Replay-View (Folge zu T-164) |
| [170-tech-tree-building-research-gating.md](170-tech-tree-building-research-gating.md) | Feature | Research & Tech-Tree | Research | Done | T-009, T-025 | Tech-Tree Foundation: Buildings via Research locked, Research via Building-Vorhandensein gated; 6 Tier-1-Nodes, 13 Buildings gated |
| [171-building-uniqueness-slot-concept.md](171-building-uniqueness-slot-concept.md) | Feature | Building System | Building | Done | T-009, T-094, T-170 | 6 Strategic-Unique + Slot-Size pro Building (1-3) + Slot-Cap pro PlanetSize (8-40) |
| [172-hq-vs-hub-refactor.md](172-hq-vs-hub-refactor.md) | Feature | Building System | Building | Done | T-006, T-171 | HQ (unique, slot-3, +25 Pop, Storage, Slot-Bonus capped); HUB (multi, slot-1, +100 Pop); CONSTRUCTION_YARD rename |
| [173-hq-building-level-cap.md](173-hq-building-level-cap.md) | Feature | Building System | Building | Ready | T-172 | HQ-Level cappt Building-Level + steile HQ-Cost-Curve + lokaler Build-Speed-Bonus |
| [175-pirate-station-spawn.md](175-pirate-station-spawn.md) | Feature | NPC Factions | POI | Draft | T-073, T-049a, T-023 | Galaxy-Bootstrap-Spawn von Pirate-owned + ABANDONED Stations (Lost-Tech-Lore) |
| [176-pirate-station-takeover.md](176-pirate-station-takeover.md) | Feature | NPC Factions | POI | Draft | T-185, T-073, T-103 | Pirate-Takeover ABANDONED → Pirate + Combat-Capture-Mechanik (zweistufig) |
| [177-generic-storage-refactor.md](177-generic-storage-refactor.md) | Feature | Storage Vision | Planet | Done | T-180 | Generic Volume-Storage Planet (m³) + WAREHOUSE konsolidiert 6 T-061-Buildings; Volume-Cap-Stop für Production; canAddItem/maxAddableQuantity. T-061 superseded |
| [178-ship-cargo-universal.md](178-ship-cargo-universal.md) | Feature | Storage Vision | Ship | Done | T-177, T-180 | Ship-Cargo-Universal: alle Schiffe haben m³-Volume-Cargo; CargoManifest→ShipCargo |
| [179-pop-as-storage-item.md](179-pop-as-storage-item.md) | Feature | Storage Vision | Planet | Draft | T-177, T-178, T-180 | Pop wird Storage-Item mit hohem Size-Multi; T-004/T-005 refactored; blocked by T-178 |
| [180-resource-volume-config.md](180-resource-volume-config.md) | Feature | Storage Vision | Resource | Done | None | ResourceVolumeConfig (m³/Unit für 14 ResourceTypes + Pop=10); Foundation für T-177ff Generic-Storage |
| [181-resource-volume-debug-command.md](181-resource-volume-debug-command.md) | Feature | Storage Vision | Resource | Done | T-180 | `app:debug:resource-volume` Symfony-Command — Volume-Tabelle sortiert + Beispiel-Profile |
| [183-station-generic-storage.md](183-station-generic-storage.md) | Feature | Storage Vision | POI | Blocked | T-180, T-177, T-023, T-185 | Station-Generic-Volume-Storage (analog T-177 Planet); blocked by T-177 + T-180 |
| [184-docked-ship-supply-planet-only.md](184-docked-ship-supply-planet-only.md) | Feature | Storage Vision | Ship | Draft | None | Docked-Ship Life-Support nutzt nur Planet-Storage, kein Ship-Cargo-Fallback mehr (vereinfacht T-178-Cargo-Mental-Model) |
| [198-gemeinsame-spielsitzung-fuer-konsole-und-web.md](198-gemeinsame-spielsitzung-fuer-konsole-und-web.md) | Feature | Web Demo | Demo | Done | None | Spieler-Bootstrap, Zeit vorspulen und Status-Daten aus InteractiveDemoCommand in Services ziehen, die Web und Konsole nutzen |
| [199-gespeicherte-weltuhr.md](199-gespeicherte-weltuhr.md) | Feature | Time Core | Tick | Done | None | Eine persistierte Uhr mit Offset statt AdjustableClock ab Jetzt, damit Vorspulen Neustarts und Web-Requests überlebt |
| [200-web-gebaeude-bauen-ausbauen-abbrechen.md](200-web-gebaeude-bauen-ausbauen-abbrechen.md) | Feature | Web Demo | Building | Done | 045 | Auf der Statusseite Gebäude bauen und ausbauen, laufende Aufträge abbrechen, mit Kosten und Sperrgrund |
| [201-web-zeit-vorspulen.md](201-web-zeit-vorspulen.md) | Feature | Web Demo | Tick | Done | 045, 199 | Knöpfe +15 min, +1 h, +4 h, +1 Tag auf der Statusseite, Anzeige der Spielzeit und Restzeiten |
| [202-web-forschung.md](202-web-forschung.md) | Feature | Web Demo | Research | Draft | 200 | Forschungsbaum mit Stand, Kosten, Voraussetzungen; Forschung starten inklusive Booster-Labs |
| [203-web-schiffe-und-sonden-bauen.md](203-web-schiffe-und-sonden-bauen.md) | Feature | Web Demo | Ship | Draft | 200 | Schiffs- und Sondenbau mit Voraussetzungen, Liste der Schiffe mit Fracht |
| [204-web-flotten-fracht-bergung-kolonisation.md](204-web-flotten-fracht-bergung-kolonisation.md) | Feature | Web Demo | Fleet | Draft | 200 | Flotten bilden und bewegen, laden und entladen, Salvage starten und stoppen, Planet kolonisieren |
| [205-web-galaxie-uebersicht.md](205-web-galaxie-uebersicht.md) | Feature | Web Demo | SolarSystem | Draft | 200 | Liste der entdeckten Systeme mit Planeten und POIs |
| [206-web-crew-und-herkunft.md](206-web-crew-und-herkunft.md) | Feature | Web Demo | Ship | Draft | 200 | Captain ausbilden, zuweisen, boosten; Spieler-Herkunft einmalig wählen |
| [207-web-ziele-protokoll-zuruecksetzen.md](207-web-ziele-protokoll-zuruecksetzen.md) | Feature | Web Demo | Demo | Draft | 200 | Demo-Ziele anzeigen, Aktionen wie in der Konsole protokollieren, Demo zurücksetzen |
| [208-konsole-kampf-trade-routes-reparatur-captain-skills.md](208-konsole-kampf-trade-routes-reparatur-captain-skills.md) | Feature | Demo CLI | Demo | Draft | None | Mechaniken, die nur in Tests laufen, ins Konsolen-Menü aufnehmen und TradeRouteProcessor beim Vorspulen aufrufen |
| [214-ausbau-als-auftrag-mit-ziel-level.md](214-ausbau-als-auftrag-mit-ziel-level.md) | Feature | Building System | Building | Done | None | Während des Ausbaus arbeitet das alte Level weiter, Abbruch stellt den alten Zustand her |
| [243-versorgung-im-flug-und-sauerstoff.md](243-versorgung-im-flug-und-sauerstoff.md) | Feature | Ships & Fleet | Ship | Draft | 210 | Entscheiden und bauen: Verbrauchen Schiffe im Flug Vorräte, braucht die Bevölkerung Sauerstoff |
| [244-konzeptideen-aus-dem-wiki-ohne-ticket-sichten.md](244-konzeptideen-aus-dem-wiki-ohne-ticket-sichten.md) | Feature | Concept | Game | Draft | None | Ideen aus den Notizen, die weder im Code noch in Tickets vorkommen: bauen, verschieben oder streichen |
| [245-wiki-nachholen-wirtschaft.md](245-wiki-nachholen-wirtschaft.md) | Feature | Wiki | Docs | Draft | None | Rohstoffe, Erzeugnisse, Lager, Energie, Tick, Bevölkerung |
| [246-wiki-nachholen-gebaeude-und-forschung.md](246-wiki-nachholen-gebaeude-und-forschung.md) | Feature | Wiki | Docs | Draft | None | Alle Gebäude, Bauregeln, Forschungsbaum, Verteidigung |
| [247-wiki-nachholen-schiffe-flotten-kampf-crew-handel.md](247-wiki-nachholen-schiffe-flotten-kampf-crew-handel.md) | Feature | Wiki | Docs | Draft | None | Schiffsklassen, Fracht, Kampf, Captains, Trade-Routes |
| [248-wiki-nachholen-galaxie-kolonisation-spieler.md](248-wiki-nachholen-galaxie-kolonisation-spieler.md) | Feature | Wiki | Docs | Draft | None | Erkundung, POIs, Planeten, Fraktionen, Spielereigenschaften |
| [254-planetarer-gouverneur.md](254-planetarer-gouverneur.md) | Feature | None | None | Draft | None | Konzept für später: Spezialisten aus dem Kader führen Planeten nach einem Auftrag selbstständig. |
| [255-planeten-vorkommen-halten-jahre.md](255-planeten-vorkommen-halten-jahre.md) | Feature | None | None | Done | 257 | Vorkommen auf Planeten so groß, dass eine Mine auf Stufe 5 zwei Spieljahre fördert. |
| [256-konzeptsammlung-ein-grosses-reich-koordinieren.md](256-konzeptsammlung-ein-grosses-reich-koordinieren.md) | Feature | None | None | Draft | None | Konzepte für später rund um Entfernung, Unruhe und Personen; Ergänzung zum Gouverneur (254). |
| [257-lager-pro-art-mit-depot.md](257-lager-pro-art-mit-depot.md) | Feature | None | None | Done | None | Fünf getrennte Lagerarten; ein Depot-Gebäude vergrößert je Stufe eine davon. |
| [258-spielphasen-und-gestufte-delegation.md](258-spielphasen-und-gestufte-delegation.md) | Feature | None | None | Draft | None | Konzept für später: vom Siedler zum Lenker, mit Bauvorlage, Verwalter und Gouverneur. |
| [259-versorgungswarnung-vor-hunger.md](259-versorgungswarnung-vor-hunger.md) | Feature | None | None | Done | None | Die Bevölkerung wächst wie bisher; der Spieler wird rechtzeitig vor Mangel gewarnt. |
| [260-neue-siedler-auf-dem-heimatplaneten.md](260-neue-siedler-auf-dem-heimatplaneten.md) | Feature | None | None | Done | None | Fällt die Heimat auf 0 Einwohner, treffen nach einer Wartezeit neue Siedler ein. |
| [261-gebaeude-abreissen.md](261-gebaeude-abreissen.md) | Feature | None | None | Done | None | Gebäude lassen sich mit halber Erstattung abreißen, außer HQ und letzter HUB. |
| [262-aluminium-und-titan-auf-der-heimat.md](262-aluminium-und-titan-auf-der-heimat.md) | Feature | None | None | Done | 255 | Kleine Vorkommen am Start, damit Werft und Kolonieschiff erreichbar sind. |
| [263-baumenue-nennt-fehlenden-lagerplatz.md](263-baumenue-nennt-fehlenden-lagerplatz.md) | Feature | None | None | Done | None | Liegen Kosten über der Lagergrenze eines Rohstoffs, sagt das Spiel, was zu tun ist. |
| [264-eine-farm-traegt-etwa-100-einwohner.md](264-eine-farm-traegt-etwa-100-einwohner.md) | Feature | None | None | Done | None | Die Nahrungsproduktion wird verdoppelt. |
| [265-hunger-wirkt-langsam.md](265-hunger-wirkt-langsam.md) | Feature | None | None | Done | None | Eine unversorgte Kolonie hält ein bis zwei Tage durch, bevor sie ausstirbt. |
| [266-start-eisenmine-auf-stufe-5.md](266-start-eisenmine-auf-stufe-5.md) | Feature | None | None | Done | None | Die ersten Bauschritte dauern Minuten statt Stunden. |
| [275-manueller-testlauf-web-demo.md](275-manueller-testlauf-web-demo.md) | Feature | None | None | Draft | None | Gesammelte Browser-Prüfungen der Web-Demo durch den Nutzer. |
| [276-spiellaeufe-tage-ueberleben-und-heimatsystem-besiedeln.md](276-spiellaeufe-tage-ueberleben-und-heimatsystem-besiedeln.md) | Feature | None | None | Done | None | Wiederholte Partien auf jedem Planetentyp; nachjustieren, bis eine Kolonie mehrere Tage überlebt und Kolonien im eigenen System stehen. |
| [277-planetentypen-als-startplanet-vergleichen.md](277-planetentypen-als-startplanet-vergleichen.md) | Feature | None | None | Draft | None | Jeder Planetentyp wird als Start und als Kolonie durchgespielt; die Unterschiede werden dokumentiert und bewertet. |
| [278-wasser-ist-der-engpass-nach-der-farm.md](278-wasser-ist-der-engpass-nach-der-farm.md) | Feature | None | None | Draft | None | Bei gleicher Zahl Versorger läuft Nahrung über, während Wasser auf 0 steht. |
| [279-nach-wenigen-tagen-gibt-es-nichts-mehr.md](279-nach-wenigen-tagen-gibt-es-nichts-mehr.md) | Feature | None | None | Done | 369 | Die Lager stehen an der Grenze und die Barren-Forschung dauert rund anderthalb Tage. |
| [283-heimatsystem-hat-freie-planeten-zum-besiedeln.md](283-heimatsystem-hat-freie-planeten-zum-besiedeln.md) | Feature | None | None | Done | None | Das Heimatsystem besteht nur aus dem Startplaneten. |
| [284-kolonie-bekommt-genug-eisen-fuer-den-anfang.md](284-kolonie-bekommt-genug-eisen-fuer-den-anfang.md) | Feature | None | None | Done | None | Nach HUB, Wasseraufbereiter und Farm hat eine Kolonie 0 Eisen; ohne Eisenvorkommen ist sie eine Sackgasse. |
| [285-hub-bindet-keine-bevoelkerung-wachstum-erreicht-die.md](285-hub-bindet-keine-bevoelkerung-wachstum-erreicht-die.md) | Feature | None | None | Done | None | Ist alles gebunden, lässt sich der HUB nicht ausbauen; das Wachstum bleibt knapp unter der Grenze stehen. |
| [286-eisenbarren-dreimal-so-schnell.md](286-eisenbarren-dreimal-so-schnell.md) | Feature | None | None | Done | None | Forschung und Kolonieschiff brauchen 550 Barren bei 1 je Tick und Schmelzen-Stufe. |
| [287-schiffe-haben-eine-reichweite-und-tanken-beim.md](287-schiffe-haben-eine-reichweite-und-tanken-beim.md) | Feature | None | None | Done | None | Schiffe verbrauchen auch im Hafen Vorräte, haben nie welche dabei und sterben bei der Ankunft. |
| [288-kaelteschlaf-fuer-sehr-weite-fluege.md](288-kaelteschlaf-fuer-sehr-weite-fluege.md) | Feature | None | None | Draft | None | Forschung, mit der die Besatzung unterwegs kaum verbraucht. |
| [292-kleines-uranvorkommen-auf-dem-startplaneten.md](292-kleines-uranvorkommen-auf-dem-startplaneten.md) | Feature | None | None | Done | None | Der Hyperraum-Antrieb braucht Uran, das es vom Start aus nicht gibt. |
| [293-systeme-haben-entfernungen.md](293-systeme-haben-entfernungen.md) | Feature | None | None | Done | None | Jeder Flug in ein fremdes System dauert gleich lang. |
| [294-kolonieschiff-fliegt-wirklich-zum-ziel.md](294-kolonieschiff-fliegt-wirklich-zum-ziel.md) | Feature | None | None | Done | None | Kolonisieren passiert sofort, egal wie weit der Planet liegt, und umgeht den Hyperraum-Antrieb. |
| [295-zwei-antriebe-und-effizienzforschung.md](295-zwei-antriebe-und-effizienzforschung.md) | Feature | None | None | Done | None | Jedes Schiff hat einen Systemantrieb und einen Sternenantrieb; Forschung macht beide schneller und etwas sparsamer. Heute hat Antriebsforschung außer dem Freischalten keine Wirkung. |
| [297-unendliche-forschung-mit-sinkendem-nutzen-und-steigenden.md](297-unendliche-forschung-mit-sinkendem-nutzen-und-steigenden.md) | Feature | None | None | Done | None | Forschung ohne Stufengrenze: der Nutzen nähert sich einer festen Grenze, die Kosten wachsen je Stufe. Die Antriebs-Effizienzforschung wird darauf umgestellt. |
| [298-labor-beschleunigung-nach-der-forschungsregel-begrenzen.md](298-labor-beschleunigung-nach-der-forschungsregel-begrenzen.md) | Feature | None | None | Draft | None | Das Labor beschleunigt je Stufe um 18 Prozent ohne Grenze und kann Forschungszeiten auf fast null drücken. |
| [299-sprungweite-und-tankgroesse-passen-nicht-zusammen.md](299-sprungweite-und-tankgroesse-passen-nicht-zusammen.md) | Feature | None | None | Done | None | Mit Sprungantrieb sind 10 Schritte erlaubt, der Tank reicht beim Kolonieschiff nur für 4, mit voller Effizienz 7. |
| [301-grosse-spruenge-am-anfang-tempo-foerdertechnik-tankgroesse.md](301-grosse-spruenge-am-anfang-tempo-foerdertechnik-tankgroesse.md) | Feature | None | None | Done | None | Erste Forschungsstufen sollen spürbar helfen und dann abflachen; Bergbau hat keine Forschung und der Tank passt nicht zur Sprungweite. |
| [302-foerdertechnik-beschleunigt-auch-schmelzen-und-raffinerien.md](302-foerdertechnik-beschleunigt-auch-schmelzen-und-raffinerien.md) | Feature | None | None | Done | None | Der Start wartet auf Eisenbarren; die Fördertechnik hilft nur den Minen. |
| [303-forschungs-warteschlange.md](303-forschungs-warteschlange.md) | Feature | None | None | Done | None | Nur eine Forschung läuft, wer selten spielt, verliert Zeit. |
| [304-arbeiter-wachsen-gleichmaessig-je-gebaeudestufe.md](304-arbeiter-wachsen-gleichmaessig-je-gebaeudestufe.md) | Feature | None | None | Done | None | Gebundene Einwohner verdoppeln sich je Stufe; die Heimat sperrt sich um Stufe 6. |
| [305-start-mit-wasser-fuer-einen-tag.md](305-start-mit-wasser-fuer-einen-tag.md) | Feature | None | None | Done | None | Wer alle 8 Stunden spielt, hat ab Tick 29 kein Wasser. |
| [306-tanken-nur-nach-bedarf.md](306-tanken-nur-nach-bedarf.md) | Feature | None | None | Done | None | Schiffe tanken immer voll, mit großen Antrieben leert ein kurzer Flug den Planeten. |
| [307-fluege-mit-automatischen-zwischenstopps.md](307-fluege-mit-automatischen-zwischenstopps.md) | Feature | None | None | Done | None | Liegt ein Ziel außer Reichweite, muss jede Etappe selbst gestartet werden; die Flotte soll eigene Planeten automatisch anfliegen. |
| [310-produktion-je-tick-pro-rohstoff-anzeigen.md](310-produktion-je-tick-pro-rohstoff-anzeigen.md) | Feature | None | None | Done | None | Die Web-Oberflaeche zeigt je Rohstoff, wie viel pro Tick dazukommt (User-Wunsch 2026-12-25). |
| [311-kurze-bauzeiten-am-anfang.md](311-kurze-bauzeiten-am-anfang.md) | Feature | None | None | Done | None | Die ersten Stufen dauern Sekunden statt Minuten; ab Stufe 10 gelten die bisherigen Zeiten. |
| [313-fertige-bauten-wirken-sofort-statt-erst-beim.md](313-fertige-bauten-wirken-sofort-statt-erst-beim.md) | Feature | None | None | Done | None | Fällige Abrisse und die Einwohnergrenze eines fertigen HUB werden beim Laden und vor Bauaktionen verbucht, nicht erst beim nächsten Tick. |
| [314-web-seite-forschung-mit-warteschlange.md](314-web-seite-forschung-mit-warteschlange.md) | Feature | None | None | Done | None | Forschen und vormerken geht im Browser wie in der Konsole. |
| [315-web-seite-schiffe-und-flotten.md](315-web-seite-schiffe-und-flotten.md) | Feature | None | None | Done | None | Schiffe bauen und Flotten bewegen geht im Browser. |
| [316-web-seite-galaxie-mit-kolonisieren.md](316-web-seite-galaxie-mit-kolonisieren.md) | Feature | None | None | Done | None | Systeme ansehen und Planeten kolonisieren geht im Browser. |
| [318-45-minuten-leerlauf-beim-echten-spielstart.md](318-45-minuten-leerlauf-beim-echten-spielstart.md) | Feature | None | None | Done | None | Nach den drei Versorgern wartet man auf Eisen (50 je 15 Minuten); das Labor steht erst nach rund 60 Minuten (Spiellauf 2026-12-25). |
| [319-heimat-hat-zu-wenige-bauplaetze-fuer-die.md](319-heimat-hat-zu-wenige-bauplaetze-fuer-die.md) | Feature | None | None | Done | None | Heimat hat +4 Bauplaetze (Slot-Cap, auch fuer bestehende Spielstaende), die Werft passt ohne Minen-Abriss. |
| [320-kolonien-verhungern-bei-einem-besuch-am-tag.md](320-kolonien-verhungern-bei-einem-besuch-am-tag.md) | Feature | None | None | Done | None | Kolonieschiff nimmt Vorräte für 2 Tage mit (Abflugplanet zahlt); ohne Besuch Mangel auf Wüste, Ödland, Vulkan nach etwa 1,5 Tagen (Spiellauf 2026-12-25). |
| [321-erstes-kolonieschiff-wartet-auf-eisenbarren.md](321-erstes-kolonieschiff-wartet-auf-eisenbarren.md) | Feature | None | None | Done | None | Rund 213 Ticks Wartezeit, wenn zuerst geforscht wird (Spiellauf 2026-12-25). |
| [322-vorraete-wachsen-auf-voller-heimat-zu-langsam.md](322-vorraete-wachsen-auf-voller-heimat-zu-langsam.md) | Feature | None | None | Draft | None | Bei 475 Einwohnern bleiben 2 Wasser je Tick Ueberschuss (Spiellauf 2026-12-25). |
| [323-forschungsseite-auf-schmalen-bildschirmen-als-karten.md](323-forschungsseite-auf-schmalen-bildschirmen-als-karten.md) | Feature | None | None | Done | None | Bei 360 px sieht man nur Name und Stufe; Kosten und Knoepfe liegen rechts ausserhalb in der rollbaren Tabelle (Screenshot bei Abnahme 314). |
| [326-restzeit-zaehlt-live-herunter.md](326-restzeit-zaehlt-live-herunter.md) | Feature | None | None | Done | None | Restzeiten im Web ticken sekündlich herunter; bei Ablauf lädt die Seite neu. |
| [327-fracht-laden-und-entladen-im-web.md](327-fracht-laden-und-entladen-im-web.md) | Feature | None | None | Done | None | Schiffe lassen sich auf der Schiffe-Seite beladen und entladen. |
| [328-begleitschiffe-versorgen-die-flotte.md](328-begleitschiffe-versorgen-die-flotte.md) | Feature | None | None | Done | None | Transporter in der Flotte versorgen die anderen Schiffe unterwegs aus ihrer Fracht. |
| [329-kleiner-transporter-billiger-und-groesser.md](329-kleiner-transporter-billiger-und-groesser.md) | Feature | None | None | Done | None | Kleiner Transporter: 80 Eisenbarren, 200 m³ Laderaum, Reichweite 96. |
| [330-feste-spielszenarien-fuers-kolonie-huepfen.md](330-feste-spielszenarien-fuers-kolonie-huepfen.md) | Feature | None | None | Done | 333 | Wiederholbare Szenarien: Hüpfen mit Zwischenstopps, mit Transporter-Begleitung, manuell mit Nachtanken. |
| [331-raumhafen-und-verlust-beim-entladen.md](331-raumhafen-und-verlust-beim-entladen.md) | Feature | None | None | Done | None | Ohne Raumhafen lassen sich nur Grundstoffe entladen, 20 % gehen beim Eintritt verloren. |
| [332-routenvorschlaege-zur-wahl.md](332-routenvorschlaege-zur-wahl.md) | Feature | None | None | Done | None | Die Flugvorschau zeigt mehrere Routen; der Spieler wählt eine. |
| [333-sternflug-endet-am-systemrand.md](333-sternflug-endet-am-systemrand.md) | Feature | None | None | Done | 328 | Sprünge gehen von Rand zu Rand; vom Rand zum Planeten fliegt man mit dem Systemantrieb. |
| [334-aufgeklappte-bereiche-merken.md](334-aufgeklappte-bereiche-merken.md) | Feature | None | None | Done | None | Aufklapp-Bereiche bleiben nach Aktionen und Neuladen offen. |
| [335-schiffe-auf-fremden-planeten-nicht-festsetzen.md](335-schiffe-auf-fremden-planeten-nicht-festsetzen.md) | Feature | None | None | Done | None | Aufgelöste Flotten und entladene Vorräte auf fremden Planeten lassen Schiffe für immer festsitzen. |
| [338-versorger-haengen-am-planetentyp.md](338-versorger-haengen-am-planetentyp.md) | Feature | None | Resource | Done | 290, 341 | Wasser, Nahrung und Sauerstoff werden je nach Planetentyp stark reduziert gefördert, damit Handelsrouten zwischen Kolonien nötig und lohnend werden. |
| [339-erweiterte-vorkommen-je-planetentyp-kleine-mengen-auf.md](339-erweiterte-vorkommen-je-planetentyp-kleine-mengen-auf.md) | Feature | None | Resource | Done | None | Kunstharz und Tritium bekommen Vorkommen; erdähnliche Planeten haben kleine Mengen Aluminium, Titan, Uran; Titanbarren und Schildmodul bekommen Abnehmer. |
| [340-erschoepfte-welten-werden-industriewelten.md](340-erschoepfte-welten-werden-industriewelten.md) | Feature | None | Planet | Done | 290, 341 | Ein Planet ohne lohnende Vorkommen bekommt als Industriewelt einen Verarbeitungsbonus; Terraforming folgt später. |
| [341-handelsrouten-im-web-anlegen-und-verwalten.md](341-handelsrouten-im-web-anlegen-und-verwalten.md) | Feature | None | Trade | Done | 290 | Weder Web noch Konsole zeigen Handelsrouten; ohne Oberfläche kann ein Spieler Kolonien mit knappen Versorgern (338) und Industriewelten (340) nicht beliefern. |
| [343-konsole-vollstaendig-deutsch.md](343-konsole-vollstaendig-deutsch.md) | Feature | None | Demo | Done | None | Menüs, Erfolgs- und Leerzustandsmeldungen der Konsole sind noch englisch und nennen interne Namen (z. B. IDLE, iron_bar); nur Ablehnungen sind seit 280 deutsch. |
| [348-gouverneur-haelt-einen-planeten-gesund.md](348-gouverneur-haelt-einen-planeten-gesund.md) | Feature | None | Crew | Done | 044 | Ein Gouverneur aus dem Kader wird einer Kolonie zugewiesen und haelt Versorgung und Lager in Ordnung, auch waehrend der Spieler weg ist. |
| [349-gouverneur-liefert-nach-aufgabe.md](349-gouverneur-liefert-nach-aufgabe.md) | Feature | None | Crew | Done | 353, 358 | Ein Gouverneur erhaelt die Aufgabe, Rohstoff X je Tag an Planet Y zu liefern; er baut Foerderung oder Werke, richtet die Route ein und berichtet. |
| [350-fracht-ins-all-abwerfen.md](350-fracht-ins-all-abwerfen.md) | Feature | None | Ship | Done | 341 | Der Spieler wirft Fracht eines eigenen Schiffs ab; sie ist verloren und der Laderaum wird frei. |
| [352-gouverneur-darf-fuer-ueberlebensbauten-den-ganzen-bestand.md](352-gouverneur-darf-fuer-ueberlebensbauten-den-ganzen-bestand.md) | Feature | None | Crew | Draft | None | Welten ohne Eisenerz schrumpfen (Eis 26, Wueste 40, Gasriese 52 Einwohner), waehrend die Haelfte-Regel 150 Eisen ungenutzt laesst; Balancing-Entscheidung offen. |
| [360-industriekomplex-lohnt-sich-gegen-eine-zweite-huette.md](360-industriekomplex-lohnt-sich-gegen-eine-zweite-huette.md) | Feature | None | Building | Draft | None | Stufe 1 bringt 15 statt 12 Barren je Tick, eine Huette Stufe 1 dasselbe fuer etwa ein Fuenftel; ab zwei Schritten mit einem Schiff wirkungslos (Nachtlauf G). |
| [364-erste-ausbaustufen-passen-ins-lager.md](364-erste-ausbaustufen-passen-ins-lager.md) | Feature | None | Planet | Done | 357 | Bis Stufe 4 passt ein Ausbau mit der Startaufteilung ins Lager: fruehe Stufen billiger, HQ gibt mehr Lagerplatz. |
| [365-bauauftraege-vormerken.md](365-bauauftraege-vormerken.md) | Feature | None | Planet | Draft | None | Ein zusaetzlicher vorgemerkter Bauauftrag, per Forschung bis 5; startet von selbst, sobald er kann. |
| [370-startcluster-und-aussencluster-hinter-dem-sternentor.md](370-startcluster-und-aussencluster-hinter-dem-sternentor.md) | Feature | None | None | In Progress | 279 | Spieler starten nur in Startclustern; Sternentor Stufe 4 oeffnet einen Aussencluster mit grossen Planeten und 50 % mehr Foerderung. |
| [371-sternentor-auf-etwa-zwei-wochen-einmessen.md](371-sternentor-auf-etwa-zwei-wochen-einmessen.md) | Feature | None | None | Blocked | 370 | Messskript baut das Sternentor; Mengen der Stufen werden auf 12 bis 16 Tage eingestellt. |
| [373-forschung-fuer-mehr-planeten-ohne-stufengrenze.md](373-forschung-fuer-mehr-planeten-ohne-stufengrenze.md) | Feature | None | None | Blocked | 372 | Eigene Forschung hebt das Planetenlimit mit steigenden Kosten an; weiches Limit um 100 Planeten. |
| [374-piratenplaneten-als-feste-ziele.md](374-piratenplaneten-als-feste-ziele.md) | Feature | None | None | Draft | None | NPC-besetzte Planeten, vor allem in Aussenclustern, die man mit Kampfflotten erobert. |
| [376-passagiere-im-web-und-in-der-konsole.md](376-passagiere-im-web-und-in-der-konsole.md) | Feature | None | None | Draft | None | Menschen lassen sich nur per Command verladen; eine Ruine kann man so nicht mit Passagieren besiedeln (aus 361). |
