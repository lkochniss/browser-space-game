---
title: "Population"
date: 2026-12-31
description: "Ist-Stand: Population"
---

# Population

## Modell

`Population` ist ein Embeddable Value Object (`src/Planet/Model/Population.php`), `#[ORM\Embeddable]`. Eingebettet in `Planet` über `#[ORM\Embedded(columnPrefix: 'population_')]` → Spalten auf `planets`-Tabelle.

| Feld | DB-Spalte | Typ | Beschreibung |
|------|-----------|-----|--------------|
| `total` | `population_total` | integer | Gesamtbevölkerung |
| `assigned` | `population_assigned` | integer | gebundene Stellen durch Buildings/Schiffe, nach Hunger auch mehr als `total` (T-345) |
| `cap` | `population_cap` | integer | maximale Pop auf dem Planet (HQ, Hub, Hospital erhöhen) |
| `free` (computed) | — | int | `max(0, total - assigned)` |

## Invarianten

- Alle Werte ≥ 0
- `assigned ≤ total` gilt beim Erzeugen und beim Binden, nach Hunger nicht mehr für die gespeicherte Zahl (T-345). `getAssigned()` liefert höchstens `total`, `getPositions()` alle Stellen
- `total ≤ cap` gilt beim Erzeugen und für Wachstum, aber nicht nach einem sinkenden Cap: `total` darf dann über `cap` liegen
- Verletzung im Constructor → `InvalidArgumentException` (der Constructor prüft auch `total ≤ cap`; geladene Spielstände umgehen ihn, siehe Hydration-Caveat)

## Operationen

| Methode | Effekt |
|---------|--------|
| `Population::empty(int $cap = 100)` | Factory: `(0, 0, $cap)` |
| `assign(int $amount, bool $keepsAlive = false)` | Erhöht `assigned`. Wirft, wenn `> free`, außer für Überlebensgebäude einer verhungerten Kolonie (T-345) |
| `release(int $amount)` | Reduziert die Stellen. Wirft, wenn mehr als `getPositions()` |
| `grow(int $amount)` | Erhöht `total` höchstens bis `cap`. Liegt `total` schon bei oder über `cap`, ändert sich nichts |
| `kill(int $amount)` | Senkt `total`, cappt bei 0. Die Stellen bleiben, frei sterben also zuerst. Bei `total` 0 sind auch die Stellen 0 |
| `setCap(int $cap)` | Setzt nur `cap`. `total` und `assigned` bleiben, auch wenn `cap` darunter sinkt |

## Defaults

- Neuer Planet (generate): `(0, 0, 100)`
- Claim Start-Planet: HQ + HUB, `grow(50)` → `(50, 0, 225)`
- HUB-Bau und -Ausbau binden keine Bevölkerung (T-285, `populationCost: 0`). In alten Spielständen für
  HUBs Gebundene sind mit T-304 frei geworden; Abbruch und Abriss geben für den HUB nichts frei
