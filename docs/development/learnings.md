---
title: "Delivery-Learnings"
date: 2026-12-24
description: "Probleme und Aha-Momente aus der Lieferung, Grundlage für Modellwahl und Dev-Hinweise in /ticket"
---

# Delivery-Learnings

Von `learn.py` gepflegt, vom PO beim Refinement gelesen (`learn.py summary`). Nicht von Hand sortieren: neue Zeilen kommen unten an.

## Log

| Date | Ticket | Model | By | Kind | Area | Note |
|------|--------|-------|----|------|------|------|
| 2026-12-24 | 198 | opus | dev | pitfall | Demo | TimeAdvanceService nutzt AdjustableClock konkret; in dev/prod ist ClockInterface eine andere Instanz (SystemClock): Ticket 199 muss das lösen. |
| 2026-12-24 | 198 | opus | dev | gap | Demo | Build/Upgrade/CancelBuild-Commands tragen keine Spieler-ID: Ticket 200 braucht sie für die Besitzprüfung. |
| 2026-12-24 | 198 | opus | dev | pitfall | Demo | DemoSession::schemaExists() wertet jeden Fehler als 'kein Schema': veraltete demo.db kann --reset scheitern lassen. |
| 2026-12-24 | 198 | opus | dev | aha | Demo | Konsolen-Refactoring beweisen: Kopie ohne var/, gemeinsame demo.db, Menüeingaben per stdin, Zeitstempel normalisieren, diff. |
| 2026-12-24 | 198 | opus | dev | fit | Demo | right: Reset-Schutz und Uhr brauchten Urteil |
| 2026-12-24 | 198 | opus | tester | aha | Demo | InteractiveDemoCommand in-process testen: per Reflection aus dem Test-Container bauen, kernelEnv/projectDir/logger ersetzen, CommandTester::setInputs. |
| 2026-12-24 | 198 | opus | tester | pitfall | Demo | Bevölkerungs-Cap des Startplaneten ist 225 (Basis 100 + HQ 25 + HUB 100). |
| 2026-12-24 | 198 | opus | tester | fit | Demo | right: kleine Services, Konsolentest |
| 2026-12-24 | 198 | opus | qa | fit | Demo | right: Extraktion |
| 2026-12-24 | 034 | sonnet | dev | pitfall | User | DemoSession::reset() wirft außerhalb demo/test; compose setzt APP_ENV=dev: Web-Demo nur mit -e APP_ENV=demo. |
| 2026-12-24 | 034 | sonnet | dev | pitfall | User | WebTestCase mit SQLite im Speicher verliert die DB beim Kernel-Reboot: $client->disableReboot(). |
| 2026-12-24 | 034 | sonnet | dev | fit | User | right: kleines Gerüst |
| 2026-12-24 | 034 | sonnet | tester | aha | User | Web/Konsole prüfen ohne var/demo.db anzufassen: -v <scratch>:/var/www/html/var beim docker compose run. |
| 2026-12-24 | 034 | sonnet | tester | fit | User | right: ein Controller |
| 2026-12-24 | 034 | sonnet | qa | fit | User | right: Controller und Vorlagen |
| 2026-12-24 | 199 | sonnet | dev | pitfall | Tick | Gespeicherter Offset macht Fehlsprünge dauerhaft: Vorspulen ist bis Jahr 9000 begrenzt. now() einmal je Rechnung holen. |
| 2026-12-24 | 199 | sonnet | dev | aha | Tick | Neue Tabelle für alte Demo-Spielstände: DemoSession::addMissingWorldClock() (SchemaTool mit einer Entity), kein Reset. |
| 2026-12-24 | 199 | sonnet | dev | fit | Tick | right: Verdrahtung und alte Spielstände |
| 2026-12-24 | 199 | sonnet | tester | aha | Tick | Private Aliase je Umgebung prüfen: tests/Common/ClockWiringTest.php (anonymer Kernel + CompilerPass). |
| 2026-12-24 | 199 | sonnet | tester | fit | Tick | right: eine Klasse plus Verdrahtung |
| 2026-12-24 | 199 | sonnet | qa | pitfall | Tick | 034 und 199 überschnitten sich in reference/demo.md: nach Uhr-Änderungen die Referenz nach 'Uhr' durchsuchen. |
| 2026-12-24 | 199 | sonnet | qa | fit | Tick | right: nur eine Doku-Zeile offen |
| 2026-12-24 | 250 | sonnet | dev | pitfall | - | --reset darf nicht zuerst findPlayer() aufrufen, sonst ist ein veralteter Spielstand nie zu verwerfen. |
| 2026-12-24 | 250 | sonnet | dev | fit | - | right: ein Service |
| 2026-12-24 | 223 | sonnet | dev | gap | Tick | PlayerStartUpScenario verdrahtet eigene Prozessorliste (ohne Renewables, ShipSupply, Recycling). |
| 2026-12-24 | 223 | sonnet | dev | fit | Tick | easy: sieben Attribute |
| 2026-12-24 | 250 | sonnet | tester | fit | - | right: Fixtures wählen |
| 2026-12-24 | 223 | sonnet | tester | aha | Tick | Randomizer im Test-Container vor dem ersten TickEngine-get ersetzen macht Recycling deterministisch; Planet::getResource() wirft ohne Zeile, Ausgaberohstoffe mit 0 anlegen. |
| 2026-12-24 | 223 | sonnet | tester | fit | Tick | easy: drei Engine-Szenarien |
| 2026-12-24 | 223 | sonnet | qa | fit | Tick | easy: Attribute und Tests |
| 2026-12-24 | 250 | sonnet | qa | pitfall | - | reset() entscheidet selbst, ob es droppt: automatischer Aufbau darf nur createSchema aufrufen, nie reset(). |
| 2026-12-24 | 250 | sonnet | qa | fit | - | right: Drop-Pfade |
| 2026-12-24 | 231 | sonnet | dev | aha | Planet | total > cap ist jetzt ein gültiger Zustand: cap - total immer mit max(0, …). |
| 2026-12-24 | 231 | sonnet | dev | pitfall | Planet | UnloadCargoCommandService entlädt alle Personen, auch wenn grow() nur einen Teil nimmt: sie gehen verloren. |
| 2026-12-24 | 231 | sonnet | dev | fit | Planet | right: grow neben setCap |
| 2026-12-24 | 222 | sonnet | dev | pitfall | Player | Forschung war ohne Demo-Buff unerreichbar (T-251); ResourceProductionProcessor braucht zu jedem Vorkommen eine Bestandszeile. |
| 2026-12-24 | 231 | sonnet | tester | pitfall | Planet | Terran-Planeten haben +0,2 Wachstumsbonus; Mangel-Fixtures so wählen, dass die Überlebenden über dem Cap bleiben. |
| 2026-12-24 | 231 | sonnet | tester | fit | Planet | right: eine Testdatei |
| 2026-12-24 | 231 | sonnet | qa | fit | Planet | right: Verbraucher prüfen |
| 2026-12-24 | 222 | sonnet | tester | pitfall | Player | HUB ist nicht unique: ein zweiter Start-HUB fällt nur durch eine Anzahl-Prüfung auf. |
| 2026-12-24 | 222 | sonnet | tester | fit | Player | right: trennscharfe Fixtures |
| 2026-12-24 | 251 | sonnet | dev | pitfall | - | BuildingCostConfig skaliert eine Basis für alle Stufen: L1 ändern ändert jeden Ausbau ($upgradeCosts); Reparatur folgt L1. |
| 2026-12-24 | 251 | sonnet | dev | fit | - | right: Ausbaukosten getrennt |
| 2026-12-24 | 222 | sonnet | qa | pitfall | Player | Zahlen für die Doku per Tick-Schleife messen: der Startvorrat reicht 12 Ticks, nicht 20, weil das Wachstum den Verbrauch erhöht. |
| 2026-12-24 | 222 | sonnet | qa | fit | Player | right: Sackgassen per Simulation |
| 2026-12-24 | 251 | sonnet | tester | pitfall | - | Die Bauschlange (3 Plätze) wird vor den Rohstoffen geprüft: vor einer Ablehnung wegen Rohstoffen erst ticken. |
| 2026-12-24 | 251 | sonnet | tester | fit | - | right: Queue, Forschungs- und Reparaturkosten |
| 2026-12-24 | 251 | sonnet | qa | fit | - | right: Upgrade, Erstattung, Reparatur |
| 2026-12-24 | 252 | sonnet | dev | pitfall | - | Vor Ready die ganze Kostenkette gegen die Vorkommen rechnen: für Labor 2 reichten auch Eisen und Kohle nicht. |
| 2026-12-24 | 252 | sonnet | dev | gap | - | Sackgassen: volles Lager verdrängt Wasser/Nahrung, Ausbau des einzigen Versorgers tötet, kein Abriss, Expansion vom Start unmöglich (219). |
| 2026-12-24 | 252 | sonnet | dev | fit | - | hard: Balancing und Sackgassen über Tick, Lager, Bevölkerung |
| 2026-12-24 | 252 | sonnet | po | pitfall | - | Mergekonflikt zwischen parallelen Tickets in StartPlanetPlayableTest: doppelte Helfer und addResource auf nun vorhandene Zeilen. |
| 2026-12-24 | 252 | sonnet | tester | pitfall | - | Das Demo-Guthaben füllt das Lager, ein Tick fördert dann nichts: Bestände vor Produktionsprüfungen senken. |
| 2026-12-24 | 252 | sonnet | tester | fit | - | easy: Kettentests lagen vor |
| 2026-12-24 | 252 | sonnet | qa | fit | - | hard: Balancing über Tick, Lager, Bevölkerung |
| 2026-12-24 | 232 | sonnet | dev | pitfall | Building | Tests, die Ausbauten verketten, müssen dazwischen die Uhr vorstellen (PopulationAboveCapTest verließ sich auf Ausbau im Bau). |
| 2026-12-24 | 232 | sonnet | dev | fit | Building | easy: ein Guard und eine Exception |
| 2026-12-24 | 232 | sonnet | tester | pitfall | Building | Echter Startplanet hat nur 300 Eisen: verkettete Bauten vorher auffüllen, sonst greift die falsche Ablehnung. |
| 2026-12-24 | 232 | sonnet | tester | fit | Building | easy: ein Guard, vorhandene Muster |
| 2026-12-24 | 232 | sonnet | qa | fit | Building | easy: ein Guard |
| 2026-12-24 | 232 | sonnet | qa | pitfall | Building | RepairBuildingCommandService ruft BuildingNotFoundException mit falschen Argumenten; Ausbau stellt HP voll her und Abbruch kappt nicht. |
| 2026-12-24 | 236 | sonnet | dev | pitfall | Building | Building::isReady(null) wertet jedes Gebäude mit finishedAt als unfertig: Wirkungsberechnungen brauchen die Spielzeit. |
| 2026-12-24 | 236 | sonnet | dev | aha | Building | Building::getEffectiveLevel($now) für Ticket 214 (Produktion und Strom) wiederverwenden. |
| 2026-12-24 | 236 | sonnet | dev | fit | Building | right: Ausbau-Fall und 231-Tests |
| 2026-12-24 | 236 | sonnet | tester | pitfall | Building | TradeRouteProcessor::runTick fängt jedes Throwable und pausiert die Route: kaputte Fixtures zeigen sich nur als falsche Mengen. |
| 2026-12-24 | 236 | sonnet | tester | fit | Building | right: Wirkungen über Planet, Player, Handel |
| 2026-12-24 | 236 | sonnet | qa | pitfall | Building | getEffectiveLevel(null) liefert still level - 1: jeder neue Aufrufer braucht einen Test mit fertigem Gebäude. |
| 2026-12-24 | 236 | sonnet | qa | fit | Building | right: alle Aufrufer prüfen |
| 2026-12-24 | 213 | opus | dev | pitfall | Resource | Neue gemappte Spalten machen alte Demo-Spielstände ungültig: Eintrag wie ADDED_SHIP_COLUMNS plus Backfill in DemoSession. |
| 2026-12-24 | 213 | opus | dev | pitfall | Resource | Hunger tötet auch gebundene Bevölkerung: Freigaben immer über StockLedger::releasePopulation(), das kappt. |
| 2026-12-24 | 213 | opus | dev | fit | Resource | right: 20 Aufrufstellen und Schema-Änderung |
| 2026-12-24 | 213 | opus | tester | pitfall | Resource | Demo-Guthaben liegt weit über dem Lagerlimit: vor Lagerplatz-Tests erst verbrauchen. |
| 2026-12-24 | 213 | opus | tester | fit | Resource | right: Flotten und Lager aufbauen |
| 2026-12-24 | 213 | opus | dev | pitfall | Resource | Planet::getStorageVolumeFree(null) ignoriert Gebäude mit Fertigstellungszeit: in Tests die Spielzeit übergeben. |
| 2026-12-24 | 213 | opus | po | gap | Resource | Die Regel 'Lager voll' unterschied nicht zwischen Förderung und Gutschrift: vor Ready klären, was mit endlichen Vorkommen passiert. |
| 2026-12-24 | 213 | opus | qa | pitfall | Resource | Vorratsdauer nie durch Division angeben: Wachstum erhöht Verbrauch und belegt Lager (10 m³ je Person); mit TimeAdvanceService simulieren. |
| 2026-12-24 | 213 | opus | qa | fit | Resource | right: viele Aufrufstellen, Schema, Bevölkerungsregeln |
| 2026-12-24 | 257 | opus | dev | pitfall | - | Getrennte Arten schützen nur die Versorgung: im Schüttgut blockiert das erste Erz die späteren; Lagerregeln immer gegen die großen Vorkommen (255) prüfen. |
| 2026-12-24 | 257 | opus | dev | fit | - | right: Konflikt erst in der Simulation sichtbar |
| 2026-12-24 | 257 | opus | dev | pitfall | - | Tests, die eine gemeinsame Lagerart mit einem Rohstoff füllen, stoppen bei 25 %: Grenze im Test auf 100 setzen. |
| 2026-12-24 | 257 | opus | tester | pitfall | - | Planet-Methoden ohne $now überspringen Gebäude mit finishedAt: Tests auf geclaimten Planeten brauchen die Spielzeit. |
| 2026-12-24 | 257 | opus | tester | fit | - | right: trennscharfe Fixtures |
| 2026-12-24 | 257 | opus | qa | pitfall | - | 25 % je Rohstoff trägt nur vier Rohstoffe je Lagerart; bei mehr Vorkommen (262) bekommen spätere Minen keinen Platz. |
| 2026-12-24 | 257 | opus | qa | fit | - | right: Zusammenspiel mit großen Vorkommen |
| 2026-12-24 | 255 | sonnet | po | aha | - | Blockiertes Ticket: Stand als wip-Commit sichern und nach dem Blocker per cherry-pick auf main setzen. |
| 2026-12-24 | 255 | sonnet | tester | pitfall | - | DemoSession legt den Demo-Asteroiden nur an, wenn keiner gewürfelt wurde: Suche über den Namen ist flaky. |
| 2026-12-24 | 255 | sonnet | tester | fit | - | right: Verteilungstests |
| 2026-12-24 | 255 | sonnet | qa | pitfall | - | Nach cherry-pick über einen Blocker hinweg die geänderten Doku-Absätze gegen den neuen Stand lesen. |
| 2026-12-24 | 255 | sonnet | qa | fit | - | right: Werte, Doku, Verteilungstests |
| 2026-12-24 | 262 | sonnet | dev | pitfall | - | ShipSupplyProcessor entfernt ein fertiges Schiff im ersten Tick, wenn Nahrung 0 ist; der Test sieht nur 'Ship not found'. |
| 2026-12-24 | 262 | sonnet | dev | gap | - | Kolonisieren legt den Tick lahm (227): in der Kettenprüfung nach dem Ziel immer noch einen Tick laufen lassen. |
| 2026-12-24 | 262 | sonnet | dev | fit | - | hard: Bevölkerung, Nahrung, Bauplätze, Schiffsversorgung |
| 2026-12-24 | 262 | sonnet | tester | fit | - | right: gezielte Tests |
| 2026-12-24 | 262 | sonnet | tester | gap | - | Werft braucht mehr Eisen als die 16-%-Grenze: Spieler muss die Grenze anheben, das Wiki muss es sagen. |
| 2026-12-24 | 262 | sonnet | qa | fit | - | hard: Kette Start bis Kolonie |
| 2026-12-24 | 227 | sonnet | dev | pitfall | Planet | ColonizePlanetCommand braucht jetzt Wasser und Nahrung am Heimatplaneten; Tests entsprechend bestücken. |
| 2026-12-24 | 227 | sonnet | dev | fit | Planet | right: Herkunft der Vorräte zu entscheiden |
| 2026-12-24 | 227 | sonnet | tester | pitfall | Planet | StockLedger::credit schneidet am Lagerlimit ab (Nahrung 1666 ohne Depot): Rückgabewert in Fixtures prüfen. Verbrauch mit Faktor 1.5 rundet durch Float auf 16 statt 15. |
| 2026-12-24 | 227 | sonnet | tester | fit | Planet | right: Grenzfälle |
| 2026-12-24 | 227 | sonnet | qa | gap | Planet | Beim Schließen eines Bugs die Referenz nach dem Symptom durchsuchen ('Bekannte Lücke'). transfer() lässt Überlauf beim Ziel verfallen. |
| 2026-12-24 | 227 | sonnet | qa | fit | Planet | right: enger Fix |
| 2026-12-24 | 214 | sonnet | dev | pitfall | Building | BuildingType::getPowerProduction(0) liefert beim HUB 50: Stufe 0 in Summen überspringen. getBuildings()->first() ist der HUB. |
| 2026-12-24 | 214 | sonnet | dev | pitfall | Building | Die Expansions-Kettenprüfung lebte davon, dass Hungertote gebundene Arbeiter freigaben; 'Ship not found' heißt Schiff verhungert. |
| 2026-12-24 | 214 | sonnet | dev | fit | Building | right: mechanisch, Kettenprüfung neu |
| 2026-12-24 | 214 | sonnet | tester | fit | Building | right: Datenprovider über Phasen |
| 2026-12-24 | 214 | sonnet | qa | aha | Building | Ändert sich Verhalten von 'fertig' auf 'wirksam', auch Meldungstexte nach 'fertig' durchsuchen; Absätze nach Doku-Edits lesen. |
| 2026-12-24 | 214 | sonnet | qa | fit | Building | right: mechanisch |
| 2026-12-24 | 264 | sonnet | po | gap | - | Versorger-Raten stehen in RenewableProductionConfig; die WATER/FOOD-Werte in ResourceProductionConfig sind tot. Vor Balance-Tickets den wirksamen Wert messen. |
| 2026-12-24 | 264 | sonnet | dev | fit | - | right: klein, Wert war zu klären |
| 2026-12-24 | 264 | sonnet | tester | aha | - | Bevölkerung schwankt um das Versorgungslimit: Mittelwert über ~100 Ticks prüfen, nicht einen Tick. |
| 2026-12-24 | 264 | sonnet | tester | fit | - | right: Kapazität simuliert |
| 2026-12-24 | 264 | sonnet | qa | fit | - | right: ein Wert |
| 2026-12-24 | 265 | sonnet | dev | fit | - | right: eine Formel |
| 2026-12-24 | 265 | sonnet | tester | fit | - | easy: eine Formel |
| 2026-12-24 | 265 | sonnet | qa | fit | - | right: eine Formel |
| 2026-12-24 | 266 | sonnet | dev | pitfall | - | Höhere Start-Stufe erhöht auch Lagerkapazität und Stromverbrauch; rund ein Dutzend Tests haben die Werte fest. |
| 2026-12-24 | 266 | sonnet | dev | fit | - | right: eine Zeile plus Folgen |
| 2026-12-24 | 266 | sonnet | tester | fit | - | right: drei Tests |
| 2026-12-24 | 266 | sonnet | qa | fit | - | right: eine Zeile |
| 2026-12-24 | 259 | sonnet | dev | aha | - | getOutputPerTick() und getDemandPerTick() sind die gemeinsame Quelle für Versorgungs-Prüfungen. |
| 2026-12-24 | 259 | sonnet | dev | fit | - | right: lesende Prognose |
| 2026-12-24 | 259 | sonnet | tester | fit | - | right: Rundung und Stufen beachten |
| 2026-12-24 | 259 | sonnet | qa | gap | - | Prognose-gegen-Tick-Tests brauchen auch einen Fall an der Lagergrenze. |
| 2026-12-24 | 259 | sonnet | qa | fit | - | right: lesende Prognose |
| 2026-12-24 | 260 | sonnet | dev | pitfall | - | Neue planets-Spalte: nullable, Migration, DemoSession::ADDED_PLANET_COLUMNS und der Alt-Spielstand-Test. |
| 2026-12-24 | 260 | sonnet | dev | fit | - | right: Widerspruch im Ticket |
| 2026-12-24 | 260 | sonnet | tester | fit | - | right: Kanten bei Bau und Förderung |
| 2026-12-24 | 260 | sonnet | qa | fit | - | right: Prozessor und Spalte |
| 2026-12-24 | 261 | sonnet | dev | pitfall | - | Start-Gebäude sind gratis: Erstattungen über bezahlte Stufen, nie über level. |
| 2026-12-24 | 261 | sonnet | dev | fit | - | right: Sparmodus |
| 2026-12-24 | 261 | sonnet | qa | pitfall | - | 'Unbezahlt = NULL' entscheidet auch über die Freigabe gebundener Bevölkerung; alte Spielstände brauchen dafür eine eigene Regel. |
| 2026-12-24 | 261 | sonnet | qa | fit | - | right: mechanisch |
| 2026-12-24 | 263 | sonnet | dev | pitfall | - | Konsolentests mit vollem Auswahltext brechen, wenn das Label einen Zusatz bekommt (Endlosschleife bis Speicherende): Index wählen. |
| 2026-12-24 | 263 | sonnet | dev | fit | - | right: Sparmodus |
| 2026-12-24 | 263 | sonnet | qa | fit | - | right: Konsole und kleiner Dienst |
| 2026-12-24 | 242 | sonnet | dev | pitfall | Demo | clear() reicht nicht: ein Rollback in wrapInTransaction schließt den EntityManager, dann resetManager(). |
| 2026-12-24 | 242 | sonnet | dev | fit | Demo | right: Sparmodus |
| 2026-12-24 | 242 | sonnet | qa | fit | Demo | right: kleiner Fix |
| 2026-12-24 | 035 | sonnet | dev | pitfall | User | php -S braucht public/index.php als Router, sonst 404 für /assets; Tailwind scannt nur templates/ und assets/controllers/. |
| 2026-12-24 | 035 | sonnet | dev | fit | User | right: Sparmodus |
| 2026-12-24 | 035 | sonnet | qa | fit | User | right: Standard-Stack |
| 2026-12-24 | 045 | sonnet | dev | pitfall | UI | Keine eigene Testmethode status(): kollidiert mit TestCase::status() und bricht paratest ab. |
| 2026-12-24 | 045 | sonnet | dev | fit | UI | right: Anzeige |
| 2026-12-24 | 045 | sonnet | po | aha | UI | 360-px-Prüfung per Windows-Chrome headless mit iframe-Rahmen. Warnungen auf der Planetenkarte wiederholen die lange Planeten-ID. |
| 2026-12-24 | 045 | sonnet | qa | fit | UI | right: Anzeige |
| 2026-12-24 | 200 | sonnet | dev | pitfall | Building | Ohne SecurityBundle: AccessDeniedHttpException direkt werfen; Formulare nutzen CsrfTokens, symfony/security-csrf ist per Advisory gesperrt. |
| 2026-12-24 | 200 | sonnet | dev | fit | Building | right: CSRF und Vorschau zusätzlich |
| 2026-12-24 | 200 | sonnet | qa | aha | Building | findBlocker() teilt die assert-Prüfungen mit der Ausführung; CsrfTokens und ownPlanet() sind die Vorlage für weitere Web-Aktionen. |
| 2026-12-24 | 200 | sonnet | qa | fit | Building | right: Sicherheit sauber |
| 2026-12-24 | 201 | sonnet | dev | fit | Tick | right: dünner Controller |
| 2026-12-24 | 201 | sonnet | qa | fit | Tick | right: dünner Controller |
| 2026-12-24 | 209 | opus | dev | pitfall | Tick | Tick-Dienste nie selbst die Uhr lesen lassen; Tickzeit ist Sekundenende (.999999), da die DB keine Mikrosekunden hält. |
| 2026-12-24 | 209 | opus | dev | pitfall | Tick | Nach langem advance() hungern geparkte Testschiffe: nur bis arrivedAt vorspulen. |
| 2026-12-24 | 209 | opus | dev | fit | Tick | right: opus angemessen |
| 2026-12-24 | 209 | opus | qa | pitfall | Tick | Sortieren nach Zufalls-UUID ist je Spielstand fest, je Testlauf zufällig: planetenübergreifende Effekte wackeln; ein grüner Lauf zeigt es nicht. |
| 2026-12-24 | 209 | opus | dev | pitfall | Tick | Lange Sprünge mit Debug messen: Doctrine-Query-Log sprengt sonst 128 MB. Processor für alle Planeten nacheinander, nicht Planet für Planet. |
| 2026-12-24 | 209 | opus | qa | fit | Tick | right: Nacharbeit nötig, opus passend |
| 2026-12-24 | 283 | sonnet | dev | pitfall | - | Mehr Planeten brechen feste Zählungen; findOneBy(['player' => null]) trifft zufällige Typen. |
| 2026-12-24 | 286 | sonnet | qa | pitfall | - | RefinementRecipe.inputs zählen je erzeugter Einheit, nicht je outputAmount. |
| 2026-12-24 | 287 | sonnet | dev | fit | - | hard: Bewegung, Bergung, Routen, Vorschau, Konsole, alte Stände greifen ineinander |
| 2026-12-24 | 287 | sonnet | dev | pitfall | - | Rückflugreserve mit dem Tempo des langsamsten Schiffs der Flotte rechnen; Routen vor dem Laden prüfen. |
| 2026-12-24 | 287 | sonnet | qa | pitfall | - | TradeRouteProcessor hängt nicht im Welt-Tick; Routen laufen im Spiel nie. |
| 2026-12-24 | 292 | sonnet | dev | pitfall | - | Jedes weitere Schüttgut-Vorkommen senkt die Standard-Lagergrenze aller Erze (getStorageLimitPercent) und kann Ausbauten blockieren. |
| 2026-12-24 | 294 | sonnet | dev | fit | - | hard: Flotte, Schiff, Bestand, Planetenlimit, Routen, Konsole, alte Stände |
| 2026-12-24 | 293 | sonnet | qa | pitfall | - | Längere Flugzeiten ändern auch die Rückflugreserve: alte Stände mit dünnem Tank an fremden Planeten testen. |
| 2026-12-24 | 295 | sonnet | dev | pitfall | - | Alte Spielstände: SQLite kann keine Spalte mit Fremdschlüssel droppen; Testmuster rebuildFleetsAsBefore295() in DriveTest. |
| 2026-12-24 | 297 | sonnet | dev | aha | - | Bei unendlicher Forschung begrenzt das Lager, nicht die Stufe; seltene Rohstoffe höherer Stufen erst gegen die Lagergrenze prüfen. |
| 2026-12-24 | 300 | sonnet | dev | pitfall | - | Fleet::getUsedSupplies() rechnet je geflogenem (verkürzten) Tick; nur FlightPlan zu ändern lässt die Ankunft doppelt sparen. |
| 2026-12-24 | 301 | sonnet | dev | pitfall | - | Bergbau-Boni werden nach allen Faktoren auf ganze Einheiten gekürzt; kleine Prozente verschwinden bei seltenen Erzen. Gegen die Lagergrenze prüfen. |
| 2026-12-24 | 302 | sonnet | dev | pitfall | - | Die meisten Rezepte liefern 1 je Stufe: floor(x1,4) wirkt nicht; Bruchteil über die Tick-Nummer verteilen. |
| 2026-12-24 | 306 | sonnet | dev | fit | - | hard: fünf verzahnte Tickets mit Spielstand-Upgrades |
| 2026-12-24 | 304 | sonnet | qa | pitfall | - | Neuberechnungen alter Spielstände müssen frühere Geschenkwerte beachten (Start-Eisenmine Stufe 1 vor T-266), nicht nur heutige Konstanten. |
| 2026-12-25 | 307 | sonnet | dev | pitfall | - | StockChangesOnlyInLedgerTest schlägt schon bei einer eigenen Methode namens release() an (ColonyFlightService: settleAt()). |
| 2026-12-25 | 307 | sonnet | dev | pitfall | - | Angedockte Flotte behält departedAt/arrivedAt: getUsedSupplies() bucht beim Abbruch eines wartenden Flugs sonst doppelt ab. |
| 2026-12-25 | 307 | sonnet | dev | gap | - | Ticket sagte nichts zu Handelsrouten und zur Bedeutung von 'nächster eigener Planet'; Affected Tests war leer. |
| 2026-12-25 | 307 | sonnet | dev | fit | - | hard: Zustandsautomat über Ankunft, Kolonieflug, Handel, Spielstand-Upgrade und Konsole; im WIP fehlte mehr als die Hälfte |
| 2026-12-25 | 307 | sonnet | doc | pitfall | - | Kolonieschiffe routen mit oneWay: true (ohne Rückweg-Reserve), Flotten mit oneWay: false; nicht als allgemeine Regel dokumentieren. |
| 2026-12-25 | 307 | sonnet | doc | fit | - | right: Fakten standen in Diff und Ticket |
| 2026-12-25 | 307 | sonnet | tester | pitfall | - | ftl_warp multipliziert die Geschwindigkeit mit 1,3: erwartete Flugdauern ändern sich nach der Forschung. |
| 2026-12-25 | 307 | sonnet | tester | pitfall | - | Handelsrouten-Tests brauchen ein Schiff mit cargoVolumeCapacity, sonst wirft CreateFixedRouteCommand. |
| 2026-12-25 | 307 | sonnet | tester | fit | - | right: Breit, aber klare Einstiege |
| 2026-12-25 | 307 | sonnet | po | gap | - | Abbruch-Ziel im Ticket nicht definiert und Affected Tests leer; 'nächster eigener Planet' = eigenes Ende der laufenden Etappe. |
| 2026-12-25 | 307 | sonnet | qa | pitfall | - | routeDestination != NULL heißt nicht, dass noch ein Stopp folgt: es bleibt auf der letzten Etappe gesetzt. Fleet::isFlyingToStopover()/isWaitingAtStopover() nutzen. |
| 2026-12-25 | 307 | sonnet | qa | fit | - | hard: Routenzustand quer über Ankunft, Kolonieflug, Handel, Spielstand und Konsole |
| 2026-12-25 | 307 | sonnet | po | gap | - | Entscheidung 'Handelsroute pausiert' ließ offen, was Fortsetzen tut: sie pausiert sofort wieder. |
| 2026-12-25 | 311 | sonnet | dev | pitfall | building | BuildQueueTest::test_finished_build_frees_slot: Uhr muss zwischen 10 und 30 s vorgehen; Basisdauern müssen durch 30 teilbar bleiben. |
| 2026-12-25 | 311 | sonnet | po | gap | building | Ticket übersah, dass Abriss-Abschluss und Einwohnergrenze erst beim Tick wirken. |
| 2026-12-25 | 311 | sonnet | dev | fit | building | right: eine Formel, zwei Testdateien |
| 2026-12-25 | 311 | sonnet | doc | fit | building | easy: Textstellen und Tabellenspalte |
| 2026-12-25 | 311 | sonnet | tester | fit | building | right: eine Formel, Fixtures für AC4/AC5 |
| 2026-12-25 | 311 | sonnet | qa | gap | building | Bei Formeländerungen die Referenzseiten nach dem alten Ausdruck durchsuchen (research.md, discovery.md wiederholen Bauzeit-Formeln). |
| 2026-12-25 | 311 | sonnet | qa | fit | building | right: Formel plus Tests |
| 2026-12-25 | 314 | sonnet | dev | pitfall | frontend | StartResearchCommandService::findBlocker() meldet 'forscht bereits' vor Voraussetzungen und Kosten; Konsole nutzt für Liste und Warteschlange verschiedene Zielstufen. |
| 2026-12-25 | 314 | sonnet | po | gap | frontend | Ticket sagte nichts zur Labor- und Booster-Wahl; Web nimmt das stärkste Labor ohne Booster. |
| 2026-12-25 | 314 | sonnet | dev | fit | frontend | right: Muster der Web-Aktionen |
| 2026-12-25 | 314 | sonnet | doc | fit | frontend | easy: drei Textstellen |
| 2026-12-25 | 314 | sonnet | tester | fit | frontend | right: Web-Testmuster plus Konsolenvergleich |
| 2026-12-25 | 314 | sonnet | tester | pitfall | frontend | Start-Eisenmine ist Stufe 5: metallurgy ist nicht gesperrt, für gesperrte Fixture astronomy (HQ L2) nehmen. |
| 2026-12-25 | 314 | sonnet | qa | fit | frontend | right: Web-Muster |
| 2026-12-25 | 315 | opus | dev | pitfall | frontend | WebTest mit disableReboot(): EntityManager wird zwischen Requests geleert, Entities neu laden (ORMInvalidArgumentException). |
| 2026-12-25 | 315 | opus | dev | aha | frontend | ObjectLabel und FleetOverviewService::targets() für Galaxie und Kolonisieren wiederverwenden; jeder neue Navi-Eintrag bricht die Navi-Assertion in ResearchPageTest. |
| 2026-12-25 | 315 | opus | dev | fit | frontend | right: Services und 314-Muster trugen |
| 2026-12-25 | 315 | opus | doc | fit | frontend | right: Doku-Abgleich |
| 2026-12-25 | 315 | opus | tester | fit | frontend | right: Muster trugen |
| 2026-12-25 | 315 | opus | tester | pitfall | frontend | Beim Abflug wird der Tank über den Etappenbedarf hinaus gefüllt, soweit Vorrat und Rückweg es erlauben. |
| 2026-12-25 | 315 | opus | qa | fit | frontend | right: Muster |
| 2026-12-25 | 315 | opus | qa | pitfall | frontend | Domain-Exceptions sind englisch mit UUIDs, Web-Seiten geben getMessage() direkt aus. |
| 2026-12-25 | 316 | opus | dev | pitfall | frontend | Web-Tests für /galaxy brauchen PlayerSystemDiscovery; ColonyFlightPreview::supplies ist der Tankverbrauch, nicht die Vorräte (provisions). |
| 2026-12-25 | 316 | opus | dev | gap | frontend | Konsole hat zwei Sichtbarkeiten: Galaxy Overview nur entdeckte Systeme, Colonize Planet alle; Web nimmt entdeckte. |
| 2026-12-25 | 316 | opus | dev | fit | frontend | right: 315-Muster trug |
| 2026-12-25 | 316 | opus | doc | fit | frontend | easy: fünf kleine Änderungen |
| 2026-12-25 | 316 | opus | tester | fit | frontend | right: 315-Muster |
| 2026-12-25 | 316 | opus | tester | pitfall | frontend | ceil bei 0.1*1.5 in provisionsFor rundet 15 je Tick auf 16 (Wüste 1536 statt 1440). |
| 2026-12-25 | 316 | opus | qa | fit | frontend | right: Sichtbarkeit und Flugzustände |
| 2026-12-25 | 316 | opus | qa | pitfall | frontend | ShipRepository::findOwnedBy belegt Besitz am Schiff, nicht am Liegeplatz: Lagerbestände von ship->getPlanet() nur nach isOwnedBy zeigen. |
| 2026-12-25 | 318 | sonnet | dev | pitfall | planet | Eigene Lagergrenze verkleinert die Vorgabe der anderen nicht: jeder Wert über 16 % überbucht das Schüttlager (T-262). Basisförderung Eisen bestimmt auch Vorkommensmengen. |
| 2026-12-25 | 318 | sonnet | dev | fit | planet | right: Werte einfach, Lagerfrage brauchte Urteil |
| 2026-12-25 | 318 | sonnet | po | pitfall | planet | Demo-Buff füllt auf Zielwerte auf, er addiert nicht: Claim-Bestand zählt mit. |
| 2026-12-25 | 318 | sonnet | doc | fit | planet | right: viele Fundstellen |
| 2026-12-25 | 318 | sonnet | tester | fit | planet | right: drei Werte |
| 2026-12-25 | 318 | sonnet | qa | fit | planet | right: Nebenwirkung Lagergrenze |
| 2026-12-25 | 318 | sonnet | qa | pitfall | planet | Nach Grenzwert-Änderungen auch nach der allgemeinen Regel suchen ('jedes Erz ... 16 %'), nicht nur nach alten Zahlen. |
| 2026-12-25 | 317 | opus | dev | pitfall | planet | continueRoute() sucht an jedem Stopp neu: die Wahl einer versorgten Route muss auch in routeFor() gelten; Suche muss Zeit, Tank und besuchte Stopps vergleichen. |
| 2026-12-25 | 317 | opus | dev | fit | planet | right: Routensuche, opus gerechtfertigt |
| 2026-12-25 | 317 | opus | doc | fit | planet | right: klare Abschnittsliste |
| 2026-12-25 | 317 | opus | tester | fit | planet | right: Tankrechnung und Routen |
| 2026-12-25 | 317 | opus | qa | fit | planet | right: Routensuche |
| 2026-12-25 | 317 | opus | qa | pitfall | planet | Vorratsprüfung reserviert nichts: parallele Kolonieflüge oder Verbrauch am Stopp lassen ein Schiff trotzdem warten. |
| 2026-12-25 | 324 | opus | dev | pitfall | frontend | Neue Domain-Exception braucht Text in RefusalText plus Fall in RefusalTextTest oder Eintrag in NOT_IN_THE_WEB; View-Objekte mit fertigem String für die Konsole brauchen ein zweites Feld cause. |
| 2026-12-25 | 324 | opus | dev | fit | frontend | right: viele Stellen |
| 2026-12-25 | 324 | opus | doc | fit | frontend | right: drei Dateien |
| 2026-12-25 | 324 | opus | tester | fit | frontend | right: vier Seiten |
| 2026-12-25 | 324 | opus | tester | pitfall | frontend | Kopie des Worktrees ohne var/tailwind liefert auf jeder Web-Seite 500. |
| 2026-12-25 | 324 | opus | qa | fit | frontend | right: viele Klassen |
| 2026-12-25 | 324 | opus | qa | pitfall | frontend | RefusalTextTest erkennt neue werfende Dateien, nicht neue Web-Aufrufer: bei neuen Web-Aktionen NOT_IN_THE_WEB von Hand prüfen. |
| 2026-12-25 | 309 | sonnet | dev | pitfall | frontend | static fn-Closures in PlayerStatusService dürfen $this nicht nutzen; der Fehler zeigt sich erst zur Laufzeit. |
| 2026-12-25 | 309 | sonnet | dev | fit | frontend | easy: ein Service, ein Template |
| 2026-12-25 | 309 | sonnet | doc | fit | frontend | easy: ein Abschnitt |
| 2026-12-25 | 309 | sonnet | tester | fit | frontend | easy: eine Testdatei |
| 2026-12-25 | 309 | sonnet | tester | pitfall | frontend | Im WebTest dauert ein Depot 30 s; Lagergrenze des Startplaneten enthält Bonus anderer Gebäude (5275 statt 5000). |
| 2026-12-25 | 309 | sonnet | qa | fit | frontend | easy: klein |
| 2026-12-25 | 326 | sonnet | dev | pitfall | frontend | Node 20 importiert ESM-.js nur mit type=module (assets/package.json); AssetMapper schreibt relative Importe nur in .js um. |
| 2026-12-25 | 326 | sonnet | dev | fit | frontend | right: klein, neues JS |
| 2026-12-25 | 326 | sonnet | doc | fit | frontend | right: fünf Dateien |
| 2026-12-25 | 326 | sonnet | tester | fit | frontend | right: JS plus vier Seiten |
| 2026-12-25 | 326 | sonnet | qa | fit | frontend | right: Browser-Check |
| 2026-12-25 | 326 | sonnet | qa | pitfall | frontend | Chrome --virtual-time-budget beschleunigt nur den Browser: 'genau ein Reload' nur in Echtzeit prüfen (Server-Log zählen). |
| 2026-12-25 | 310 | sonnet | dev | pitfall | frontend | Simulationen auf Kopien müssen StockLedger::trial() nutzen, sonst entstehen falsche Überlauf-Hinweise; der Kürzungsgrund muss beim Buchen erfasst werden, nicht am Endbestand. |
| 2026-12-25 | 310 | sonnet | dev | fit | frontend | hard: Kopien, gemeinsamer Ledger, Tickzeit |
| 2026-12-25 | 310 | sonnet | doc | fit | frontend | right: drei Seiten |
| 2026-12-25 | 310 | sonnet | tester | fit | frontend | right: diskriminierende Fixtures |
| 2026-12-25 | 310 | sonnet | qa | fit | frontend | hard: Nebenwirkungen prüfen |
| 2026-12-25 | 310 | sonnet | qa | pitfall | frontend | 360-px-Messung im Chrome-iframe: iframe höher als die Seite machen, sonst täuscht die Scrollleiste Überlauf vor. |
| 2026-12-25 | 313 | opus | dev | pitfall | building | Wird vor einer Aktion etwas verbucht, Überlauf-Hinweise vorher einsammeln: Controller und Konsole verwerfen pullOverflow() bei Ablehnung. refresh() auf Planet, Gebäude, Rohstoffe lädt unter Lock sicher neu. |
| 2026-12-25 | 313 | opus | dev | fit | building | right: Locking und veraltete Entities |
| 2026-12-25 | 313 | opus | doc | fit | building | right: vier Seiten plus Wiki |
| 2026-12-25 | 313 | opus | tester | fit | building | right: zwei Eingangswege |
| 2026-12-25 | 313 | opus | qa | fit | building | right: Race- und Mutationsproben |
| 2026-12-25 | 313 | opus | qa | pitfall | building | Code mit eigenem Commit vor einer Aktion muss StockLedger::keepOverflow() rufen, sonst schluckt die Ablehnung die Verlustmeldung. Race-Tests nur mit Lesern beweisen nichts: ein Prozess muss auch ausgeben. |
| 2026-12-25 | 319 | sonnet | dev | pitfall | planet | Die Anzeige nutzte den Basis-Slot-Cap ohne HQ-Bonus, die Bauprüfung den effektiven: Anzeige und Prüfung aus derselben Methode. |
| 2026-12-25 | 319 | sonnet | dev | fit | planet | right: zwei Dateien |
| 2026-12-25 | 319 | sonnet | doc | fit | planet | right: drei Seiten |
| 2026-12-25 | 319 | sonnet | tester | fit | planet | right: eine Regel |
| 2026-12-25 | 319 | sonnet | qa | fit | planet | right: eine Regel |
| 2026-12-25 | 320 | opus | dev | gap | planet | Vorräte rechnen mit Limit 100, der HUB hebt es auf 200: 192 Ticks Vorrat sind nicht 192 Ticks ohne Mangel. Typen der Heimatplaneten sind zufällig: jeden Typ einmal erzwingen. |
| 2026-12-25 | 320 | opus | dev | fit | planet | hard: AC im Konflikt mit der Formel, Simulationen |
| 2026-12-25 | 320 | opus | doc | fit | planet | right: drei Seiten |
| 2026-12-25 | 320 | opus | tester | fit | planet | right: 21 Fälle |
| 2026-12-25 | 320 | opus | qa | fit | planet | right: Simulationen |
| 2026-12-25 | 320 | opus | qa | gap | planet | Ticket akzeptiert 'erst größeres Lager', nennt aber keine Wartezeit: Wüste braucht ab Schiffsauftrag rund 2,3 Tage (220 Ticks), Vulkan 105. |
| 2026-12-25 | 321 | sonnet | dev | gap | ship | Vor einem Preis-Ticket messen, worauf gewartet wird: die 213 Ticks waren überwiegend Antriebsforschung. Schiffsbau lässt sich nicht abbrechen. |
| 2026-12-25 | 321 | sonnet | dev | fit | ship | right: Messung |
| 2026-12-25 | 321 | sonnet | doc | fit | ship | easy: drei Sätze |
| 2026-12-25 | 321 | sonnet | tester | fit | ship | right: Mutation geprüft |
| 2026-12-25 | 321 | sonnet | qa | fit | ship | easy: ein Wert |
| 2026-12-25 | 329 | sonnet | dev | pitfall | ship | cargoVolumeCapacity ist am Schiff gespeichert, die Reichweite kommt live aus ShipType; Wertänderungen brauchen Nachrüsten in DemoSession plus Migration, neue SQL-Zugriffe in StockChangesOnlyInLedgerTest eintragen. |
| 2026-12-25 | 329 | sonnet | dev | fit | ship | right: Tests umbauen |
| 2026-12-25 | 329 | sonnet | tester | fit | ship | right: Hilfsfunktion korrigiert |
| 2026-12-25 | 329 | sonnet | tester | pitfall | ship | CargoTransferTest::seedReadyTransport setzt cargoVolumeCapacity von Hand: Überlauf-Tests können aus dem falschen Grund grün bleiben. |
| 2026-12-25 | 329 | sonnet | doc | fit | ship | right: Reichweiten nachgerechnet |
| 2026-12-25 | 329 | sonnet | qa | fit | ship | right: Reichweiten geprüft |
| 2026-12-25 | 329 | sonnet | qa | pitfall | ship | Die Tabelle 'Tank und Sprungweite' in ships.md ist von Hand gerechnet: bei Reichweitenänderung jede Zelle der Zeile neu rechnen. |
| 2026-12-25 | 327 | sonnet | dev | gap | frontend | Entladen in ein volles Lager verfällt in Command und Konsole; das Web prüft vorher mit Planet::maxAddableQuantity und lehnt ab. |
| 2026-12-25 | 327 | sonnet | dev | fit | frontend | right: Commands plus Formular |
| 2026-12-25 | 327 | sonnet | doc | fit | frontend | right: drei Seiten |
| 2026-12-25 | 327 | sonnet | tester | fit | frontend | right: eine Testdatei |
| 2026-12-25 | 327 | sonnet | qa | fit | frontend | right: Exploit-Proben |
| 2026-12-25 | 327 | sonnet | qa | pitfall | frontend | Vor einem Layout-Check tailwind:build im Worktree ausführen, sonst ist app.built.css älter als das Template. |
| 2026-12-25 | 334 | sonnet | dev | pitfall | frontend | toggle-Events steigen nicht auf (capture nötig); wiederhergestellte Formularwerte auch als Default setzen, sonst blockiert isFormBusy das Neuladen. |
| 2026-12-25 | 334 | sonnet | dev | fit | frontend | right: kleines Frontend |
| 2026-12-25 | 334 | sonnet | doc | fit | frontend | easy: eine Seite |
| 2026-12-25 | 334 | sonnet | tester | fit | frontend | right: Fake-DOM für Browserzustand |
| 2026-12-25 | 334 | sonnet | tester | pitfall | frontend | WorldTickServiceTest::test_chance_depends_only_on_seed_and_tick schlug einmal im vollen paratest-Lauf fehl und bestand beim Wiederholen: vermutlich flaky. |
| 2026-12-25 | 334 | sonnet | qa | fit | frontend | right: echter Browser |
| 2026-12-25 | 334 | sonnet | qa | aha | frontend | Browser-Prüfung: Windows-Chrome per DevTools aus PowerShell steuern (Port aus WSL nicht erreichbar); Testserver als eigener php-Container mit Scratch-SQLite auf anderem Port. |
| 2026-12-25 | 328 | opus | dev | pitfall | fleet | Fracht muss über alle Etappen reichen (FlightRoute::laterCargo), sonst wartet die Flotte ewig an einem eigenen Halt; wartendes Kolonieschiff aus der Flotte nehmen muss colonyFlight der Begleiter löschen (leaveFleet). |
| 2026-12-25 | 328 | opus | dev | aha | fleet | Für 332/333: FleetSupplies->refuel(stock, needed, level)->fly(n)->missing(); stock null = unbegrenzt, [] = kein Tanken. |
| 2026-12-25 | 328 | opus | dev | fit | fleet | right: viele abhängige Stellen |
| 2026-12-25 | 328 | opus | doc | gap | fleet | Begleiter kommen an der neuen Kolonie nur mit Hinflug-Tank an; in freier/fremder Lage aufgelöste Flotte verliert die Versorgung. |
| 2026-12-25 | 328 | opus | doc | fit | fleet | right: Regeln an vielen Stellen |
| 2026-12-25 | 328 | opus | tester | fit | fleet | right: diskriminierende Zahlen über viele Pfade |
| 2026-12-25 | 328 | opus | tester | aha | fleet | Bilanz-Helfer über Lager, Tanks, Fracht und Kolonievorrat (EscortSupplyTest::total) prüft 'nichts verloren oder verdoppelt'. |
| 2026-12-25 | 328 | opus | qa | fit | fleet | right: Schlupfloch-Prüfung |
| 2026-12-25 | 328 | opus | qa | pitfall | fleet | Die Heimweg-Reserve kann jetzt in entladbarer Fracht liegen: neues Entladen/Übertragen/Rauben muss Schiffe auf fremden Planeten beachten (UnloadCargoCommandService prüft keinen Besitzer). |
| 2026-12-25 | 333 | opus | dev | pitfall | fleet | Doctrine macht aus Spalte hinzufügen plus Spalte löschen ein RENAME: Drop in eigene Migration. Längere Flüge treffen auch Lagergröße (Kolonievorrat plus Tank aus demselben Lager). |
| 2026-12-25 | 333 | opus | dev | fit | fleet | hard: Routen, Vorräte, Abbruch, Handel, Spielstände, Web, Konsole |
| 2026-12-25 | 333 | opus | doc | fit | fleet | right: Tabellen nachgerechnet |
| 2026-12-25 | 333 | opus | doc | gap | fleet | Gemischte Flotte mit großem Transporter erreicht ohne Fracht weniger Weite (AC6-Abweichung im Ticket begründet). |
| 2026-12-25 | 333 | opus | tester | fit | fleet | right: Zufallsläufe gegen Sackgassen |
| 2026-12-25 | 333 | opus | tester | aha | fleet | Geseedete Zufallsläufe (RimTravelTest::seeds, waysHome) prüfen 'nie festsitzend'; für 335 und neue Flottenmechanik wiederverwendbar. |
| 2026-12-25 | 333 | opus | dev | pitfall | fleet | Verbrauch hing an der gerundeten Flugzeit in Ticks: Vorräte sind jetzt Basisgröße, Zeit = Vorräte * SECONDS_PER_SUPPLY; Dauer nur einmal am Ende runden. |
| 2026-12-25 | 333 | opus | qa | fit | fleet | right: Altstände und Zufallsläufe |
| 2026-12-25 | 333 | opus | qa | gap | fleet | Demo-Spielstand hat keine Schiffe: Altstand-Prüfung mit Basis-Code (git archive) erzeugen. Handelsrouten laufen nicht im Spiel (290); vorher volles Ziel abwarten statt weiterfliegen. |
| 2026-12-25 | 335 | opus | dev | pitfall | fleet | CancelRouteCommandHandler löst Schiffe selbst aus der Flotte (ohne DisbandFleetCommand): neue Regeln dafür über Fleet::isAtOwnPlanet(). |
| 2026-12-25 | 335 | opus | dev | fit | fleet | right: alle Wege suchen |
| 2026-12-25 | 335 | opus | doc | fit | fleet | right: Sätze per grep finden |
| 2026-12-27 | 335 | opus | tester | pitfall | fleet | Konsolentests mit falscher setInputs-Folge laufen endlos (EOF liefert Default Status): Einzeldatei mit timeout im Container; docker compose run nach Abbruch mit docker stop beenden. |
| 2026-12-27 | 335 | opus | tester | fit | fleet | right: Konsolen-Endlosschleife gefunden |
| 2026-12-27 | 335 | opus | qa | pitfall | fleet | Wiki-Aenderung in docs/wiki/Flotte.md verschluckte den Umbruch zum naechsten Punkt, md_lint merkt es nicht: Wiki-Hunks im Diff lesen. |
| 2026-12-27 | 335 | opus | qa | fit | fleet | right: Entlade- und Ausklinkwege geprueft |
| 2026-12-27 | 332 | opus | dev | pitfall | fleet | Ein Stopp kann auf der Route liegen ohne zu tanken; Nachtanken deckt die folgenden Etappen mit. Fuer einen wirklich trockenen Stopp getrennte Systeme im Abstand 2 nehmen. |
| 2026-12-27 | 332 | opus | dev | aha | fleet | Routensuche gegen Brute Force ueber alle Stopp-Reihenfolgen mit Zufallskarten pruefen: schnell geschrieben, prueft auch angezeigte Tankmengen. |
| 2026-12-27 | 332 | opus | dev | gap | fleet | Ticket liess Ueberschuss bei Direktflug, Umweg-Grenze und unmoegliche Wahl beim Start offen. |
| 2026-12-27 | 332 | opus | dev | fit | fleet | right: Suche mit Tankstand, Speichern, Kolonie, Web und Konsole |
| 2026-12-27 | 332 | opus | doc | fit | fleet | right: Referenz und Wiki |
| 2026-12-27 | 332 | opus | tester | pitfall | fleet | Kolonie-Routentests: TRANSPORT_LARGE bremst und nimmt die zweite Route, Startvorrat reicht sonst nicht; RouteConsoleTest erreicht mit 5 Planeten das Limit. |
| 2026-12-27 | 332 | opus | tester | aha | fleet | Migrationen ohne MySQL pruefen: require_once, up() auf geklontem introspizierten Schema, Diff auf SQLite ausfuehren. |
| 2026-12-27 | 332 | opus | tester | fit | fleet | right: Tank/Tempo-Rechnung |
| 2026-12-27 | 332 | opus | qa | aha | fleet | Laufzeit der Routensuche haengt an der Zahl eigener Planeten (hoechstens 10): 9 Stopps = 0,4 s. |
| 2026-12-27 | 332 | opus | qa | fit | fleet | right: Exploits und Laufzeit geprueft |
| 2026-12-27 | 331 | opus | dev | pitfall | building | StockLedger::unloadAllToPlanet (Gruendung) und unloadToPlanet (Fracht) sind getrennt; Testplaneten sind keine Heimat (Raumhafen oder markAsHome). Symfony choice() liefert bei Nummernluecken den Schluessel. |
| 2026-12-27 | 331 | opus | dev | gap | building | Ticket nannte weder Bauzeit, Strom, Schrott noch Ausbau (Ausbau ohne Wirkung wurde gesperrt). |
| 2026-12-27 | 331 | opus | dev | fit | building | right: Routen, Gruendung, Lagerpruefung |
| 2026-12-27 | 331 | opus | doc | fit | building | right: Referenz und Wiki |
| 2026-12-27 | 331 | opus | tester | gap | building | Kunstharz und Tritiumerz zaehlen als Grundstoffe (PO: ja). Einzelfahrt bei vollem Ziel endet CANCELLED mit Fracht an Bord: gehoert zu T-290. |
| 2026-12-27 | 331 | opus | tester | fit | building | right: Command, Web, Konsole, Route, Echtstart |
| 2026-12-27 | 331 | opus | qa | pitfall | building | getUnloadableQuantity (Fracht-Einheiten) kann groesser als der freie Platz sein, maxAddableQuantity zaehlt angekommene Einheiten: nicht mischen. |
| 2026-12-27 | 331 | opus | qa | fit | building | right: Sackgassen und Umgehungen geprueft |
| 2026-12-27 | 330 | opus | dev | pitfall | fleet | Kernel ohne debug erneuert var/cache/test nie: eigenes Cache-Verzeichnis. mt_srand allein macht Laeufe nicht wiederholbar (UUIDs, WorldTickStore, PlanetOrbitService): seeded_random.php. |
| 2026-12-27 | 330 | opus | dev | pitfall | fleet | Nutzbarer Bestand nach einem Tick ist hoechstens Lager minus Verbrauch eines Ticks; Pruefungen 'Lager >= Bedarf' uebersehen das. |
| 2026-12-27 | 330 | opus | dev | fit | fleet | right: lange Spiellaeufe |
| 2026-12-27 | 330 | opus | qa | pitfall | fleet | Rueckerstattung beim Bauabbruch (und Entladen) kann die Lagergrenze uebersteigen: 'kann nie bezahlen' muss das beruecksichtigen. |
| 2026-12-27 | 330 | opus | qa | fit | fleet | right: Determinismus und Zahlen geprueft |
| 2026-12-27 | 336 | sonnet | dev | gap | building | Ticket sagte nur 'Grenzen zeigen'; ohne Web-Aktion zum Setzen waere die Abhilfe nicht ausfuehrbar. |
| 2026-12-27 | 336 | sonnet | dev | pitfall | building | DetailsIdTest listet alle details-IDs der Statusseite; RefusalTextTest nutzt deutsche Labels. |
| 2026-12-27 | 336 | sonnet | dev | fit | building | right: vorhandene Muster |
| 2026-12-27 | 336 | sonnet | doc | fit | building | right: klare Seitenliste |
| 2026-12-27 | 336 | sonnet | tester | pitfall | building | Eisenerz braucht mehr als 1 m3, Grenze liegt weit unter Prozent x Kapazitaet; Kohlemine braucht Forschung. Altcode-Gegenprobe mit Base-Hash, nicht HEAD. |
| 2026-12-27 | 336 | sonnet | tester | fit | building | right: Sackgassenzustand nachgebaut |
| 2026-12-27 | 336 | sonnet | qa | fit | building | right: Exploits geprueft |
| 2026-12-27 | 336 | sonnet | qa | aha | building | findBlocker() im Command-Service plus ein Rechner fuer Anzeige und Gutschrift: Muster fuer Konsolenaktionen im Web. |
| 2026-12-27 | 337 | opus | dev | pitfall | fleet | Meldung muss den Verbrauch nennen, nicht nur frueher ausloesen; sonst widerspricht sie sich (3100 fasst, 3075 noetig). |
| 2026-12-27 | 337 | opus | dev | aha | fleet | Kann dieser Planet so viel je halten: neue Pruefungen gehoeren in StorageRoomService::tooSmall. |
| 2026-12-27 | 337 | opus | dev | gap | fleet | Ticket sagt Lagerhaus/Lagergrenze, im Code Depot und volle Kapazitaet; Prozentgrenze des Spielers bleibt ohne Hinweis. |
| 2026-12-27 | 337 | opus | dev | fit | fleet | right: Alle Wartepfade finden brauchte Urteil |
| 2026-12-27 | 337 | opus | tester | aha | fleet | docker compose run -v <Mutante>:/var/www/html/src/...:ro prueft, ob ein Test fehlschlagen kann, ohne den Worktree anzufassen. |
| 2026-12-27 | 337 | opus | tester | pitfall | fleet | Stopp erzwingen: Stopp 1002, freies Sprungsystem 1004, Ziel 1005; 4 Abschnitte passen je nach Bahn in den 192er Tank. |
| 2026-12-27 | 337 | opus | doc | pitfall | fleet | Tabellenzeilen in ships.md einzeln editieren und mit git diff -U0 pruefen; md_lint meldet verschmolzene Zeilen. |
| 2026-12-27 | 337 | opus | tester | fit | fleet | right: Fixtures brauchten Rechnung |
| 2026-12-27 | 337 | opus | doc | fit | fleet | right: Wartepfad falsch gelesen, korrigiert |
| 2026-12-27 | 337 | opus | qa | fit | fleet | right: Wartepfade und Grenzfaelle geprueft |
| 2026-12-27 | 291 | sonnet | dev | pitfall | - | RefusalTextTest verlangt fuer jede neue Domain-Exception Text und Fall; Schiffe nur mit setStation() haben keinen Besitzer. |
| 2026-12-27 | 291 | sonnet | dev | gap | - | Commands tragen keinen handelnden Spieler (Bau, Upgrade, Laden); fuer Mehrspieler eigenes Ticket. |
| 2026-12-27 | 291 | sonnet | dev | fit | - | right: ein Guard plus Meldung |
| 2026-12-27 | 291 | sonnet | tester | aha | - | DBAL-Snapshot aller Tabellen vor/nach (mit flush) beweist 'keine Zeile geaendert' (LoadCargoOwnershipTest::snapshot). |
| 2026-12-27 | 291 | sonnet | tester | fit | - | right: vier Orte, zwei Frachtarten |
| 2026-12-27 | 291 | sonnet | doc | fit | - | easy: drei kleine Edits |
| 2026-12-27 | 291 | sonnet | qa | aha | - | Fail-first ohne Code-Aenderung: docker compose run -v <alt>:/var/www/html/src/...:ro; falscher Pfad faellt still durch. |
| 2026-12-27 | 291 | sonnet | qa | fit | - | right: Guard plus Meldung |
| 2026-12-27 | 312 | sonnet | dev | pitfall | - | Nach Abbruch ist die Flotte beim Fortsetzen noch unterwegs: Absicht persistieren statt nur im Resume-Handler handeln. |
| 2026-12-27 | 312 | sonnet | dev | gap | - | Handelsrouten zeigt weder Web noch Konsole; kein Wiki Handel.md. |
| 2026-12-27 | 312 | sonnet | dev | fit | - | right: persistiertes Flag und Migration |
| 2026-12-27 | 312 | sonnet | tester | pitfall | - | Neue gemappte Spalte braucht Eintrag in DemoSession (nachruestbar + Upgrade), sonst OutdatedSaveException; NOT NULL mit Default eigene Liste. |
| 2026-12-27 | 312 | sonnet | tester | fit | - | right: fand Altstand-Fehler |
| 2026-12-27 | 312 | sonnet | doc | fit | - | easy: trade.md und Wiki |
| 2026-12-27 | 312 | sonnet | qa | pitfall | - | TradeRoute::resume() macht aus SINGLE_TRIP ACTIVE (240); Routen-UI (341) muss den Modus erhalten und waitingCause() anzeigen. |
| 2026-12-27 | 312 | sonnet | qa | fit | - | right: Flag und Altstand geprueft |
| 2026-12-27 | 323 | sonnet | dev | aha | - | Tabelle zu Karten nur mit max-sm:block und before:content; Twig-Zelle mit Leerraum ist nicht :empty, leere Zellen in Twig ausblenden. |
| 2026-12-27 | 323 | sonnet | dev | fit | - | right: ein Template |
| 2026-12-27 | 323 | sonnet | po | gap | - | Forschungsbeschreibungen mischen Englisch (Iron-Smelter, Telescope, Shipyard): bei 280 mitnehmen. |
| 2026-12-27 | 323 | sonnet | tester | aha | - | Layout-Tests: class-Attribut aufsplitten (classes()/assertNotHidden() in ResearchPageTest), sonst passt 'block' auf 'max-sm:block'. |
| 2026-12-27 | 323 | sonnet | tester | fit | - | easy: Klassen-Assertions |
| 2026-12-27 | 323 | sonnet | doc | fit | - | easy: vier Saetze |
| 2026-12-27 | 323 | sonnet | qa | aha | - | Tabellen-Stile in app.css liegen in @layer base, max-sm-Utilities ueberschreiben sie ohne !important. |
| 2026-12-27 | 323 | sonnet | qa | fit | - | easy: ein Template |
| 2026-12-27 | 325 | sonnet | dev | aha | - | ceil/floor auf Float-Produkten nur ueber App\Common\ValueObject\Rounding; provisionsFor hatte die Verbrauchsformel doppelt. |
| 2026-12-27 | 325 | sonnet | po | gap | - | AC-Zahlen stammten von vor T-320 (96 statt 192 Ticks): Zahlen im Ticket gegen Code pruefen. |
| 2026-12-27 | 325 | sonnet | dev | fit | - | right: numerische Suche ueber alle Stellen |
| 2026-12-27 | 325 | sonnet | tester | pitfall | - | Lagervolumen summiert je StorageKind: Rest-Faelle brauchen ein Paar gleicher Art (1 Kupfer- + 12 Alubarren). |
| 2026-12-27 | 325 | sonnet | tester | fit | - | easy: Fixtures suchen |
| 2026-12-27 | 325 | sonnet | doc | fit | - | easy: drei kleine Edits |
| 2026-12-27 | 325 | sonnet | qa | aha | - | Python-Floats = PHP-Doubles: fractions.Fraction liefert den exakten Vergleich fuer Rundungsformeln. |
| 2026-12-27 | 325 | sonnet | qa | fit | - | right: alle Rundungsstellen geprueft |
| 2026-12-27 | 281 | sonnet | dev | pitfall | - | Buchungen ausserhalb des Ticks brauchen WorldTickStore::lock() plus refresh, und ueberfaellige Ticks einzeln nachspielen (SalvageProcessor::settle). |
| 2026-12-27 | 281 | sonnet | dev | gap | - | Abflug (FleetRouteService) und erneuter StartSalvage verlieren den Ertrag ebenfalls; eigenes Ticket. |
| 2026-12-27 | 281 | sonnet | dev | fit | - | right: Ticks und Sperre |
| 2026-12-27 | 281 | sonnet | tester | pitfall | - | Andere Servicedatei in den Testcontainer mounten hinterlaesst veralteten var/cache/test: zwischen den Laeufen loeschen. |
| 2026-12-27 | 281 | sonnet | tester | fit | - | right: Tick-Replay und Tankreserve |
| 2026-12-27 | 281 | sonnet | qa | gap | - | Sperre/refresh-Pfad hat keinen Test: parallelen Tick per DBAL-Schreiben an ships am EntityManager vorbei simulieren (AC in 342). |
| 2026-12-27 | 281 | sonnet | qa | fit | - | right: Doppelbuchung geprueft |
| 2026-12-27 | 280 | sonnet | dev | pitfall | - | RefusalTextTest::UNREACHABLE erkennt keinen neuen Aufrufer in Web/Konsole; deutsche Konsolentexte brachen 19 Demo-Assertions. |
| 2026-12-27 | 280 | sonnet | dev | fit | - | right: Muster aus 324 |
| 2026-12-27 | 280 | sonnet | tester | aha | - | CommandBus-Wrapper mit Hook vor dem Dispatch erzeugt echte Ablehnungen, die das Konsolenmenue sonst wegfiltert (RefusalConsoleTest::play). |
| 2026-12-27 | 280 | sonnet | tester | fit | - | right: ein Hook noetig |
| 2026-12-27 | 280 | sonnet | doc | fit | - | easy: vier Edits |
| 2026-12-27 | 280 | sonnet | qa | pitfall | - | Die Konsole hat eigene Meldungen als Literale in InteractiveDemoCommand; RefusalTextTest sieht sie nicht. |
| 2026-12-27 | 280 | sonnet | qa | fit | - | right: Muster passt |
| 2026-12-27 | 271 | opus | dev | pitfall | - | Planet::generatePlanet() hat 0 Einwohner: Fixtures mit Minen brauchen grow(); Faktor gehoert in TickLength::unitsInTick(), sonst stehen 1-Einheit-Anlagen still. |
| 2026-12-27 | 271 | opus | dev | gap | - | WorldTickServiceTest::test_chance_depends_only_on_seed_and_tick einmal rot (zwei Zufalls-Seeds): moeglicherweise flaky. |
| 2026-12-27 | 271 | opus | dev | fit | - | right: Grenzfaelle 0 Einwohner und Geschenke |
| 2026-12-27 | 271 | opus | tester | pitfall | - | test_chance_depends_only_on_seed_and_tick ist flaky (~1 %, zwei Seeds gleiche Bestaende); Huette mit 1 Einheit steht bei jeder Stromknappheit (schon vor 271). |
| 2026-12-27 | 271 | opus | tester | fit | - | right: Flaky-Messung |
| 2026-12-27 | 271 | opus | doc | fit | - | right: acht Seiten |
| 2026-12-27 | 271 | opus | qa | pitfall | - | Hunger senkt assigned, Wachstum stellt es nicht wieder her: free ueberschaetzt, Arbeiter koennen doppelt gebunden werden (345). |
| 2026-12-27 | 271 | opus | qa | fit | - | right: Hunger- und Altstandfaelle |
| 2026-12-27 | 342 | sonnet | dev | pitfall | Ship | continueRoute und retreat verwarfen den Ertrag auch; Exception in wrapInTransaction schliesst den EntityManager, daher erst pruefen, dann abrechnen. |
| 2026-12-27 | 342 | sonnet | dev | fit | Ship | right: Tankreihenfolge und Ablehnungen |
| 2026-12-27 | 342 | sonnet | qa | pitfall | Ship | FleetRouteService::launch() ist auch die Wiederholschleife wartender Flotten: jede Nebenwirkung vor fillForDeparture wiederholt sich je Tick. |
| 2026-12-27 | 342 | sonnet | qa | fit | Ship | hard: Wartende Flotten im Welt-Tick |
| 2026-12-27 | 342 | sonnet | dev | pitfall | Ship | clone Ship teilt das ShipCargo-Embeddable: Probelaeufe ueber Ship::detachedCopy(); em->refresh in fremd gerufenen Services erst nach flush. |
| 2026-12-27 | 342 | sonnet | dev | fit | Ship | hard: Projektion bis Routensuche und Vorschau |
| 2026-12-27 | 342 | sonnet | qa | aha | Ship | Altes src/ gegen neue Tests: git archive ins Scratchpad und als /var/www/html mounten (vendor read-only dazu). |
| 2026-12-27 | 342 | sonnet | qa | fit | Ship | hard: Tick, Vorschau, Flush/Refresh |
| 2026-12-27 | 339 | opus | dev | pitfall | Resource | Neue Vorkommen ziehen Zufalls-IDs: Playthrough-Seeds ergeben andere Galaxien; Terran ist Fixture-Default, neue Vorkommen aendern Lagergrenzen in fremden Tests. |
| 2026-12-27 | 339 | opus | dev | fit | Resource | right: Lager, Altstaende, Kostenkette |
| 2026-12-27 | 339 | opus | tester | pitfall | Resource | HoppingPlayer: reserve() kann den Ueberlebensbau am Stopp sperren, launch() rechnet Eskort-Tanks nicht: 'nie S3' ist kein Beweis fuer eine Sackgasse. |
| 2026-12-27 | 339 | opus | tester | fit | Resource | right: Playthrough nachgespielt |
| 2026-12-27 | 339 | opus | doc | fit | Resource | right: viele Seiten |
| 2026-12-27 | 339 | opus | qa | aha | Resource | Altstand-Nachtrag mit NOT EXISTS je (Typ, Rohstoff) wie DemoSession::addMissingTypeDeposits kopieren. |
| 2026-12-27 | 339 | opus | qa | fit | Resource | right: Altstaende und Kosten |
| 2026-12-27 | 344 | sonnet | dev | pitfall | Tick | Neue Produzenten: alle Drosselungen in TickLength::unitsInTick(), nie vorher abrunden (Minen und Raffinerien hatten beide den Fehler). |
| 2026-12-27 | 344 | sonnet | dev | fit | Tick | right: klein, zwei Prozessoren |
| 2026-12-27 | 344 | sonnet | qa | aha | Tick | Neue Tests gegen alten Code: src/ ins Scratchpad kopieren, alte Dateien per git show einsetzen, read-only ueber /var/www/html/src mounten; halfPoweredPlanet() gibt exakt 50 % Strom. |
| 2026-12-27 | 344 | sonnet | qa | fit | Tick | right: klein |
| 2026-12-27 | 240 | sonnet | po | pitfall | Trade | Neue Spalte an trade_routes: immer DemoSession::ADDED_TRADE_ROUTE_COLUMNS samt Test, sonst laden alte Demo-Staende nicht. |
| 2026-12-27 | 240 | sonnet | dev | fit | Trade | right: klein |
| 2026-12-27 | 240 | sonnet | qa | pitfall | Trade | Wiederholtes Teilentladen ohne Raumhafen rundet je Aufruf: CargoLanding::wholeLots() nutzen. |
| 2026-12-27 | 240 | sonnet | qa | fit | Trade | right: klein |
| 2026-12-27 | 290 | opus | dev | pitfall | - | Im Welt-Tick steht die Uhr beim Nachholen am Ende: jeder gerufene Service braucht $now, auch preview/tankDemand; EntityManager wird je Tick geleert. |
| 2026-12-27 | 290 | opus | dev | aha | - | Trait App\Tests\Tick\WorldSnapshots prueft 'ein langer Sprung = viele kurze' in jedem Test. |
| 2026-12-27 | 290 | opus | dev | fit | - | right: Zustandsmaschine und Tick-Zeit |
| 2026-12-27 | 290 | opus | tester | pitfall | - | Alles, was vor der TickEngine Bestand liest oder bewegt, weicht zwischen einem Sprung und vielen ab, wenn advanceTo Bauten zwischen Ticks bucht (T-313). Heimat foerdert Eisenerz: Fixtures ohne Heimatgebaeude. |
| 2026-12-27 | 290 | opus | tester | fit | - | right: Reihenfolge-Fehler gefunden |
| 2026-12-27 | 290 | opus | dev | pitfall | - | Was advanceTo() nach dem letzten Tick bucht, muss im Tick vor jedem bestandsnutzenden Schritt auch gebucht werden. |
| 2026-12-27 | 290 | opus | qa | pitfall | - | TradeRouteProcessor plant je Abflug 2-3 Mal und flusht: 20 Routen machen aus einem 7-Tage-Nachholen 75 s statt 2,5 s. findByShip() ueberspringt CANCELLED-Routen, deren bound_ship_id bleibt Pflicht. |
| 2026-12-27 | 290 | opus | qa | gap | - | Kein Zeitbudget fuer langes Nachholen festgelegt. |
| 2026-12-27 | 290 | opus | qa | fit | - | right: opus passend |
| 2026-12-27 | 341 | opus | dev | pitfall | Trade | 422-Antworten ohne Countdown (sonst Doppel-Submit); wartende Routen nicht je Tick neu suchen (TradeRouteDepartures); Demo-Heimat hat anfangs kein Wasser/Nahrung. |
| 2026-12-27 | 341 | opus | dev | gap | Trade | Ticket schwieg zu Zielen unter 10 % Laderaum, fehlender Rueckfracht und Versorgern, die nicht alle passen. |
| 2026-12-27 | 341 | opus | dev | fit | Trade | hard: Flugplanung, Altstaende, Zeitbudget |
| 2026-12-27 | 341 | opus | qa | pitfall | Trade | TradeRouteLoadPlanner::hold() rechnet Restfracht als frei; load() klemmt still auf 0: immer 'Rest an Bord + Quelle voll' testen. |
| 2026-12-27 | 341 | opus | qa | fit | Trade | hard: Planer/Prozessor/Cache |
| 2026-12-27 | 341 | opus | dev | aha | Trade | Lademenge: planen, entladen, mit canUnload=false neu planen; freier Laderaum zieht ab, was wirklich nicht entladbar ist. |
| 2026-12-27 | 341 | opus | dev | fit | Trade | hard: Laden, Entladen, Lagergrenzen |
| 2026-12-27 | 341 | opus | qa | pitfall | Trade | waiting() leitet die Bedingungen von advance() nach: jede Abweichung (wholeLots) wird stilles 'Laeuft'. Praedikat teilen; ohne Raumhafen mit Lagerrest != Vielfaches von 4 testen. |
| 2026-12-27 | 341 | opus | dev | aha | Trade | Testbarer Vertrag: nennt die Seite keinen Wartegrund, muss der naechste Tick etwas tun (Matrix in TradeRouteFillTest). |
| 2026-12-27 | 341 | opus | po | aha | Trade | Anzeige und Zustandsmaschine nie getrennt Bedingungen herleiten lassen. |
| 2026-12-27 | 341 | opus | qa | aha | Trade | Seeded Fuzz-Test (Waren, Lager, Raumhaefen, Zustand je Tick vergleichen) prueft 'kein Grund = Fortschritt' breiter als eine feste Matrix; nur bei Bedarf laufen lassen. |
| 2026-12-27 | 341 | opus | qa | gap | Trade | Fuer das Zeitbudget 672 Ticks gibt es keinen wiederholbaren Benchmark im Repo. |
| 2026-12-27 | 341 | opus | qa | fit | Trade | hard: drei QA-Runden |
| 2026-12-27 | 350 | sonnet | dev | pitfall | Ship | Flugverbrauch wird erst bei Ankunft aus der Transportfracht gebucht (FleetSupplies): jede neue Art, Fracht zu entfernen, muss fliegende Flotten beachten. |
| 2026-12-27 | 350 | sonnet | dev | fit | Ship | hard: Flugvorrat, Rueckweg, Bergung |
| 2026-12-27 | 350 | sonnet | qa | aha | Ship | 360-px-Pruefung: Wrapper-HTML mit flex:none-iframes in public/ einer Scratch-Kopie, scrollWidth ausgeben; Kopie hat eigene demo.db. |
| 2026-12-27 | 350 | sonnet | qa | fit | Ship | hard: Flugvorrat ueber viele Zustaende |
| 2026-12-27 | 044 | opus | dev | pitfall | Tick | SQLite-Transaktionen mit Schreiben beginnen (claim/lock); Doctrine schreibt absolute Bestaende: jede Aktion unter WorldLock, in der Konsole ueber InteractiveDemoCommand::dispatch(). |
| 2026-12-27 | 044 | opus | dev | gap | Tick | Ticket nannte nur doppelte Ticks; verlorene Aenderungen durch Web/Konsole waren der groessere Teil. |
| 2026-12-27 | 044 | opus | dev | fit | Tick | right: Sperren und veraltete Entities |
| 2026-12-27 | 044 | opus | qa | pitfall | Tick | PHP-Image stoppt mit SIGQUIT: Startskripte muessen QUIT mit abfangen; app:demo:run --no-interaction endet nie. |
| 2026-12-27 | 044 | opus | qa | fit | Tick | right: Sperren, SQLite |
| 2026-12-27 | 338 | opus | dev | pitfall | Resource | Tests mit zufaelligem Planetentyp: ein gruener Lauf beweist wenig; PopulationConsumptionConfig::getSupplies(type) ist die eine Verbrauchsliste. |
| 2026-12-27 | 338 | opus | dev | fit | Resource | hard: Gruendung, Altstaende, Handel, Playthrough |
| 2026-12-27 | 338 | opus | qa | pitfall | Resource | Einmalige Vorraete: Marker-Spalte innerhalb der Transaktion erneut pruefen; generatePlanet() hat keine Vorkommen (falsches Aussterben in Probes). |
| 2026-12-27 | 338 | opus | qa | fit | Resource | right: Altstaende, Langlauf |
| 2026-12-27 | 340 | opus | dev | pitfall | Planet | Bonus auf Raffinerie-Ausstoss nie nach Tick-Nummer verteilen: TickLength::yieldInTick(); neue Unlock-Eintraege auch in die Forschungsbeschreibung; BuildBuildingCommandService::findSiteBlocker() ist die Stelle fuer Bauplatzregeln. |
| 2026-12-27 | 340 | opus | dev | fit | Planet | right: Ertrag und Durchsatz trennen |
| 2026-12-27 | 241 | sonnet | qa | pitfall | Resource | yieldInTick() haengt an der Tick-Nummer: wer nur an Glueckstakten produzieren laesst (Lagergrenze), verdoppelt die Ausbeute (351). |
| 2026-12-27 | 340 | opus | qa | fit | Planet | right: Bauregeln, Rundung |
| 2026-12-27 | 348 | opus | dev | pitfall | Crew | Automatik: nur selbst Gefoerdertes ist Ueberschuss; Route nicht auf 100 % fuellen; vor Schiffsbindung Tank pruefen; im Tick erzeugte IDs deterministisch (uuid5 aus Post, Art, Tickzeit). |
| 2026-12-27 | 348 | opus | dev | gap | Crew | Ticket nannte Ausbildungszeit und den Konflikt Halbregel/erstes Kraftwerk nicht. |
| 2026-12-27 | 348 | opus | dev | fit | Crew | hard: Planer brauchte mehrere 30-Tage-Laeufe |
| 2026-12-28 | 348 | opus | qa | pitfall | Crew | TradeRoute::pause() ignoriert einen zweiten Grund: die Pause des Spielers muss die der Automatik ueberschreiben; 30-Tage-Laeufe auch mit winzigen Planeten. |
| 2026-12-28 | 348 | opus | qa | fit | Crew | hard: lange Simulationen |
| 2026-12-28 | 349 | opus | dev | pitfall | Crew | Schiffstanks zehren vom Kolonievorrat (Deadlock mit Routenpause); Reserve kann groesser als das Depot sein; AdjustableClock::advance statt reset im Test. |
| 2026-12-28 | 349 | opus | dev | fit | Crew | hard: Planer, Handel, mehrtaegige Laeufe |
| 2026-12-28 | 349 | opus | qa | pitfall | Crew | Mindestladung immer gegen das Maximum der Quelle (Lagergrenze minus Reserve) und den Platz am Ziel pruefen; isEnding() in jedem Wartezustand; Ware x Schiffsgroesse 8 Tage durchspielen. |
| 2026-12-28 | 349 | opus | qa | fit | Crew | hard: mehrtaegige Laeufe |
| 2026-12-28 | 349 | opus | dev | pitfall | Crew | new Ship() hat Laderaum 0 ohne cargoVolumeCapacity; Ziel in Langlaeufen mehrmals am Tag leeren, sonst verdeckt das volle Lager die Lieferrate. |
| 2026-12-28 | 349 | opus | qa | pitfall | Crew | RouteLoad::isUrgent umgeht jede Mindestladung; ist die Ware auch Tankvorrat (Sauerstoff), fressen Kleinstfluege den Ueberschuss. In Langlaeufen Fluege je Tag mitzaehlen. |
| 2026-12-28 | 349 | opus | dev | pitfall | Crew | Dringlichkeits-Abkuerzungen um Mindestladungen sind riskant, wenn die Ware Treibstoff ist; Fallback-Grund 'Schiff zu klein' muss pruefen, ob der Rat hilft. |
| 2026-12-28 | 349 | opus | qa | pitfall | Crew | Startgrenze = voller Laderaum ist bei Bruchvolumen (Nahrung 1,2; Kohle 1,8; Barren 1,5) unerreichbar; Kolonien im Nachbarsystem testen (grosse Tanks). |
| 2026-12-28 | 349 | opus | qa | fit | Crew | hard: drei Ablehnungen |
| 2026-12-28 | 345 | sonnet | dev | pitfall | Planet | Stellen (positions) statt assigned: Regeln auf free() gegen Hungerfaelle pruefen, auch Neusiedlung und GovernorPlanner::findBlocker() (eigene Arbeiterpruefung). |
| 2026-12-28 | 345 | sonnet | dev | fit | Planet | hard: Hunger, Neusiedlung, Gouverneur |
| 2026-12-28 | 354 | sonnet | dev | fit | Trade | easy: portierter Fix |
| 2026-12-28 | 345 | sonnet | qa | pitfall | Planet | Abfluege (removeBound) koennen eine ausgehungerte Heimat leeren und per Aussterbe-Regel die Stellen vergessen (273). |
| 2026-12-28 | 345 | sonnet | qa | fit | Planet | hard: viele Stellen |
| 2026-12-28 | 346 | opus | dev | pitfall | Fleet | Faellige Auftraege nach Faelligkeit buchen (DueOrderService), nicht nach Art; startNext() braucht das aeussere Ende als latest. |
| 2026-12-28 | 346 | opus | dev | fit | Fleet | right: Reihenfolge brauchte Urteil |
| 2026-12-28 | 346 | opus | qa | pitfall | Fleet | Von globaler auf Spieler-Abfrage umgestellt: Test mit zweitem Spieler noetig, sonst bleibt Ueberspringen unbemerkt. |
| 2026-12-28 | 346 | opus | qa | fit | Fleet | right: Buchungsreihenfolge |
| 2026-12-28 | 347 | sonnet | dev | pitfall | Trade | SQLite in Tests prueft keine Fremdschluessel: tests/Integration/EnforcesForeignKeys nutzen, wenn Entitaeten geloescht werden. |
| 2026-12-28 | 347 | sonnet | dev | fit | Trade | right: ein Aufruf plus Tests |
| 2026-12-28 | 347 | sonnet | qa | fit | Trade | easy: ein Aufruf |
| 2026-12-28 | 343 | sonnet | dev | pitfall | Demo | tests/Controller/ResearchPageTest faehrt auch die Konsole; Endlosschleife kommt vom Menue-Default Status, sobald Eingaben ausgehen. |
| 2026-12-28 | 343 | sonnet | dev | fit | Demo | right: mechanisch |
| 2026-12-28 | 343 | sonnet | qa | pitfall | Demo | app:demo:run per Pipe ohne 'Beenden' laeuft im Container weiter; Eingaben mit Beenden beenden und docker ps pruefen. |
| 2026-12-28 | 343 | sonnet | qa | fit | Demo | right: breit, mechanisch |
| 2026-12-28 | 356 | sonnet | dev | pitfall | Demo | setValidator auf ChoiceQuestion ersetzt das Mehrfachauswahl-Parsing; fuer optionale Mehrfachauswahl 'keine' als Default wie chooseEscorts. |
| 2026-12-28 | 355 | sonnet | dev | fit | Crew | right: klein |
| 2026-12-28 | 356 | sonnet | dev | fit | Demo | right: klein |
| 2026-12-28 | 355 | sonnet | qa | fit | Crew | right: klein |
| 2026-12-28 | 356 | sonnet | qa | fit | Demo | right: klein |
| 2026-12-28 | 357 | opus | dev | pitfall | Planet | InteractiveDemoCommand: dispatch() macht vorher geladene Entities veraltet, vor dem Lesen neu laden; Ship::unloadResourceCargo wirft bei Menge 0. |
| 2026-12-28 | 357 | opus | dev | aha | Planet | tests/Playthrough/run.php findet Endlosschleifen, die die Suite nicht sieht. |
| 2026-12-28 | 357 | opus | po | gap | Planet | Ticket nannte weder Gruendungsfracht noch Demo-Startbestand noch den Gebaeudestand fuer AC 10. |
| 2026-12-28 | 357 | opus | dev | fit | Planet | hard: Anteil beruehrt jeden Lagerzugang, Gouverneur, Routen und 35 Fixtures |
| 2026-12-28 | 357 | opus | tester | pitfall | Planet | Die Eisenmine vom Claim ist Stufe 5 (50 m3 je Stufe); setLevel(4) verkleinert das Lager. |
| 2026-12-28 | 357 | opus | tester | fit | Planet | right: gezielte Luecken-Tests |
| 2026-12-28 | 357 | opus | qa | pitfall | Planet | Nach Aenderung einer Grenzregel auch nach 'Vorgabe' und 'anheben' in docs und wiki suchen, nicht nur nach alten Prozentwerten. |
| 2026-12-28 | 357 | opus | qa | fit | Planet | hard: alle Lagerzugaenge und beide Oberflaechen |
| 2026-12-28 | 353 | opus | dev | pitfall | Trade | Langlaeufe: Schiffe tanken Wasser, Nahrung, Sauerstoff an der Quelle, alle drei auffuellen; Ziele ohne Raumhafen nehmen nur 5er-Lose. |
| 2026-12-28 | 353 | opus | dev | fit | Trade | right: Stillstandsfaelle und Matrix |
| 2026-12-28 | 353 | opus | qa | pitfall | Trade | Neue Routen fliegen sofort: Tests fuer 'wartet unter 10 %' brauchen ein frisches lastDepartureAt. |
| 2026-12-28 | 353 | opus | qa | fit | Trade | right: Startregel, Lose und Wartegruende |
| 2026-12-29 | 358 | opus | dev | pitfall | Trade | Ship::maxAddableResource() rounds used hold up to whole m3 on every load, so the last unit of oxygen did not fit and the route paused with OUT_OF_RANGE. Use RouteSupplies::volumeOf() (round up, +1 m3 per resource). |
| 2026-12-29 | 358 | opus | dev | pitfall | Trade | The flight router counts water, food and oxygen in the hold as range; planning with cargo aboard picks a direct flight that eats the return supply. RoundTripPlanner plans with empty ship copies. |
| 2026-12-29 | 358 | opus | dev | pitfall | Trade | StockChangesOnlyInLedgerTest also flags changes on detached ship copies; use StockLedger there too. |
| 2026-12-29 | 358 | opus | dev | aha | Trade | consumption_permille = 0 marks an emergency flight without another column. |
| 2026-12-29 | 358 | opus | dev | gap | Trade | Ticket did not say when a hand-flown fleet counts as stuck, whether single trips carry return supplies, or how stopovers behave. |
| 2026-12-29 | 358 | opus | dev | fit | Trade | right: tank, hold, router and route states interact |
| 2026-12-29 | 358 | opus | doc | aha | Trade | Trade rules live in three places (reference/trade.md, reference/fleets.md Zwischenstopps, wiki Handel.md); a rule change needs a grep for the old phrase across docs/wiki and docs/development/reference. |
| 2026-12-29 | 358 | opus | doc | pitfall | Trade | Existing wiki prose (Handel.md) still stated the old rule; check for contradicting text, not only for a place to add the new one. |
| 2026-12-29 | 358 | opus | doc | fit | Trade | right: judging which old wiki text is contradicted needed care |
| 2026-12-29 | 358 | opus | tester | pitfall | Trade | A hand-flown flight with stopovers is briefly isDocked() at the stop; wait-until-docked helpers must also check getRouteDestination() === null (RoundTripWorld::advanceUntilDocked). |
| 2026-12-29 | 358 | opus | tester | pitfall | Trade | A fleet arriving with an empty tank gets strandedSince in the arrival tick; count the 96 ticks from getStrandedSince(). |
| 2026-12-29 | 358 | opus | tester | pitfall | Trade | A long-running route with a non-consumed good fills the target storage and then waits legitimately; empty the target each tick or a 'still trips' assertion fails. |
| 2026-12-29 | 358 | opus | tester | aha | Trade | tests/Trade/RoundTripWorld.php with tests/Governor/GovernedColonies.php gives distance-based route and governor worlds; move a colony with SolarSystem::addPlanet. |
| 2026-12-29 | 358 | opus | tester | fit | Trade | right: stranded clock and stopover timing needed care |
| 2026-12-29 | 358 | opus | qa | pitfall | Trade | InsufficientShipSuppliesException with port=null (route WAY_BACK) produces the 'only at your own planets' text even at own colonies. |
| 2026-12-29 | 358 | opus | qa | gap | Trade | Ticket did not say whether a hand-flown fleet may stay at a dry colony after the emergency flight, or whether the player is warned before cargo is lost (now ticket 366). |
| 2026-12-29 | 358 | opus | qa | pitfall | Trade | paratest --log-junit /dev/stdout crashes in the JUnit writer; write to a file or omit. |
| 2026-12-29 | 358 | opus | po | pitfall | Trade | Doc-writer's new ships.md table stated the opposite of AC2; check each new doc sentence against the AC it describes. StrandedLongRunTest costs about 110 s of the suite. |
| 2026-12-29 | 358 | opus | qa | fit | Trade | right: interacting flight, tank, hold and tick states |
| 2026-12-29 | 349 | opus | dev | pitfall | Crew | Fixed supply thresholds (TANK_STOCK 200) deadlock once a trip needs more; a colony producing exactly its use stays below the need forever. |
| 2026-12-29 | 349 | opus | dev | pitfall | Crew | RoundTripPlanner::plan() costs about 23 ms with 13 planets; called every tick it took 65% of the runtime. Use FlightPlanner::flight() for estimates. |
| 2026-12-29 | 349 | opus | dev | pitfall | Crew | Since 357 a good without a deposit has a 0% bulk share at the target; tests need setBulkShares(). |
| 2026-12-29 | 349 | opus | dev | aha | Crew | paratest distributes whole classes, so split long matrices by class. |
| 2026-12-29 | 349 | opus | dev | gap | Crew | Ticket did not say whether a daily rest below the start limit counts as reached. |
| 2026-12-29 | 349 | opus | dev | fit | Crew | hard: 25 merge conflicts, deadlock only visible in multi-day matrix runs |
| 2026-12-29 | 349 | opus | doc | pitfall | Crew | A new migration needs a row in reference/persistence.md besides the file lists in trade.md/governor.md; 349's row was missing. |
| 2026-12-29 | 349 | opus | doc | fit | Crew | right: proofread by grepping symbol names |
| 2026-12-29 | 349 | opus | tester | pitfall | Crew | Ship cargo of the task good that the source cannot take back bypasses the daily amount (GovernorTaskPlanner::largestFirst, unloadGoods). |
| 2026-12-29 | 349 | opus | tester | pitfall | Crew | iron_ore takes 2 m3; bulk goods fill a target only up to getStorageLimitQuantity, not getStorageCapacityQuantity. |
| 2026-12-29 | 349 | opus | tester | aha | Crew | TradeRouteLoadPlanner::plan() is testable without a database (in-memory planets, TradeRoute::createDaily); --log-junit=var/x.xml gives per-class timings. |
| 2026-12-29 | 349 | opus | tester | fit | Crew | hard: defect only shows across multi-step state |
| 2026-12-29 | 349 | opus | dev | pitfall | Crew | Capping what is loaded is not enough when cargo can stay on board; the daily limit must also apply at unload (TradeRoute deliverable). |
| 2026-12-29 | 349 | opus | qa | aha | Crew | Balance probes over many combinations can run in a scratch copy (docker compose run -v copy:/probe -w /probe) without touching the repo. |
| 2026-12-29 | 349 | opus | qa | pitfall | Crew | In GovernorTaskMatrixTestCase the amount is passed as '$good, self::PER_DAY'; a probe must replace that exact call or silently runs at 1000. |
| 2026-12-29 | 349 | opus | po | gap | Crew | Ticket set no runtime budget for the matrix AC; the suite grew from 5 to about 9 minutes. |
| 2026-12-29 | 349 | opus | qa | fit | Crew | hard: multi-day state |
| 2026-12-30 | 364 | opus | dev | pitfall | Planet | Reapplying wip/364 brought test fixtures tuned to 14,000 m3 per HQ level (setAmount(12000), HQ level 10, 70 ticks). When a balance value changes back, compare fixtures with main instead of only fixing red tests. |
| 2026-12-30 | 364 | opus | dev | aha | Planet | FirstUpgradesFitStorageTest::test_hq_volume_is_the_smallest_that_keeps_the_rule computes the needed value itself; after changes to costs, shares or volumes it shows the new HQ value. |
| 2026-12-30 | 364 | opus | dev | aha | Planet | The new shipyard (200 aluminium ore) now fits the home planet's start share (271); its upgrade to level 2 (300) does not at HQ level 1. |
| 2026-12-30 | 364 | opus | dev | gap | Planet | The older decision 'Geltung der Regel' and the 'Lagerhaus' wording remain in the ticket although 'Nur Grundgebaeude' makes the warehouse part pointless. |
| 2026-12-30 | 364 | opus | dev | fit | Planet | right: small code change, recalculation touched many tests and doc numbers |
| 2026-12-30 | 364 | opus | doc | aha | Planet | The ADR index is append-only: superseded facts go into the 'Ueberholt' table plus a new dated Log row; old rows are not rewritten. |
| 2026-12-30 | 364 | opus | doc | aha | Planet | Cost numbers in the docs can be checked without tests: levelFactor() in BuildingCostConfig and ResourceVolumeConfig are enough for every table and wiki figure. |
| 2026-12-30 | 364 | opus | doc | fit | Planet | right: bounded proofread against a few code constants |
| 2026-12-30 | 364 | opus | tester | aha | Planet | An order placed before a price change can be simulated with setLevel(n) plus setFinishedAt(now + 1h), without dispatching a command (CancelBuildCommandServiceTest). |
| 2026-12-30 | 364 | opus | tester | pitfall | Planet | RESEARCH_LAB has its own upgrade base (upgradeCosts in BuildingCostConfig); 'old price = base * 2^N' loops must handle it, not skip it. |
| 2026-12-30 | 364 | opus | tester | gap | Planet | Full suite now takes up to 11.5 min, longer than the 10 min foreground limit; start it in the background. |
| 2026-12-30 | 364 | opus | tester | fit | Planet | easy: AC tests existed, review plus two small additions |
| 2026-12-30 | 364 | opus | qa | aha | Planet | tests/Playthrough/run.php takes over 3 min while the full suite runs alongside (about 1.5 min alone); run it in the background then. |
| 2026-12-30 | 364 | opus | qa | gap | Planet | The fit rule counts one level-1 mine per deposit; a fresh colony has fewer mines, so wiki claims 'fits up to level 4' need that condition. |
| 2026-12-30 | 364 | opus | qa | fit | Planet | right: small code change, balance rule and refund safety needed many checks |
| 2026-12-30 | 363 | opus | dev | pitfall | Galaxy | A console test whose target is missing from a ChoiceQuestion does not fail, it loops until 128 MB are used and aborts the whole paratest run (RouteConsoleTest). |
| 2026-12-30 | 363 | opus | dev | pitfall | Galaxy | Every DemoSession::getOrCreatePlayer() call reloads the save and drops unflushed changes; in WebTestCases fetch the player once, then flush. |
| 2026-12-30 | 363 | opus | dev | pitfall | Galaxy | A data migration that needs a new column must be separate from the one adding it through the Schema API. |
| 2026-12-30 | 363 | opus | dev | aha | Galaxy | A check in MoveFleetCommandService::find() and ColonizePlanetCommandService::plan() covers action, preview and suggestions together. |
| 2026-12-30 | 363 | opus | dev | aha | Galaxy | For a new rule on flight targets, adapt the private planet() fixture helpers; that fixed most of 60+ broken tests at once. |
| 2026-12-30 | 363 | opus | dev | gap | Galaxy | Ticket did not say that nearly all flight tests and playthrough scripts use unexplored targets (largest part of the work); names of undiscovered systems in route previews are not covered. |
| 2026-12-30 | 363 | opus | dev | fit | Galaxy | hard: small rule, but flights, colonising, world run, console, web, save upgrade, scripts and about 20 test files |
| 2026-12-30 | 363 | opus | po | gap | Galaxy | Fleet preview and console still name undiscovered systems on multi-jump routes; follow-up draft. |
| 2026-12-30 | 363 | opus | doc | pitfall | Galaxy | A [[Page/Text]] link inside a wiki table cell splits the row; escape the pipe. |
| 2026-12-30 | 363 | opus | doc | gap | Galaxy | docs/wiki/POI.md says POIs are visible once a system is discovered, but GalaxyOverviewService has no POI path; needs a check. |
| 2026-12-30 | 363 | opus | doc | aha | Galaxy | md_lint does not check anchors; verify #links against headings by hand. |
| 2026-12-30 | 363 | opus | doc | fit | Galaxy | right: docs only, about 20 pages with code checks |
| 2026-12-30 | 363 | opus | tester | pitfall | Galaxy | SQLite CREATE TABLE AS SELECT yields type NUM and DBAL introspection fails; fake old tables with explicit column types (ExploredSystemsUpgradeTest). |
| 2026-12-30 | 363 | opus | tester | aha | Galaxy | The migration down/up pattern of StrandedColumnsUpgradeTest also works for data migrations: call up(new Schema()) and execute each getSql() query. |
| 2026-12-30 | 363 | opus | tester | aha | Galaxy | FleetController place() returns 404 before the game action runs, so web tests cannot prove the service check; use a command bus test. |
| 2026-12-30 | 363 | opus | tester | gap | Galaxy | AC9 does not say whether the departure rim of an in-flight fleet counts as in use; ExploredSystemsUpgrade counts origin rims only for docked fleets. |
| 2026-12-30 | 363 | opus | tester | fit | Galaxy | right: AC5 and AC9 needed every target and source to fail on its own |
| 2026-12-30 | 363 | opus | qa | gap | Galaxy | Removing markDiscovered and changing visibility left stale lines in poi.md, POI.md, player.md, demo.md, discovery.md; grep for removed method names and 'entdeckt' after such a change. |
| 2026-12-30 | 363 | opus | qa | fit | Galaxy | right: opus suits: new state, save upgrade, target checks in many places |
| 2026-12-30 | 230 | sonnet | dev | aha | Planet | use App\Tests\Tick\WorldSnapshots gives dump(), a full-database 'nothing changed' assertion. |
| 2026-12-30 | 230 | sonnet | dev | aha | Planet | To show a test fails without a fix, mount a mutated file over the original with docker compose run -v copy:/var/www/html/src/...:ro; the working tree stays untouched. |
| 2026-12-30 | 230 | sonnet | dev | gap | Planet | Ticket 230 (2026-12-24) was never re-checked after T-294 and T-363 had fixed it. |
| 2026-12-30 | 230 | sonnet | dev | fit | Planet | right: no production change, only tests and docs |
| 2026-12-30 | 230 | sonnet | qa | aha | Planet | tests/Planet/Command/ColonyLocationTest.php (refusal data provider plus full dump() before/after flush) is a template for 'refusal changes nothing' ACs. |
| 2026-12-30 | 230 | sonnet | qa | fit | Planet | right: tests and docs confirming earlier fixes |
| 2026-12-30 | 230 | sonnet | po | gap | Planet | Old architecture-review tickets (2026-12-24) may be fixed by later work; check the code before assigning. |
| 2026-12-30 | 234 | sonnet | dev | pitfall | Tick | A mutation calling TickEngine::process() without flush changes no stocks because advanceTo clears the EntityManager, so assertions pass falsely; use TickEngine::run(). |
| 2026-12-30 | 234 | sonnet | dev | gap | Tick | Ticket described the bug as open although notPositive guard and T-209 had fixed it; other architecture-review tickets may be stale too. |
| 2026-12-30 | 234 | sonnet | dev | fit | Tick | easy: check of current code, one test file, two doc lines |
| 2026-12-30 | 234 | sonnet | qa | pitfall | Tick | 'No yield between ticks' is not true for salvage: SalvageSettlement books partial time on stop, retarget and departure. |
| 2026-12-30 | 234 | sonnet | qa | fit | Tick | easy: one test file, two doc paragraphs |
| 2026-12-31 | 235 | sonnet | dev | gap | Ship | Ticket 235 (2026-12-24) was already fixed by T-342/T-287 and never re-checked; check architecture-review bug tickets against HEAD before delivery. |
| 2026-12-31 | 235 | sonnet | dev | aha | Ship | Every departure goes through FleetRouteService::takeOff(), so 'what happens when a ship leaves' rules belong there. |
| 2026-12-31 | 235 | sonnet | dev | fit | Ship | easy: verification only, no code change |
| 2026-12-31 | 235 | sonnet | tester | pitfall | Ship | A flight to another system in a test throws InterSystemTravelLockedException unless PlayerResearch 'ftl_hyperdrive' level 1 is persisted. |
| 2026-12-31 | 235 | sonnet | tester | aha | Ship | seedFleet(..., ownTarget: true) plus $target->setSolarSystem($other) gives an explored foreign system without a discovery record (SalvageCommandTest). |
| 2026-12-31 | 235 | sonnet | tester | fit | Ship | easy: one test from existing helpers |
| 2026-12-31 | 235 | sonnet | qa | aha | Ship | Mutation-check without touching the repo: docker compose run -v <copy>:/var/www/html/src/...:ro php vendor/bin/phpunit --filter <test>. |
| 2026-12-31 | 235 | sonnet | qa | fit | Ship | easy: verification plus one test |
| 2026-12-31 | 237 | sonnet | dev | gap | Resource | Ticket 237 (2026-12-24) was already implemented by T-213, T-257, T-327, T-357; its 'test fails without fix' AC can only be shown by mutation. |
| 2026-12-31 | 237 | sonnet | dev | pitfall | Resource | WorldAdvanceCommand calls StockLedger::reset(), so storage overflow in the background run expires without any notice. |
| 2026-12-31 | 237 | sonnet | dev | aha | Resource | tests/Integration/StockBookingE2ETest.php has fixtures for storage-limit tests from a real game start. |
| 2026-12-31 | 237 | sonnet | dev | fit | Resource | easy: verification only |
| 2026-12-31 | 237 | sonnet | tester | pitfall | Resource | Bulk unload is capped before StockLedger::credit() (getUnloadableQuantity); only a non-bulk unload test notices a missing cap in credit(). |
| 2026-12-31 | 237 | sonnet | tester | aha | Resource | Planet::physicalRoom(type, now) gives free units, so a warehouse can be filled to an exact room. |
| 2026-12-31 | 237 | sonnet | tester | fit | Resource | easy: one test in existing file |
| 2026-12-31 | 237 | sonnet | qa | fit | Resource | easy: verification plus one test |
| 2026-12-31 | 238 | sonnet | dev | pitfall | Ship | CrewRepository::findIdleByPlayer returns every crew type; captain checks must use findIdleCaptain. |
| 2026-12-31 | 238 | sonnet | dev | gap | Ship | Ticket 238 does not cover UnassignCrewCommand freeing a captain from a combat ship; noted in 239. |
| 2026-12-31 | 238 | sonnet | dev | fit | Ship | right: one service plus one repository method |
| 2026-12-31 | 238 | sonnet | doc | gap | Ship | Ticket did not state when the captain is bound (at build start); a ticket line saves a code read. |
| 2026-12-31 | 238 | sonnet | doc | fit | Ship | easy: three small doc edits |
| 2026-12-31 | 238 | sonnet | tester | pitfall | Ship | The ships-built counter is Player::getStatsShipsBuilt(), written through recordShipBuilt(). |
| 2026-12-31 | 238 | sonnet | tester | fit | Ship | right: a few tests in one class |
| 2026-12-31 | 238 | sonnet | qa | gap | Ship | Wiki text about mechanics that are not playable yet (combat ships) must be marked 'geplant'. |
| 2026-12-31 | 238 | sonnet | qa | fit | Ship | easy: one service, one repository method |
| 2026-12-31 | 361 | opus | dev | pitfall | Planet | Test fixtures with 0-pop colonies now become ruins (trait tests/Planet/KeepsEmptyColonies); RoundTripWorld::$home was not marked as home. |
| 2026-12-31 | 361 | opus | dev | pitfall | Planet | Ownership loss: ships without a fleet and crews bound at a lost planet must be moved, or they are stuck or cost the next owner. |
| 2026-12-31 | 361 | opus | dev | aha | Planet | Checking state (0 pop) every tick instead of hooking the death also covers old saves and people who leave. |
| 2026-12-31 | 361 | opus | dev | gap | Planet | Ticket named passengers as a way back although no UI for them exists, and did not say what happens to ships, crews and probes. |
| 2026-12-31 | 361 | opus | dev | fit | Planet | right: about 40 production files, ownership side effects |
| 2026-12-31 | 361 | opus | doc | gap | Planet | Repair tickets should name the reference section (buildings.md Repair-Mechanik had stale cost/cooldown text). |
| 2026-12-31 | 361 | opus | doc | aha | Planet | Many small doc edits go fastest as one Python script with exact-count replacements, then one md_lint run. |
| 2026-12-31 | 361 | opus | doc | fit | Planet | hard: about 17 pages, facts from a 60-file diff |
| 2026-12-31 | 361 | opus | tester | pitfall | Planet | Ruin age counts from the death tick (kill + 900 s); 'day 18 after the kill' is ruin day 17. |
| 2026-12-31 | 361 | opus | tester | pitfall | Planet | Short early build durations finish jobs before the next tick; set finishedAt explicitly to test running jobs. |
| 2026-12-31 | 361 | opus | tester | aha | Planet | tests/Planet/RuinWorld.php: player with supplied home, ruins via the real world tick, passToRuinDay(). |
| 2026-12-31 | 361 | opus | tester | gap | Planet | Ticket did not say what upgrading a damaged building does to the new level's condition. |
| 2026-12-31 | 361 | opus | tester | fit | Planet | right: many side effects, precise rules |
| 2026-12-31 | 361 | opus | qa | pitfall | Planet | StockLedger::rehomeCrew binds min(crew, free) but Ship::populationAssigned stays full, so loseShipPopulation unbinds home workers; partial binding needs the bound number stored. |
| 2026-12-31 | 361 | opus | qa | aha | Planet | Compare Population::getPositions() with Workforce::boundIn($planet) before and after an ownership change to find gifted or lost workers. |
| 2026-12-31 | 361 | opus | po | gap | Planet | Ticket did not say what happens to a dead colony's crews when home has no free residents. |
| 2026-12-31 | 361 | opus | qa | fit | Planet | right: ownership side effects needed opus, one slipped |
| 2026-12-31 | 361 | opus | dev | pitfall | Planet | Whenever a binding is capped (rehomeCrew), persist the number actually bound and release only that. |
| 2026-12-31 | 361 | opus | dev | pitfall | Planet | A colony ship takes 1920 food from its start planet; a test home starves within a day unless resupplied. |
| 2026-12-31 | 361 | opus | qa | aha | Planet | ColonyRuinTest::nearlyFullHomes is a reusable data provider for partial-binding cases. |
| 2026-12-31 | 361 | opus | qa | fit | Planet | right: small rework |
| 2026-12-31 | 366 | sonnet | dev | pitfall | Trade | tests/Trade/RoundTripWorld.php never calls markAsHome() on its home, so home-dependent rules behave differently there. |
| 2026-12-31 | 366 | sonnet | dev | pitfall | Trade | ShipTankService checks don't know the flight target; hand flights (FleetRouteService::launch) and previews (assertCanStart, FlightRouter::route) each need the flag. |
| 2026-12-31 | 366 | sonnet | dev | gap | Trade | Ticket did not say whether an owned route source or the home planet is the destination for fresh or emergency-flown route fleets (route source kept). |
| 2026-12-31 | 366 | sonnet | dev | fit | Trade | right: upper end for sonnet, several throw sites |
| 2026-12-31 | 366 | sonnet | doc | gap | Trade | Tickets should state the order of destination candidates and name the file of a message they mean. |
| 2026-12-31 | 366 | sonnet | doc | fit | Trade | right: three pages |
| 2026-12-31 | 366 | sonnet | tester | pitfall | Trade | TRANSPORT_SMALL holds 96 ticks of supplies; at 4 steps in RoundTripWorld a hold-too-small fixture hits the tank refusal, use 3 steps. |
| 2026-12-31 | 366 | sonnet | tester | aha | Trade | StrandedFleetService::runTickForPlayer() sets strandedSince without advancing the world, handy for warning tests. |
| 2026-12-31 | 366 | sonnet | tester | fit | Trade | right: several refusal paths |
| 2026-12-31 | 366 | sonnet | qa | gap | Trade | When a ticket narrows a rule in the docs, replace the old sentence instead of appending a restriction. |
| 2026-12-31 | 366 | sonnet | qa | aha | Trade | The full paratest run (about 8.5 min) exceeds the foreground limit; redirect to a log and wait for the completion notice. |
| 2026-12-31 | 366 | sonnet | qa | fit | Trade | right: contained rule change plus texts |
| 2026-12-31 | 367 | sonnet | dev | pitfall | Balance | Report.php takes medians only over galaxies every scenario finished; take numbers for measurement pages from the report output, never by hand. |
| 2026-12-31 | 367 | sonnet | dev | aha | Balance | Re-measure old states: git archive <sha> into scratchpad, lay the new Report.php over it, docker run with vendor mounted read-only (no symlink). |
| 2026-12-31 | 367 | sonnet | dev | fit | Balance | right: small report change |
| 2026-12-31 | 367 | sonnet | qa | pitfall | Balance | tests/Playthrough/run.php takes over 3 minutes now (handbook says 1.5); start it in the background. |
| 2026-12-31 | 367 | sonnet | qa | fit | Balance | right: small report change |
| 2026-12-31 | 369 | sonnet | dev | pitfall | - | The wiki has no Kunstharz or Tritium pages; link [[Rohstoff/...]]. |
| 2026-12-31 | 369 | sonnet | dev | pitfall | - | Tests claiming many galaxies in one database pick the newest via positionX >= home.positionX. |
| 2026-12-31 | 369 | sonnet | dev | fit | - | right: one place in generation plus test and docs |
| 2026-12-31 | 369 | sonnet | qa | gap | - | reference/player.md (Bootstrap ClaimStartPlanet) also describes galaxy generation. |
| 2026-12-31 | 369 | sonnet | qa | fit | - | right: one method plus test |
| 2026-12-31 | 279 | opus | dev | pitfall | - | A TickProcessor that changes more than the planet copy also runs in TickPreviewService; check StockLedger::isTrial() first. |
| 2026-12-31 | 279 | opus | dev | pitfall | - | Hold size is stored per ship: a bonus must update existing ships and new builds. GermanConsoleTest and ResearchPageTest need every new menu item and nav link. |
| 2026-12-31 | 279 | opus | dev | aha | - | Player-wide flight modifiers belong in Drives (DriveService); router, governor, routes and previews read them there. |
| 2026-12-31 | 279 | opus | dev | aha | - | Reachability can be tested by resolving cost, unlock, refinement, research and deposit configs until nothing new appears. |
| 2026-12-31 | 279 | opus | dev | gap | - | Ticket did not say whether probes get the flight bonus or existing ships the bigger hold. |
| 2026-12-31 | 279 | opus | dev | fit | - | right: many places, hints named the traps |
| 2026-12-31 | 279 | opus | doc | gap | - | New consumers of goods also make wiki/Erzeugnis.md and the hold table in wiki/Raumschiff.md stale. |
| 2026-12-31 | 279 | opus | doc | fit | - | right: many pages, clear code |
| 2026-12-31 | 279 | opus | tester | pitfall | - | Console pick() numbers choices by position ('1' can mean Zurueck); feed CommandTester the label. |
| 2026-12-31 | 279 | opus | tester | pitfall | - | In GovernedColonies raise the home population cap before built() for high-level buildings. |
| 2026-12-31 | 279 | opus | tester | aha | - | tests/Stargate/StargateWorld::completeUpTo() finishes stages via real commands; StargateReachabilityTest::closure() solves reachability. |
| 2026-12-31 | 279 | opus | tester | fit | - | right: several areas, hints helped |
| 2026-12-31 | 279 | opus | qa | pitfall | - | TradeRouteDepartures::stateOf() remembers flights by research, planets, tank and cargo; a bonus that changes supplies per flight must be added there. |
| 2026-12-31 | 279 | opus | qa | pitfall | - | TradeRouteLoadPlanner::MIN_LOAD is a share of the hold, so bigger holds raise route start thresholds. |
| 2026-12-31 | 279 | opus | qa | aha | - | Deriving rewards from the number of finished stages (StargateBonuses::sumOf) rules out double rewards. |
| 2026-12-31 | 279 | opus | qa | fit | - | right: many places, hints named traps |
| 2026-12-31 | 370 | opus | dev | pitfall | - | SystemPlacementService queries only see flushed systems; OuterClusterService::open() must flush or two players' blocks overlap. |
| 2026-12-31 | 370 | opus | dev | pitfall | - | StargatePageTest and StargateStageTest hardcode the number of stages. |
| 2026-12-31 | 370 | opus | dev | aha | - | HomeDistance::label() and Planet::getEffectiveMiningMultiplier() are single seams reaching web, console, tick, preview and governors. |
| 2026-12-31 | 370 | opus | dev | gap | - | Ticket did not define distances from colonies outside home, or planet types and special places of the outer cluster. |
| 2026-12-31 | 370 | opus | dev | fit | - | right: many places, central seams existed |
| 2026-12-31 | 370 | opus | doc | aha | - | wiki/Erzeugnis.md and Rohstoff.md list the Stargate goods; changing stage costs (371) updates them too. |
| 2026-12-31 | 370 | opus | doc | fit | - | right: many pages, diff answered everything |
| 2026-12-31 | 370 | opus | tester | pitfall | - | Test schema from metadata names FK/index differently from migrations; calling down() on it fails, drop columns by local columns first. |
| 2026-12-31 | 370 | opus | tester | aha | - | OuterClusterService::open($stranger) after a second ClaimStartPlanet is a cheap 'no leak' fixture. |
| 2026-12-31 | 370 | opus | tester | fit | - | right: many surfaces, helpers existed |
| 2026-12-31 | 370 | opus | qa | aha | - | Throwaway QA tests can live outside the repo: mount with -v <dir>:/qa:ro and run phpunit --do-not-cache-result; tests/ traits autoload. |
| 2026-12-31 | 370 | opus | qa | pitfall | - | ColonyRuinService ends a ruin without buildings and stock at the first decay check; ruin fixtures need stock. |
| 2026-12-31 | 370 | opus | qa | fit | - | right: central seams carried the change |
| 2026-12-31 | 371 | opus | dev | pitfall | - | Tests grant fixed Stargate amounts; searching for old numbers misses some, only the full suite finds them. |
| 2026-12-31 | 371 | opus | dev | pitfall | - | Playthrough: supply buildings take every slot before the mine; distant ice colonies need ore and coal in the colony ship. |
| 2026-12-31 | 371 | opus | dev | pitfall | - | A before/after comparison needs the same script version. |
| 2026-12-31 | 371 | opus | dev | aha | - | run.php --visit=32 also works for A/B/C for rare-visit runs. |
| 2026-12-31 | 371 | opus | dev | gap | - | Ticket did not say whether the window applies outside galaxies 1-8. |
| 2026-12-31 | 371 | opus | dev | fit | - | hard: player script needed several diagnosis rounds |
| 2026-12-31 | 371 | opus | qa | aha | - | Prove playthrough output unchanged: git archive <base> into a temp dir, run run.php there with vendor mounted read-only, diff. |
| 2026-12-31 | 371 | opus | qa | aha | - | run.php --scenario=T --seed=9..16 gives cross-check galaxies; var/playthrough/T<n>.json holds colonies and route states. |
| 2026-12-31 | 371 | opus | qa | fit | - | right: difficulty in player script |
| 2026-12-31 | 380 | sonnet | po | aha | - | tests/Playthrough/wikibot.sh drives the console in a git-archive copy via a FIFO; a sonnet agent reaches Stargate stage 1 in about 170 inputs. |
| 2026-12-31 | 380 | sonnet | po | fit | - | right: sonnet bot is enough |
| 2026-12-31 | 383 | sonnet | dev | pitfall | - | Symfony catches exceptions in a ChoiceQuestion validator and asks again; return null and throw after askQuestion(). Wrong test input loops until memory is exhausted: run console tests with timeout. |
| 2026-12-31 | 383 | sonnet | dev | fit | - | right: one file, many similar places, old tests |
| 2026-12-31 | 385 | sonnet | dev | pitfall | - | Symfony catches exceptions in a ChoiceQuestion validator and asks again; return null and throw after askQuestion(). Wrong test input loops until memory is exhausted: run console tests with timeout. |
| 2026-12-31 | 385 | sonnet | dev | fit | - | right: one file, many similar places, old tests |
| 2026-12-31 | 383 | sonnet | tester | pitfall | - | A question with a default takes it on Enter, feeding the next menu command loops; timeout must run inside the container (host timeout leaves it running). |
| 2026-12-31 | 383 | sonnet | tester | fit | - | right: building a world where every selection is reachable |
| 2026-12-31 | 385 | sonnet | tester | pitfall | - | A question with a default takes it on Enter, feeding the next menu command loops; timeout must run inside the container (host timeout leaves it running). |
| 2026-12-31 | 385 | sonnet | tester | fit | - | right: building a world where every selection is reachable |
| 2026-12-31 | 383 | sonnet | qa | pitfall | - | Selection labels without id are identical for non-unique buildings (depot, mines): add a distinguishing attribute such as the storage kind. |
| 2026-12-31 | 383 | sonnet | qa | fit | - | right: one file, many places |
| 2026-12-31 | 385 | sonnet | qa | pitfall | - | Selection labels without id are identical for non-unique buildings (depot, mines): add a distinguishing attribute such as the storage kind. |
| 2026-12-31 | 385 | sonnet | qa | fit | - | right: one file, many places |
| 2026-12-31 | 368 | sonnet | dev | aha | Galaxy | Flight segment names come only from FleetOverviewService::segmentView(); TradeRouteLoadPlanner::supplyNeed() also drives isShort(), cap the default elsewhere. |
| 2026-12-31 | 368 | sonnet | dev | fit | Galaxy | right: two local fixes |
| 2026-12-31 | 359 | sonnet | dev | aha | Trade | Flight segment names come only from FleetOverviewService::segmentView(); TradeRouteLoadPlanner::supplyNeed() also drives isShort(), cap the default elsewhere. |
| 2026-12-31 | 359 | sonnet | dev | fit | Trade | right: two local fixes |
| 2026-12-31 | 359 | sonnet | po | gap | Trade | AC asked the console to show the default, but the console cannot create trade routes; check which surface has an action before writing the AC. |
| 2026-12-31 | 368 | sonnet | tester | pitfall | Galaxy | Population::grow() stops silently at the cap; setCap() first. A two-jump flight exceeds transport and colony tanks: load supplies as transport cargo. |
| 2026-12-31 | 368 | sonnet | tester | fit | Galaxy | right: two-jump fixtures |
| 2026-12-31 | 359 | sonnet | tester | pitfall | Trade | Population::grow() stops silently at the cap; setCap() first. A two-jump flight exceeds transport and colony tanks: load supplies as transport cargo. |
| 2026-12-31 | 359 | sonnet | tester | fit | Trade | right: two-jump fixtures |
| 2026-12-31 | 368 | sonnet | qa | fit | Galaxy | right: two local fixes |
| 2026-12-31 | 359 | sonnet | qa | fit | Trade | right: two local fixes |
| 2026-12-31 | 270 | opus | dev | escalation | - | Reserve rule derived from HUB populationCost, which is 0 since T-285: the rule is a silent no-op and the dead end is practically unreachable. |
| 2026-12-31 | 270 | opus | po | gap | - | Refined on the old root cause without checking the code/config value; before asking the user, verify the premise (cost values) in the config. |
| 2026-12-31 | 270 | opus | dev | fit | - | hard: ticket premise no longer holds |
| 2026-12-31 | 379 | opus | dev | pitfall | - | Check stops including the return supplies; ships re-plan at every stop (FleetRouteService::nextRoute), so a departure-only rule is lost there. |
| 2026-12-31 | 379 | opus | dev | pitfall | - | A route waiting on dry stops retries every detour each tick; TradeRouteDepartures must remember it. |
| 2026-12-31 | 379 | opus | dev | gap | - | Ticket did not define 'produces' or whether a running route waits or pauses. |
| 2026-12-31 | 379 | opus | dev | fit | - | hard: four places plus memory for waiting routes |
| 2026-12-31 | 379 | opus | doc | gap | - | trade.md named the wrong check for creating routes; verify file references against code. |
| 2026-12-31 | 379 | opus | doc | fit | - | right: bounded, rules read from diff |
| 2026-12-31 | 379 | opus | tester | pitfall | - | FlightRouter orders stops by lowest tank stock: dry-stop fixtures need more stock on the dry planet; Terran planets consume no oxygen. |
| 2026-12-31 | 379 | opus | tester | fit | - | right: world geometry and discriminating fixtures |
| 2026-12-31 | 270 | opus | tester | pitfall | - | FlightRouter orders stops by lowest tank stock: dry-stop fixtures need more stock on the dry planet; Terran planets consume no oxygen. |
| 2026-12-31 | 270 | opus | tester | fit | - | right: world geometry and discriminating fixtures |
| 2026-12-31 | 379 | opus | qa | pitfall | - | TradeRouteDepartures::stateWithStops() must contain every input of RoundTripPlanner::plan(), also the hold size; a stale entry shows as an active route without wait reason. |
| 2026-12-31 | 379 | opus | qa | fit | - | hard: bug in the cache the ticket warned about |
| 2026-12-31 | 270 | opus | qa | fit | - | right: test only |
| 2026-12-31 | 379 | opus | dev | pitfall | - | TradeRouteDepartures compares a hand-built state string: every new input of RoundTripPlanner or FlightRouter::tradeRoute() must be added; prove it by removing the field and seeing the test fail. |
| 2026-12-31 | 379 | opus | dev | fit | - | right: rework: small fix, much reading |
| 2026-12-31 | 379 | opus | qa | fit | - | right: narrow re-check |
| 2026-12-31 | 391 | sonnet | dev | pitfall | - | A changed selection label makes console tests loop until memory runs out and paratest prints no summary; run tests/Demo/Command files one by one. |
| 2026-12-31 | 391 | sonnet | dev | fit | - | right: old tests expected UUIDs |
| 2026-12-31 | 384 | sonnet | dev | pitfall | - | A changed selection label makes console tests loop until memory runs out and paratest prints no summary; run tests/Demo/Command files one by one. |
| 2026-12-31 | 384 | sonnet | dev | fit | - | right: old tests expected UUIDs |
| 2026-12-31 | 386 | sonnet | dev | pitfall | - | A changed selection label makes console tests loop until memory runs out and paratest prints no summary; run tests/Demo/Command files one by one. |
| 2026-12-31 | 386 | sonnet | dev | fit | - | right: old tests expected UUIDs |
| 2026-12-31 | 391 | sonnet | tester | aha | - | GermanConsoleTest::MENU runs every menu action; one assert there checks all success messages and found a leftover UUID. |
| 2026-12-31 | 386 | sonnet | tester | pitfall | - | Steel has a default limit of 25 % and the home warehouse starts partly filled: forecast fixtures silently hit 'full'; zero stocks first. |
| 2026-12-31 | 391 | sonnet | tester | fit | - | right: existing patterns |
| 2026-12-31 | 384 | sonnet | tester | fit | - | right: existing patterns |
| 2026-12-31 | 386 | sonnet | tester | fit | - | right: existing patterns |
| 2026-12-31 | 391 | sonnet | qa | fit | - | right: existing patterns |
| 2026-12-31 | 384 | sonnet | qa | fit | - | right: existing patterns |
| 2026-12-31 | 386 | sonnet | qa | fit | - | right: existing patterns |
| 2026-12-31 | 204 | sonnet | dev | gap | Fleet | An AC assumed a full-hold refusal for salvage that did not exist; verify refusals in code before writing the AC. |
| 2026-12-31 | 207 | sonnet | dev | pitfall | Demo | Web tests would have written into the real var/demo-log.jsonl; services.yaml when@test redirects the action log. |
| 2026-12-31 | 204 | sonnet | dev | fit | Fleet | right: many places, no open design problem |
| 2026-12-31 | 207 | sonnet | dev | fit | Demo | right: many places, no open design problem |
| 2026-12-31 | 207 | sonnet | tester | aha | Demo | Test env-only routes by booting createKernel(['environment' => 'dev']) and reading the router; call restore_exception_handler() after shutdown(). |
| 2026-12-31 | 204 | sonnet | tester | pitfall | Fleet | The demo galaxy puts random fields in the home system; salvage tests need their own SolarSystem with an own planet. |
| 2026-12-31 | 204 | sonnet | tester | fit | Fleet | right: existing patterns |
| 2026-12-31 | 207 | sonnet | tester | fit | Demo | right: existing patterns |
| 2026-12-31 | 204 | sonnet | qa | fit | Fleet | right: existing patterns |
| 2026-12-31 | 207 | sonnet | qa | fit | Demo | right: existing patterns |
| 2026-12-31 | 381 | sonnet | dev | pitfall | - | ScriptPlayer::percentFor() caps at 100: check getStorageCapacityQuantity() before assuming shares fit. |
| 2026-12-31 | 381 | sonnet | dev | aha | - | Diagnose a slow playthrough by timing each visit() and dumping the last Journal events. |
| 2026-12-31 | 381 | sonnet | dev | fit | - | right: one cause in the test script |
| 2027-01-01 | 365 | opus | dev | pitfall | Planet | changed console texts make tests/Demo/Command loop until memory runs out, paratest then aborts without result list; run that folder file by file first |
| 2027-01-01 | 365 | opus | dev | pitfall | Planet | deleting or renaming a test file while paratest runs crashes the whole run |
| 2027-01-01 | 365 | opus | dev | pitfall | Planet | getDurationSeconds() for upgrades counts waiting upgrades for display; at start pass the current level |
| 2027-01-01 | 365 | opus | dev | aha | Planet | using the order ID as building ID gives stable IDs across long and short time jumps |
| 2027-01-01 | 365 | opus | dev | aha | Planet | a OneToMany order collection on Planet lets slot, uniqueness and mine checks see waiting builds without changing callers |
| 2027-01-01 | 365 | opus | dev | gap | Planet | ticket did not say that early builds are much shorter than a tick, so a tick-based start rule costs real time |
| 2027-01-01 | 365 | opus | dev | fit | Planet | right: many places, decisions complete |
| 2027-01-01 | 365 | opus | dev | pitfall | Planet | DueOrderService::nextDue() loops while a due time exists: an order that cannot start must drop out (BuildOrder::blocked) |
| 2027-01-01 | 365 | opus | dev | pitfall | Planet | ConstructionCompletionService removes a finished demolition on load and loses its end time; handle anything starting from that end first |
| 2027-01-01 | 365 | opus | doc | gap | Planet | docs/wiki/Planet.md and reference/research.md may still say logistics_1 adds planets (373 changed it); check |
| 2027-01-01 | 365 | opus | doc | fit | Planet | right: about ten pages, no decision missing |
| 2027-01-01 | 365 | opus | tester | pitfall | Planet | refunds above the storage limit are discarded: keep stocks low in refund tests |
| 2027-01-01 | 365 | opus | tester | pitfall | Planet | HUB needs no workers and never blocks in a no-population fixture; use a mine as blocked head |
| 2027-01-01 | 365 | opus | tester | gap | Planet | AC9 did not say that bulk shares must be shifted besides expanding the warehouse (silicon >70 % of base store) |
| 2027-01-01 | 365 | opus | tester | fit | Planet | right: helpers covered most |
| 2027-01-01 | 365 | opus | qa | pitfall | Planet | queued orders are checked against today's planet state: rules like spaceport/industrial complex must also count waiting demolitions |
| 2027-01-01 | 365 | opus | po | gap | Planet | ticket listed the enqueue checks but not site rules between buildings |
| 2027-01-01 | 365 | opus | qa | fit | Planet | right: one cross-rule interaction missed |
| 2027-01-01 | 365 | opus | dev | pitfall | Planet | Planet::hasSpaceport() is the current state; checks that accept orders need hasLastingSpaceport(), a demolition may be waiting |
| 2027-01-01 | 365 | opus | po | aha | Planet | start rule for queued work: exactly at the end of the previous job, as research does; state it in the ticket |
| 2027-01-01 | 239 | sonnet | dev | pitfall | Battle | battles.attacker_fleet_id/defender_fleet_id block deleting a fleet: call BattleRepository::forgetFleet() first; tests need EnforcesForeignKeys |
| 2027-01-01 | 239 | sonnet | dev | fit | Battle | right: one domain plus fleet |
| 2027-01-01 | 239 | sonnet | qa | pitfall | Battle | fleets are deleted in 7 places (Battle, Trade, Fleet, ColonyFlight, Colonize): any FK to fleets needs all of them (preRemove listener or onDelete SET NULL) |
| 2027-01-01 | 074 | opus | dev | gap | Faction | ticket assumed warships could be built in web/console; only tests could (FleetController never passed a ShipClass). Verify player paths before writing ACs |
| 2027-01-01 | 074 | opus | dev | pitfall | Faction | a new ship option breaks count asserts in FleetPageTest and RefusalPagesTest; a new menu entry needs a case in GermanConsoleTest::MENU |
| 2027-01-01 | 074 | opus | dev | aha | Faction | tests/Battle/NestWorld.php provides fleets and nests for later battle tickets |
| 2027-01-01 | 074 | opus | dev | fit | Faction | right: many places, wrong premise about ship building |
| 2027-01-01 | 074 | opus | qa | pitfall | Faction | app:world:advance does not run the demo save upgrade; test upgrades by mounting a scratch dir over /var/www/html/var (copy var/tailwind too) |
| 2027-01-01 | 392 | sonnet | dev | pitfall | Ship | after making a value random, tests asserting the fixed value must change: NestPageTest and NestConsoleTest (71f124b) |
| 2027-01-01 | 392 | sonnet | dev | pitfall | Ship | every new DomainException needs a RefusalText entry and a case in RefusalTextTest::cases() |
| 2027-01-01 | 392 | sonnet | dev | fit | Ship | right: about six departure paths to guard |
| 2027-01-01 | 392 | sonnet | qa | pitfall | Ship | a new 'ship is busy' state must also go into GovernorExportPlanner::freeTransporters(), which picks ships in the world tick |
| 2027-01-01 | 362 | sonnet | dev | aha | Building | rules in assertBuildable/assertUpgradable cover web, console and governor; only the console build menu builds its own labels |
| 2027-01-01 | 362 | sonnet | dev | fit | Building | right: few places |
| 2027-01-01 | 376 | sonnet | dev | pitfall | - | new Ship(TRANSPORT_LARGE) without cargoVolumeCapacity holds 0 m3 (FleetPageTest::addShip); use addFreighter() for load tests |
| 2027-01-01 | 376 | sonnet | dev | fit | - | right: few places |
| 2027-01-01 | 278 | sonnet | dev | pitfall | - | changing a base yield breaks tests in Tick, Trade, GameState, Building, Common and Playthrough (12 files), incl. forecast tick counts and RoundingCallSitesTest |
| 2027-01-01 | 278 | sonnet | dev | fit | - | right: one-line change, work in expectations |
| 2027-01-01 | 396 | opus | dev | pitfall | POI | console chooseTransportShip() offered only transporters, salvage ships could not unload although web could: check console and web end to end |
| 2027-01-01 | 396 | opus | dev | aha | POI | BattleResolver::finishBattle is the single place a battle leaves things behind; console choices accept the full 36-char id |
| 2027-01-01 | 396 | opus | dev | fit | POI | right: decisions complete, several domains |
| 2027-01-01 | 397 | opus | dev | pitfall | Ship | new ShipType: DriveTest::tanks() must list it; new waiting state needs an exception in StrandedFleetService; new WorldTickService dependency breaks WorldTickServiceTest |
| 2027-01-01 | 397 | opus | dev | fit | Ship | right: many places, clear patterns |
| 2027-01-02 | 405 | sonnet | dev | pitfall | Ship | a new console prompt breaks scripted console tests as an endless loop ending in 'Allowed memory size exhausted' (ScrapConsoleTest, RefusalConsoleTest), which also aborts paratest before it lists other failures |
| 2027-01-02 | 405 | sonnet | dev | pitfall | Ship | SalvagePageTest selected every option in the salvage box; any further select breaks it |
| 2027-01-02 | 405 | sonnet | dev | pitfall | Ship | SalvagePageTest fixtures: extra planets have no population, TimeAdvanceService treats the colony as dead and salvage stops early; use SalvageProcessor::runTick($at) for long jumps |
| 2027-01-02 | 405 | sonnet | dev | aha | Ship | Planet::getUnloadableQuantity() with a huge quantity gives how much cargo can be unloaded there, incl. spaceport loss and bulk share |
| 2027-01-02 | 405 | sonnet | dev | gap | Ship | ticket did not say whether cargo on board counts for the warning, or whether the suggested limit is prefilled (applied) or only a hint |
| 2027-01-02 | 405 | sonnet | dev | fit | Ship | right: two surfaces plus one migration; most work was preview UI and console test scripts |
| 2027-01-02 | 405 | sonnet | doc | gap | Ship | ticket did not state that cargo of the same resource already on board counts towards the missing amount |
| 2027-01-02 | 405 | sonnet | doc | fit | Ship | right: three existing pages and a clear dev report |
| 2027-01-02 | 405 | sonnet | tester | pitfall | Ship | a new column also has to go into DemoSession::ADDED_NULL_COLUMNS; a migration alone makes existing demo saves fail with OutdatedSaveException |
| 2027-01-02 | 405 | sonnet | tester | pitfall | Ship | console tests: 0 at askAmount means back, use -5 for invalid amounts; a wrong choice label loops until memory runs out |
| 2027-01-02 | 405 | sonnet | tester | pitfall | Ship | claimPlanet does not make a home planet; without markAsHome() there is no spaceport and the 80% entry loss changes the free room |
| 2027-01-02 | 405 | sonnet | tester | aha | Ship | tests/Demo/Service/RouteDepartureUpgradeTest.php is a short template for old-save and migration tests |
| 2027-01-02 | 405 | sonnet | tester | gap | Ship | 'old saves load' in an AC means the DemoSession upgrade path, say so in the ticket |
| 2027-01-02 | 405 | sonnet | tester | fit | Ship | right: four test files plus js; found the demo-save upgrade miss |
| 2027-01-02 | 405 | sonnet | qa | gap | Ship | restarting an already running, limited salvage on the same target without a limit keeps the old limit but the console says 'Bergung gestartet'; say what 'no limit' means on restart |
| 2027-01-02 | 405 | sonnet | qa | aha | Ship | salvage limits and stop conditions live in SalvageProcessor::processShip; tick, settle() and preview all go through it |
| 2027-01-02 | 405 | sonnet | qa | pitfall | Ship | full suite takes about 12.5 min, longer than one 10 min foreground call: run it in the background |
| 2027-01-02 | 405 | sonnet | qa | fit | Ship | right: two surfaces, one migration, contained processor change |
| 2027-01-02 | 406 | sonnet | dev | pitfall | POI | many salvage tests in Ship, Demo and Trade had 50/min built into their numbers; a rate change is mostly test work |
| 2027-01-02 | 406 | sonnet | dev | pitfall | POI | SalvageProcessor books nothing and drains no tank until a whole unit is reached (12 s on asteroids); very short time steps in tests change |
| 2027-01-02 | 406 | sonnet | dev | aha | POI | a new table for old demo saves: follow addMissingStargates() plus an optional[] entry in DemoSession::assertSchemaIsCurrent() |
| 2027-01-02 | 406 | sonnet | dev | gap | POI | 'same cluster' is undefined for start systems once there are several players (only gateSystem) |
| 2027-01-02 | 406 | sonnet | dev | fit | POI | right: one rate move and one timed respawn; most effort in existing tests |
| 2027-01-02 | 406 | sonnet | doc | pitfall | POI | after changing a rate, grep docs and wiki for the old value (50/min, x 50) and the removed method name |
| 2027-01-02 | 406 | sonnet | doc | pitfall | POI | persistence.md's migration list had missed the previous ticket: compare the latest migration files with the list |
| 2027-01-02 | 406 | sonnet | doc | fit | POI | right: 8 files plus one new reference section |
| 2027-01-02 | 406 | sonnet | tester | aha | POI | random world events: set a min/max stub Randomizer in the container before first use plus fixed SolarSystemIds makes target choice testable |
| 2027-01-02 | 406 | sonnet | tester | gap | POI | 'fewer than two fields' does not say whether debris fields count; code counts only asteroid fields |
| 2027-01-02 | 406 | sonnet | tester | fit | POI | right: edge cases follow from ticket rules |
| 2027-01-02 | 406 | sonnet | qa | gap | POI | ranges for respawned fields (20k-500k) and start fields (200k-500k) were blurred in wiki and poi.md; say which field a number means |
| 2027-01-02 | 406 | sonnet | qa | fit | POI | right: one rate change and one timed respawn |
| 2027-01-02 | 398 | opus | dev | pitfall | Ship | BuildingCostConfig doubles from level 4: check every 'level N or higher' gate against slots and depots, not only the product cost |
| 2027-01-02 | 398 | opus | dev | pitfall | Ship | console menus with more than 9 entries pad numbers ([2 ]), breaking regexes like \[\d+\] |
| 2027-01-02 | 398 | opus | po | gap | Ship | ticket fixed values and demanded reachability without checking it; for unlock tickets compute reachability during refinement |
| 2027-01-02 | 398 | opus | dev | fit | Ship | hard: small code change, but reachability calculation and a balance decision |
| 2027-01-02 | 398 | opus | doc | gap | Ship | unlocking something means grepping OFFERED/class names across ships.md, research.md, demo.md, reference index and wiki; tickets list only some |
| 2027-01-02 | 398 | opus | doc | fit | Ship | right: six files, mostly find-and-replace |
| 2027-01-02 | 398 | opus | tester | pitfall | Ship | ship population stays bound after a build (release between builds); in WebTestCase re-find the planet after a request |
| 2027-01-02 | 398 | opus | tester | aha | Ship | WarshipReachabilityTest helpers (supply/build/upgrade/settle via StockLedger) prove cost reachability through real commands |
| 2027-01-02 | 398 | opus | tester | fit | Ship | hard: AC3 needed a slot, storage and population calculation |
| 2027-01-02 | 398 | opus | qa | gap | Ship | wiki pages use the PlanetSize labels (gross, riesig), not free wording; research names are English while ship names are German |
| 2027-01-02 | 398 | opus | qa | fit | Ship | right: small code change, reachability and balance justified opus |
