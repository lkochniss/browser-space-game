---
title: "Fertige Bauten wirken sofort statt erst beim naechsten Tick"
date: 2026-12-25
description: "Abriss-Abschluss und die Einwohnergrenze eines fertigen HUB greifen erst beim naechsten Tick (bis 15 min), obwohl der Bau selbst in Sekunden fertig ist (aus 311)."
---

# 313 — Fertige Bauten wirken sofort statt erst beim naechsten Tick

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: building
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Ein fertiger Abriss und die Einwohnergrenze eines fertigen HUB greifen erst beim nächsten Tick, obwohl Bauten in Sekunden fertig sind.

## Context

Web-Statusseite ([Demo](../../development/reference/demo.md#web-startseite-t-034-t-045)).

## Decisions

### Sofort beim nächsten Blick (2026-12-25, PO)

Fällige Fertigstellungen werden verbucht, sobald der Spielstand in Web oder Konsole geladen wird oder eine Bauaktion läuft, ohne Tick. Verworfen: Hintergrundprozess, kürzerer Tick. Produktion bleibt am Tick.

### Dev-Modell (2026-12-25)

opus: Erstattung, Einwohner und Lagerverlust beim Abriss; doppelte Verbuchung wäre ein Exploit.

## Open Questions

Keine

## Acceptance Criteria

- [ ] Ein fälliger Abriss ist beim nächsten Laden der Statusseite und in der Konsole ausgeführt (Gebäude weg, Erstattung und Einwohner frei), ohne Tick (Test).
- [ ] Die Einwohnergrenze eines fertigen HUB, HQ oder Krankenhauses gilt beim nächsten Laden, ohne Tick (Test).
- [ ] Mehrfaches Laden und ein folgender Tick verbuchen nichts doppelt (Test).
- [ ] Laden vor Fälligkeit ändert nichts (Test).
- [ ] Das Laden löst keine Produktion und keinen Verbrauch aus (Test).
- [ ] `tick.md` und `buildings.md` beschreiben den Zeitpunkt.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Forschung, Flüge und Schiffsbau | nicht verlangt |

## Affected Tests

| Test | What is added |
|------|---------------|
| Tick-, Bau- und Web-Tests | ACs oben |

## Fixtures Needed

None

## Status

`In QA`

## Learnings

- 2026-12-25 · dev · pitfall · Wird vor einer Aktion etwas verbucht, Überlauf-Hinweise vorher einsammeln: Controller und Konsole verwerfen pullOverflow() bei Ablehnung. refresh() auf Planet, Gebäude, Rohstoffe lädt unter Lock sicher neu.
- 2026-12-25 · dev · fit · right: Locking und veraltete Entities
- 2026-12-25 · doc · fit · right: vier Seiten plus Wiki
- 2026-12-25 · tester · fit · right: zwei Eingangswege

## Progress Log

- 2026-12-25 05:20 · created as Draft
- 2026-12-25 07:17 · Draft → Ready · vom User bestätigt
- 2026-12-25 07:50 · base 024dd8e
- 2026-12-25 07:50 · Ready → In Progress · delivery started
- 2026-12-25 07:56 · dev done: ConstructionCompletionService; 1547 green
- 2026-12-25 07:59 · tests: AC1-5 mapped, AC6 docs; 1562 green
- 2026-12-25 07:59 · In Progress → In QA
