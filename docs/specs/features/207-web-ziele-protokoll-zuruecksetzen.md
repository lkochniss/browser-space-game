---
title: "Web: Ziele, neues Spiel und Aktionsprotokoll"
date: 2026-12-24
description: "Ziele auf der Startseite, neues Spiel mit Rueckfrage, Web-Aktionen im Protokoll."
---

# 207 — Web: Ziele, neues Spiel und Aktionsprotokoll

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: Web Demo
- **Domain**: Demo
- **Blocked By**: 200
- **Dev Model**: sonnet

## Summary

Ziele, neues Spiel und das Aktionsprotokoll gibt es nur in der Konsole.

## Context

`DemoGoalChecker`, `DemoSession::reset()`, `DemoActionLogger`.

## Decisions

### Ziele oben auf der Startseite (2026-12-31, User)

Das naechste offene Ziel sichtbar, die ganze Liste aufklappbar (verworfen: eigene Seite).

### Neues Spiel mit Rueckfrage (2026-12-31, User)

Nur in der Demo-Umgebung, man tippt "neu" ein (verworfen: nur Konsole).

### Protokoll nur mitschreiben (2026-12-31, User)

Web-Aktionen landen in derselben Datei wie die der Konsole, keine Seite (verworfen: mit Seite, weglassen).

### Dev-Hinweise

- `reset()` loescht alle Tabellen; der Hintergrundlauf von `bin/demo` laeuft dabei mit: Weltsperre beachten.

## Open Questions

None

## Acceptance Criteria

- [x] Die Startseite zeigt das naechste offene Ziel und aufklappbar alle Ziele mit Stand, wie die Konsole.
- [x] "Neues Spiel" loescht den Spielstand nur nach Eingabe von "neu"; jede andere Eingabe aendert nichts.
- [x] Ausserhalb der Demo-Umgebung gibt es den Knopf und die Route nicht.
- [x] Jede schreibende Web-Aktion steht mit Erfolg oder Ablehnung im selben Protokoll wie Konsolenaktionen.
- [x] Neues Spiel prueft den CSRF-Token.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Protokollseite | verworfen |
| Anmeldung | 036/037 |

## Affected Tests

| Test | What is added |
|------|---------------|
| `tests/Controller/` | je AC |

## Fixtures Needed

Spielstand mit erreichtem und offenem Ziel.

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · Web tests would have written into the real var/demo-log.jsonl; services.yaml when@test redirects the action log.
- 2026-12-31 · dev · fit · right: many places, no open design problem
- 2026-12-31 · tester · aha · Test env-only routes by booting createKernel(['environment' => 'dev']) and reading the router; call restore_exception_handler() after shutdown().
- 2026-12-31 · tester · fit · right: existing patterns
- 2026-12-31 · qa · fit · right: existing patterns

## Progress Log

- 2026-12-24 09:30 · created as Draft
- 2026-12-31 19:48 · Draft → Ready · auf den Rest zugeschnitten, mit dem User verfeinert
- 2026-12-31 20:32 · base c99e6bf
- 2026-12-31 20:32 · Ready → In Progress · delivery started
- 2026-12-31 21:01 · dev done; Full-Hold-Ablehnung bei Bergung ergaenzt (AC 204-3, PO ok)
- 2026-12-31 21:13 · In Progress → In QA
- 2026-12-31 21:17 · In QA → In Acceptance · QA pass, 3094 Tests; Reset gegen laufende Welt geprueft
- 2026-12-31 21:17 · In Acceptance → Done
