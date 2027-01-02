---
title: "TechDebt-Tickets"
date: 2026-12-24
description: "Ticket-Index techdebt: Status und Abhängigkeiten"
---

# TechDebt-Tickets

| File | Type | Epic | Domain | Status | Blocked By | Summary |
|------|------|------|--------|--------|------------|---------|
| [028-techdebt-wrong-namespaces.md](028-techdebt-wrong-namespaces.md) | TechDebt | Tech-Debt & Cleanup | Planet | Done | None | `use ValueObject\PlanetId` etc. — falsche Imports (gefixt) |
| [029-techdebt-buildingid-namespace.md](029-techdebt-buildingid-namespace.md) | TechDebt | Tech-Debt & Cleanup | Building | Done | None | BuildingId/BuildingType-Namespace gefixt (lagen schon im richtigen Folder) |
| [030-techdebt-deposit-negative.md](030-techdebt-deposit-negative.md) | TechDebt | Tech-Debt & Cleanup | Resource | Done | None | Extraction clamped + Level-Math: Level 1 = 1× Base |
| [031-techdebt-bootstrap-phpunit.md](031-techdebt-bootstrap-phpunit.md) | TechDebt | Tech-Debt & Cleanup | Common | Done | None | PHPUnit 11 + Smoke-Tests + In-Memory SQLite |
| [032-techdebt-doctrine-orm-mapping.md](032-techdebt-doctrine-orm-mapping.md) | TechDebt | Tech-Debt & Cleanup | Common | Done | None | ORM-Mapping aller 5 Entities + Aggregate-Relations + Repos + IT + Initial-Migration |
| [033-techdebt-planet-getresource-fragile.md](033-techdebt-planet-getresource-fragile.md) | TechDebt | Tech-Debt & Cleanup | Planet | Done | None | Collection::getByType/getByTypeOrFail eingeführt, fail-fast |
| [058-techdebt-docker-compose-mysql.md](058-techdebt-docker-compose-mysql.md) | TechDebt | Tech-Debt & Cleanup | Common | Done | None | docker-compose auf MySQL 8.0 umgestellt (User-Smoke-Test ausstehend) |
| [059-techdebt-remove-planetcollection.md](059-techdebt-remove-planetcollection.md) | TechDebt | Tech-Debt & Cleanup | Planet | Done | None | `PlanetCollection` gelöscht |
| [060-techdebt-tick-persistence.md](060-techdebt-tick-persistence.md) | TechDebt | Tech-Debt & Cleanup | Tick | Done | None | Tick-Mutationen via TickEngine + `wrapInTransaction` + flush; 2 IT |
| [167-cleanup-loose-ends.md](167-cleanup-loose-ends.md) | TechDebt | Tech-Debt & Cleanup | Common | Done | None | Status-Sync, Stale-Stubs raus, 6 Folge-Drafts (T-026b/c, T-064b, T-094b/c, T-015c), T-024 superseded |
| [174-deprecate-station-build.md](174-deprecate-station-build.md) | TechDebt | Tech-Debt & Cleanup | POI | Done | T-175 | Station-Build soft-deprecated: wirft `StationConstructionDeprecatedException`; 6 orphan POI-Exceptions entfernt; Hard-Remove erst nach T-175 |
| [182-techdebt-remove-university-building.md](182-techdebt-remove-university-building.md) | TechDebt | Tech-Debt & Cleanup | Building | Done | None | UNIVERSITY-Building entfernt (Wort-Mix-Up mit RESEARCH_LAB); T-070-AC + T-186-Section + T-089/T-097a Refs aufgeräumt |
| [209-nummerierte-welt-ticks-mit-nachholen.md](209-nummerierte-welt-ticks-mit-nachholen.md) | TechDebt | Time Core | Tick | Done | 199 | advanceTo(now) verarbeitet jeden fälligen Tick genau einmal, chronologisch, mit fester Processor-Reihenfolge |
| [210-echtzeit-auftraege-mit-faelligkeit.md](210-echtzeit-auftraege-mit-faelligkeit.md) | TechDebt | Time Core | Tick | Draft | 209 | Bau, Flug, Forschung, Training und Salvage als Aufträge, die ab Fälligkeit wirken und genau einmal verarbeitet werden |
| [211-handelnder-spieler-und-besitzpruefung-in-jedem-command.md](211-handelnder-spieler-und-besitzpruefung-in-jedem-command.md) | TechDebt | Architecture | Common | Draft | 198 | Jeder Command trägt die Spieler-ID und prüft Besitz; Ship und Probe bekommen einen Besitzer (schließt E8) |
| [212-commandbus-mit-transaktion-sperre-reset-und-advanceto.md](212-commandbus-mit-transaktion-sperre-reset-und-advanceto.md) | TechDebt | Architecture | Common | Draft | 209, 211 | Jede Spieleraktion läuft nach advanceTo in einer Transaktion unter einer Welt-Sperre, der EntityManager wird nach Fehlern zurückgesetzt |
| [213-ein-weg-fuer-abbuchen-gutschreiben-und-umladen.md](213-ein-weg-fuer-abbuchen-gutschreiben-und-umladen.md) | TechDebt | Architecture | Resource | Done | None | Alle Bestandsänderungen (Rohstoffe und Bevölkerung) laufen über eine Stelle: nie negativ, Lager-Obergrenze, Heimatplanet der gebundenen Bevölkerung |
| [215-eine-gemeinsame-welt-mit-seed.md](215-eine-gemeinsame-welt-mit-seed.md) | TechDebt | Architecture | SolarSystem | Draft | None | Galaxie-Erzeugung aus ClaimStartPlanet lösen; die Welt entsteht einmal aus einem Seed, Spieler bekommen darin einen Startplaneten |
| [216-modifier-system.md](216-modifier-system.md) | TechDebt | Architecture | Common | Draft | 213 | Boni aus Planetentyp, Forschung, Gebäuden, Herkunft und Skills an einer Stelle berechnen |
| [217-test-fuer-erlaubte-domaenen-abhaengigkeiten.md](217-test-fuer-erlaubte-domaenen-abhaengigkeiten.md) | TechDebt | Game Integrity | Common | Draft | None | Abhängigkeiten zwischen src-Domänen als Liste festhalten; heutige Zyklen einfrieren, neue schlagen fehl |
| [218-vollstaendigkeit-aller-spiel-configs-und-der-doku.md](218-vollstaendigkeit-aller-spiel-configs-und-der-doku.md) | TechDebt | Game Integrity | Common | Draft | None | Jeder Gebäude-, Schiffs-, Rohstoff- und Forschungstyp hat Config, Bezugsquelle, Referenz- und Wiki-Eintrag |
| [219-erreichbarkeit-und-sackgassen-ab-echtem-start.md](219-erreichbarkeit-und-sackgassen-ab-echtem-start.md) | TechDebt | Game Integrity | Demo | Draft | 222, 198 | Automatisch prüfen, dass vom Start ohne Demo-Guthaben jedes Gebäude, Schiff und jede Forschung erreichbar ist und kein Zustand ohne Ausweg entsteht |
| [220-zufalls-durchlaeufe-mit-invarianten.md](220-zufalls-durchlaeufe-mit-invarianten.md) | TechDebt | Game Integrity | Demo | Draft | 198, 199 | Automatische Konsolen-Durchläufe mit Seed, die nach jeder Aktion Invarianten prüfen und bei Verstoß den Seed melden |
| [221-pruefung-auf-ressourcen-schleifen.md](221-pruefung-auf-ressourcen-schleifen.md) | TechDebt | Game Integrity | Resource | Draft | 220 | Jede Folge aus Bauen, Abbrechen, Reparieren, Recyceln, Laden und Auflösen darf nichts erzeugen |
| [249-app-secret-und-werkzeug-dateien-im-oeffentlichen.md](249-app-secret-und-werkzeug-dateien-im-oeffentlichen.md) | TechDebt | Tech-Debt & Cleanup | Common | Draft | None | .env.dev enthält ein APP_SECRET; .idea und der Obsidian-Arbeitsbereich sind eingecheckt |
| [268-tests-parallel-ausfuehren.md](268-tests-parallel-ausfuehren.md) | TechDebt | None | None | Done | None | Die volle Suite läuft mit 4 Prozessen statt seriell (32 s auf 14 s). |
| [269-abhaengigkeiten-mit-sicherheitshinweisen-aktualisieren.md](269-abhaengigkeiten-mit-sicherheitshinweisen-aktualisieren.md) | TechDebt | None | None | Draft | None | composer meldet 81 Sicherheitshinweise in 17 Paketen. |
| [282-vor-jeder-spieleraktion-faellige-ticks-nachholen.md](282-vor-jeder-spieleraktion-faellige-ticks-nachholen.md) | TechDebt | None | None | Draft | None | Nur das Vorspulen holt Ticks nach; Bauen und Laden der Seite nicht, die Welt kann der Uhr hinterherlaufen. |
| [372-galaxie-fuer-hunderte-systeme.md](372-galaxie-fuer-hunderte-systeme.md) | TechDebt | None | None | Draft | None | Lage, Flugwege, Teleskop und Listen so bauen, dass einige hundert Systeme in Clustern bedienbar und schnell bleiben. |
| [380-wiki-bot-spielt-das-spiel-nur-mit.md](380-wiki-bot-spielt-das-spiel-nur-mit.md) | TechDebt | None | None | Done | None | Ein Bot spielt ab echtem Start und darf nur das Wiki und die Spielausgaben lesen; jede Stelle, an der er nicht weiterweiss, ist eine Doku-Luecke. |
| [382-erste-kolonie-kommt-seit-369-spaeter.md](382-erste-kolonie-kommt-seit-369-spaeter.md) | TechDebt | None | None | Draft | None | Ab Spielstart S1 im Median 297 statt 275 Ticks (Galaxien 9 bis 40); S3 und S4 nur wenig spaeter. Ursache in der Galaxie-Erzeugung pruefen. |
| [414-wiki-bot-spielt-im-web-und-folgt.md](414-wiki-bot-spielt-im-web-und-folgt.md) | TechDebt | None | Web | Blocked | 413 | Der Bot spielt die Web-Demo und findet die nächsten Schritte über Popups und ?-Symbole; andere Wiki-Seiten erreicht er nur über Links. |
