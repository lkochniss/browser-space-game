---
title: "Gebäude produzieren auch ohne Menschen"
date: 2026-12-24
description: "Die Produktion hängt nicht von der Bevölkerung ab: verhungerte Kolonien fördern weiter, obwohl das Wiki etwas anderes sagt."
---

# 271 — Gebäude produzieren auch ohne Menschen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: opus

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

`ResourceProductionProcessor` und die Verarbeitung ziehen die Bevölkerung nicht heran; verhungerte Kolonien fördern voll.

## Decisions

### Anteilige Förderung (User, 2026-12-27)

Fehlen Arbeiter, sinken Förderung und Verarbeitung anteilig. Versorger (Wasser, Nahrung, Strom) laufen immer voll. Verworfen: Stillstand, unverändert lassen.

### Arbeiterquote (PO, 2026-12-27)

Quote = min(1, Bevölkerung gesamt / Arbeiterbedarf aller Gebäude des Planeten). Damit erholt sich die Förderung von selbst, sobald die Bevölkerung wieder wächst. Verworfen: über `assigned`, weil Hunger es senkt und Wachstum es nie zurückbringt.

### Geschenkte Startgebäude zählen nicht (PO, 2026-12-27)

Hauptquartier und Start-Mine (5 Stufen) haben nie jemanden gebunden und zählen nicht zum Arbeiterbedarf. Eine gesunde Heimat bleibt so immer bei 100 %, die Quote bestraft nur verlorene Einwohner. In Spielständen ohne `paidLevels` gelten nur diese Geschenke als unbezahlt. Ganz ohne Einwohner stehen auch sie still (Ergänzung Dev, vom PO bestätigt, 2026-12-27). Verworfen: alle Gebäude zählen, weil die Heimat dann schon mit dem ersten Labor auf 83 % fiele.

### Recycling (PO, 2026-12-27)

Recycling zählt als Verarbeitung und sinkt mit der Quote.

### Dev-Modell (2026-12-27)

opus: greift in mehrere Produktionswege und Vorschauen

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Bei halbem Arbeiterbedarf fördern und verarbeiten Minen und Raffinerien die Hälfte; Einsatzstoffe werden nur anteilig verbraucht (Test).
- [x] Versorger für Wasser, Nahrung und Strom liefern auch bei 0 Einwohnern voll (Test).
- [x] Wächst die Bevölkerung wieder auf den Bedarf, ist die Förderung ohne Zutun voll (Test).
- [x] Web und Konsole zeigen bei Quote unter 100 % den Prozentwert; die Vorschau der Förderung rechnet damit (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Arbeiter einzelnen Gebäuden zuweisen | später |
| Geisterbesatzung an Bord | T-273 |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

Kolonie mit Minen, deren Bevölkerung unter dem Bedarf liegt

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · Planet::generatePlanet() hat 0 Einwohner: Fixtures mit Minen brauchen grow(); Faktor gehoert in TickLength::unitsInTick(), sonst stehen 1-Einheit-Anlagen still.
- 2026-12-27 · dev · gap · WorldTickServiceTest::test_chance_depends_only_on_seed_and_tick einmal rot (zwei Zufalls-Seeds): moeglicherweise flaky.
- 2026-12-27 · dev · fit · right: Grenzfaelle 0 Einwohner und Geschenke
- 2026-12-27 · tester · pitfall · test_chance_depends_only_on_seed_and_tick ist flaky (~1 %, zwei Seeds gleiche Bestaende); Huette mit 1 Einheit steht bei jeder Stromknappheit (schon vor 271).
- 2026-12-27 · tester · fit · right: Flaky-Messung
- 2026-12-27 · doc · fit · right: acht Seiten
- 2026-12-27 · qa · pitfall · Hunger senkt assigned, Wachstum stellt es nicht wieder her: free ueberschaetzt, Arbeiter koennen doppelt gebunden werden (345).
- 2026-12-27 · qa · fit · right: Hunger- und Altstandfaelle

## Progress Log

- 2026-12-24 14:30 · created as Draft
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 17:16 · base 86116fa, branch wip/271
- 2026-12-27 17:16 · Ready → In Progress · delivery started
- 2026-12-27 17:55 · In Progress → In QA
- 2026-12-27 17:58 · In QA → In Acceptance · QA pass: 2016 PHP, 42 JS
- 2026-12-27 17:58 · In Acceptance → Done
