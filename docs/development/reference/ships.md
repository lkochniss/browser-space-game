---
title: "Ships"
date: 2026-12-31
description: "Ist-Stand: Ships"
---

# Ships

## ShipTypes

| Type | Purpose | Pop-Cost | Cargo (m³) | Salvage-Rate |
|------|---------|----------|------------|--------------|
| `GENERIC` | Foundation-Stub (T-012) | 20 | 50 | — |
| `COLONY_SHIP` | Kolonisation (T-014) | 50 | 300 | — |
| `TRANSPORT_SMALL` | Cargo (T-015, T-329) | 15 | 200 | — |
| `TRANSPORT_MEDIUM` | Cargo (T-015) | 30 | 500 | — |
| `TRANSPORT_LARGE` | Cargo (T-015) | 100 | 2000 | — |
| `SALVAGE` | Bergung (T-016) | 25 | 500 | je Feld, siehe [POI](poi.md#asteroidfield-t-020) |
| `SALVAGE_LARGE` | Bergung (T-397) | 75 | 2000 | je Feld, siehe [POI](poi.md#asteroidfield-t-020) |

`ShipType::isTransport()` / `isSalvage()` für Type-Klassifizierung. Cost +
Bauzeit via `ShipCostConfig`; Cargo-Volume (T-178) via `ShipCargoVolumeConfig`.

Kolonieschiff (`COLONY_SHIP`, T-321): 150 `IRON_BAR`, 50 Pop, 3600 s (60 min) Bauzeit.

Kleiner Transporter (`TRANSPORT_SMALL`, T-329): 80 `IRON_BAR`, 15 Pop, 1800 s (30 min) Bauzeit, 200 m³ Laderaum, Tank 96.
Er ist damit günstiger und größer als vorher (150 Barren, 100 m³, 48 Ticks).

Großer Transporter (`TRANSPORT_LARGE`, T-339): 1000 `IRON_BAR`, 200 `ALUMINUM_ORE`, 25 `TITANIUM_BAR` (vorher 50 Titanerz), 100 Pop, 7200 s (120 min) Bauzeit.

Großes Bergungsschiff (`SALVAGE_LARGE`, T-397): 750 `IRON_BAR`, 150 `ALUMINUM_ORE`, 75 Pop, 8100 s (135 min) Bauzeit, jeweils das
Dreifache von `SALVAGE`. Tempo (0,8), Tank (144) und Rate sind gleich. Es braucht die Forschung `heavy_salvage`
(`ShipType::getRequiredResearchSlug()`), sonst lehnt der Bau mit `ShipTypeResearchNotMetException` ab.

## Bauprozess (T-012)

`BuildShipCommand(planetId, shipType, shipClass=null)` → `BuildShipCommandService`:
- Voraussetzung: `Planet::hasShipyard($now)` (T-011)
- Resource + Pop-Cost via `ShipCostConfig::getResourceCost/getPopulationCost`
- `finishedAt = now + duration`; Ship docked auf Planet
- Schiff isReady analog Building (T-062)
- Web-Sperrgrund: `BuildShipCommandService::findBlocker(Planet, ShipType): ?DomainException` (T-315) führt dieselben
  Prüfungen wie der Bau aus, ändert aber nichts. Die Seite [Schiffe](demo.md#web-schiffe-und-flotten-t-315) zeigt den Grund am Knopf.
- `ShipRepository::findOwnedBy(Player)` (T-315): alle Schiffe eines Spielers, in Flotte, auf einem Planeten oder unterwegs.
  Schiffe ohne Heimatplanet (alte Spielstände) zählen zum Planeten, an dem sie liegen.

## Reparatur (T-392)

`RepairShipCommand(shipId)` → `RepairShipCommandService`. Nur auf Befehl, kein Abbruch, mehrere Schiffe gleichzeitig,
ohne Einwohner und Captain.

- Kosten und Dauer: fehlende Hülle / volle Hülle × 50 % der Baurohstoffe und der Bauzeit des Neubaus, je aufgerundet.
  Volle Hülle: `ShipBlueprintRegistry::hullOf()` (ohne Kampfklasse 100). Die Rohstoffe gehen beim Befehl vom Planeten ab.
- Voraussetzung: eigener Planet mit fertiger Werft, beschädigt, keine Bergung, keine Handelsroute und kein wartender
  Flug der Flotte. Gründe: `ShipRepairRefusal` und `InsufficientResourcesException`. Auch Schiffe in einer liegenden
  Flotte lassen sich reparieren.
- Während der Reparatur (`Ship::isUnderRepair()`): keine neue Flotte oder Handelsroute, kein Flug (auch kein
  Kolonieflug), keine Bergung, kein Kampf (`ShipUnderRepairException`).
- Kein Tick nötig: `repair_finished_at` wird beim Lesen ausgewertet (`Ship::getHullDamagedTo()`), nach Ablauf ist die
  Hülle voll. Wird der Planet zur Ruine, endet die Reparatur ohne Rückgabe, der Schaden bleibt.
- Anzeige: Konsole `Status` und `Schiff reparieren`, Web `/fleets` (`POST /ships/{shipId}/repair`).

## Combat-Ship-Klassen (T-102)

5 Familien × 3 Mark-Tiers = 15 Combat-Klassen. Parallel zu `ShipType` (das die
Spezial-Schiffe abbildet) — Combat-Schiffe haben `ShipType::GENERIC` und
`Ship.shipClass != null`. Stats kommen aus `ShipBlueprintRegistry`.

### Base-Stats (Mk I)

| Familie | HP | Damage | Schild | Pop | Build (h) | Cost (Top-Items) |
|---------|----|--------|--------|-----|-----------|------------------|
| Frigate | 1000 | 200 | 300 | 30 | 6 | 500 Steel + 200 IB |
| Destroyer | 2500 | 400 | 800 | 60 | 12 | 1500 Steel + 500 IB + 50 Chip |
| Cruiser | 5000 | 800 | 1500 | 120 | 36 | 4000 Steel + 1500 IB + 200 Chip + 50 Composite |
| Battleship | 12000 | 1500 | 3000 | 250 | 72 | 10000 Steel + 3000 IB + 500 Chip + 200 Composite + 50 Hull-Plate + 100 Schildmodul (T-339) |
| Carrier | 8000 | 1800 | 1800 | 180 | 60 | 7000 Steel + 2500 IB + 400 Chip + 150 Composite + 30 Hull-Plate + 80 Schildmodul (T-339) |

Mk II = Mk I × 1.5 Stats × 3× Cost. Mk III = Mk II × 1.5 × 3 → Mk III ≈ 2.25×
Stats / 9× Cost vs. Mk I.

### Build-Gates

| Gate | Anforderung |
|------|-------------|
| Shipyard-Level | Frigate ≥ 1 / Destroyer ≥ 3 / Cruiser ≥ 5 / Battleship ≥ 8 / Carrier ≥ 8 (T-398: vorher 10, nie erreichbar) |
| Mark-Research | Mk II/III braucht `<family>_mk<tier>` Research-Node Lvl 1 |
| Captain (T-104a, T-238) | Alle Combat-Klassen brauchen einen IDLE-Captain auf Player; Gouverneure zählen nicht. Der Captain wird beim Bau an das neue Schiff gebunden, ohne freien Captain kein Kampfschiff |
| Resources + Pop | Wie Blueprint-Cost |

`MissingShipyardLevelException` / `ShipClassResearchNotMetException` /
`MissingCaptainException` werfen bei Verletzung.

Konsole und Web bieten alle 15 Klassen (Mk I bis III) an, gesperrte Einträge nennen den ersten fehlenden Grund. Das Command prüft dieselben Gates. `ShipClass::OFFERED` gibt es nicht mehr (T-398).

**Standort (T-398):** Mk III von Schlachtschiff und Träger verlangt eine Kolonie auf einem riesigen Planeten (HUGE). Auf der Heimat passen Schlachtschiff und Träger bis Mk II nur, wenn höchstens etwa 8 Plätze an andere Gebäude gehen.

### Escape-Pod-Survival-Chance (Q3)

Für T-104a Captain-Permadeath. Bei Schiff-Verlust roll'd Battle-Resolver
diesen Wert.

| Familie | Pod-Chance |
|---------|------------|
| Frigate | 30% |
| Destroyer | 50% |
| Cruiser | 65% |
| Battleship | 80% |
| Carrier | 70% |

`Ship::getEscapePodSurvivalChance()` liefert ShipClass-Wert wenn gesetzt,
sonst ShipType-Stub (0 für alle existing non-combat).

### Carrier-Squadrons (Q4)

Stats-only. Carrier hat höheren Damage-Stat als balanced peers (1800 vs.
Battleship 1500). Keine separate Fighter-Entity, kein Squadron-Management.

### Research-Branch (Q5)

10 Mark-Tier-Nodes (5 Familien × {mk2, mk3}) registriert in `ResearchTree`:
- `frigate_mk2` … `carrier_mk2` (Lab-Lvl 2, prereq `shipbuilding` 1)
- `frigate_mk3` … `carrier_mk3` (Lab-Lvl 3, prereq `<family>_mk2` 1)

T-128 Schiffbau-Branch wird zusätzliche Bonus-Nodes (Cost-Mult, Speed-Boost)
draufpacken.

## Antriebe (T-295)

Jedes Schiff hat zwei Antriebe: einen für Flüge im System, einen für Flüge dazwischen. Es zählt die beste erforschte Stufe des
Spielers (`DriveService::drivesOf()`), auch für schon gebaute Schiffe. Werte in `PropulsionType`:

| Systemantrieb | Tempo | Forschung | Sternenantrieb | Tempo | Sprungweite | Forschung |
|---------------|-------|-----------|----------------|-------|-------------|-----------|
| `HYDROGEN` | 1,0 | keine | `HYPERDRIVE` | 1,0 | 2 | `ftl_hyperdrive` |
| `ION` | 1,2 | `propulsion_ion` | `WARP` | 1,3 | 4 | `ftl_warp` |
| `FUSION` | 1,4 | `propulsion_fusion` | `JUMPDRIVE` | 1,6 | 10 | `ftl_jumpdrive` |
| `ANTIMATTER` | 1,6 | `propulsion_antimatter` | | | | |

**Effizienz:** je Antriebsart eine Forschung ohne Stufengrenze ([research.md](research.md#antriebs-tree-t-026)), Stufe `L`:

- Tempo × (1 + L / (L + 4)), nie das Doppelte (T-301)
- Verbrauch minus 40 % × L² / (L² + 100), auf ganze Promille abgerundet, nie 40 %. Gerechnet wird ohne
  den Tempobonus der Effizienz (T-300), sonst sparte die Forschung doppelt. Antriebsstufen und Wurmloch verkürzen wie bisher

| Stufe | 1 | 5 | 10 | 20 | 50 |
|-------|---|---|----|----|----|
| Tempo | +20 % | +55,6 % | +71,4 % | +83,3 % | +92,6 % |
| Verbrauch | -0,3 % | -8 % | -20 % | -32 % | -38,4 % |

Je Flug auf ganze Einheiten aufgerundet, ein Flug kostet also mindestens 1 (`Drive`). Stufen über 1.000.000 rechnen wie diese.

`FlightPlanner::flight()` liefert Dauer und Verbrauch als `FlightPlan`. Start, Heimweg-Reserve und Vorschau rechnen damit. Der
Verbrauch je Tick Flugzeit (900 s) wird beim Start in `Fleet.consumptionPermille` festgehalten
(`FlightPlan::permillePerFlownTick()`, seit T-333 meist 7000 bis 9000, weil ein Flug weniger Ticks als Vorrat hat): Forschung während des Flugs ändert weder Ankunft noch
Verbrauch, Flüge aus alten Spielständen behalten ihren Satz. Beim Bergen bleibt es bei 1 je Tick.

**Sprungweite** (`FlightPlanner::assertInJumpRange()`, T-333), geprüft vor dem Tank, Ablehnung mit `JumpRangeExceededException`:
- Sie gilt **je Sprung** von Rand zu Rand ([Abschnitte](fleets.md#abschnitte-und-systemrand-t-333)), nicht mehr ab einem eigenen Planeten.
  Weitere Ziele gehen in mehreren Sprüngen über Systeme dazwischen: wenigste Schritte, dann wenigste Sprünge. Ohne solche
  Kette wird abgelehnt. Wie weit man kommt, begrenzen Vorräte und Begleiter
- Von einem Rand, fremden oder freien Planeten zu einem eigenen gibt es keine Grenze, sonst säße ein Schiff fest. Der Tank muss reichen
- Flüge im selben System sind immer in Sprungweite. Ein Wurmloch verlängert die Sprungweite nicht
- Eine Handelsroute ohne machbaren Weg wird beim Anlegen abgelehnt (T-290). Geht er später verloren, pausiert sie

Die Spalte `ships.propulsion` wird nicht mehr gelesen, sie bleibt für alte Spielstände. Beim Bau wird kein Antrieb mehr gewählt.

## Tank und Reichweite (T-287)

Jedes Schiff hat einen Tank für Wasser, Nahrung und Sauerstoff, getrennt von der Fracht. Er fasst von jedem so viel
(`Drives::tankTicks()`, beim Bergen reicht das so viele Ticks): `ShipType::getRangeTicks()` mal Faktor des besten Sternenantriebs
(`PropulsionType::getTankFactor()`, T-301), auch für schon gebaute Schiffe:

| Schiff | bis Hyperraum-Antrieb | Warp (× 1,5) | Sprungantrieb (× 3) |
|--------|-----------------------|--------------|---------------------|
| `TRANSPORT_SMALL` | 96 | 144 | 288 |
| `TRANSPORT_LARGE` | 192 | 288 | 576 |
| `TRANSPORT_MEDIUM`, `SALVAGE` | 144 (T-293) | 216 | 432 |
| `COLONY_SHIP` | 120 (T-333) | 180 | 360 |
| alle anderen, auch Kampfschiffe | 96 | 144 | 288 |

Transporter in der Flotte verlängern die Reichweite mit ihrer Fracht, nicht aber die Weite eines Sprungs
([Regeln](fleets.md#versorgung-durch-transporter-t-328)). Die Forschung füllt nichts auf. Getankt wird nur, was der Flug braucht (T-306), der größere Tank kostet also nichts extra.

- **Verbrauch:** beim Bergen je Tick 1 von jedem. Im Flug zählt die Strecke, nicht die Zeit ([Tabelle](fleets.md#abschnitte-und-systemrand-t-333)),
  mit [Effizienzforschung](#antriebe-t-295) weniger. Im Hafen und am Rand nichts, auch nicht an fremden Planeten.
  Kein Schiff stirbt an fehlender Versorgung
- **Füllen:** nur beim Aufbruch (`MoveFleet`, `StartSalvage`) und nur aus dem Bestand eines Planeten des Besitzers. Fremde und
  freie Planeten und Ränder geben nichts ab. Aufgefüllt wird bis zum Bedarf (T-306), was schon im Tank ist, zählt:

  | Aufbruch | Pflicht, sonst Ablehnung | dazu, soweit der Bestand reicht |
  |----------|--------------------------|---------------------------------|
  | Flug zu eigenem Planeten | Hinflug | Rückweg zum Abflugort |
  | Flug zu freiem oder fremdem Planeten | Hinflug und [Heimweg](#heimweg) | Rückweg zum Abflugort, falls länger |
  | Bergungsschiff im Flug | wie oben | 48 Ticks Arbeit (`ShipTankService::SALVAGE_TICKS`) |
  | `StartSalvage` | 1 Tick und Heimweg | 48 Ticks und Heimweg |

  `MoveFleetCommand(..., fullTank: true)` füllt ganz, soweit der Bestand reicht: nötig für Ketten über mehrere fremde oder freie
  Planeten. Die Konsole fragt danach. In einer Flotte bekommt zuerst jedes Schiff die Pflicht, dann wird der Reihe nach
  aufgefüllt (`ShipTankService`, gebucht über `StockLedger::fillTank()`)
- **Ablehnung** vor jeder Änderung: `FlightOutOfRangeException` (Flug braucht mehr, als der Tank eines Schiffs fasst und die Fracht
  der Transporter deckt; mit Fracht nennt sie auch die fehlende Menge) oder `InsufficientShipSuppliesException` (Tank, Bestand und
  Fracht decken den Flug nicht, nennt die fehlende Menge je Rohstoff). Bergen braucht mindestens 1 Tick im eigenen Tank
- **Abbuchung:** ein Flug dauert `ceil(Dauer / 900 s)` Ticks und kostet `FlightPlan::supplies()`; bis zum Abbruch anteilig nach geflogenen Sekunden (aufgerundet, `Fleet::getUsedSupplies()`), gebucht bei Ankunft, Umkehr oder Abbruch (`StockLedger::burnSupplies()`, erst Tank, dann Fracht der Transporter), unabhängig
  davon, wie viele Welt-Ticks in die Flugzeit fallen. Kein Flug ist gratis. Die Konsole zieht den
  bisherigen Verbrauch in der Anzeige ab
- **Bergen:** zählt nur den eigenen Tank, siehe [Salvage](#salvage-t-016). Ein Abflug beendet eine laufende Bergung und schreibt sie vorher gut (T-342)
- **Kolonisieren** tankt nur für die erste Etappe, siehe [Kolonisation](#kolonisation-t-014)
- Aus dem Tank lässt sich nichts entladen
- **Reichweite in Schritten** (T-333, [Entfernung](fleets.md#travel-duration)): ein voller Tank, ohne Fracht und ohne Wurmloch, samt den
  Wegen zum und vom [Rand](fleets.md#abschnitte-und-systemrand-t-333). Zelle: einfacher Flug / hin und zurück. Weiten über der
  Sprungweite setzen Systeme dazwischen voraus. Beide Planeten auf der innersten Bahn (ungünstigster Fall):

  | Schiff | Hyperraum | Warp | Sprungantrieb | Sprungantrieb, beide Effizienzen 10 |
  |--------|-----------|------|---------------|-------------------------------------|
  | `TRANSPORT_SMALL`, `TRANSPORT_LARGE`, `SALVAGE` | 3 / 1 | 7 / 2 | 20 / 9 | 26 / 12 |
  | `TRANSPORT_MEDIUM` | 4 / 1 | 8 / 3 | 23 / 10 | 30 / 13 |
  | Kampfschiffe, `GENERIC` | 2 / 0 | 6 / 2 | 17 / 7 | 21 / 9 |
  | `COLONY_SHIP` | 2 / 0 | 5 / 1 | 14 / 6 | 18 / 8 |
  | kleiner neben großem Transporter | 1 / 0 | 2 / 0 | 9 / 3 | 12 / 5 |

  Von der Heimat (Bahn 5) zu Bahn 4:

  | Schiff | Hyperraum | Warp | Sprungantrieb | Sprungantrieb, beide Effizienzen 10 |
  |--------|-----------|------|---------------|-------------------------------------|
  | `TRANSPORT_SMALL`, `TRANSPORT_LARGE`, `SALVAGE` | 4 / 1 | 8 / 3 | 21 / 10 | 27 / 12 bis 13 |
  | `TRANSPORT_MEDIUM` | 4 / 1 | 9 / 4 | 24 / 11 | 30 / 14 |
  | Kampfschiffe, `GENERIC` | 3 / 1 | 6 / 2 | 18 / 8 | 22 / 10 |
  | `COLONY_SHIP` | 2 / 0 | 5 / 2 | 15 / 7 | 19 / 9 |
  | kleiner neben großem Transporter | 1 / 0 | 3 / 1 | 10 / 4 | 13 / 5 |

  Die Sprungweite eines Antriebs erreicht damit jeder volle Tank einfach (Kolonieschiff mit Hyperraum-Antrieb: 115 von 120).
  Ausnahme ist die gemischte Flotte, weil das langsamste Schiff (Tempo 0,6) den kleinen Tank des Transporters länger belastet:
  Ohne Fracht schafft sie weniger als vor T-333. Die Fracht der Transporter gleicht das aus
- **Route über Zwischenstopps** (T-307): Liegt das Ziel außer Reichweite, plant das Spiel eine Route über eigene Planeten. An jedem Stopp
  wird getankt, was die nächste Etappe braucht. Fehlt dort Vorrat und deckt die Fracht ihn nicht, wartet die Flotte, statt abzulehnen. Kolonieschiffe prüfen das vorher und fliegen nur über versorgte Stopps ([Kolonisation](#kolonisation-t-014)). Details und Abbruch:
  [Zwischenstopps](fleets.md#zwischenstopps-t-307)

- **Alte Spielstände:** Schiffe im Flug mit leerem Tank kommen an, eine Bergung mit
  leerem Tank endet. Die Spalte `supply_capacity` wird nicht mehr gelesen.
  Beim ersten Laden seit T-295 bekommen Schiffe an fremden und freien Planeten und auf dem Flug dorthin einmalig so viel in den Tank,
  dass sie heimkommen, notfalls über seine Größe hinaus (`DemoSession`, `StockLedger::grantTank()`). T-333 wiederholt
  das einmal für die längeren Wege zum Rand

### Tanken und Rückflug (T-358)

Wo ein Schiff tankt, hängt davon ab, was der Flug braucht. Das Tanken prüft und füllt `ShipTankService`, geplant wird in `FlightPlanner` und `FlightRouter`.

| Ort | Tankt | Bemerkung |
|-----|-------|-----------|
| Eigener Planet, Abflug | so viel wie Hinflug und Heimweg (oder der Rückflugvorrat einer Route) | Route: am Ziel wird nicht getankt |
| Eigener Zwischenstopp | so viel, wie die nächste Etappe braucht | Die Route plant die letzte Etappe samt Rückweg mit |
| Ziel einer Handelsroute | nichts | der Vorrat für den Rückflug ist an Bord (`Fleet::getReturnSupplies()`) |
| Fremder oder freier Planet, Rand | nichts | Heimweg zählt mit, siehe unten |
| Notheimflug | nichts, kein Verbrauch | halbes Tempo, siehe [Notheimflug](fleets.md#notheimflug-t-358) |

- Der Rückflugvorrat einer Handelsroute (`RoundTripPlanner`) belegt Tank und Laderaum der Quelle. Was nicht in den Tank passt, kommt als Fracht mit, und die Ware wird um diesen Platz kleiner.
- Am Ziel einer Handelsroute nimmt das Schiff nichts dazu. Der Vorrat, den der Tank für den Rückflug nicht deckt, muss in der Fracht sein.
- Fehlt der Vorrat, wird nicht geflogen (`InsufficientShipSuppliesException`). Reicht die Reichweite nicht einmal mit Tank und Fracht, kommt `FlightOutOfRangeException`.

### Heimweg

Damit sich kein Schiff selbst festsetzt, zählt überall, wo es nicht tanken kann, der Heimweg mit (`FlightPlanner::suppliesHome()`:
kürzester Flug zu einem eigenen Planeten, mit dem Tempo der Flotte; das gilt auch am [Rand](fleets.md#abschnitte-und-systemrand-t-333)):

- **Flug** zu einem fremden oder freien Planeten oder zu einem Rand: Tank, Bestand und Fracht der Transporter müssen Hinflug und Heimweg decken. Was
  über den Tank eines Schiffs hinausgeht, muss die Fracht tragen. Gilt auch für Routen und für den Weiterflug von dort
- **Bergen** dort: Start nur mit Heimweg plus 1 Tick, die Arbeit endet, wenn nur noch der Heimweg im Tank ist
- Ein Flug zu einem eigenen Planeten braucht nur den Hinflug. Fehlt dort etwas, kann ein anderes Schiff es bringen
- Die Meldung nennt den Vorrat für den Heimweg, der Status die Reserve je Schiff
- **Ziel geht im Flug verloren** (heute im Spiel nicht möglich, Planeten wechseln den Besitzer nicht): Das Schiff kommt an,
  niemand stirbt, der Rest bleibt im Tank. Weil beim Abflug der Rückweg mitgetankt wird, reicht er meist für den Heimweg.
  War der Bestand beim Abflug knapp, liegt es fest, bis ein eigener Planet nahe genug ist oder der Planet wieder dem Spieler gehört

**Festsetzen verhindern (T-335):** Auflösen und Entladen gehen nur auf eigenen Planeten, sonst säße ein Schiff dort fest
([Regel und Wege](fleets.md#festsetzen-verhindern-t-335)).

## Cargo (T-178 — Universal Volume-Cargo)

**Seit T-178**: alle Ships haben Cargo, Capacity ist m³-basiert.
`ShipCargo` Embeddable (Replacement von `CargoManifest` für Ship-Side):

- `Ship.cargo: ShipCargo` Embeddable (json `cargo_resources` + `cargo_pop_count` + json `cargo_pop_origins`)
- `Ship.cargoVolumeCapacity: int` (m³, gesetzt beim Build via `StargateBonuses::cargoVolume`, Grundwert aus `ShipCargoVolumeConfig`)
- `Ship.getCargoVolumeUsed/Free` — live aus `cargo.usedVolume()` (Sum × `ResourceVolumeConfig`-Multi + Pop × 10 m³)
- `Ship.canAddResource(type, qty)` / `canAddPop(qty)` / `maxAddableResource(type, qty)`
- Validation-Exception: `ShipCargoOverflowException`

**Cargo-Volume-Tabelle** (`ShipCargoVolumeConfig`, m³):

| ShipType / Class | Cargo (m³) | Quelle |
|------------------|------------|--------|
| GENERIC | 50 | T-178 |
| COLONY_SHIP | 300 | T-178 |
| TRANSPORT_SMALL | 200 | T-178, T-329 |
| TRANSPORT_MEDIUM | 500 | T-178 |
| TRANSPORT_LARGE | 2000 | T-178 |
| SALVAGE | 500 | T-178 |
| PROBE | 0 | (Probe-Domain) |
| Frigate Mk I | 50 | T-178 |
| Destroyer Mk I | 80 | T-178 |
| Cruiser Mk I | 120 | T-178 |
| Battleship Mk I | 200 | T-178 |
| Carrier Mk I | 150 | T-178 |

Die fertige [Stufe 2 des Sternentors](stargate.md#stufen) vergrößert die Transporter eines Spielers um 25 %: 250, 625 und 2500 m³.
Sie gilt für neue und vorhandene Schiffe (`StargateBonuses::cargoVolume`, `Ship::enlargeHold`), alle anderen bleiben unverändert.

Mk II = Base × 1.5, Mk III = Base × 2.25 (analog T-102 Stats-Scaling).

**Load/Unload-API generisch (T-178):**
- `LoadCargoCommand` / `UnloadCargoCommand` akzeptieren **jede** Ship-ID
  (kein Transport-Filter mehr — Combat-Schiffe können Salvage/Munition tragen)
- Volume-Cap-Check via `Ship::canAddResource(type, qty)` bzw. `canAddPop(qty)`
- Laden nur von eigenen Planeten und eigenen Stationen (T-291, `LoadCargoCommandService`): Planet oder Station muss dem Besitzer des Schiffs gehören, sonst `LoadNotAtOwnStockException`. Fremde und freie Planeten geben nichts ab
- Web (T-327): Rohstoffe laden und entladen auf der Seite [Schiffe](demo.md#web-schiffe-und-flotten-t-315), Route
  `POST /ships/{shipId}/cargo` mit denselben Commands. Bevölkerung nur über die Konsole. Während des Flugs geht nichts
  (`ShipNotDockedException`), und im Web wird Entladen abgelehnt, bevor etwas verfällt

**Abwerfen (T-350, `JettisonCargoCommandService`):** `JettisonCargoCommand(playerId, shipId, resource, amount)` wirft Rohstoff-Fracht
ins All, sie ist verloren (`StockLedger::jettison`). Jedes Schiff, jederzeit, auch im Flug und an Stationen. Tank, Bevölkerung und
Siedlervorräte bleiben unberührt.

- Ablehnungen, ohne etwas zu ändern: fremdes Schiff (`ShipNotFoundException`), Menge ≤ 0 (`InvalidJettisonAmountException`), mehr als
  an Bord (`InsufficientCargoException`, im Flug zählt `FleetSupplies::cargoAt()`)
- **Vorrat bleibt:** Wasser, Nahrung und Sauerstoff, die die Transporter einer Flotte für die laufende Etappe und den Heimweg von einem
  nicht eigenen Ziel oder Liegeplatz über die Tanks hinaus brauchen, lassen sich nicht abwerfen (`CargoNeededForFlightException`,
  `jettisonable()` nennt die Höchstmenge). Sonst flöge die Flotte ohne Vorrat oder säße fest (T-335). Spätere Etappen zählen
  nicht. Am Stopp auf einem eigenen Planeten werden nur die Tanks gefüllt, nicht die Fracht: fehlt sie dann für die nächste Etappe, wartet
  die Flotte, bis der Spieler von Hand nachlädt oder den Flug abbricht
- Laufende Bergungen werden vorher abgerechnet (T-342), sonst füllte die Zeit davor den frei geworfenen Raum
- `check()` prüft dasselbe nur lesend für die Rückfrage
- Web: auf der Seite [Schiffe](demo.md#web-schiffe-und-flotten-t-315) Abschnitt „Fracht abwerfen“, je Rohstoff eine Menge (Vorgabe: alles).
  `GET /ships/{shipId}/jettison` fragt nach (liest nur), erst `POST` mit CSRF-Token wirft ab. Eine Route, die mit Fracht an Bord wartet,
  [verlinkt dorthin](trade.md#wartegründe-t-341)
- Konsole: `Fracht abwerfen`, mit Rückfrage (Vorgabe Nein)

**Entladen auf einem Planeten (T-213):**
- Nur auf eigenen Planeten (T-335, `UnloadCargoCommandService`): Auf fremden oder freien Planeten bleibt die Fracht an Bord, sie kann
  der Vorrat für den Heimweg sein. Stationen sind davon nicht betroffen
- Rohstoffe: Was nicht ins Lager passt, verfällt. Schüttgut bleibt dagegen an Bord, auch über seinem Anteil (T-357, [resources.md](resources.md#bestandsänderungen-t-213))
- **Raumhafen (T-331):** Ohne fertigen Raumhafen auf dem Planeten (`Planet::hasSpaceport($now)`, die Heimat zählt immer) landen
  nur Wasser, Nahrung, Sauerstoff, Erze, Kohle, Silizium und Kunstharz, und davon 80 % (abgerundet, `CargoLanding`).
  Barren, Bauteile und Trümmer bleiben an Bord. Das Command wirft `SpaceportRequiredException`, bevor es etwas ändert
- Menge: `Planet::getUnloadableQuantity($type, $qty, $now)` liefert, wie viel der Fracht sich entladen lässt, ohne dass im Lager
  etwas verfällt. Was beim Eintritt verloren geht, braucht keinen Platz. Web-Prüfung und Handelsrouten rechnen so
- Nicht betroffen: Stationen, Gründung (`unloadAllToPlanet`, das Kolonieschiff landet selbst), Abbruch und Laden
- Bevölkerung: Wer keinen Platz findet, bleibt an Bord. Herkunft und Heimatplanet:
  [population.md](population.md#gebundene-bevölkerung-t-213)

**T-015b Station-Cargo (Foundation):**
- Ship hat `station: ?SpaceStation`-Field (XOR mit `planet`); via `setStation()` umgeschaltet
- `LoadCargo` / `UnloadCargo` branchen je nach Dock-Target
- Station-Storage nutzt weiterhin `CargoManifest` (units-based) — Refactor in T-183
- Owner-Restriction: nicht enforced auf Foundation; T-093 Allianz-Stationen ergänzt das

**T-015c Station-Pop-Transfer:**
- LoadCargo: zieht `popCount` aus `station.populationOnStation`, lädt ins Ship-Cargo
- UnloadCargo: pusht Ship-Cargo-Pop nach `station.populationOnStation`
- Cap-Check für Station-Pop-Max: defer (T-185 Station-Maintenance liefert das)
- Insufficient-Pop-Check bei Load (Station-Pop muss reichen)

**Initial-Cargo bei Build (T-178):**
- `BuildShipCommand` setzt Ship-Cargo immer leer
- Der Tank ist nach dem Bau leer, gefüllt wird er beim ersten Aufbruch (T-287). Treibstoff (T-066) ist ein Folge-Ticket

## Salvage (T-016)

Aktiv-Salvage Polymorph (T-021):
- `StartSalvageCommand(shipId, poiId, resourceType)`: Validation = Salvage-Schiff
  isReady + POI ist `SalvageableField` (AsteroidField **oder** DebrisField) +
  Ship in selbem System. Birgt das Schiff diesen Rohstoff an diesem Ziel schon, passiert nichts
- Voller Laderaum (T-204): passt keine Einheit des Rohstoffs mehr hinein, lehnt der Start mit `ShipCargoOverflowException`
  ab, bevor etwas abgerechnet oder getankt wird. Gilt für Web und Konsole
- `SalvageProcessor` (global, kein TickProcessor, läuft nur im Welt-Tick): pro Tick `extractable = floor(deltaMinutes × Feldrate)`: 5 je Minute an Asteroidenfeldern, 50 an Trümmerfeldern ([POI](poi.md#asteroidfield-t-020), T-406). Die Rate hängt am Feld, nicht am Schiff
  vs. Field-Bestand vs. Cargo-Frei
- Tank (T-287): Start füllt ihn am eigenen Planeten für 48 Ticks (T-306), jeder Tick Arbeit kostet 1 Wasser, Nahrung und Sauerstoff
- Stop-Conditions: Field empty, Cargo voll, Tank leer (an nicht eigenen Planeten: nur noch der [Heimweg](#heimweg) übrig), Abflug, Grenze erreicht (T-405), oder explizit via `StopSalvageCommand`
- Stoppen (T-281): `SalvageProcessor::settle()` rechnet bis zur Spielzeit ab, mit denselben Grenzen wie der Tick (Feld, Frachtraum,
  Tank). Überfällige Welt-Ticks werden dabei einzeln nachgerechnet, angebrochene Abschnitte kosten je 1 Vorrat. Läuft in einer
  Transaktion unter `WorldTickStore::lock()`, Schiff und Feld werden darin neu geladen (`SalvageSettlement`)
- Abflug und Zielwechsel (T-342) rechnen genauso ab, bevor getankt wird. Ein Abflug wird vorher mit dem Vorrat geprüft, der nach der
  Abrechnung übrig ist (`SalvageProcessor::settledCopies()` rechnet auf Kopien): ein abgelehnter Start und jeder Versuch einer
  [wartenden Flotte](fleets.md#zwischenstopps-t-307) rechnen nichts ab. Vorschau, Routenwahl und Wartegrund prüfen genauso. Nur beim
  Zielwechsel bleibt die Abrechnung bestehen, wenn das Tanken scheitert. Weiterflug ab einem Zwischenstopp und Rückzug laufen im
  Tick und rechnen in `FleetRouteService` ab
- `SalvageSettlement` speichert vor dem Neuladen, was der Aufrufer schon geändert hat, z. B. Fracht, die eine Handelsroute gerade
  geladen hat
- Field-Cleanup bei `isEmpty()` (`em->remove`)

### Vorschau und Grenze (T-405)

Vor dem Start zeigen Konsole und Web, wie viel die Bergung höchstens in den Laderaum bringt und wie viel Platz der Heimatplanet
frei hat. Die Rechnung gilt für den Planeten, an dem das Schiff entladen wird, je Stoff mit seinem Lageranteil (`SalvagePreviewService`, nur lesend).

| Zeile | Inhalt |
|-------|--------|
| Höchstbelegung | Feldinhalt, begrenzt durch den freien Laderaum und die gewählte Grenze, in m³ |
| Freier Platz | Was der Entladeplanet je Stoff noch aufnimmt, in m³ |
| Fehlt | Menge, die nicht ins Lager passt; Fracht des gleichen Stoffs an Bord zählt dazu |

- **Warnung:** passt ein Stoff nicht ganz, steht eine Warnung mit Stoff und fehlender Menge da. Sie blockiert nicht, der Start geht trotzdem.
- **Tank:** zählt in der Vorschau nicht mit.
- **Grenze:** wahlweise Menge (Einheiten) oder Dauer (Stunden Spielzeit), ohne Angabe wie bisher. Die Menge deckelt die Bergung, die Dauer
  beendet sie nach dieser Spielzeit, auch bei einem langen Zeitsprung (`SalvageProcessor`). Was nicht geborgen wird, bleibt im Feld.
- **Laufende Grenze:** Das Schiff zeigt die Restmenge und das Ende der Dauer (Spalten `ships.salvage_amount_left` und `ships.salvage_until`,
  NULL: keine Grenze). Alte Spielstände ohne Grenze bergen wie bisher.
- **Web:** Das Eingabefeld für die Menge ist nur vorbelegt, wenn nicht alles passt, mit dem, was ins Lager passt.
- **Konsole:** nach dem Stoff fragt „Grenze“ (Vorgabe Ohne Grenze, Menge, Dauer). Passt nichts mehr in den Laderaum, lehnt der Start ab, bevor nach einer Grenze gefragt wird.
- **Pendelbergung:** hat keine Warnung und keine Grenze ([Pendelbergung](#pendelbergung-t-397)).

### Pendelbergung (T-397)

Ein Auftrag räumt ein Feld allein auf einen eigenen Planeten. Gilt für beide Bergungsschiffe.

- **Zustand:** nur `ships.shuttle_field_id` und `shuttle_planet_id` (NULL: kein Auftrag). `SalvageShuttleProcessor::next()` leitet den
  nächsten Schritt aus Ort, Fracht und Feld ab. Tick und Anzeige (`waiting()`) fragen dieselbe Stelle
- **Tick:** `runTick($at)` läuft gleich nach `SalvageProcessor`, nur im Welt-Tick und mit dessen Zeit. Entladen und Abfliegen geht im selben Tick
- **Ablauf:** zum Feld fliegen, alle Stoffe in der Reihenfolge des Felds bergen, voll (oder Feld leer, oder Tank bis auf den Heimweg leer) zum Ziel,
  entladen, wieder hin. Ist das Feld leer und alles entladen, endet der Auftrag. Liegt das Ziel im System des Felds, fliegt das Schiff gar nicht
- **Liegeplatz beim Bergen** (`workplace()`): das Ziel, sonst ein eigener Planet, sonst der mit dem kürzesten Weg zum Rand
- **Abflug zum Feld** nur, wenn Tank und Bestand außer Flug und Heimweg auch die Arbeit decken (Ticks, die das Feld braucht, höchstens 48;
  `assertCanWorkAfter()`). Sonst käme das Schiff leer zurück. Mit Zwischenstopps zählt der Vorrat des letzten Stopps
- **Entladen** wie eine Handelsroute (`Planet::getRouteUnloadQuantity()`): was nicht passt, bleibt an Bord. Ohne Raumhafen gilt der übliche Verlust
- **Warten:** `ShuttleWait` mit `ShuttleWaitReason`, Text aus `RefusalText::forWaitingShuttle()`. Der Start prüft Reichweite, Antrieb und Vorrat
  nicht: das Schiff wartet und nennt den Grund. Es wartet unbegrenzt, der [Notheimflug](fleets.md#notheimflug-t-358) gilt nicht, er würfe die Fracht ab
- **Flotte:** Das Schiff fliegt allein in einer eigenen Flotte (`SalvageShuttleService::start()` legt sie an). Am Ende wird sie an einem eigenen Planeten
  aufgelöst, sonst bleibt sie, damit das Schiff nicht festsitzt
- **Abbrechen:** `StopShuttleCommand` rechnet eine laufende Bergung ab, ein Flug geht zu Ende. Wer das Schiff von Hand steuert (Flug starten oder
  abbrechen, Flotte auflösen, Bergung starten oder beenden), beendet das Pendeln auch
- **Ablehnungen beim Start:** `ShuttleRefusedException` (Ziel nicht eigen, Flotte mit anderen Schiffen), dazu die der Bergung, `SystemNotExploredException`,
  `ShipNotDockedException`. Nichts ändert sich

## Kolonisation (T-014)

`ColonizePlanetCommand(shipId, targetPlanetId)` startet einen Flug (T-294) und liefert die Flotte. Die Kolonie entsteht erst
bei Ankunft.

**Ort des Schiffs** (T-230): Gegründet wird nur durch die Ankunft eines Kolonieflugs am Ziel. Ein Kolonieschiff, das als normale Flotte
(`MoveFleetCommand`) zu einem freien Planeten fliegt, gründet dort nichts und kann von dort auch nicht kolonisieren
(`ColonyShipNotDockedException`): Start ist nur an einem eigenen Planeten. Tests: `ColonyLocationTest`.

**Ruine** (T-361): Ziel darf auch eine [Ruine](planets.md#ruine-t-361) sein, also ein Planet ohne Besitzer, der nach Aussterben noch Reste hat. Die Ankunft ruft `ColonyRuinService::settle()`: Vorräte, Gebäude und Zustand bleiben, der Verfall endet, die Gebäude bekommen ihre Stellen zurück. Die Besatzung und die Passagiere werden zur Bevölkerung der Ruine. Passagiere, die an einer Ruine aussteigen, besiedeln sie ebenfalls (`UnloadCargoCommandService`).

**Passagiere in Web und Konsole** (T-376): Transporter und Kolonieschiffe nehmen am eigenen Planeten freie Einwohner an Bord (`LoadCargoCommand::$popCount`) und setzen sie an einem eigenen Planeten oder an einer Ruine wieder ab. Grenzen und Ablehnungen sind die der Commands; wer keinen Wohnraum findet, bleibt an Bord. Web: Seite Schiffe, Formular je Schiff unter „Laden und entladen“, an einer Ruine bei der Flotte („Ruine neu besiedeln“), beides über `POST /ships/{shipId}/cargo` mit `resource=population`. Konsole: „Passagiere einladen“, „Passagiere ausladen“.

**Start** (`ColonizePlanetCommandService`), alles geprüft vor der ersten Änderung:
- Schiff = COLONY_SHIP, isReady, an einem Planeten seines Spielers angedockt, in keiner Handelsroute. Liegt es in einer
  Flotte, verlässt es sie; eine leere Flotte wird gelöscht
- **Begleiter** (T-328, freiwillig, `ColonizePlanetCommand::$escortIds`): fertige Transporter am selben Planeten, in keiner
  Handelsroute. Auch sie verlassen beim Start ihre alte Flotte. Ihre Fracht versorgt die Flotte
  ([Regeln](fleets.md#versorgung-durch-transporter-t-328)), zählt aber nicht als Vorrat oder Baumaterial der Kolonie. Das Tempo
  richtet sich nach dem langsamsten Schiff: Kolonieschiff 0,7, klein 1,2, mittel 0,9, groß 0,6 (bremst die Flotte)
- Ziel frei und noch nicht Ziel eines eigenen Kolonieflugs. Planeten-Limit: Kolonieschiffe auf dem Hinweg zählen mit
- Anderes System nur mit `ftl_hyperdrive`. Liegt das Ziel außer Reichweite oder ohne [Sprungkette](#antriebe-t-295), plant das Spiel eine einfache Route
  über eigene Planeten als Stopps (T-307, `FlightRouter`, ohne Rückweg)
- Das System des Ziels ist erkundet (T-363, `SystemExplorationService::assertExplored()`, sonst `SystemNotExploredException`)
- Route über Stopps nur, wenn an jedem Stopp Tank, Bestand und Fracht der Begleiter jetzt reichen (T-317, T-328, `FlightRouter::suppliedRoute()`, [Regel](fleets.md#kolonieschiffe-versorgte-route-t-317)). Sonst Ablehnung mit `StopoverSuppliesMissingException`; die Meldung nennt Planet und fehlende Rohstoffe. Eine langsamere versorgte Route wird genommen, falls es sie gibt
- Der Tank muss nur für die erste Etappe reichen (notfalls samt Fracht) und wird nur so weit gefüllt (`ShipTankService`, Start über
  `FleetRouteService::launch()`): der Rest ginge mit dem Schiff verloren. Getankt wird für alle Schiffe der Flotte
- Es entsteht eine Flotte mit `Fleet.colonyFlight = OUTBOUND`
- `preview()` liefert `ColonyFlightPreview` mit Flugzeit, Verbrauch, `segments` (Abschnitte), Stopps, Ablehnungsgrund und `provisions` (Vorräte und
  Baumaterial je ResourceType-Wert, Menge an Bord beim Start) mit denselben Prüfungen, ohne etwas zu ändern, samt `cargoUse`
  (Anteil aus der Fracht). Konsole und Web-Galaxie-Seite zeigen es an

**Vorräte und Baumaterial** gibt der **Abflugplanet** ab, nicht mehr der Bauplanet des Schiffs. Sie liegen bis zur Ankunft in
`Ship.colonySupplies`, getrennt von Fracht und Tank, ohne Volumen-Grenze (`StockLedger::loadColonySupplies()`). Fehlt etwas,
wirft die Aktion `InsufficientColonyProvisionsException`; Tankbedarf aus demselben Bestand ist mitgerechnet.
Sie nennt alle fehlenden Stoffe mit Bedarf und Bestand (`$shortages`, T-384; `$resource`, `$required`, `$available` sind der erste).
Fehlt auch den Siedlern etwas, ersetzt sie die Tank-Ablehnung `InsufficientShipSuppliesException`. Den Bedarf je Ziel
(`provisionsFor()`) zeigt schon die [Galaxie](demo.md#web-galaxie-t-316), ohne Schiff. Die Fracht an Bord
zählt nicht:
- **Vorräte** (T-227, T-320): Wasser, Nahrung und auf Typen ohne Atemluft Sauerstoff (T-338) für 192 Ticks (2 Tage). Je Rohstoff
  `Rounding::ceil(Bevölkerungslimit des Ziels × 0.1 × Verbrauchsfaktor des Planetentyps) × 192`, bei Limit 100 also
  Wasser 960 bis 2880, Nahrung 1920 bis 2880, Sauerstoff 0 oder 1920 (T-325: Obergrenze 2880 statt 3072, `Rounding` schneidet den Gleitkomma-Rest ab). Der Abflugplanet zahlt alles, auch den zweiten Tag
- **Lager zu klein** (T-320, T-337): Die nötige Menge muss zugleich im Lager ihrer Art am Abflugplaneten liegen können.
  Das Lager ist die volle Kapazität (`Planet::getStorageCapacityQuantity()`, ohne die Grenze des Spielers), abzüglich des
  Verbrauchs eines Ticks: Die Bevölkerung trinkt und isst nach der Produktion (`PopulationConsumptionConfig::getDemandPerTick()`
  bei der aktuellen Einwohnerzahl). Gilt `Lager - Verbrauch < Bedarf`, lehnt die Aktion ab. Die Regel steckt in
  `StorageRoomService::tooSmall()` und gilt für Siedler, Tank und Zwischenstopp gleich. Die Ablehnung trägt
  dann `StorageTooSmall` je Rohstoff (Ziel, Bedarf, Fassungsvermögen, Verbrauch). Hat die Menge nur wegen des Verbrauchs
  nicht Platz, nennt der Web-Text den Verbrauch je Tick (`isDueToConsumption()`). Mehr sammeln hilft nicht, es braucht ein Depot (Ausnahme: nach einem Abbruch liegen Vorräte noch an Bord). Das gilt
  auch für nahe Ziele, weil der Tank aus demselben Bestand kommt: Ein Flug über 2 Schritte (höchstens 104
  von der Heimat, 115 zwischen innersten Bahnen) zu einer Kolonie mit 1920 Vorräten passt ins Grundlager von 2100 (T-333). Wüsten, Ödland und
  Vulkanwelten brauchen ein Depot. Web und Konsole zeigen den Text aus `RefusalText`
- **Ohne Besuch** (T-320, T-338): Mit je einem Versorger Stufe 1 beginnt der Mangel auf Typen ohne Atemluft nach 113 bis 129 Ticks
  (28 bis 32 Stunden, `ColonySuppliesTwoDaysTest`), auf TERRAN und OCEAN erst nach über 2 Tagen. Wer einmal am Tag hineinschaut, kommt rechtzeitig.
  Ursache: Der Vorrat rechnet mit Limit 100, der HUB hebt es auf 200
- **Baumaterial** (T-227): die Neubaukosten von HUB, Wasseraufbereiter und Agrarkuppel aus `BuildingCostConfig`
  (heute 250 Eisenerz, 25 Kohle), auf Typen ohne Atemluft dazu ein Atmosphärenprozessor (100 Eisenerz, T-338). Die ersten drei sind
  ohne Forschung baubar, belegen 3 Bauplätze und 3 Plätze der Bauschleife und binden 10 Einwohner (der HUB keine, T-285); der HUB
  liefert den Strom. Eine Stufe 1 trägt das Wachstum bis zum neuen Limit (200) nicht: die Bevölkerung
  schrumpft auf das, was der knappste Versorger ernährt (13 bis 120, siehe
  [Versorgung je Typ](planets.md#versorgung-je-typ-t-338))
- **Zusatzeisen** (T-284): dazu 50 Eisenerz für die erste Eisenmine, bei ICE und OCEAN weitere 100,
  GAS_GIANT 200, DESERT 400. Eisen insgesamt also 300 (TERRAN), 400 (OCEAN, BARREN,
  VOLCANIC), 500 (ICE), 600 (GAS_GIANT) oder 800 (DESERT). Im Grundlager passt das
  in den Startanteil von 55 % (gut 1.300 Eisenerz, T-357)

**Ankunft** (`ColonyFlightService::arrive()`, gerufen von `FleetArrivalService`): Player.claimPlanet, Vorräte ins Lager,
Besatzung und Passagiere ziehen von ihren Heimatplaneten um, Schiff und Flotte werden entfernt. Die Vorräte kommen ganz an, auch
über die Lagergrenze hinaus (T-320, `StockLedger::unloadColonySupplies(ship, colony)`): Liegt das Lager danach darüber, pausiert
dort die Produktion, bis es darunter fällt. Die Fracht wird nach den Vorräten ausgeladen (T-296, `StockLedger::unloadAllToPlanet()`). Der Anteil im Schüttgutlager zählt bei der Gründung nicht (T-357). Was nicht ins Lager passt, verfällt mit dem Hinweis aus `pullOverflow()`, den Konsole und Web
nach dem Vorspulen zeigen. Nach einer Umkehr bleibt die Fracht an Bord.

Die Begleiter bleiben mit ihrer restlichen Fracht an der Kolonie, ohne Flotte. Ihre Tanks sind nur für den Hinweg gefüllt worden.

**Umkehr:** Ist das Ziel bei Ankunft vergeben oder das Planeten-Limit erreicht, dreht das Schiff um (`RETURNING`) und ist nach
derselben Zeit wieder am Abflugplaneten. Dasselbe bewirkt `AbortColonyFlightCommand(playerId, fleetId)` auf dem Hinweg; der Rückweg
dauert dann so lange, wie schon geflogen wurde. Der Rückweg klappt auch mit leerem Tank. Danach liegt das Schiff ohne
Flotte im Hafen (die Begleiter kehren mit um, ihre alte Flotte entsteht nicht neu), Vorräte und Material gehen ins Lager zurück. Was nicht passt, bleibt an Bord und zählt beim nächsten Start.
Verbraucht ist nur, was Tanks und Fracht für den Flug hergaben. Kommen zwei Schiffe zum selben Ziel, gewinnt die frühere Ankunft.
Auf einer Route mit Stopps endet der Abbruch am näheren eigenen Planeten, ein wartendes Kolonieschiff sofort (T-307, [Zwischenstopps](fleets.md#zwischenstopps-t-307)).

**Kolonien als Tankpunkte:** Mit vollem Tank schafft das Kolonieschiff einfach mindestens 2 Schritte (Hyperraum-Antrieb). Weiter geht es über eigene Kolonien:
die Route hält dort an, tankt und fliegt automatisch weiter (T-307). Begleiter verlängern die Reichweite mit ihrer Fracht, nicht die Weite eines Sprungs. Die Kolonie braucht dann selbst Vorräte, Material und
Sauerstoff für den Tank (Atmosphärenprozessor oder Lieferung). Fehlt dort Vorrat, startet das Schiff nicht (T-317). Wird der Vorrat während des Flugs knapp, sucht es eine andere versorgte Route und wartet nur, wenn keine mehr da ist.

## Domain-Exceptions

| Exception | Trigger |
|-----------|---------|
| `MissingShipyardException` | Kein wirksamer SHIPYARD auf Planet (Neubau zählt nicht, Ausbau schon) |
| `NotASalvageShipException` | Salvage-Action mit non-SALVAGE-Ship |
| `NotATransportShipException` | Wird nirgends geworfen. Seit T-178 gibt es keinen Transport-Filter mehr, die Klasse ist nur noch definiert |
| `InvalidSalvageTargetException` | POI ist kein SalvageableField oder leer |
| `ShuttleRefusedException` | Pendelauftrag: Zielplanet nicht eigen oder Schiff mit anderen in einer Flotte (T-397) |
| `ShipTypeResearchNotMetException` | Bau des großen Bergungsschiffs ohne `heavy_salvage` (T-397) |
| `SalvageTargetNotInSystemException` | Ship ist nicht im POI-System |
| `CargoCapacityExceededException` | Station-Storage Load > free units (T-015b/Station-Pfad) |
| `ShipCargoOverflowException` | Ship-Volume-Cap überschritten (T-178) |
| `LoadNotAtOwnStockException` | Laden: Planet oder Station des Schiffs gehört nicht dem Besitzer des Schiffs (T-291, `LoadCargoCommandService`). Nichts ändert sich |
| `InsufficientCargoException` | Entladen: Rohstoff oder Bevölkerung an Bord reicht nicht (`UnloadCargoCommandService`) |
| `PlanetStorageFullException` | Entladen im Web: Menge passt nicht ins Lager des Planeten, wird vorab abgelehnt (T-327, `UnloadStorageCheck::assertFits()`) |
| `InsufficientColonyProvisionsException` | Kolonisation: Abflugplanet hat zu wenig Wasser, Nahrung, Sauerstoff oder Baumaterial (T-227); `tooSmall` nennt Rohstoffe, die das Lager nach Verbrauch nicht zugleich fasst (T-320, T-337, `StorageTooSmall`) |
| `RouteUnavailableException` | Gewählte Route (T-332) beim Start nicht mehr möglich, z. B. ein Stopp gehört nicht mehr dem Spieler oder hat keinen Vorrat für ein Kolonieschiff. Nichts ändert sich, der Spieler wählt neu |
| `StopoverSuppliesMissingException` | Kolonieschiff-Start: an einem Stopp der schnellsten Route fehlt Tank oder Bestand, und keine andere versorgte Route existiert (T-317). `tooSmall` (T-337) nennt Rohstoffe, die der Stopp nach Verbrauch nicht zugleich fasst; die Meldung nennt dann das Depot |
| `ColonyFlightAlreadyUnderwayException` | Ein eigenes Kolonieschiff fliegt schon zu diesem Planeten (T-294) |
| `NoColonyFlightException` | Abbruch ohne eigenen Kolonieflug auf dem Hinweg (T-294) |
| `FlightOutOfRangeException` | Flug braucht mehr, als der Tank eines Schiffs fasst (T-287) |
| `InsufficientShipSuppliesException` | Tank, Bestand des eigenen Planeten und Fracht der Transporter decken Flug oder Bergung nicht (T-287, T-328). `tooSmall` (T-337) nennt Rohstoffe, die das Lager des Liegeplatzes nach Verbrauch nicht zugleich fasst |
| `InvalidFleetCompositionException` | Kolonisation: Begleiter unbrauchbar (unbekannt, kein Transporter `NOT_A_TRANSPORT`, im Bau, nicht angedockt, fremd, anderer Planet; T-328) |
| `ShipAlreadyBoundException` | Kolonisation: Kolonieschiff oder Begleiter ist in einer Handelsroute |
| `ShipNotFoundException` / `ShipNotReadyException` / `ShipNotDockedException` | Ship-State |
| `JumpRangeExceededException` | Keine Kette aus Sprüngen in [Sprungweite](#antriebe-t-295) zum Ziel (T-295, T-333) |
| `FleetAtRimException` | Auflösen einer Flotte mit Schiffen am Rand ([Fleets](fleets.md#abschnitte-und-systemrand-t-333), T-333) |
| `FleetNotAtOwnPlanetException` | Auflösen einer Flotte mit Schiffen auf fremdem oder freiem Planeten ([Festsetzen](fleets.md#festsetzen-verhindern-t-335), T-335) |
| `UnloadNotAtOwnPlanetException` | Entladen auf fremdem oder freiem Planeten, Fracht bleibt an Bord (T-335) |
| `SpaceportRequiredException` | Entladen von Barren, Bauteilen oder Trümmern ohne fertigen Raumhafen, nichts ändert sich (T-331) |
| `MissingShipyardLevelException` | Combat-Schiff-Build unter dem nötigen Shipyard-Level (T-102) |
| `ShipClassResearchNotMetException` | Combat-Mk-II/III-Build ohne `<family>_mk<n>` Research (T-102) |
| `MissingCaptainException` | Combat-Build ohne IDLE-Captain, Gouverneure zählen nicht (T-102 × T-104a, T-238). Nichts ändert sich |
| `ShipBlueprintNotFoundException` | ShipBlueprintRegistry hat keinen Eintrag für die ShipClass |

## Files

- `src/Ship/Model/Ship.php` (Entity, finishedAt, supplies, cargo, salvage-state, shipClass)
- `src/Ship/ValueObject/{ShipId,ShipType,ShipCargo,CargoManifest,PropulsionType,ShipClass,ShipBlueprint}.php`
- `src/Ship/Service/ShipCostConfig.php` (Cost/Duration je Type — non-combat)
- `src/Ship/Service/ShipCargoVolumeConfig.php` (T-178 m³-Cap per ShipType + ShipClass+Mk)
- `src/Ship/Service/ShipBlueprintRegistry.php` (T-102 Combat-Class Stats)
- `src/Ship/Service/{Build,LoadCargo,UnloadCargo,StartSalvage,StopSalvage}CommandService.php`
- `src/Ship/Service/SalvageSettlement.php` (T-342 Abrechnung außerhalb des Ticks, unter Sperre)
- `src/Ship/Service/SalvageProcessor.php` (global, vom Tick-Loop gerufen)
- `src/Ship/Service/{SalvageShuttleService,SalvageShuttleProcessor}.php`, `src/Ship/Command/{Start,Stop}ShuttleCommand.php`, `src/GameState/Service/ShuttleOverviewService.php` (T-397)
- `src/Ship/Service/ShipTankService.php` (T-287 Tank prüfen und füllen)
- `src/Ship/ValueObject/FleetSupplies.php` (T-328 Tanks und Fracht der Flotte)
- `src/Fleet/Service/FlightPlanner.php` (Flugdauer, Verbrauch, Sprungweite, Heimweg)
- `src/Fleet/Service/DriveService.php` (T-295 Antriebe eines Spielers)
- `src/Ship/Repository/{ShipRepository,SalvagingShipRepository}.php`
- `src/Ship/Exception/*.php`
- `src/Planet/Service/StorageRoomService.php` (T-337: `tooSmall()` je Rohstoff, Lager minus Verbrauch eines Ticks gegen Bedarf; von Kolonisation, Tank und Zwischenstopp gerufen)
- `src/Planet/ValueObject/StorageTooSmall.php` (T-320, T-337: Menge, die im Lager der Art nie zugleich liegt; `describe()` liefert den englischen Zusatz der Exception-Meldungen, `isDueToConsumption()`. Der deutsche Web-Text steht in `src/GameState/Service/RefusalText.php`, `tooSmall()` dort)

## Cross-Domain

- **Building/SHIPYARD** (T-011): Voraussetzung für Bau
- **POI/SalvageableField** (T-020/T-021): Salvage-Targets
- **Fleet** (T-017): Ship kann zur Fleet gehören (FK `fleet_id`)
- **Player** (T-014 Colonize): Ship erschafft neuen Planet im Player-Aggregat
