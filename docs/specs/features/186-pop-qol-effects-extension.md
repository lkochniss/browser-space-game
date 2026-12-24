---
title: "186 — Pop-QoL-Buildings Effekte-Extension (Folge zu T-070)"
date: 2026-12-24
description: "Hospital-Mangel-Tod + University-RP-Multi + Temple-Loyalty + Power-Consumption (Folge zu T-070)"
---

# T-186 Pop-QoL-Buildings Effekte-Extension (Folge zu T-070)

- **Type**: Feature
- **Epic**: Pop QoL
- **Domain**: Building
- **Blocked By**: T-070, T-005
- **Effort**: M
- **Depends on**: T-070 (Foundation, Done), T-005 (Pop-Verbrauch, Done),
T-025c (Research, Done), T-065 (Energy, Draft), T-122 (Background, Draft)
- **Blocks**: —
- **Frühere ID**: 070b

## Beschreibung

T-070 etabliert die 4 QoL-BuildingTypes + Cost/Duration + Hospital-Pop-Cap +
Cultural-Center-Mining/Refinement-Multi. Die restlichen Effekte brauchen
Hooks in bestehenden Services und sind hier ausgelagert.

## Acceptance Criteria

### Hospital — Mangel-Tod-Reduktion

- [ ] `PopulationConsumptionProcessor` liest Hospital-Level pro Planet
- [ ] Mangel-Tod-Rate `× (1 - 0.5 × min(1.0, hospitalLevel / 5))` —
      L5 Hospital halbiert die Sterberate
- [ ] Tests: Pop-Mortality bei W/F/O-Mangel mit + ohne Hospital

### ~~University — RP-Output-Multiplier~~ (gestrichen via T-182)

UNIVERSITY-Building wurde via T-182 entfernt (Wort-Mix-Up mit RESEARCH_LAB).
RP-Output-Skalierung läuft ausschließlich über `RESEARCH_LAB` (T-025/T-069
Tier-Gating + T-025c Multi-Lab Opt-In).

### Temple — Loyalty-Stub

- [ ] Foundation-Hook in `Player` für `loyalty: int` (default 0)
- [ ] Temple-Level boostet Loyalty-Gewinn (Q1: pro Level oder Tick?)
- [ ] Effekt-Mapping zu T-122 Background-Bonuses (Loyalty = X% mehr Identity-Bonus?)
- [ ] Tests

### Power-Consumption (alle 3 QoL-Buildings; T-182: ohne UNIVERSITY)

- [ ] T-065 Hook (sobald Energy-System Draft → Done):
      Hospital 30/Lvl, Cultural 15/Lvl, Temple 10/Lvl
- [ ] PowerNetService skipped, falls Strom nicht ausreicht → Effekt 0

## Open Questions

### ~~Q1: University RP-Multi-Modell~~ (obsolet via T-182)

UNIVERSITY entfernt. Q1 entfällt — RP-Skalierung läuft über RESEARCH_LAB
(T-025c Multi-Lab + T-069 Lab-Tier-Gating).

### Q2: Hospital-Mangel-Tod-Formel

- (a) Linear (50% Reduktion bei L5)
- (b) Asymptotisch (max 80% Reduktion bei L10)
- (c) Step (L1=10%, L3=30%, L5=50%, L10=70%)

### Q3: Temple-Loyalty

- (a) Player-Level (1 Wert pro Player)
- (b) Pro-Planet-Wert
- (c) Pro-Faction-Wert
- Welche Werte hat Temple bevor T-122 done ist?

## Out of Scope

- Crew-System (T-104a) Synergien — eigener Hook
- Building-Damage / Defense (T-068) hat eigene Munition-Mechanik
- Allianz-Boni für QoL — späteres Folge-Ticket

## Notes

- T-070 ist Foundation; T-186 wartet auf abhängige Services
- Foundation-Effekte (Hospital Pop-Cap, Cultural-Center Mining/Refinement)
  funktionieren bereits ohne T-186

## Status

`Draft`

