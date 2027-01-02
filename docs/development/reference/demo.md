---
title: "Demo-Sandbox (Interactive CLI)"
date: 2027-01-01
description: "Ist-Stand: Demo-Sandbox (Interactive CLI)"
---

# Demo-Sandbox (Interactive CLI)

## Zweck (T-082 + T-082b + T-082c)

Symfony-Console-Command `app:demo:run --env=demo` als Sandbox zum manuellen
Üben aller bisher implementierten Game-Actions. Eigene SQLite-DB unter
`var/demo.db`, isoliert von dev/test. Die Web-Startseite (siehe unten) nutzt
dieselbe Datei und denselben Spielstand.

## Aufruf

```bash
php bin/console app:demo:run --env=demo            # fortsetzen
php bin/console app:demo:run --env=demo --reset    # neu beginnen
```

**`--env=demo` immer mitgeben.** Der Auto-Switch (T-168) ruft sich ohne die Option endlos selbst auf
(offen, siehe [Bug-Tickets](../../specs/bugs/index.md)). Die Demo nutzt die SQLite-Datei `var/demo.db`.

Die Uhr (`StoredClock`, siehe [tick.md](tick.md#weltuhr-t-199)) zeigt echte Zeit plus gespeicherten Offset:
Vorspulen überlebt das Beenden, die Zeit läuft auch bei geschlossener Demo weiter. Reset setzt den Offset auf 0.
Spielständen von vor T-199 fehlt die Tabelle `world_clock`, vor T-209 `world_ticks`, vor T-213 die Spalten `ships.home_planet_id` und
`ships.cargo_pop_origins`, vor T-257 `buildings.storage_kinds` und
`planets.storage_limits` (leer: es gelten die Vorgaben), vor T-260 `planets.resettlement_wait_ticks`
(leer: die Wartezeit beginnt bei 0), vor T-261 `buildings.demolish_at` und `buildings.paid_levels`
(leer: kein Abriss, keine Stufe gilt als bezahlt), vor T-303 die Tabelle `research_queue`, vor T-312
`trade_routes.resend_fleet` (bestehende Routen starten mit 0), vor T-341 `trade_routes.outbound_goods` und `return_goods` (aus der festen
Menge wird die Zielmenge, Mindestbestand 0, die vier alten Spalten fallen weg), vor T-353 `trade_routes.last_departure_at` (leer: die Route darf sofort fliegen), vor T-338 `planets.oxygen_grant`, vor T-348 die Tabelle `governor_posts`, vor T-349 `governor_posts.task` und `trade_routes.daily` (leer: keine Aufgabe, keine Tagesmenge). `DemoSession::findPlayer()` ergänzt alles, der
Spielstand bleibt erhalten. Lagerhäuser werden zu Depots, deren Stufen als Schüttgutlager zählen. Bestände bleiben,
auch über der neuen Grenze, ebenso zu viele belegte Bauplätze. Heimat alter
Schiffe ist der Liegeplatz mit Raumwerft, sonst der Startplanet. Passagiere gelten als dort gebunden, außer der
Spielstand enthält eine Station: dann ist ihre Herkunft unbekannt und sie bleiben ungebunden.

**Sauerstoff für alte Kolonien (T-338):** Fehlt `planets.oxygen_grant`, bekommt jede eigene Kolonie ohne Atemluft einmal Sauerstoff für 192 Ticks,
gerechnet mit ihrem Bevölkerungslimit (Limit 200: 3840), auch über das Lager hinaus. Kolonieschiffe auf dem Hinweg zu so einer Welt bekommen 1920 zu den
Vorräten ihrer Siedler. Spalte und Gutschrift entstehen in einer Transaktion, deshalb gibt es sie genau einmal. Die Spalte hält die
gutgeschriebene Menge fest (`NULL`: keine). In MySQL macht `Version20261227000006` dasselbe. Der Hintergrund-Lauf rüstet nicht nach: Ein alter
Spielstand tickt dort erst wieder, wenn Web oder Konsole ihn einmal geladen haben.

Kleine Transporter mit 100 m³ (gebaut vor T-329) bekommen beim Laden 200 m³ (`DemoSession::enlargeSmallTransporters()`, nur wenn
es solche Schiffe gibt und die Änderung am Schema erlaubt ist). Die Migration `Version20261224000012` tut dasselbe für die echte Datenbank.

Vorkommen je Planetentyp (T-339): `DemoSession::addMissingTypeDeposits()` legt beim Laden jedem Planeten, dem ein Vorkommen seines Typs fehlt, dieses einmal an, samt Bestandszeile (Kunstharz auf Ozean, Tritium auf Eis und Vulkan, Aluminium, Titan, Uran auf erdähnlichen Planeten). Die Heimat bleibt unberührt. Nur wenn die Änderung am Schema erlaubt ist.

Fehlt `research_queue`, stammt der Spielstand auch aus der Zeit, in der sich die gebundenen Einwohner je Stufe verdoppelten (T-304).
In derselben Transaktion zählt `FlatWorkerUpgrade` je Planet nach, wie viele gebunden sein dürfen (Gebäudestufen ohne geschenkte,
Besatzungen, Passagiere), und gibt den Rest frei. Einmalig, weil die Tabelle danach da ist.

Der Einstieg für das Setup ist `DemoSession` (T-198): nur sie kennt den Demo-Spieler,
alle anderen Services bekommen die Spieler-ID.

Beim Laden verbucht `DemoSession` fällige Bauabschlüsse (T-313), ohne Tick: Abrisse sind dann entfernt, Einwohner frei und
die Erstattung da. Überfällige Ticks laufen dabei nicht, sie bucht der [Hintergrundlauf](tick.md#hintergrundlauf-t-044). Verfallene Rohstoffe erscheinen als Meldung auf jeder Seite
([Bauabschluss](tick.md#bauabschluss-ohne-tick-t-313)).

## Aufbau und Schutz des Spielstands (T-250)

Automatisch wird nie etwas verworfen:

| Datenbank | Verhalten |
|-----------|-----------|
| keine Tabelle | Schema anlegen, Faction + Player + Galaxy (`ClaimStartPlanetCommand`) |
| Tabellen passen, kein Spieler | Player + Galaxy in das vorhandene Schema, kein Drop |
| Tabellen passen, Spieler da | fortsetzen |
| Spalten `route_destination_id`, `route_leg`, `route_legs`, `route_full_tank` an `fleets` fehlen (T-307) | werden ergänzt und bleiben leer (NULL), keine Flotte fliegt eine Route. Kein Stopp wird nachträglich gesetzt |
| Spalten `origin_rim_id`, `target_rim_id`, `route_rim_id` an `fleets` und `planets.orbit` fehlen (T-333) | werden ergänzt, Planeten bekommen [Umlaufbahnen](planets.md#umlaufbahn-t-333), Tanks fern der Heimat werden einmalig für den längeren Heimweg gefüllt. Laufende Flüge behalten Ziel und Ankunft |
| Tabelle `stargates` fehlt (T-279) | wird angelegt, noch niemand hat das [Sternentor](stargate.md) begonnen |
| Spalte `solar_systems.gate_system_id` fehlt (T-370) | wird ergänzt und bleibt leer (NULL): alle Systeme sind Startcluster |
| Tabelle oder Spalte fehlt (außer den oben genannten) | `OutdatedSaveException`, nichts wird geändert |
| Lesefehler (z. B. "database is locked") | Fehler wird durchgereicht, nichts wird geändert |

Verworfen wird nur mit `--reset` oder der Menü-Aktion `Demo zurücksetzen` (`DemoSession::reset()`: Schema-Drop und
Neuaufbau). `--reset` liest den alten Spielstand nicht und funktioniert deshalb auch bei veraltetem Schema.
Die Meldung nennt die fehlenden Tabellen bzw. Spalten und den `--reset`-Befehl, im Web erscheint sie als
Fehlerseite. Geprüft wird nur, ob gemappte Tabellen und Spalten vorhanden sind, nicht Typen oder Indizes.

## Web-Startseite (T-034, T-045)

| Route | Controller | Inhalt |
|-------|-----------|--------|
| `GET /` (Name `home`) | `HomeController::index` | Statusseite: [Ziele](#web-ziele-neues-spiel-und-protokoll-t-207), Planetenzahl/-Cap, Spielzeit, Spieler-Kurzname (`ObjectLabel::player()`), [Zeit vorspulen](#web-zeit-vorspulen-t-201), darunter alle Planeten, zuletzt [Neues Spiel](#web-ziele-neues-spiel-und-protokoll-t-207) |

Je Planet eine Karte (`templates/home/_planet.html.twig`): Typ und Größe,
[Versorgungswarnungen](population.md#versorgungswarnung-t-259), Bevölkerung (gesamt/Cap, gebunden), Arbeitermangel (nur bei Quote unter 100 %, `data-workforce-low`), Strom
(Hinweis mit Prozent bei Mangel), Bauschlange (laufende und wartende Aufträge in Reihenfolge, T-365), Bauplätze, Rohstoffe mit Bestand, Lagergrenze (vorhandene
oder selbst begrenzte, wie in der Konsole) und Spalte „je Tick“ (T-310), Belegung je Lagerart, Gebäude mit Stufe und Fertigstellung
(`fertig`, `Neubau`/`Ausbau fertig am ...`, `Abriss bis ...`), bei laufendem Bau oder Abriss mit Restzeit
(`BuildingStatus::getRemainingLabel()`, Format wie die Bauzeit: `DurationLabel`).

- Die Zeile je Lagerart in der Tabelle "Lager" zeigt laufende Depot-Aufträge (Neubau oder Ausbau, T-309), auch solche
  ohne fertige Stufe. Zugeordnet wird der Auftrag der Lagerart seiner obersten Stufe. Darunter stehen `Ausbau läuft`,
  `Platz danach` (Kapazität der Lagerart in m³, sobald der Auftrag fertig ist), `Restzeit` und der Knopf `Abbrechen`.
  Der Knopf schickt dieselbe Route wie in der Gebäudetabelle (`building_cancel`, siehe [Web-Aktionen](#web-aktionen-t-200)).
  Fertige Depots und Abrisse erscheinen hier nicht.
- Alle Werte kommen aus `PlayerStatusService` (`PlayerStatus`), das Template rechnet keine Spielregel nach.
  Werte sind über `data-*`-Attribute auswählbar (`tests/Controller/StatusPageTest.php`).
- Spalte „je Tick“ (T-310) zeigt die Änderung durch den nächsten Tick ([Vorschau](tick.md#vorschau-des-nächsten-ticks-t-310)):
  `+n`, bei Minus zusätzlich „Verbrauch“ (`data-per-tick`). Hält ein Pausengrund („Grenze erreicht“, „Lager voll“) die
  Produktion auf, steht er als Text darunter (`data-pause`), auch wenn die Änderung 0 ist.
  Zeilen gibt es für vorhandene oder selbst begrenzte Rohstoffe und für alles, was der Tick bewegt.
  Die Spalte passt bei 360 px ohne seitliches Rollen.
- Deutsche Anzeigenamen: `getLabel()` an `ResourceType`, `BuildingType`, `PlanetType`, `PlanetSize`,
  `StorageKind`, `ShipType`. Die Konsole nutzt seit T-343 dieselben Namen.
- Zeiten: Format und Zeitzone (`Europe/Berlin`, mit Kürzel) stehen in `config/packages/twig.yaml`. Die
  Konsole zeigt Zeiten in der PHP-Zeitzone, im Container also UTC.
- Restzeiten (Status, Lager, Forschung, Schiffe, Flüge, Galaxie) zählen jede Sekunde herunter. Die Sekunden
  kommen vom Server, der Countdown läuft im Browser (Stimulus `countdown`, Partial
  `_remaining.html.twig`, siehe [Frontend-Guideline](../frontend-guideline.md#aufbau)).
- Bei 0 lädt die Seite einmal neu. Ist gerade ein Formularfeld im Fokus oder geändert, bleibt sie stehen und
  zeigt nur `fertig`. Ohne JavaScript bleibt die Anzeige statisch, neu laden zeigt den neuen Stand.

- Start mit `bin/demo` (im Container, siehe [HANDBOOK](../HANDBOOK.md#befehle)): eingebauter PHP-Server und
  [Hintergrundlauf](tick.md#hintergrundlauf-t-044) zusammen. Der Server allein
  (`APP_ENV=demo php -S 127.0.0.1:8000 -t public public/index.php`) zeigt die Seiten, bucht aber keine Ticks.
- `APP_ENV=demo` ist Pflicht. Der Web-Einstieg kennt kein `--env`. In `dev` oder `prod` legt die
  Startseite keinen Spielstand an und bricht mit einem Fehler ab (Anlegen und `reset()` sind nur in
  `demo` und `test` erlaubt).
- Die Startseite ruft `DemoSession::getOrCreatePlayer()` auf: fehlt der Spielstand, wird er wie bei der
  Konsole angelegt (Demo-Buff inklusive). Es gilt der [Schutz des Spielstands](#aufbau-und-schutz-des-spielstands-t-250).
  Fällige Bauabschlüsse werden dabei verbucht (T-313), Ticks nicht.
- Die Uhr ist die gespeicherte Weltuhr (echte Zeit plus Offset, T-199), dieselbe wie in der Konsole.
- Alle Seiten haben eine gemeinsame Navigation (`templates/_nav.html.twig`, eingebunden im Layout). Sie
  nennt nur gebaute Seiten: Status, [Forschung](#web-forschung-t-314) und [Schiffe](#web-schiffe-und-flotten-t-315).
- Die Regeln für den Aufbau der Seiten stehen in der [Frontend-Guideline](../frontend-guideline.md).

## Web-Aktionen (T-200)

| Route (POST) | Name | Command |
|--------------|------|---------|
| `/planets/{planetId}/buildings` (`type`, `storage_kind`) | `building_build` | `BuildBuildingCommand` |
| `/planets/{planetId}/buildings/{buildingId}/upgrade` (`storage_kind`) | `building_upgrade` | `UpgradeBuildingCommand` |
| `/planets/{planetId}/buildings/{buildingId}/cancel` | `building_cancel` | `CancelBuildCommand` |
| `/planets/{planetId}/buildings/{buildingId}/demolish` | `building_demolish` | `DemolishBuildingCommand` (T-336) |
| `/planets/{planetId}/buildings/{buildingId}/repair` | `building_repair` | `RepairBuildingCommand` (T-361) |
| `/planets/{planetId}/build-queue/{orderId}/remove` | `building_unqueue` | `RemoveBuildOrderCommand` (T-365) |
| `/planets/{planetId}/storage-limits` (`resource`, `percent`) | `storage_limit_set` | `SetStorageLimitCommand` (T-336) |

- CSRF: Feld `_token`, ein Token je Sitzung (`App\Common\Service\CsrfTokens`), sonst 403. Eigener Dienst,
  weil `symfony/security-csrf` wegen Sicherheitsmeldungen zu `security-core` nicht installiert werden kann.
  Jedes neue ändernde Formular nutzt ihn.
- Ein Planet, der nicht dem Demo-Spieler gehört, ergibt 404. Danach Redirect 303 auf `/`.
- Domain-Exceptions erscheinen als deutsche Fehlermeldung aus `RefusalText` (nicht die englische Exception-Meldung;
  die steht nur in den Logs, siehe [Fehler in einer Aktion](#fehler-in-einer-aktion-t-242)). Bei fehlenden Rohstoffen kommt der Lagerplatz-Hinweis vom Controller dazu. Nach jedem Fehler verwirft `DiscardChanges` alles Ungespeicherte.
- Kosten, Bauzeit und Sperrgrund je Planet liefert `BuildOptionService` aus `findBlocker()` und
  `getDurationSeconds()` der Bau- und Ausbau-Services. Gesperrte Knöpfe sind `disabled`.
- Abriss (T-336): Je fertigem Gebäude ein `<details id="demolish-{buildingId}">` mit dem Knopf "Abreißen". Die Rückfrage
  zeigt Rückgabe (`DemolitionRefund`, je Rohstoff die Hälfte, dazu Bevölkerung), Dauer, verlorenen Lagerplatz und den
  Sperrgrund (`data-blocker`). Der Bestätigungsknopf ist bei Sperre `disabled`. Die Regeln bleiben die der Konsole,
  siehe [Abriss](buildings.md#abriss-t-261).
- Reparieren (T-361): je beschädigtem Gebäude auf der Planetenkarte ein Knopf, Kosten und Zustand aus `RepairBuildingCommandService::getCost()`. Gesperrte Knöpfe nennen den Grund aus `findBlocker()`. Die Regeln stehen unter [Repair-Mechanik](buildings.md#repair-mechanik-t-068-t-361).
- Schüttgut aufteilen (T-357): `<details id="shares-{planetId}">`, ein Feld je Schüttgut-Stoff, POST `/planets/{id}/bulk-shares`. Die Summe rechnet
  `shares_controller.js` mit. Der Server prüft sie, ohne JavaScript geht es genauso.
- Bestand abwerfen (T-357): `<details id="discard-{planetId}">`, Rohstoff und Menge. GET `/planets/{id}/discard` zeigt die Rückfrage, erst deren POST wirft ab.
- Lagergrenzen (T-336): `<details id="limits-{planetId}">` auf der Planetenkarte, Rohstoff und Prozent (0 bis 100, ganze Zahl), ohne Schüttgut.
  Ungültige Eingaben ergeben die Meldung aus `RefusalText` für `InvalidStorageLimitException`.
- Tests: `tests/Controller/BuildingActionTest.php`, `tests/Controller/DetailsIdTest.php`, `tests/Controller/DemolishActionTest.php` (IDs der Abriss- und Lagerbereiche).

## Web: Zeit vorspulen (T-201)

`POST /time` (Name `time_advance`, `TimeController`) mit `_token` und `step` ruft wie die Konsole
`TimeAdvanceService::advance()` auf.

- `step` ist einer der Werte aus `TimeStep`: `15min`, `1h`, `4h`, `1d`. Freie Sekunden gibt es im Web nicht,
  alles andere ergibt 400. Je 15 Minuten läuft ein Tick, +1 Tag dauert etwa 1 s
  ([Obergrenzen und Dauer](tick.md#welt-ticks-t-209)).
- CSRF sonst 403, ohne Spielstand 404, Redirect 303 auf `/`. `GET /time` ergibt 405.
- Meldungen: Erfolg mit der Zahl der Ticks und den Zählern der globalen Tick-Services (nur die über 0), noch offene Ticks, je verfallenem Überschuss
  ein Hinweis mit System. Versorgungswarnungen stehen nach dem Redirect auf den Planetenkarten.
- Fehler wie bei den Bau-Aktionen: `DiscardChanges`, `DomainException` als Meldung (Text aus `RefusalText`). Die Uhr bleibt vorgestellt,
  wenn erst ein Tick scheitert, fertige Ticks bleiben gespeichert.
- Tests: `tests/Controller/TimeActionTest.php`.

## Web: Forschung (T-314)

| Route | Name | Command |
|-------|------|---------|
| `GET /research` | `research` | liest `ResearchOptionService` (`ResearchOverview`) |
| `POST /research/start` (`node`) | `research_start` | `StartResearchCommand` |
| `POST /research/queue` (`node`) | `research_queue` | `QueueResearchCommand` |
| `POST /research/queue/{entryId}/remove` | `research_unqueue` | `RemoveQueuedResearchCommand` |

- Je Forschung: Name, erforschte Stufe, Kosten und Dauer je Zielstufe, Zustand (`data-state`: `running`,
  `queued`, `max`, `locked`, `available`). Darüber die [Warteschlange](research.md#warteschlange-t-303) mit
  dem Grund, warum der erste Eintrag wartet.
- Sperrgrund ist die Exception aus `StartResearchCommandService::findBlocker()`, auf der Seite als deutscher Satz aus `RefusalText`. Läuft eine Forschung, sind
  deshalb alle anderen für "Forschen" gesperrt, "Vormerken" bleibt möglich.
- Keine Laborauswahl: gerechnet und gestartet wird mit dem stärksten Labor ohne Booster. Die Konsole lässt
  Hauptlabor und Booster wählen.
- Unter 640 px ist jede Forschung eine Karte statt einer Tabellenzeile, die Spaltenköpfe stehen als Text vor den Werten.
  Kein seitliches Rollen. Muster in der [Frontend-Guideline](../frontend-guideline.md#styling-und-zugänglichkeit) (T-323).
- CSRF sonst 403, ohne Spielstand 404, unbekannte Forschung 400. Danach Redirect 303 auf `/research`,
  Ablehnungen als Fehlermeldung (bei fehlenden Rohstoffen mit Lagerplatz-Hinweis).

## Web: Schiffe und Flotten (T-315)

Seite `/fleets` (`FleetController`, Templates `templates/fleet/`). Schiffe bauen, Flotten bilden, Flüge
vorbereiten und starten, Flotten auflösen. Alles über dieselben Commands wie die Konsole.

| Route | Name | Command bzw. Service |
|-------|------|----------------------|
| `GET /fleets` | `fleets` | liest `FleetOverviewService` (`FleetOverview`) |
| `POST /planets/{planetId}/ships` (`type`) | `ship_build` | `BuildShipCommand` |
| `POST /fleets` (`ships[]`) | `fleet_create` | `CreateFleetCommand` |
| `GET /fleets/{fleetId}/flight` (`target`) | `fleet_flight` | Vorschau über `MoveFleetCommandService::preview()`, kein Command |
| `POST /fleets/{fleetId}/move` (`target`, `full_tank`) | `fleet_move` | `MoveFleetCommand` |
| `POST /fleets/{fleetId}/abort` | `fleet_abort` | `AbortFlightCommand` |
| `POST /fleets/{fleetId}/disband` | `fleet_disband` | `DisbandFleetCommand` |
| `POST /ships/{shipId}/cargo` (`resource`, `amount`, `action` = `load` / `unload`) | `ship_cargo` | `LoadCargoCommand` bzw. `UnloadCargoCommand` (T-327) |
| `GET /ships/{shipId}/jettison` (`resource`, `amount`) | `ship_jettison_confirm` | Rückfrage, `JettisonCargoCommandService::check()` (T-350) |
| `POST /ships/{shipId}/jettison` (`resource`, `amount`) | `ship_jettison` | `JettisonCargoCommand` ([Abwerfen](ships.md#cargo-t-178--universal-volume-cargo)) |
| `POST /ships/{shipId}/salvage` (`target` = `<poiId>:<rohstoff>`) | `ship_salvage_start` | `StartSalvageCommand` (T-204) |
| `POST /shuttles` (`ship`, `field`, `target`) | `ship_shuttle_start` | `StartShuttleCommand` (T-397) |
| `POST /ships/{shipId}/shuttle/stop` | `ship_shuttle_stop` | `StopShuttleCommand` (T-397) |
| `POST /ships/{shipId}/salvage/stop` | `ship_salvage_stop` | `StopSalvageCommand` (T-204) |

- Die Seite zeigt Flotten, dann je eigenem Planeten die Schiffe und Bauoptionen, zuletzt die Schiffe außerhalb eigener Planeten.
  Kolonieflüge stehen als Flotte mit Hinweis auf die Kolonie. Abgebrochen werden sie auf der
  [Galaxie-Seite](#web-galaxie-t-316).
- Ein Schiff, das sich gerade nicht bauen lässt, ist `disabled` mit dem Sperrgrund aus
  `BuildShipCommandService::findBlocker()`. Bei fehlenden Rohstoffen folgt der Lagerplatz-Hinweis aus `ShipOptionService`.
- Ziele sind Planeten und je System der "Rand des Systems" (T-333). Eine Flotte am Rand hat statt "Auflösen" einen Hinweis und den
  Knopf "Zum nächsten eigenen Planeten" (Route `fleet_abort`). Liegt eine Flotte mit Schiffen auf einem fremden oder freien Planeten, zeigt die Seite statt "Auflösen" einen Hinweis (T-335, `data-disband-blocked`).
- Die Vorschau zeigt bis zu drei Routen als Radio-Gruppe `stops` (T-332, [Routen zur Wahl](fleets.md#routenvorschläge-zur-wahl-t-332)), Vorauswahl die schnellste. `POST /fleets/{fleetId}/move` reicht die Wahl als `stops` weiter.
- Die Flugvorschau (`GET`) zeigt die Abschnitte mit Dauer und Verbrauch (T-333), Stopps, Dauer, Verbrauch und bei Transportern den
  [Anteil aus der Fracht](fleets.md#versorgung-durch-transporter-t-328) (bis zum Ziel und für den Rückweg) aus `MoveFleetCommandService::preview()`. Wird die
  Route abgelehnt, steht der Grund auf der Seite.
- Eigene Schiffe und Flotten: `ShipRepository::findOwnedBy()` liefert alle Schiffe des Spielers, auch die
  außerhalb eigener Planeten. Fremde oder unbekannte IDs ergeben 404.
- CSRF: ändernde Routen mit Feld `_token` (sonst 403), die Vorschau braucht keines. Ohne Spielstand 404.
  Redirect 303 auf `/fleets`, Ablehnungen als Fehlermeldung, danach verwirft `DiscardChanges` alles Ungespeicherte.

**Pendelbergung (T-397):** Block `data-shuttles` aus `ShuttleOverviewService`: je Auftrag Feld, Ziel, was das Schiff tut oder worauf es wartet, und
"Pendeln beenden". Darunter das Formular mit Schiff, Feld (alle erkundeten Systeme) und Zielplanet, ohne freies Schiff oder Feld steht der Grund.
Ein pendelndes Schiff fehlt im Block "Bergung", sein Stand steht auch an seiner Zeile (`data-ship-shuttle`).

**Bergung (T-204):**
- Je eigenem Planeten mit fertigem Bergungsschiff der Block "Bergung" (`data-salvage`). Ein bergendes Schiff zeigt Rohstoff
  und Feld mit Knopf "Bergung beenden", sonst wählt man in einer Liste Feld und Rohstoff. Werte aus
  `SalvageOverviewService` (`SalvageStatus` an `ShipStatus::$salvage`).
- Ohne Feld im System oder wenn nichts mehr in den Laderaum passt, steht der Grund statt des Formulars.
- Vorschau und Grenze (T-405): Höchstbelegung, freier Platz am Entladeplaneten und fehlende Menge stehen vor dem Start. Fehlt Platz,
  steht eine Warnung da, der Start bleibt möglich. Das Formular hat eine Mengengrenze, vorbelegt nur wenn nicht alles passt ([Vorschau und Grenze](ships.md#vorschau-und-grenze-t-405)).
- 404 für fremde Schiffe und Schiffe, die nicht an einem eigenen Planeten liegen (wie die Auswahl der Konsole), 400 für ein
  unlesbares Ziel. Ablehnungen des Commands kommen als Meldung.

**Laden und Entladen (T-327):**
- Auf jedem eigenen Planeten klappt die Box "Laden und entladen" auf. Sie listet je Schiff am Planeten (ohne Schiffe im Bau)
  Frei-Platz in m³ und die Rohstoffe, die Schiff oder Planet haben. Formular: Rohstoff, Menge (ganze Zahl ab 1), Knöpfe Laden und Entladen.
- Nur Rohstoffe. Bevölkerung gibt es nur in der Konsole. Schiffe im Flug und Schiffe im Bau bekommen keine Auswahl.
- Fehler: 404 für fremde oder unbekannte Schiffe, Schiffe an Stationen und Schiffe auf fremden Planeten. 400 für unbekannten
  Rohstoff, ungültige Menge oder unbekannte Aktion.
- Ablehnungen des Commands (zu wenig an Bord, Laderaum voll, Schiff im Flug oder im Bau) ändern nichts. Redirect 303 auf `/fleets`
  mit Fehlermeldung.
- Entladen prüft das Web vorher: passt die Menge nicht in das Lager des Planeten, lehnt es mit `PlanetStorageFullException` ab
  (`UnloadStorageCheck::assertFits()`). Die Konsole lässt den Überschuss verfallen (`pullOverflow()`), Schüttgut bleibt an Bord (T-357). Im Web verfällt also nichts.
  Ohne Raumhafen rechnet die Prüfung mit den 80 %, die ankommen (T-331).

## Web: Galaxie (T-316)

Seite `/galaxy` (`GalaxyController`, Templates `templates/galaxy/`). Entdeckte Systeme ansehen, Systemsonden bauen und
losschicken, Planeten kolonisieren und Kolonieflüge abbrechen. Dieselben Commands wie die Konsole, die Vorschau liest nur.

| Route | Name | Command bzw. Service |
|-------|------|----------------------|
| `GET /galaxy` | `galaxy` | liest `GalaxyOverviewService` (`GalaxyOverview`) |
| `GET /galaxy/colonize` (`ship`, `target`, `escorts[]`) | `colony_flight` | Vorschau über `GalaxyOverviewService::colonyPreview()` (`ColonizePlanetCommandService::preview()`), kein Command |
| `POST /galaxy/colonize` (`ship`, `target`, `escorts[]`) | `colony_start` | `ColonizePlanetCommand` |
| `POST /galaxy/flights/{fleetId}/abort` | `colony_abort` | `AbortColonyFlightCommand` |
| `POST /galaxy/planets/{planetId}/probes` | `probe_build` | `BuildProbeCommand` (nur Systemsonde) |
| `POST /galaxy/systems/{systemId}/probe` | `probe_launch` | `LaunchProbeCommand` |
| `POST /galaxy/nests/{nestId}/attack` (`fleet`) | `nest_attack` | `AttackNestCommand` ([Piratennester](#piratennester-t-074)) |

- Die Seite zeigt zuerst die Kolonieflüge (mit Abbruch-Knopf), dann das Formular "Planet kolonisieren" mit den
  startbereiten Kolonieschiffen. Liegen an deren Planeten Transporter, lassen sie sich als Begleiter ankreuzen (T-328). Darunter die erkundeten Systeme mit ihren Planeten und Besitzer; freie Planeten
  haben einen Link "Kolonisieren" und nennen den Bedarf einer Kolonie mit dem Bestand der Heimat (`data-colony-demand`,
  `GalaxyOverviewService::colonyDemand()`, T-384), auch ohne Kolonieschiff und ohne Tankfüllung. Unbekannte Systeme stehen als Zähler da.
- Erkundete Systeme listen unter "Bergbare Felder" (`data-fields`) die Asteroiden- und Trümmerfelder mit Inhalt (T-204,
  `SalvageOverviewService::fieldsOf()`). Nicht erkundete Systeme zeigen keine.
- Planeten sind nur wählbar, wenn ihr System erkundet ist (`GalaxyOverviewService::isVisible()`). Fremde oder
  unbekannte Schiffs-IDs und Planeten unerkundeter Systeme ergeben 404, fremde Flotten ebenso.
- Die Vorschau nennt die Begleiter und zeigt Flugzeit, Abschnitte (Namen unentdeckter Systeme verdeckt), Stopps, Verbrauch und den Anteil aus der Fracht, dazu je Vorrat und Baumaterial den Bedarf, die Menge an Bord
  und am Abflugplaneten (`ColonyFlightPreview::provisions`). Ist der Flug nicht möglich, steht der Grund auf der Seite
  und es gibt keinen Start-Knopf.
- CSRF: `POST` mit Feld `_token`, die Vorschau braucht keines. Redirect 303 auf `/galaxy`, Ablehnungen als
  Fehlermeldung, danach verwirft `DiscardChanges` alles Ungespeicherte.
- Anders als die Konsole: Deren Menü `Planet kolonisieren` listet alle Planeten ohne Sichtbarkeitsprüfung
  (siehe [discovery.md](discovery.md#sichtbarkeit)).

## Piratennester (T-074)

Beide Wege nutzen `NestOverviewService` und `BattleReport`, Regeln in [combat.md](combat.md#piratennester-t-074).

- Konsole: `Galaxie` zeigt je Nest Stärke, Hülle, Schaden und `steht` oder `zerstört, zurück in …`. `Piratennest angreifen` fragt
  nach Nest (nur stehende in erkundeten Systemen) und Flotte und kämpft sofort.
- Web: `/galaxy` zeigt Nester erkundeter Systeme (`data-nest`, `data-state` = `standing` oder `defeated`) mit Formular, wenn eine
  Flotte angreifen kann, sonst mit Grund. Sieg als Erfolgsmeldung, Niederlage und Unentschieden als Hinweis. 404 für Nester
  nicht erkundeter Systeme und fremde Flotten.
- Beide melden Ausgang, Trümmerfeld mit Inhalt (auch bei Niederlage und Unentschieden mit Verlusten, T-396), verlorene Schiffe und ob deren Captains überlebt haben.
- Erste Fregatte: Captain ausbilden (`/crew`), dann Fregatte Mk I bauen. Konsole und Web bieten alle Kampfschiffklassen
  an (T-398). Gesperrte Einträge nennen den fehlenden Grund.

## Web: Handel (T-341)

Seite `/trade` (`TradeController`, Templates `templates/trade/`). [Handelsrouten](trade.md) ansehen, anlegen, pausieren, fortsetzen, beenden.
Beendete Routen stehen nicht in der Liste. Die Konsole hat keine Entsprechung.

| Route | Name | Command bzw. Service |
|-------|------|----------------------|
| `GET /trade` (`source`) | `trade` | liest `TradeOverviewService` (`TradeRouteView`, `TradeRouteOptions`) |
| `POST /trade` (`source`, `target`, `ship`, `outbound[i][resource\|target\|reserve]`, `return[i][...]`) | `trade_create` | `CreateFixedRouteCommand`. Nur dauerhafte Routen |
| `POST /trade/{routeId}/pause`, `/resume`, `/cancel` | `trade_pause`, `trade_resume`, `trade_cancel` | `PauseRouteCommand`, `ResumeRouteCommand`, `CancelRouteCommand` |

- Je Route: Zustand (`running`, `waiting`, `paused`), Etappe, Restzeit, Warte- oder Pausengrund, je Ware Zielmenge, Mindestbestand und beide Bestände.
- Die Quelle wird vor dem Rest gewählt (GET): sie bestimmt die freien Transporter und die gezeigten Bestände. Ohne Wahl die erste mit freiem Transporter.
- Leerer Mindestbestand heißt Vorgabe. Leere Zeilen zählen nicht. `RouteGoodsInput` macht aus einer Eingabe, die keine ganze Zahl ist, einen
  ungültigen Wert, den der Service ablehnt.
- Ein abgelehntes Formular kommt mit Status 422 und allen Eingaben zurück, ohne Countdown: dessen Neuladen schickte das Formular noch einmal ab.
- Fremde und unbekannte IDs ergeben 404, eine fremde Quelle im GET zeigt die eigene Vorgabe.

## Web: Kader und Gouverneure (T-348)

Seite `/crew` (`GovernorController`, Template `templates/crew/index.html.twig`) und der Abschnitt Gouverneur auf jeder Karte einer Kolonie
(`templates/home/_governor.html.twig`, nicht auf der Heimat). Regeln in [governor.md](governor.md). Die Konsole hat keine Entsprechung.

| Route | Name | Command bzw. Service |
|-------|------|----------------------|
| `GET /crew` | `crew` | liest `GovernorOverviewService::crew()` |
| `POST /crew/governors` | `governor_train` | `StartCrewTrainingCommand` mit `GOVERNOR` |
| `POST /crew/captains` | `captain_train` | `StartCrewTrainingCommand` mit `CAPTAIN` (T-074). Zuweisen und fördern geht nur in der Konsole |
| `POST /planets/{id}/governor` (`governor`) | `governor_assign` | `AssignGovernorCommand` |
| `POST /planets/{id}/governor/recall` | `governor_recall` | `RecallGovernorCommand` |
| `POST /planets/{id}/governor/task` (`resource`, `target`, `per_day`) | `governor_task` | `SetGovernorTaskCommand`, legt an und ändert (T-349) |
| `POST /planets/{id}/governor/task/delete` | `governor_task_delete` | `ClearGovernorTaskCommand` (T-349) |

- Die Karte zeigt, woran er baut, was ihn aufhält und seine letzten 5 Taten mit Uhrzeit.
- Fehlen Akademie oder Platz, ist der Knopf gesperrt und der Grund steht daneben.
- Aufgabe (T-349, `templates/home/_governor_task.html.twig`): Menge je Tag, was heute und gestern ankam, die Gründe, ein Formular zum Anlegen oder Ändern. Ohne zweiten Planeten steht statt des Formulars ein Hinweis.
  Eine Menge, die keine ganze Zahl ist, lehnt der Service ab. Ein unbekannter Rohstoff ergibt 400.
- Fremde und unbekannte IDs ergeben 404, die Heimat eine Fehlermeldung.

## Web: Ziele, neues Spiel und Protokoll (T-207)

- **Ziele:** oben auf `/` das nächste offene Ziel, darunter aufklappbar alle mit Stand (`DemoGoalChecker`, wie in der Konsole).
- **Neues Spiel:** `POST /demo/reset` (`demo_reset`, `DemoController`, Felder `_token`, `confirm`). Nur mit `confirm` =
  `neu` (genau so) wird das Protokoll gesichert und `DemoSession::reset()` aufgerufen, sonst Fehlermeldung ohne Änderung.
  Die Route ist nur für die Umgebungen `demo` und `test` registriert (`env` am Route-Attribut), der Knopf erscheint nur dort.
  Die Anfrage läuft wie jede ändernde unter der Weltsperre, der Hintergrundlauf wartet. `reset()` läuft in einer Transaktion.
- **Protokoll:** `App\Demo\EventListener\LogWebAction` schreibt jede ändernde Web-Anfrage in das [Action-Log](#action-log-t-082d),
  in den Umgebungen `demo` und `test`. `action` ist der Menüname der Konsole (Handelsrouten und Gouverneure haben eigene
  Namen), `params` sind Route- und Formularwerte ohne `_token`. `success` ist falsch bei HTTP-Status ab 400 oder einer neuen
  Fehlermeldung, `error` ist der deutsche Text bzw. `HTTP <Status>`. Eine neue ändernde Route gehört in `LogWebAction::ACTIONS`,
  sonst steht der Routenname im Log. Zeigt eine Seite ihre Ablehnung selbst (Handel, 422), setzt der Controller das
  Request-Attribut `LogWebAction::REFUSAL`. Web-Tests schreiben nach `var/test-log/` (`config/services.yaml`, `when@test`).

## Demo-Buff (T-082b + T-082e)

`DemoSession::applyDemoBuff()` nach jedem Neuanlegen des Spielers:
- Keine Gebäude: HQ, Hub und Eisenmine kommen aus dem Claim ([Startausstattung](player.md#startausstattung))
- Startguthaben, die Startbestände aus dem Claim zählen mit:
  - 900 IRON_ORE, 300 COAL, 200 COPPER_ORE, 200 SILICON, 100 IRON_BAR: reicht für die drei Versorger, das Labor und HQ L2
  - 300 Sauerstoff für den Tank der ersten Schiffe. Wasser und Nahrung kommen aus dem Claim (je 1.950, T-305)
- Es passt je Lagerart schon ins Grundlager ohne HQ (T-257): 3.100 von 5.000 m³ Schüttgut, 150 von 2.000 m³ Lagerhaus,
  Wasser 1.950 von 2.100 m³, Nahrung 2.340 von 2.520 m³, Sauerstoff 90 von 1.000 m³. Die Demo füllt nur auf die
  genannten Werte auf, die 600 Eisenerz aus dem Claim zählen in den 900 mit
- Anteile im Schüttgutlager: der Startwert der Heimat (T-357), Eisenerz 55 % (2.131), Kohle 8 % (344). Das Guthaben liegt
  mit dem Lagerplatz des HQ (T-364) ganz darunter

`DemoSession::ensureDemoGalaxyContent()` garantiert:
- 1 AsteroidField (falls noch keiner) im Heimat-System
- 1 Wormhole-Pair Heimat ↔ random anderes System
- 1 DebrisField (T-021) im Heimat-System

→ Salvage / Travel / Recycling sind sofort testbar ohne Pop-Hunger-Tod.

## Industriekomplex (T-340)

- Web: Bauoption mit Kosten und Sperrgrund (Heimat, fehlender Raumhafen, Minen). Auf einer Industriewelt sind alle Minen mit Grund gesperrt,
  der Raumhafen lässt sich nicht abreißen
- Konsole Bauen: dieselben Gründe hinter 🔒 im Menü. Wählen lässt sich der Eintrag, die Aktion lehnt mit demselben Satz ab

## Raumhafen (T-331)

- Web: Der Raumhafen steht in den Bauoptionen wie andere Gebäude, mit Kosten und Bauzeit. Auf der Heimat ist er gesperrt
  (`SpaceportNotNeededException`, auf Deutsch aus `RefusalText`). Gebäude auf höchster Stufe bekommen keinen Ausbau-Knopf
- Web Entladen: Ohne Raumhafen prüft das Web die Menge mit dem Verlust. Barren, Bauteile und Trümmer werden abgelehnt
  (`SpaceportRequiredException`)
- Konsole Bauen: Auf der Heimat steht der Raumhafen mit ✓ und dem Hinweis, dass die Heimat schon zählt. Gebaut, ohne Ausbau-Hinweis
- Konsole Ausbauen: Gebäude auf höchster Stufe fehlen in der Liste
- Konsole Entladen: Die Auswahl nennt erst die Transporter, dann die Bergungsschiffe (T-396).
- Konsole `Status`, `Galaxie` und `Bergung starten` nennen den Inhalt jedes Felds je Rohstoff (T-396).
- Konsole Entladen: Ohne Raumhafen zeigt die Aktion die Quote (80 %) und je Rohstoff, wie viel ankommt oder dass er nicht geht.
  Die Erfolgsmeldung nennt den Verlust
- Tests: `tests/Controller/BuildingActionTest.php`, `tests/Controller/FleetPageTest.php`, `tests/Demo/Command/RouteConsoleTest.php`

## Sprache und Eingabe (T-343)

Die Konsole ist deutsch und nutzt dieselbe Namensquelle wie das Web: `getLabel()` an den Enums (auch `CrewStatus`, `ProbeType`,
`StationStatus`, `PropulsionType`), `ResearchNode::$name`, `ObjectLabel` (Schiffstyp, Flugabschnitte), `HomeDistance`, `TimeStep`
und `RefusalText`. Enum-Werte und Forschungs-Slugs erscheinen nicht.

- Listen mit internen Schlüsseln (Gebäude, Schiffe, Sonden, Rohstoffe, Lagerart, Forschung, Route, Herkunft, Zeitschritt) zeigen
  Nummern ab 1. Angenommen werden Nummer, Name (`Eisenmine`) oder ganze Zeile (`InteractiveDemoCommand::pick()`).
- Ja/Nein-Fragen: `ja`/`j` oder `yes`/`y`, alles andere ist Nein.

**Abbruch und Auswahl (T-383):** Jede Auswahl außer dem Hauptmenü läuft über `pick()` oder `pickMany()` (Mehrfachauswahl: Begleiter,
Hilfslabore) und zeigt `[0] Zurück`. `0`, `Zurück` und ohne Vorgabe auch die leere Eingabe werfen `SelectionCancelledException`; die
Menüschleife fängt sie, loggt `params.cancelled` und dispatcht nichts. Dasselbe gilt für `askAmount()` (Menge, Sekunden) und `confirm()`
bei `0`; mit Vorgabe nimmt die leere Eingabe die Vorgabe. Prozentfragen (Lagergrenze, Anteile) haben keinen Rückweg, 0 ist dort ein Wert.

- Auswahlen zeigen Nummern ab 1, keine UUID. Planeten heißen `Typ, System #ABCD` (`ObjectLabel::planetChoice()`), auch in Flugrouten.
  Eine eingetippte Kennung wird weiter angenommen, aber nirgends verlangt.
- Auch `Status`, `Galaxie`, Warnungen und Erfolgsmeldungen zeigen keine volle UUID, sondern dieselben Kurzformen (T-391):
  Planet wie oben, Schiffe, Flotten, Sonden, Crew und Orte im Raum als `Name #ABCD` (`ObjectLabel`), Systeme nur mit Namen.
  Der Spieler heißt `Spieler #ABCD`. Das Action-Log behält die IDs.
- Gebäude: `Name Stufe n`, beim Depot mit Lagerart (`Depot Stufe 1 [Schüttgut]`). Gleichen sich zwei Gebäude eines Planeten in Art,
  Stufe und Lagerart, folgt `#ABCD` (`ObjectLabel::building()`, `buildingMarks()`), im Status wie in den Auswahlen
  `Gebäude ausbauen`, `abreißen`, `reparieren` und `Bau abbrechen`.
- `Galaxie` nennt unter jedem freien Planeten eines erkundeten Systems den Bedarf einer Kolonie mit dem Bestand der Heimat (T-384).
- `Gebäude ausbauen`: je Gebäude `Name → Stufe n (Kosten, Bevölkerung, Bauzeit)`, gesperrt mit 🔒 und Grund aus
  `UpgradeBuildingCommandService::findBlocker()`, laufende Aufträge als `Name → Stufe n, im Bau`.
- Die Marke `[über Lagergrenze: …]` steht nur, wenn die Kosten über der Grenze liegen **und** der Bestand sie nicht deckt (T-385).
- Die Symfony-Blockmarken (`[OK]`, `[NOTE]`, `[ERROR]`, `[WARNING]`) bleiben.
- `Log anzeigen` nennt je Eintrag Zeit, Uhr, OK oder Fehler und den Menünamen. Parameter und Meldungen stehen nur in der Datei.
  Das Feld `action` im Log ist der deutsche Menüname, `params` bleiben technisch.
- Test: `tests/Demo/Command/GermanConsoleTest.php` (ein Fall je Menüpunkt, keiner gibt einen Enum-Wert aus). Neuer Menüpunkt: dort eintragen.

## Web: Sternentor (T-279)

Seite `/stargate` (Menüpunkt "Sternentor"): Stufen ansehen, beginnen, pausieren, fortsetzen, siehe [stargate.md](stargate.md#web-und-konsole).

## Menu-Actions

| Action | Backing-Command/Service |
|--------|-------------------------|
| Status | `PlayerStatusService` (Planet, Resources, Belegung je Lagerart, Lagergrenzen der vorhandenen oder eingestellten Rohstoffe, Pop, Arbeitermangel mit Quote und Bedarf ([population.md](population.md#arbeiterquote-t-271)), Buildings, [Versorgungswarnungen](population.md#versorgungswarnung-t-259), diese auch nach `Zeit vorspulen`); Ships, Fleets, POIs liest der Command noch aus den Repositories |
| **Ziele** (T-082c) | `DemoGoalChecker` — 6 Mini-Quests mit ✓/✗ |
| Galaxie | `GalaxyOverviewService`: entdeckte Systeme (T-018), erkundete mit Planeten (T-363), mit Schritten ab der Heimat (T-293) |
| Bau abbrechen | `CancelBuildCommand` |
| Bauauftrag entfernen (T-365) | `RemoveBuildOrderCommand`: wartender Auftrag, voll erstattet, spätere Ausbauten desselben Gebäudes mit ([Bau-Queue](buildings.md#bau-queue-t-365)) |
| Gebäude abreißen | `DemolishBuildingCommand`; fertig beim nächsten Tick nach Ablauf (T-261) |
| Gebäude reparieren (T-361) | `RepairBuildingCommand`: Planet, dann nur beschädigte Gebäude, je mit Zustand und Kosten. Verfall ohne Wartezeit, Kampfschaden nach 24 h |
| Lagergrenzen | `SetStorageLimitCommand`: Planet, Rohstoff, dann 0 bis 100 % (T-257), ohne Schüttgut |
| Schüttgut aufteilen | `SetBulkSharesCommand`: Planet, dann je Schüttgut-Stoff ein Anteil mit laufendem Rest, am Ende die Summe (T-357) |
| Bestand abwerfen | `DiscardStockCommand`: Planet, Rohstoff, Menge, Rückfrage (T-357) |
| Sternentor (T-279) | Stufen mit Menge, Lieferstand, Belohnung und Sperrgrund; `StartStargateStageCommand`, `SetStargatePausedCommand` |
| Captain ausbilden / zuweisen / fördern | Crew-Commands |
| Herkunft wählen | `SetPlayerBackgroundCommand` |
| Gebäude bauen | `BuildBuildingCommand` mit Cost-Preview im Label; locked Buildings mit 🔒 + Forschungs-Reason (T-170). Beim Depot folgt die Frage nach der Lagerart (T-257) |
| Gebäude ausbauen | `UpgradeBuildingCommand`, beim Depot mit Frage nach der Lagerart (T-257) |
| Schiff bauen | `BuildShipCommand` mit Shipyard-Pre-Check, dazu Fregatte Mk I (T-074) |
| Sonde bauen | `BuildProbeCommand` mit Probe-Lab-Pre-Check, nur Systemsonde (T-363) |
| Sonde losschicken | `LaunchProbeCommand`: Sonde und entdecktes, nicht erkundetes System, Ankunft nach 600 s je Schritt ([probes.md](probes.md#losschicken-launchprobecommandservice-t-363)) |
| Flotte bilden / Flug starten / Flotte auflösen | `Create/Move/DisbandFleetCommand`. Status zeigt je Schiff, auch unterwegs, Inhalt und Größe des Tanks (`Tank 62 von 120`). Move fragt, ob der Tank ganz gefüllt werden soll (Vorgabe nein, T-306). Liegt das Ziel außer Reichweite, zeigt Move vor dem Start Stopps, Dauer und Verbrauch (`MoveFleetCommandService::preview()`, samt Anteil aus der Fracht der Transporter, T-328) und fragt, ob der Flug über die Stopps starten soll (T-307). Gibt es mehrere Routen (T-332), fragt Move nach der Route mit Stopps und Mengen je Stopp, Vorgabe die schnellste. Status zeigt die laufende Etappe bzw. den Grund des Wartens. Ziele sind auch die Ränder ("Rand von …"), Move listet vor dem Start alle Abschnitte mit Dauer und Verbrauch (T-333) |
| Flug abbrechen (T-307) | `AbortFlightCommand`: listet Flotten mit Route sowie am oder auf dem Weg zum oder vom Rand (T-333), Ziel je Eintrag. Ohne solche Flotte Hinweis auf Kolonieflug abbrechen. Ergebnis: Flotte bleibt am Start, oder erreicht den nächsten eigenen Planeten. Siehe [Zwischenstopps](fleets.md#abbruch-t-307) |
| Fracht laden / entladen | `Load/UnloadCargoCommand` |
| Fracht abwerfen (T-350) | `JettisonCargoCommand`, auch für Schiffe im Flug; zeigt je Rohstoff die Höchstmenge und fragt nach |
| Bergung starten / beenden | `Start/StopSalvageCommand` (polymorph: Asteroid + Debris). Nach dem Stoff fragt „Grenze“: Ohne Grenze (Vorgabe), Menge oder Dauer in Stunden Spielzeit (T-405). Vorschau zeigt Höchstbelegung, freien Platz und Warnung |
| Pendelbergung starten / beenden | `Start/StopShuttleCommand` (T-397): Schiff, Feld aus allen erkundeten Systemen, Zielplanet. `Status` zeigt am Schiff Auftrag und Wartegrund |
| Piratennest angreifen | `AttackNestCommand` ([Piratennester](#piratennester-t-074)) |
| Planet kolonisieren | `ColonizePlanetCommand`; die Zielauswahl zeigt je Planet Flugzeit, Verbrauch und Ablehnungsgrund (T-294, T-295). Liegen Transporter am Planeten des Kolonieschiffs, fragt sie vorher nach Begleitern (Mehrfachauswahl, Vorgabe keine; T-328). `Status` zeigt die Antriebe |
| Kolonieflug abbrechen | `AbortColonyFlightCommand` (T-294) |
| **Zeit vorspulen** | Auswahl +15 min / +1 h / +4 h / +1 Tag / Sekunden eingeben → `TimeAdvanceService::advance()` (siehe [tick.md](tick.md)): ein Tick je 15 Minuten, höchstens 7 Tage auf einmal. Die Ausgabe nennt `Ticks: N` |
| **Log anzeigen** (T-082d) | Zeigt Pfad + letzte 20 Action-Log-Einträge auf stdout |
| **Forschung** (T-025) | Cost+Duration-Preview je Node; ein laufendes Research mit ETA; bei Abschluss Level++ |
| Forschung vormerken / Vormerkung entfernen | `QueueResearchCommand`, `RemoveQueuedResearchCommand` ([Warteschlange](research.md#warteschlange-t-303)); Status und `Zeit vorspulen` nennen, worauf der erste Eintrag wartet |
| Demo zurücksetzen | Drop+Recreate Schema + Re-Seed (+ Log-Backup `.bak`) |

Ruinen (T-361) zeigt die Galaxie als `frei, Ruine mit N Gebäuden` (`ObjectLabel::free()`). Der Status trägt `[Zustand N %]` bei Gebäuden unter 100 %. Zeit vorspulen lässt Ruinen verfallen. Spielstände von vor T-361 werden beim ersten Laden umgestellt ([persistence.md](persistence.md#migrations)).

## Fehler in einer Aktion (T-242)

Wirft eine Menü-Aktion, zeigt die Konsole `Fehler: <Text>` (bei Domain-Exceptions der deutsche Text aus `RefusalText`), verwirft alle nicht gespeicherten
Änderungen und läuft weiter. Verworfen wird mit `EntityManager::clear()`; ist der EntityManager nach
einem Rollback (`wrapInTransaction`, z. B. im Tick) geschlossen, mit `ManagerRegistry::resetManager()`.
Wer im Command ein Entity über die Aktion hinaus hält, muss es danach neu laden. Das gilt auch ohne Fehler: vor jedem
Menüpunkt und vor jedem Command verwirft die Konsole alles Geladene, weil der Hintergrundlauf ticken kann (T-044,
[Gleichzeitige Prozesse](tick.md#gleichzeitige-prozesse)).

Bereits Gespeichertes bleibt: frühere `flush()`-Aufrufe derselben Aktion und der Uhr-Offset der
`StoredClock` (sofort per DBAL geschrieben, auch wenn der folgende Tick scheitert).

Fachliche Ablehnungen (`DomainException` und Klassen unter `App\…\Exception\`) zeigt die Konsole auf Deutsch aus
`RefusalText`, ebenso Warnungen wie Bau- und Forschungssperren (T-280). Bei Domain-Exceptions steht die englische Meldung nur im
Feld `error` des Action-Logs und in den Logs. Alles andere gilt als unerwartet: Es zeigt die englische Meldung und zusätzlich
`<Klasse> in <Datei>:<Zeile>`, auch im Feld `error` des Action-Logs.

## Demo-Goals (T-082c)

6 fixe Mini-Quests, stateless on-demand check:

1. Hauptquartier auf Stufe 2 ausbauen
2. Alle 3 Grundminen (Eisen, Kohle, Kupfer) auf einem Planeten
3. Recycling-Anlage bauen
4. 50+ Trümmer sammeln (Planeten und Frachträume)
5. 2. Planet kolonisieren
6. Erste Forschung abschließen (T-025)

Stateless Re-Compute aus Player-State, kein DB-Schema. Live-Progress in Hint
("Hauptquartier: Stufe 1/2", "Trümmer gesamt: 35/50").

## Action-Log (T-082d)

`DemoActionLogger` schreibt **jede** Menü-Aktion als 1 JSONL-Line in
`var/demo-log.jsonl` (gitignored). Format:

```json
{
  "ts": "2026-06-19T15:25:30.320362+00:00",
  "action": "Gebäude bauen",
  "params": { "advance_seconds": 900, "fleets_arrived": 0, ... },
  "success": true,
  "error": null,
  "snapshot": { "clock_now": "...", "player_id": "...", "planets": [...], "ships": [...], "fleets": [...], "discovered_system_ids": [...] }
}
```

**Vollständiger Snapshot** (T-082d Decision): alle IDs + Wallclock-Timestamps
(`finished_at`, `arrived_at`, `salvage_last_tick`). Ermöglicht KI-Tuning von
Cost-/Duration-/Speed-Werten gegen echte Sessions.

`StateSnapshotter` baut den Snapshot aus Player-State + Repos. Read-only-Actions
(Status/Ziele/Galaxie/Log anzeigen) werden **bewusst auch geloggt** — zeigen das
Decision-Verhalten des Players.

**Reset-Verhalten:** `--reset` benennt vorhandenes Log um nach
`var/demo-log-{Ymd-His}.jsonl.bak` damit die Vorgeschichte erhalten bleibt.

**Kein Auto-Rotate** (T-082d Decision) — Demo bleibt überschaubar groß; bei
Bedarf manuell wegwerfen.

**Export-Aktion** im Menü: zeigt den Pfad + letzte 20 Einträge kompakt (ohne Parameter und Meldungen). Vollen
Inhalt bei Bedarf via `cat var/demo-log.jsonl` oder direkt an die KI-Tuning-
Session geben.

## Time-Travel

`StoredClock::advanceSeconds(int)` erhöht den gespeicherten Offset, 0 und negative
Werte werden abgelehnt. Vor jedem Menüpunkt verbucht die Konsole fällige Bauabschlüsse (T-313) und zeigt verfallene Rohstoffe als Warnung. Die Aktion `Zeit vorspulen` ruft `TimeAdvanceService::advance()` auf, das Clock, Tick-Engine und
globale Tick-Services in einem Schritt ausführt.

## Files

- `bin/demo` (T-044: Web-Demo mit Hintergrundlauf)
- `src/Demo/Command/InteractiveDemoCommand.php` (zentraler Command, Choice-Loop, nur Menü und Ausgabe)
- `src/Demo/Service/DemoSession.php` (T-198: Demo-Spieler, Reset, Demo-Buff, Galaxy-Content, Bauabschluss beim Laden)
- `src/Tick/Service/ConstructionCompletionService.php` (T-313: fällige Bauabschlüsse ohne Tick)
- `src/Demo/Exception/OutdatedSaveException.php` (T-250)
- `src/Controller/HomeController.php` (T-034: Startseite `/`, nutzt `DemoSession`)
- `src/Controller/{BuildingController,TimeController}.php` (T-200, T-201: Web-Aktionen)
- `src/Controller/ResearchController.php` (T-314: Forschungsseite), `src/GameState/Service/ResearchOptionService.php` (Forschung für die Seite)
- `src/Controller/FleetController.php` (T-315: Seite Schiffe und Flotten), `templates/fleet/` (Seite und Partials)
- `src/Controller/GalaxyController.php` (T-316: Seite Galaxie, Kolonisieren, Kolonieflug abbrechen), `templates/galaxy/` (Seite und Partials)
- `src/Controller/{TradeController,RouteGoodsInput}.php`, `src/GameState/Service/TradeOverviewService.php`, `templates/trade/` (T-341: Seite Handel)
- `src/Controller/StargateController.php`, `templates/stargate/` (T-279: Seite Sternentor)
- `templates/home/index.html.twig`, `templates/base.html.twig` (Layout), `templates/_nav.html.twig` (Navigation)
- `src/Tick/Service/TimeAdvanceService.php` (T-198: Zeit vorspulen, einziger Einstieg für Konsole und Web)
- `src/GameState/Service/PlayerStatusService.php` (T-198: Status-Daten als View-Objekte)
- `src/Demo/Service/DemoGoalChecker.php` (T-082c)
- `src/Controller/DemoController.php`, `src/Demo/EventListener/LogWebAction.php` (T-207)
- `src/GameState/Service/SalvageOverviewService.php` (T-204: Felder und Bergungsstand für Flotten- und Galaxieseite)
- `src/Demo/Service/DemoActionLogger.php` (T-082d, JSONL-Append, Backup-on-Reset)
- `src/Demo/Service/StateSnapshotter.php` (T-082d, vollständiger Player-Snapshot)
- `src/Demo/ValueObject/DemoGoal.php` (readonly DTO)
- `.env.demo` (`DATABASE_URL=sqlite:///var/demo.db`)
- `config/bundles.php` (DoctrineFixturesBundle für demo aktiviert)
- `src/Common/Service/StoredClock.php` (T-199: Uhr mit gespeichertem Offset)

## Cross-Domain

Demo-CLI ist reiner User der Domain-Commands — keine eigene Game-Logic.
Die Ausnahmen liegen in `DemoSession`: `applyDemoBuff` + `ensureDemoGalaxyContent`
mutieren Galaxy direkt um Demo-Tauglichkeit zu garantieren (würde im Web-Layer
Test/Fixture-Domäne sein). Zeit vorspulen (`TimeAdvanceService`) und Status
(`PlayerStatusService`) liegen in den Domänen-Services, nicht im Command, damit
Konsole und Web denselben Code nutzen.

## Nicht in der Demo

Kampf gegen Flotten und Planeten, Trade-Routes, Gebäude-Reparatur, Captain-Skills, Captain abziehen. Diese Mechaniken laufen nur in Tests.
