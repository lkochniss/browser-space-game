---
title: "Fehlermeldungen in der Demo sind teils englisch"
date: 2026-12-24
description: "Meldungen wie 'Insufficient iron_ore' erscheinen in der deutschen Oberfläche."
---

# 280 — Fehlermeldungen in der Demo sind teils englisch

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: None
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary


## Repro Steps

Siehe Summary und Akzeptanzkriterien.

## Expected vs Actual

Siehe Akzeptanzkriterien.

## Root Cause

Meldungen wie "Insufficient iron_ore" und interne Namen wie `coal_mine` erscheinen in der deutschen Oberfläche. `GameState/Service/RefusalText` übersetzt nur einen Teil.

## Decisions

### Alle Ablehnungen über RefusalText (PO, 2026-12-27)

Web und Konsole zeigen nur Texte daraus. Verworfen: Ausnahmetexte selbst eindeutschen (Domain-Meldungen bleiben technisch).

### Dev-Modell (2026-12-27)

sonnet

## Open Questions

None

## Acceptance Criteria

- [x] Zuerst ein Test, der ohne die Änderung fehlschlägt.
- [x] Jede `DomainException`-Klasse unter `src/`, die aus Web oder Konsole erreichbar ist, liefert über `RefusalText` einen deutschen Text (Test über alle Klassen, eine neue ohne Text lässt ihn fehlschlagen).
- [x] Kein Text enthält interne Namen (`snake_case`), Klassennamen oder UUIDs (Test).
- [x] Volle Suite grün; Referenzseite und Wiki beschreiben den Stand.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Mehrsprachigkeit | nur Deutsch |

## Affected Tests

| Test | What is added |
|------|---------------|
| PHPUnit je AC | siehe ACs |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-27 · dev · pitfall · RefusalTextTest::UNREACHABLE erkennt keinen neuen Aufrufer in Web/Konsole; deutsche Konsolentexte brachen 19 Demo-Assertions.
- 2026-12-27 · dev · fit · right: Muster aus 324
- 2026-12-27 · tester · aha · CommandBus-Wrapper mit Hook vor dem Dispatch erzeugt echte Ablehnungen, die das Konsolenmenue sonst wegfiltert (RefusalConsoleTest::play).
- 2026-12-27 · tester · fit · right: ein Hook noetig
- 2026-12-27 · doc · fit · easy: vier Edits
- 2026-12-27 · qa · pitfall · Die Konsole hat eigene Meldungen als Literale in InteractiveDemoCommand; RefusalTextTest sieht sie nicht.
- 2026-12-27 · qa · fit · right: Muster passt

## Progress Log

- 2026-12-24 16:54 · created as Draft

- 2026-12-24 · Screenshot 200: auch interne Namen sichtbar ("coal_mine", "basic_mining"); Ausbau-Text steht sehr schmal in der dritten Spalte.
- 2026-12-27 14:21 · Draft → Ready · PO 2026-12-27: mit User besprochen
- 2026-12-27 17:04 · base 6bd3014, branch wip/280
- 2026-12-27 17:04 · Ready → In Progress · delivery started
- 2026-12-27 17:13 · In Progress → In QA
- 2026-12-27 17:15 · In QA → In Acceptance · QA pass: 1992 PHP, 42 JS
- 2026-12-27 17:15 · In Acceptance → Done