- Jede Gebäudestufe bindet so viele Einwohner wie der Neubau (T-304), siehe [Upgrade](buildings.md#upgrade-t-010--t-062)

## Tick-Verbrauch (T-005)

Implementiert via `PopulationConsumptionProcessor` (`src/Tick/Processor/PopulationConsumptionProcessor.php`):

| Aspekt | Wert |
|--------|------|
| Wasser per capita / Tick | 0.1 |
| Nahrung per capita / Tick | 0.1 |
| Sauerstoff per capita / Tick (T-338) | 0.1, nur auf Typen [ohne Atemluft](planets.md#versorgung-je-typ-t-338) |
| Wachstumsrate (logistic) | r = 0.1 |
| Wachstumsformel | `delta = max(1, round(r * P * (1 - P/cap)))` unter dem Limit, sonst 0 (T-285) |
| Mangel → Tote / Tick (T-265) | `max(1, floor(total × 0.01 × Fehlanteil))`, siehe [Hunger](#hunger-t-265) |
| Fehlanteil | `max(Fehlmenge / Bedarf)` über Wasser, Nahrung und Sauerstoff, zählt also nicht doppelt |
| Tot-Reihenfolge | free first, dann die Besetzten (`Population::kill`); ihre Stellen bleiben offen |
| Mangel + Wachstum | Mangel stoppt Wachstum (early return nach kill) |
| Type-Multiplier (T-008) | `effPerCap = baseCap × planet.type.getConsumptionMultiplier(resource)` |

### Hunger (T-265)

Die Sterberate (0,01) steht in `PopulationConsumptionConfig::getStarvationRate()`. Aus leerem Lager ohne
Versorger (Terran, Sauerstoffmangel wirkt auf den anderen Typen genauso):

| Start | Ticks bis 0 |
|-------|-------------|
| 200 Einwohner, leerer Vorrat | 199 (rund 2 Tage) |
| 50 Einwohner, leerer Vorrat | 50 (rund 12 Stunden, weil immer mindestens 1 stirbt) |
| Neuer Start und Demo-Start (50, Vorrat 1.950 W/F, wächst zunächst auf 225; T-305) | 309, der erste Tote nach 98 |

Bei teilweisem Mangel sinkt die Bevölkerung nur bis zu dem Stand, dessen Bedarf die Versorgung deckt.
Schiffe essen hier nicht mit: sie haben einen eigenen [Tank](ships.md#tank-und-reichweite-t-287).

`PopulationConsumptionConfig` als injizierbarer Service. `getSupplies(PlanetType)` nennt die Güter, die Einwohner dort verbrauchen;
Verbrauch, Neusiedler, Warnung und Vorräte des Kolonieschiffs laufen alle über diese Liste. Reihenfolge im TickEngine: Produktion vor Verbrauch, siehe [tick.md](tick.md#tick-reihenfolge-ist-stand).

### Planet-Type Consumption-Multiplier (T-008)

| Type | Wasser | Nahrung | Sauerstoff (T-338) |
|------|--------|---------|--------------------|
| TERRAN | 1.0 | 1.0 | 0.0 |
| BARREN | 1.0 | 1.5 | 1.0 |
| ICE | 0.5 | 1.2 | 1.0 |
| GAS_GIANT | 1.0 | 1.0 | 1.0 |
| OCEAN | 0.5 | 1.0 | 0.0 |
| VOLCANIC | 1.3 | 1.2 | 1.0 |
| DESERT | 1.5 | 1.5 | 1.0 |

Wie viel die Versorger je Typ liefern, steht in [planets.md](planets.md#versorgung-je-typ-t-338).

## Neue Siedler auf der Heimat (T-260)

`ResettlementProcessor` (`src/Tick/Processor/`, Priorität 15) wirkt nur auf `Planet::isHomePlanet()`.
Kolonien bleiben bei 0, bis jemand Menschen hinbringt.

| Wert (Konstante) | Stand |
|------------------|-------|
| Wartezeit (`WAIT_TICKS`) | 96 Ticks mit 0 Einwohnern. Der Tick, in dem der Letzte stirbt, zählt mit |
| Siedler (`SETTLERS`) | 50, alle frei, höchstens bis `cap` |
| Notvorrat (`EMERGENCY_SUPPLY_TICKS`) | Bedarf der 50 für 96 Ticks: auf der Terran-Heimat je 480 Wasser und Nahrung |

- Der Zähler steht in `planets.resettlement_wait_ticks` (`NULL` = 0) und wird gelöscht, sobald ein Tick
  Einwohner sieht oder die Siedler eintreffen. 96 Ticks sind ein
  Spieltag, egal in wie vielen Sprüngen (T-209).
- Wasser und Nahrung (ohne Atemluft auch Sauerstoff) zählen getrennt als versorgt, wenn Vorrat > 0 oder Ertrag je Tick > 0 ist.
- Die Wartezeit pausiert (Zähler bleibt), solange ein Gut unversorgt ist und dafür ein Versorger im Bau steht.
- Steht für ein unversorgtes Gut gar kein Versorger (oder liefert er nichts), läuft die Wartezeit, und die
  Siedler bringen für **dieses Gut** den Notvorrat mit. Ein Gut mit Vorrat oder Ertrag bekommt nichts.
- Gutschrift über `StockLedger::credit()`, also höchstens bis zum Lagervolumen.
- Der Notvorrat ist ohne Wachstum gerechnet. Weil die Bevölkerung wächst (Grenze am Start 225), reicht er
  ohne Versorger deutlich kürzer als 96 Ticks. Die Versorgungswarnung meldet das ab der Ankunft.
- Die wartende Heimat selbst zeigt nichts an (0 Einwohner warnen nicht).
- Spielstände von vorher: Die Spalte wird nachgerüstet, eine tote Heimat wartet ab dann 96 Ticks.

## Ausgestorbene Kolonie (T-361)

Eine Kolonie ohne Einwohner bekommt keine Siedler. Sie wird Ruine ([planets.md](planets.md#ruine-t-361)). Nur die Heimat bekommt neue Siedler.

| Vorgang | Wirkung |
|---------|---------|
| Aussterben | `ColonyRuinService::abandonExtinct()` im Welt-Tick direkt nach Verbrauch und Hunger. Auch Kolonien, deren letzte Einwohner fortgezogen sind, und Altbestände aus früheren Spielständen |
| Ruine | Gebäude und Lager bleiben, ohne Einwohner. Verfall: [Ruine](planets.md#ruine-t-361) |
| Neubesiedlung | Vor den ersten Siedlern bekommen die Gebäude ihre Stellen zurück, wie nach einem Hunger (`StockLedger::restorePositions()`). Dann brauchen sie wieder ihre Arbeiter |
| Besatzung | Die Besatzung eines Schiffs, das an der toten Kolonie gebunden war, zieht zur Heimat und belegt dort freie Stellen, höchstens so viele, wie frei sind (`StockLedger::rehomeCrew()`). Das Schiff merkt sich die Zahl (`Ship::getPopulationBound()`). Siedelt es oder geht es verloren, gibt es nur diese Stellen frei und die Heimat verliert nur so viele Einwohner |
| Passagiere | Steigen Passagiere an einer Ruine aus, besiedeln sie sie neu. Web und Konsole laden keine Passagiere ein, im Spiel geht das nur mit einem Kolonieschiff ([ships.md](ships.md#kolonisation-t-014)) |

## Versorgungswarnung (T-259)

Das Wachstum läuft auch ohne ausreichende Versorger weiter. `SupplyForecastService`
(`src/GameState/Service/`, nur lesend) warnt vorher; das Ergebnis steht in `PlanetStatus::$supplyWarnings`
(`SupplyWarning`: `resource`, `ticksLeft`, `capNotCovered`). Je Planet und für Wasser, Nahrung und,
wo Einwohner ihn atmen, Sauerstoff (T-338) getrennt, höchstens ein Eintrag je Gut:

| Auslöser | Bedingung |
|----------|-----------|
| Vorrat (`ticksLeft` gesetzt) | Vorrat plus Produktion versorgen die heutige Bevölkerung weniger als 96 Ticks (`WARNING_TICKS`) voll. `ticksLeft` = Ticks ohne Mangel, auch 0 |
| Wohnraum-Grenze (`capNotCovered`) | Ertrag der fertigen Versorger je Tick < Bedarf bei `population.cap` |

- „Heutiger Stand“: Bevölkerung, Gebäude (wirksame Stufe, Strom-Drosselung) bleiben gleich.
  Laufende Bauten zählen nicht.
- Schiffe zählen nicht mit: im Hafen verbrauchen sie nichts (T-287).
- Die Vorschau rechnet Tick für Tick wie die TickEngine, mit Grenze je Rohstoff und Lagerplatz.
- Planeten ohne Bevölkerung warnen nicht.
- Bedarf und Ertrag kommen aus denselben Methoden wie im Tick
  (`PopulationConsumptionConfig::getDemandPerTick`, `RenewableProductionConfig::getOutputPerTick`).

Anzeige: Konsolen-`Status` (je Planet), nach `Zeit vorspulen` und auf der Web-Startseite
(`[data-supply-warning="water|food|oxygen"][data-warning-kind="stock|cap"]`). Ein neuer Start warnt sofort,
dass Versorger fehlen (Wohnraum-Grenze). Die Warnung zum Vorrat kommt, sobald er bei der gewachsenen Bevölkerung keine 96 Ticks mehr reicht (T-305).

## Cap-Berechnung (T-006)

`Planet::BASE_POPULATION_CAP = 100`. Effektiver Cap = `BASE + Σ(building.type.populationCapBonusPerLevel * building.level)`.

| Building | Bonus / Level |
|----------|---------------|
| `HQ` | +25 |
| `HUB` | +100 |
| `HOSPITAL` | +20 |
| alle anderen | 0 |

Gerechnet wird mit `Building::getEffectiveLevel($now)` (T-236): Ein Neubau zählt nicht, ein Gebäude im Ausbau zählt mit der alten Stufe, der Cap sinkt also beim Ausbau nicht. Liegt `total` trotzdem über `cap` (Spielstände von vor T-236), bleibt die Bevölkerung erhalten und wächst erst wieder, wenn `total < cap` gilt. Verbrauch und Mangel-Tote laufen unverändert.

Wird Fracht-Bevölkerung auf einem vollen Planeten entladen, bleibt der Rest an Bord (siehe unten).

`Planet::recalculatePopulationCap()` wird auto-getriggert in `addBuilding()`. Level-Änderungen via `Building::setLevel()` müssen explizit `Planet::recalculatePopulationCap()` rufen — T-010 Upgrade übernimmt das.

## Gebundene Bevölkerung (T-213)

Alle Änderungen laufen über `StockLedger` ([resources.md](resources.md#bestandsänderungen-t-213)).

- `Ship.homePlanet` (`home_planet_id`) ist der Bau-Planet und bleibt gleich, egal wo das Schiff liegt. Dort ist
  die Besatzung gebunden. Ausnahme (T-361): Stirbt er aus, wechselt das Schiff zur Heimat, und
  `ships.population_bound` hält fest, wie viele dort gebunden sind (NULL: die ganze Besatzung).
- Passagiere bleiben am Ladeplaneten gebunden. `ShipCargo.popOrigins` (`cargo_pop_origins`, JSON
  Heimatplanet-ID → Personen) merkt sich die Herkunft. Wer von einer Station kommt, ist nirgends gebunden.
  Passagiere aus Spielständen von vor T-213: siehe [demo.md](demo.md).

| Vorgang | Wirkung |
|---------|---------|
| Aussteigen am Heimatplaneten | wird frei, die Gesamtzahl bleibt gleich |
| Aussteigen anderswo (Planet, Station) | dort +n, am Heimatplaneten −n gebunden und gesamt |
| Ziel voll | aufgenommen wird bis zum Bevölkerungslimit, der Rest bleibt an Bord. Lagerplatz spielt keine Rolle (T-257) |
| Kolonisation | Besatzung und Passagiere ziehen bei Ankunft vom Heimatplaneten ans Ziel, Vorräte und Baumaterial kommen vom Abflugplaneten ([ships.md](ships.md#kolonisation-t-014)) |

Freigegeben werden höchstens so viele Stellen, wie es gibt.

### Offene Stellen nach Hunger (T-345)

Hunger lässt die Stellen stehen. Zuwachs (Wachstum oder Passagiere) besetzt sie zuerst, frei ist erst wieder jemand, wenn `total` über den Stellen liegt. Nach der Erholung ist `free` damit so groß wie ohne Hunger.

- Abriss, Abbruch, Verschrotten und Aussteigen entfernen Stellen. Frei wird dabei nur, was danach über den Stellen liegt.
- Sinkt `total` auf 0, verfallen die Stellen: neue Siedler sind alle frei (sonst könnte eine tote Heimat keine Versorger mehr bauen). Bei einer Kolonie gilt das nicht: sie wird [Ruine](planets.md#ruine-t-361), und ihre Gebäude bekommen bei Neubesiedlung ihre Stellen zurück.
- Ausnahme Überleben: Gibt es mehr Stellen als Einwohner (`Population::isStarved()`), lassen sich Hub, Wasseraufbereiter, Agrarkuppel und Atmosphärenprozessor (`BuildingType::keepsAlive()`) ohne freie Einwohner bauen und ausbauen. Sie binden trotzdem ihre Stellen (`assign(..., keepsAlive: true)`), senken also die Arbeiterquote der übrigen Gebäude, und laufen selbst voll. Abbruch und Abriss entfernen nur diese Stellen. Alle anderen Gebäude und Schiffe brauchen freie Einwohner.
- Grenze: Trägt die Versorgung dauerhaft weniger Menschen als es Stellen gibt, ist für alles andere niemand frei. Es helfen mehr Versorger, Lieferungen über die Stellenzahl hinaus oder Abriss.
- Spielstände von vorher haben nach einem Hunger weniger Stellen gespeichert. Die bleiben so (auch doppelt gebundene), die [Arbeiterquote](#arbeiterquote-t-271) zählt den Bedarf aus den Gebäuden, Abriss oder Wohnraum bringen sie auf 100 %.

Auch das natürliche Wachstum begrenzt nur `cap`. Schiffe, die im Kampf
zerstört werden, geben ihre Bevölkerung noch nicht frei (T-239).

## Arbeiterquote (T-271)

Fehlen Arbeiter, laufen Förderung, Verarbeitung und Recycling anteilig. `Workforce` (`src/Building/Service/Workforce.php`)
berechnet die Quote je Planet:

`Quote = min(1, Einwohner gesamt / Arbeiterbedarf)`

| Begriff | Regel |
|---------|-------|
| Arbeiterbedarf | Summe der Bindung aller Gebäude des Planeten mit wirksamer Stufe (`getEffectiveLevel`), ohne geschenkte Startgebäude. Kosten je Stufe: `BuildingCostConfig::getWorkers()` |
| Einwohner | `Population::getTotal()`, also gebundene und freie. `assigned` zählt nicht: in Spielständen von vor T-345 senkte Hunger es |
| Geschenke | Nur auf der Heimat: HQ (Stufe 1) und Start-Mine (Stufe 5). Sie haben nie jemanden gebunden und zählen nicht zum Bedarf. In Spielständen ohne `paidLevels` gelten nur diese Stufen als unbezahlt |
| Ohne Einwohner | Quote 0, sobald ein Gebäude Arbeiter braucht. Dann stehen auch die Geschenke still |
| Erholung | Wächst die Bevölkerung wieder auf den Bedarf, ist die Quote ohne Zutun 1 |
| Kein Bedarf | Quote 1 |

| Bereich | Wirkung der Quote |
|---------|-------------------|
| Minen (`ResourceProductionProcessor`) | Förderung × Quote. Der Bruchteil verteilt sich über die Ticks (`TickLength::unitsInTick()`). Quote 0: keine Förderung |
| Hütten (`RefinementProductionProcessor`) | Durchsatz × Quote. Einsatz sinkt nur anteilig. Quote 0: keine Verarbeitung |
| Recycling (`RecyclingProcessor`) | Verarbeitungsmenge × Quote. Quote 0: kein Recycling |
| Versorger (Wasser, Nahrung, Sauerstoff) | voll, nicht betroffen |
| Strom | voll, nicht betroffen |

Anzeige bei Quote unter 100 %: Konsole `[WORKERS LOW: …]` im Status, Web `data-workforce-low` auf der Startseite
(`PlanetStatus::$workforceRatio`, `workerDemand`). Die Vorschau rechnet mit derselben Quote ([tick.md](tick.md#vorschau-des-nächsten-ticks-t-310)).

## Geplant

- **T-179** Bevölkerung als Lagerposten
- Basis-Limit abhängig von der Planetengröße (heute fest 100)

## Hydration-Caveat

Doctrine erstellt Embeddables via `newInstanceWithoutConstructor` beim Reload — Constructor-Invariants werden NICHT geprüft. Konsistenz wird durch Mutator-Guards gewährleistet, DB-Konsistenz wird vertraut.
