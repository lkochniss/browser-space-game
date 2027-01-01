---
title: "Resources"
date: 2027-01-01
description: "Ist-Stand: Resources"
---

# Resources

## ResourceCategory

| Category | Bedeutung | Base-Cap |
|----------|-----------|----------|
| `FINITE` | Aus Vorkommen abgebaut. Deposit sinkt → ausgebeutet bei 0 | 100 |
| `RENEWABLE` | Ohne Vorkommen. Pop/Hub-abhängig (T-005/T-006). Verbrauch im Tick | 500 |
| `REFINED` | Veredelt aus Rohstoffen via Verarbeitungs-Building (T-003) | 100 |
| `DEBRIS` | Trümmer aus DebrisFields (T-021), via Recycling-Plant zu Random-Output | 50 |

`ResourceType::getCategory(): ResourceCategory` liefert die Kategorie pro Case.

## Resource-Types

| Enum | Wert | Kategorie | Producer | Base-Rate | Start-Amount | Deposit auf Start-Planet |
|------|------|-----------|----------|-----------|--------------|---------------------------|
| `IRON_ORE` | iron_ore | FINITE | `IRON_MINE` | 15.0 | 600 | 5.256.000 |
| `COAL` | coal | FINITE | `COAL_MINE` | 15.0 | 0 | 5.256.000 |
| `COPPER_ORE` | copper_ore | FINITE | `COPPER_MINE` | 8.0 | 0 | 2.803.200 |
| `SILICON` | silicon | FINITE | `SILICON_MINE` | 6.0 | 0 | 2.102.400 |
| `ALUMINUM_ORE` | aluminum_ore | FINITE | `ALUMINUM_MINE` | 8.0 | 0 | 280.320 |
| `TITANIUM_ORE` | titanium_ore | FINITE | `TITANIUM_MINE` | 4.0 | 0 | 140.160 |
| `URANIUM_ORE` | uranium_ore | FINITE | `URANIUM_MINE` | 2.0 | 0 | 70.080 |
| `PLASTIC_RESIN` (T-067) | plastic_resin | FINITE | `PLASTIC_RESIN_MINE` | 5.0 | 0 | nein |
| `TRITIUM_ORE` (T-067) | tritium_ore | FINITE | `TRITIUM_MINE` | 3.0 | 0 | nein |
| `WATER` | water | RENEWABLE | — (T-005/T-006) | 5.0 | 100 | nein |
| `FOOD` | food | RENEWABLE | — | 3.0 | 100 | nein |
| `OXYGEN` | oxygen | RENEWABLE | — | 0.0 | 100 | nein |
| `IRON_BAR` | iron_bar | REFINED | `IRON_SMELTER` (2 Iron + 1 Coal → 1 Bar, 3 Bars je Stufe) | linear × Level | — | nein, lazy auto-create |
| `ALUMINUM_BAR` (T-067) | aluminum_bar | REFINED | `ALUMINUM_REFINERY` (2 Al-Ore + 1 Coal → 1) | linear × Level | — | nein |
| `COPPER_BAR` (T-067) | copper_bar | REFINED | `COPPER_REFINERY` (2 Cu-Ore + 1 Coal → 1) | linear × Level | — | nein |
| `TITANIUM_BAR` (T-067) | titanium_bar | REFINED | `TITANIUM_REFINERY` (2 Ti-Ore + 1 Coal → 1) | linear × Level | — | nein |
| `STEEL` (T-067) | steel | REFINED | `STEEL_SMELTER` (2 Iron-Bar + 1 Coal → 1) | linear × Level | — | nein |
| `CHIP` (T-067) | chip | REFINED | `CHIP_FAB` (2 Cu-Bar + 1 Silicon → 1) | linear × Level | — | nein |
| `COMPOSITE` (T-067) | composite | REFINED | `COMPOSITE_PLANT` (2 Al-Bar + 2 Plastic-Resin → 1) | linear × Level | — | nein |
| `HULL_PLATE` (T-067) | hull_plate | REFINED | `HULL_FOUNDRY` (4 Steel + 2 Composite → 1) | linear × Level | — | nein |
| `SHIELD_MODULE` (T-067) | shield_module | REFINED | `SHIELD_ASSEMBLER` (3 Chip + 1 Tritium → 1) | linear × Level | — | nein |
| `DEBRIS_LOW` | debris_low | DEBRIS | Salvage von DebrisField (T-021) | — | — | — |
| `DEBRIS_MEDIUM` | debris_medium | DEBRIS | Salvage von DebrisField (T-021) | — | — | — |
| `DEBRIS_HIGH` | debris_high | DEBRIS | Salvage von DebrisField (T-021) | — | — | — |

