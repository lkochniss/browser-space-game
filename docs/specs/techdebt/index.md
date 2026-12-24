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
