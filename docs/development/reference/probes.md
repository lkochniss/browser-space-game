---
title: "Probes (Sonden)"
date: 2026-12-30
description: "Ist-Stand: Probes (Sonden), Systemsonde erkundet ein entdecktes System"
---

# Probes (Sonden)

## Sondentypen (T-013, T-363)

| Type | Bauen | Wirkung |
|------|-------|---------|
| `SYSTEM` (Systemsonde) | ja | fliegt in ein entdecktes System und erkundet es |
| `ORBITAL` (Orbitalsonde) | nein | keine (`ProbeType::isAvailable()` ist false) |
| `DEEP_SCAN` (Tiefenscan-Sonde) | nein | keine (`ProbeType::isAvailable()` ist false) |

`ORBITAL` und `DEEP_SCAN` haben Kosten und Bauzeit in `ProbeCostConfig`, verschwinden aber aus den Menüs
(Konsole und Web) und lassen sich nicht bauen (`ProbeTypeNotAvailableException`). Sie kommen wieder, wenn sie eine Wirkung haben.

Kosten und Bauzeit der Systemsonde: 30 `IRON_BAR`, 600 s (`ProbeCostConfig::getResourceCost/getDurationSeconds`).

## Bauen (`BuildProbeCommandService`)

`BuildProbeCommand(planetId, probeType)`. Prüfung in dieser Reihenfolge (`findBlocker()`, ändert nichts):

1. Typ hat eine Wirkung, sonst `ProbeTypeNotAvailableException`
2. `Planet::hasProbeLab($now)`: wirksames PROBE_LAB, im Ausbau die alte Stufe. Sonst `MissingProbeLabException`
3. Rohstoffe reichen, sonst `InsufficientResourcesException`

Dann werden die Rohstoffe abgebucht, die Sonde mit `finishedAt = now + Bauzeit` angelegt und dem Bauplaneten zugeordnet.
Kein Bevölkerungsbedarf.

## Losschicken (`LaunchProbeCommandService`, T-363)

`LaunchProbeCommand(playerId, probeId, systemId)`, Web und Konsole nutzen denselben Service.

| Prüfung | Ergebnis |
|---------|----------|
| Sonde gehört dem Spieler (Startplanet oder eigener Start) | sonst `ProbeNotFoundException` |
| Typ hat eine Wirkung, Sonde nicht schon unterwegs, fertig gebaut | sonst Typ-, Bereits-gestartet- oder `ProbeNotReadyException` |
| Ziel existiert, ist nicht erkundet, ist entdeckt | sonst `SolarSystemNotFoundException`, `SystemAlreadyExploredException`, `SystemNotDiscoveredException` |
| Keine andere Sonde auf dem Weg zu diesem System | sonst `ProbeAlreadyUnderwayException` |

Abgelehnt wird jeweils ohne Zustandsänderung. Eine Sonde je System.

**Flugzeit:** `600 s × max(1, Schritte vom Bauplaneten zum Ziel)` (`LaunchProbeCommandService::flightSeconds()`,
`SECONDS_PER_STEP = 600`). `SolarSystem::stepsTo()` liefert die Schritte, mindestens ein Schritt.

Die Sonde bleibt im Zustand unterwegs (`launched_by_id`, `target_system_id`, `arrives_at` an der Probe-Entity).

## Ankunft (`ProbeArrivalService`)

Läuft im Welt-Tick über `DueOrderService`, ohne dass der Spieler etwas tut, auch bei `Zeit vorspulen`:

- `ProbeRepository::findArrived($now)` liefert fällige Sonden
- `SystemExplorationService::markExplored()` setzt das System auf erkundet (`explored_at` = Ankunftszeit)
- die Sonde wird gelöscht (verbraucht), Zähler `explored` in `TimeAdvanceResult::systemsExplored`

Konsole: Zeile `Systeme erkundet: N` nach dem Vorspulen. 
## Anzeige

- Galaxie (Web `/galaxy`, Konsole `Sonde losschicken`): je entdecktem, nicht erkundetem System ein Button
  `Sonde losschicken` mit fertigen Sonden. Unterwegs stehen Ziel und Ankunft.
- `ProbeOverviewService` liefert Sonden, Bauplätze (`probeYards`) und Startauswahl (`launchChoices`).
- Web-Seite `/galaxy`: Abschnitt Systemsonden (`data-probes`) mit Zustand `building`, `ready`, `in_flight`.
- Routen: `probe_build` (POST `/galaxy/planets/{planetId}/probes`), `probe_launch` (POST `/galaxy/systems/{systemId}/probe`).

## Files

- `src/Probe/Model/Probe.php` (Entity, `launch()`, `isReady()`, `isLaunched()`)
- `src/Probe/ValueObject/{ProbeId,ProbeType}.php`
- `src/Probe/Service/{BuildProbeCommandService,LaunchProbeCommandService,ProbeArrivalService,ProbeCostConfig}.php`
- `src/Probe/Repository/ProbeRepository.php` (`findArrived`, `findUnderwayTo`, `readyProbes`)
- `src/Probe/Command/{BuildProbeCommand,LaunchProbeCommand}.php` + Handler
- `src/GameState/Service/ProbeOverviewService.php`, `src/Discovery/Service/SystemExplorationService.php`

## Cross-Domain

- **Building/PROBE_LAB**: Bau-Voraussetzung
- **Discovery**: Ziel muss entdeckt und darf nicht erkundet sein; Ankunft setzt `explored` ([discovery.md](discovery.md))
- **Tick**: Ankunft läuft in `DueOrderService` ([tick.md](tick.md))

## Geplant (nicht umgesetzt)

- Wirkung für Orbital- und Tiefenscan-Sonde (eigenes Ticket), dann wieder bauen
- T-027 Planetologie: Detail-Stats eines Planeten
- T-087 POI-Discovery (Fog-of-War)