**Vorkommen je Planetentyp (T-339):** Kunstharz (`PLASTIC_RESIN`) liegt auf Ozeanwelten, Tritium (`TRITIUM_ORE`) auf Eis- und Vulkanwelten, jeweils als normales Vorkommen. Erdähnliche Planeten haben kleine Vorkommen an Aluminium, Titan und Uran, aber kein Kunstharz und Tritium. Asteroidenfelder bleiben eine weitere Quelle.
Der Start-Planet hat Eisen-, Kohle-, Kupfer-, Silizium-, Aluminium-, Titan- und Uran-Deposits, siehe [player.md](player.md#startausstattung).

## Mining-Mechanik (T-002)

- Endliche Rohstoffe: pro Erz eine dedizierte Mine
- `ResourceProductionProcessor` iteriert Deposits + zugeordnete Mining-Buildings
- Output `level × baseRate` pro Tick, geclamped am Deposit-Bestand
- Faktoren, alle multipliziert: Planetentyp und Kulturzentrum, [Außencluster](stargate.md#außencluster-t-370) 1,5 (T-370, `ClusterKind`), Bremse ab 100.000 Bestand (T-151), Strom, [Arbeiterquote](population.md#arbeiterquote-t-271), [Fördertechnik](research.md#fördertechnik-t-301)
  des Besitzers (`MiningResearch`, T-301). Danach auf ganze Einheiten abgerundet (der Faktor 1,5 wirkt also davor, Uranmine Stufe 1:
  2 → 3): kleine Minen seltener Erze merken die ersten Stufen
  kaum (Uranmine Stufe 1: 2 → 2,8 → 2). Strom und Arbeiterquote wirken auf diese ganze Menge, der Bruchteil daraus verteilt
  sich über die Ticks (`TickLength::unitsInTick()`, wie bei Hütten, T-271, T-344), sonst stünde eine Mine mit 1 Einheit je Tick
  bei jedem Mangel still
- Fördertechnik wirkt auf Minen und [Hütten](#refinement-mechanik-t-003), nicht auf Versorger, Recycling und Bergung. Lagergrenze und Vorkommen bleiben die Grenze:
  die Mine pausiert früher, verloren geht nichts. Eine Forschung, die bis zum Tick fertig ist, zählt in diesem Tick

## Refinement-Mechanik (T-003)

- `RefinementConfig` mit Recipes (output, outputAmount, inputs, building)
- `RefinementProductionProcessor` iteriert Buildings, prüft Recipe-Mapping
- Output `level × outputAmount` pro Tick, limited durch Input-Verfügbarkeit und Lagerplatz (T-213)
- [Fördertechnik](research.md#fördertechnik-t-301) erhöht den Durchsatz aller Schmelzen und Raffinerien nach derselben Kurve wie bei den Minen (T-302).
  Mehr Ausgabe kostet im Rezeptverhältnis mehr Einsatz, reicht er nicht, wird nur so viel verarbeitet wie möglich
- Der Bruchteil daraus verteilt sich auf die Ticks (`TickLength::unitsInTick()`, nach der Tick-Nummer, kein gespeicherter Rest): 1 Einheit × 1,4
  ergibt 7 in 5 Ticks. Sonst hätten Anlagen mit 1 Einheit je Tick bis Stufe 4 nichts davon. Bei den Minen wird weiter abgerundet
- Strommangel (T-344): Durchsatz × [Stromanteil](buildings.md), gemeinsam mit Quote und Fördertechnik vor der Verteilung auf die Ticks.
  Eine Anlage mit 1 Einheit je Tick liefert bei 50 % Strom jeden zweiten Tick
- [Arbeiterquote](population.md#arbeiterquote-t-271) (T-271): Durchsatz × Quote, bei 0 keine Verarbeitung. Der Einsatz sinkt nur anteilig mit
- [Industriekomplex](buildings.md#industriekomplex-t-340) (T-340): Durchsatz × (1 + 0,25 × Stufe) aller Raffinerien des Planeten, vor der
  Verteilung auf die Ticks. Der Einsatz wächst mit
- Kulturzentrum und Planetentyp (`Planet::getEffectiveRefinementMultiplier()`, T-241) erhöhen dagegen nur den Ertrag: 100 bezahlte Einheiten
  ergeben mit Kulturzentrum Stufe 10 120 Stück. Den Bruchteil verteilt `TickLength::yieldInTick()` nach der Zahl der verarbeiteten
  Einheiten, damit auch eine Anlage, die nur jeden zweiten Tick läuft, genau den Bonus bekommt
- `StockLedger::refine()` bucht den Einsatz je bezahlter Einheit und den Ertrag aus `$yieldOf`. Passt der ganze Ertrag nicht ins Lager,
  sinkt die Menge, bis er passt
- Output-Resource via `Planet::ensureResource()` lazy auto-created
- Multiple Smelter stacken

### Aktive Recipes

| Output | Building | Inputs (pro Output-Einheit) |
|--------|----------|------------------------------|
| `IRON_BAR` | `IRON_SMELTER` | 2 IRON_ORE + 1 COAL (`outputAmount` 3: je Stufe und Tick 6 Erz + 3 Kohle → 3 Barren, T-286) |
| `ALUMINUM_BAR` (T-067) | `ALUMINUM_REFINERY` | 2 ALUMINUM_ORE + 1 COAL |
| `COPPER_BAR` (T-067) | `COPPER_REFINERY` | 2 COPPER_ORE + 1 COAL |
| `TITANIUM_BAR` (T-067) | `TITANIUM_REFINERY` | 2 TITANIUM_ORE + 1 COAL |
| `STEEL` (T-067) | `STEEL_SMELTER` | 2 IRON_BAR + 1 COAL |
| `CHIP` (T-067) | `CHIP_FAB` | 2 COPPER_BAR + 1 SILICON |
| `COMPOSITE` (T-067) | `COMPOSITE_PLANT` | 2 ALUMINUM_BAR + 2 PLASTIC_RESIN |
| `HULL_PLATE` (T-067) | `HULL_FOUNDRY` | 4 STEEL + 2 COMPOSITE |
| `SHIELD_MODULE` (T-067) | `SHIELD_ASSEMBLER` | 3 CHIP + 1 TRITIUM_ORE |

### Snapshot-Single-Step-pro-Tick (T-067 Q3)

`RefinementProductionProcessor` snapshotted alle REFINED-Resource-Amounts vor
dem Tick. REFINED-Inputs werden gegen Snapshot geprüft (verhindert Cascade —
Iron-Bar aus diesem Tick kann nicht im selben Tick zu Steel werden). FINITE-
Inputs (Erze, Coal etc.) gehen weiter live, weil Mining-Output bereits VOR
Refinement im `ResourceProductionProcessor` produziert wurde.

Folge: Volle Tier-1→Tier-2→Tier-3-Cascade (Iron-Ore → Iron-Bar → Steel →
Hull-Plate) braucht 3 Ticks (1 Schritt pro Tick).

## Recycling-Mechanik (T-021)

`RecyclingProcessor` (TickProcessor) konsumiert pro Recycling-Plant-Level
2 DEBRIS-Items pro Tick (Reihenfolge LOW → MEDIUM → HIGH). Pro Item würfelt
`RecyclingTable × Randomizer` einen Output:

| Tier | Chance je Stück (Menge), T-396 |
|------|--------------------------------|
| `DEBRIS_LOW` | 40% IRON_ORE (5-15) / 20% COPPER_ORE (3-10) / 18% COAL (3-10) / 8% IRON_BAR (1-3) / 4% COPPER_BAR (1-2) / 10% nichts |
| `DEBRIS_MEDIUM` | 30% IRON_BAR (3-8) / 20% SILICON (5-15) / 18% STEEL (2-5) / 12% TITANIUM_ORE (2-5) / 8% COPPER_BAR (2-5) / 5% CHIP (1-2) / 2% COMPOSITE (1) / 5% nichts |
| `DEBRIS_HIGH` | 25% STEEL (5-12) / 20% TITANIUM_BAR (2-6) / 15% COMPOSITE (1-3) / 15% URANIUM_ORE (3-8) / 12% CHIP (1-3) / 8% ALUMINUM_BAR (3-8) / 3% SHIELD_MODULE (1) / 2% nichts |

Erzeugnisse fallen auch ohne ihre Forschung. Was nicht ins Lager oder über den Schüttgut-Anteil passt, verfällt mit Hinweis.

Mit der [Arbeiterquote](population.md#arbeiterquote-t-271) sinkt die Menge anteilig (T-271). Ohne Einwohner läuft kein Recycling.

Tunable. Salvage von DebrisField (T-021) füttert die Cargo-Pipeline analog
AsteroidField, dank gemeinsamem `SalvageableField`-Interface.

## Renewable-Production (T-097a)

W/F/O sind RENEWABLE und werden via dedizierte Tier-0-Producer-Buildings
hergestellt (statt Mining-Deposits). `RenewableProductionProcessor` iteriert:

| Building | Resource | Base-Rate (per Tick × Level) |
|----------|----------|------------------------------|
| `WATER_RECLAIMER` | WATER | +12 |
| `AGRI_DOME` | FOOD | +12 |
| `ATMOSPHERIC_PROCESSOR` | OXYGEN | +6 |

Der Planetentyp senkt den Ertrag (T-338, Tabelle in [planets.md](planets.md#versorgung-je-typ-t-338)):
`floor(Summe der Stufen × Base-Rate × Prozent / 100)`. Abgerundet wird die Summe je Planet, nicht jedes Gebäude: Eine Stufe
Wasseraufbereitung liefert auf einer Wüstenwelt 3, zwei Stufen 6. Web (`[data-supply-percent]`, auch in der Bauliste) und Konsole
(`[Ertrag 25 %]`) zeigen den Anteil am Versorger (`PlanetStatus::$supplyPercent`).

Bei vollem Lager pausiert die Erzeugung (T-213). Tier-0 (kein Research-Lock —
sind Lebenserhaltung). Verbrauchs-Referenz: 100 Pop × 0.1 = 10 W/F per Tick, ohne Atemluft dazu 10 O.
Auf einem Terran-Planeten tragen je ein Versorger Stufe 1 rund 120 Einwohner, Wasser und Nahrung gleich (T-278).
`ResourceProductionConfig` führt eigene Werte für WATER und FOOD, die hier nicht wirken.

## Tick-Reihenfolge

Die tatsächliche Reihenfolge steht in [tick.md](tick.md#tick-reihenfolge-ist-stand).

## Storage

Fünf Lagerarten je Planet mit eigener Grenze in m³ (T-257), siehe [buildings.md](buildings.md#lager-je-art-t-257).
Dazu eine einstellbare Produktionsgrenze je Rohstoff, siehe [Grenze je Rohstoff](buildings.md#grenze-je-rohstoff).
Die Base-Cap-Spalte je Kategorie oben ist seit T-177 ohne Wirkung. `app:debug:resource-volume` zeigt die Lagerart je Rohstoff.

**Schüttgut (T-357):** Die Anteile aller Erze, von Kohle, Silizium, Kunstharz und Trümmern ergeben je Planet genau 100 % und gelten für jeden
Weg ins Lager. Startwert: Eisenerz 55 %, die übrigen Vorkommen teilen sich 45 %. Details: [Schüttgut aufteilen](buildings.md#schüttgut-aufteilen-t-357).

## Verwendung ausgewählter Erzeugnisse (T-339)

| Rohstoff | Abnehmer | Menge je Bau |
|----------|----------|--------------|
| `TITANIUM_BAR` | Forschung `ftl_warp` (Stufe 1) | 50 |
| `TITANIUM_BAR` | Forschung `ftl_jumpdrive` (Stufe 1) | 200 |
| `TITANIUM_BAR` | `TRANSPORT_LARGE` (Heavy-Hauler) | 25 |
| `SHIELD_MODULE` | Gebäude `PLANETARY_SHIELD` | 20 |
| `SHIELD_MODULE` | Combat-Klasse Battleship Mk I | 100 |
| `SHIELD_MODULE` | Combat-Klasse Carrier Mk I | 80 |

Details: [research.md](research.md#antriebs-tree-t-026), [ships.md](ships.md), [buildings.md](buildings.md).

## Volume-System (T-180 Foundation)

Foundation für Generic-Storage (T-177ff): jede ResourceType + Pop hat ein
**Volume in m³** pro Einheit. Macht Storage planet-übergreifend in einer Einheit
berechenbar statt pro-Resource separat.

`ResourceVolumeConfig::getMultiForResource(ResourceType): float` liefert m³/Unit;
`ResourceVolumeConfig::getPopMulti(): float` = 10.0 (Pop-Lebensraum-Volume).

Auszug Multiplier-Tabelle (m³/Unit):

| Resource | m³/Unit |
|----------|---------|
| WATER (Reference) | 1.0 |
| FOOD | 1.2 |
| OXYGEN | 0.3 (komprimiert) |
| IRON_ORE / COPPER_ORE / ALUMINUM_ORE / TITANIUM_ORE | 2.0 |
| COAL / SILICON | 1.8 |
| URANIUM_ORE | 2.5 (Bleicontainer) |
| PLASTIC_RESIN (T-067) | 1.5 |
| TRITIUM_ORE (T-067) | 2.0 |
| IRON_BAR | 1.5 (kompakter als Erz) |
| ALUMINUM_BAR (T-067) | 0.8 |
| COPPER_BAR (T-067) | 1.4 |
| TITANIUM_BAR (T-067) | 1.0 |
| STEEL (T-067) | 1.0 |
| CHIP (T-067) | 0.3 (klein, hochwertig) |
| COMPOSITE (T-067) | 1.2 |
| HULL_PLATE (T-067) | 2.5 (großflächig) |
| SHIELD_MODULE (T-067) | 0.8 |
| DEBRIS_* | 1.0 |

Pop-Multi: **10.0 m³** pro Person, nur als Fracht auf Schiffen. Auf Planeten belegt Bevölkerung kein Lager (T-257).

Fail-fast bei neuen ResourceTypes ohne Multi via `UnknownResourceVolumeException`.

Die Werte gelten für die Lagerarten der Planeten (T-257) und die Fracht der Schiffe (T-178).

## Bestandsänderungen (T-213)

`App\Resource\Service\StockLedger` ist die einzige Klasse, die Bestände ändert. Andere rufen die Setter der
Models nicht auf, `StockChangesOnlyInLedgerTest` prüft das. Der Test erkennt auch direktes Anlegen (`new Resource`
mit Namespace oder Alias) und Schreibzugriffe über SQL, DBAL, DQL und QueryBuilder auf `resources`,
`resource_deposits`, `planets`, `ships` und `pois`. Variable Methodennamen und Reflection erkennt er nicht.

| Methode | Wirkung |
|---------|---------|
| `credit(planet, type, amount, now)` | Gutschrift bis zum Volumen der Lagerart (T-257), bei Schüttgut bis zum Anteil (T-357), Rest verfällt. Liefert die gutgeschriebene Menge |
| `debit(planet, type, amount)` | Bucht genau die Menge ab oder wirft `InsufficientStockException`, ohne etwas zu ändern |
| `consume(planet, type, amount)` | Bucht höchstens die Menge ab, liefert die verbrauchte |
| `debitPlayer(player, type, amount)` | Über alle Planeten des Spielers, ganz oder gar nicht |
| `produce(planet, type, amount, now)` | Wie `credit`, aber höchstens bis zur Grenze des Rohstoffs. Was nicht passt, wird nicht erzeugt: kein Hinweis |
| `mine(planet, deposit, amount, now)` | Vorkommen → Lager, höchstens was passt. Das Vorkommen sinkt nur um diese Menge |
| `refine(planet, recipe, units, now)` | Zutaten → Erzeugnis, höchstens was danach passt. Liefert die erzeugten Einheiten |
| `createDeposit(planet, type, amount)` | Legt ein neues Vorkommen an, samt leerer Bestandszeile (T-262) |
| `unloadToPlanet(ship, planet, type, amount, now)` | Fracht → Planet. Ohne Raumhafen kommen nur 80 % an (abgerundet, T-331), was nicht ins Lager passt, verfällt mit Hinweis, Schüttgut bleibt dagegen an Bord (T-357). Wirft `LogicException`, wenn der Rohstoff nicht landet; der Aufrufer prüft vorher mit `Planet::getUnloadableQuantity()` |
| `unloadAllToPlanet(ship, planet, now)` | Gründung (T-296): ganze Rohstoff-Fracht → Planet, ohne Verlust (T-331 gilt hier nicht), Überschuss verfällt mit Hinweis. Der Anteil im Schüttgutlager zählt hier nicht (T-357) |
| `discard(planet, type, amount)` | Bestand abwerfen (T-357): reine Abbuchung ohne Gegenwert |
| `grantTank(ship, level)` | Tank alter Spielstände ohne Bestand auffüllen, auch über seine Größe (T-295) |
| `loadColonySupplies(from, ship, amounts)` | Planet → Kolonieschiff, füllt bis zu diesen Mengen auf, alles oder nichts (T-227, T-294) |
| `unloadColonySupplies(ship, colony)` | Gründung (T-294, T-320): alles ins Lager, auch über die Grenze der Lagerart hinaus, ohne Verfall. Kein `$now` |
| `returnColonySupplies(ship, port, now)` | nach Umkehr: was nicht passt, bleibt an Bord |
| `fillTank`, `drainTank` | Schiffstank füllen (Planet) und verbrauchen (T-287) |
| `loadFrom…`, `unloadTo…`, `salvage` | Umladen zwischen Planet, Station, Feld und Schiff |
| `…Population…` | Bevölkerung, siehe [population.md](population.md#gebundene-bevölkerung-t-213) |
| `pullOverflow()` | Verfallener Überschuss seit dem letzten Aufruf, je Planet und Rohstoff summiert |
| `keepOverflow()` | Bisherigen Überschuss als schon verbucht merken (T-313, nach dem Bauabschluss) |
| `discardOverflow()` | Bei Ablehnung einer Aktion: verwirft nur nicht verbuchten Überschuss |

- `$now` ist immer die Spielzeit, sonst zählen gerade fertige Depots nicht mit.
- **Fehlende Bestandszeile** (T-227): zählt als Bestand 0 und wird beim ersten Buchen angelegt. Gelesen wird
  mit `Planet::getResourceAmount()`. `Planet::getResource()` wirft weiterhin `OutOfBoundsException` und gehört
  nicht in Spiellogik, die auf jedem Planeten laufen muss (Tick-Prozessoren).
- **Überschuss verfällt** mit Hinweis bei Recycling, Abbruch-Erstattung und Entladen. Entladenes Schüttgut bleibt an Bord (T-357).
- **Produktion pausiert** bei vollem Lager oder an der Grenze des Rohstoffs, ohne Hinweis: Minen, Hütten und Versorger erzeugen nur, was passt.
  Vorkommen und Zutaten sinken nur um den genutzten Teil.
- Bei der Verhüttung zählt der Platz mit, den Zutaten derselben Lagerart freigeben (z. B. Eisenbarren → Stahl).
  Verbrauchtes Erz schafft keinen Platz für Barren: ist das Lagerhaus voll, pausiert die Hütte.
- Ein Bestand, der schon über der Grenze liegt (alte Spielstände, und seit T-320 auch die Vorräte einer Gründung), bleibt erhalten. Bis er darunter fällt,
  pausiert die Produktion dieser Lagerart und jede andere Gutschrift verfällt.
- Trade-Routes entladen nur, was passt, der Rest bleibt an Bord ([trade.md](trade.md)).
- Stationen lehnen das Entladen ab, wenn der Platz nicht reicht.
- Hinweis: Der Aufrufer holt `pullOverflow()` nach der Aktion ab. Die Konsole zeigt „Lager voll, Überschuss
  verfallen" und schreibt es als `storage_overflow` ins Action-Log. Die Liste gilt je Prozess, sie wird nicht gespeichert.

## Probelauf (T-310)

`StockLedger::trial(callable $bookings): array` führt Buchungen aus und liefert die Produktionspausen, die dabei
entstanden sind: Planet-ID → Rohstoffwert → `ProductionPause`.

| Punkt | Regel |
|-------|-------|
| Zurücksetzen | Nur der Überschuss wird nach dem Lauf wiederhergestellt. Die Planeten werden **nicht** zurückgesetzt, deshalb läuft der Probelauf auf Kopien (`Planet::detachedCopy()`) |
| Grund | Wird beim Buchen festgehalten, nicht aus dem Endbestand abgeleitet |
| Nutzer | `TickPreviewService` ([tick.md](tick.md#vorschau-des-nächsten-ticks-t-310)) |

`ProductionPause` (`src/Resource/ValueObject/ProductionPause.php`): `LIMIT_REACHED` („Grenze erreicht“) und
`STORAGE_FULL` („Lager voll“). `getLabel()` liefert den Anzeigetext.

## Files

- `src/Resource/Service/StockLedger.php`, `src/Resource/ValueObject/StockOverflow.php` (T-213)
- `src/Resource/ValueObject/ProductionPause.php` (T-310)

- `src/Resource/ValueObject/ResourceType.php` (Enum + getCategory + getStorageKind)
- `src/Resource/ValueObject/ResourceCategory.php` (Enum)
- `src/Resource/ValueObject/StorageKind.php` (Lagerarten, Grundlager, Vorgabe der Grenzen, T-257)
- `src/Resource/ValueObject/RefinementRecipe.php` (VO)
- `src/Resource/Service/ResourceProductionConfig.php` (Mining-Werte)
- `src/Resource/Service/MiningResearch.php` (Bonus der Fördertechnik, T-301)
- `src/Resource/Service/RefinementConfig.php` (Recipes)
- `src/Resource/Service/PopulationConsumptionConfig.php` (T-005)
- `src/Resource/Model/Resource.php` (`generateEmptyResource`, `generateWithAmount`)
- `src/Resource/Model/ResourceDeposit.php`
- `src/Building/Service/ResourceBuildingMap.php` (Mine ↔ Resource)
- `src/Tick/Processor/ResourceProductionProcessor.php`
- `src/Tick/Processor/RefinementProductionProcessor.php`
- `src/Tick/Processor/PopulationConsumptionProcessor.php`
- `src/Tick/Processor/RecyclingProcessor.php` (T-021)
- `src/Building/Service/Workforce.php` (T-271, Arbeiterquote)
- `src/Building/Service/RecyclingTable.php` (T-021 Wahrscheinlichkeits-Tabelle)
- `src/Common/Service/Randomizer.php` (T-021, testbar via Stub)
- `src/Planet/Service/ClaimStartPlanetCommandService.php` (Init beim Claim)
- `src/Planet/Model/Planet.php` (`ensureResource`-Helper)
