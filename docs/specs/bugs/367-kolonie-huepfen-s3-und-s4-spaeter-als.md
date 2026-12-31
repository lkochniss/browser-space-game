---
title: "Messbericht: Ticks ab Spielstart ausweisen"
date: 2026-12-29
description: "Die Kennzahl ab S1 laesst das Spiel langsamer aussehen, wenn S1 frueher erreicht wird."
---

# 367 — Messbericht: Ticks ab Spielstart ausweisen

## Type, Epic, Domain

- **Type**: Bug
- **Epic**: None
- **Domain**: Balance
- **Blocked By**: None
- **Dev Model**: sonnet

## Summary

Der Bericht von `tests/Playthrough/run.php` weist S3 und S4 zusätzlich ab Spielstart aus. So sieht ein früher erreichtes S1 nicht mehr wie ein langsameres Spiel aus.

## Repro Steps

1. `run.php` vor und nach 357 laufen lassen (56c66e3, 7038082).
2. "Ticks bis S3 / S4" vergleichen: die Mediane steigen.

## Expected vs Actual

Erwartet: Der Bericht zeigt, ob ein Ziel früher oder später erreicht wird. Ist: Er zählt nur ab S1.

## Root Cause

`Report.php` zieht den Tick von S1 ab. Seit 357 liegt S1 früher (Median 312 statt 333), S3 und S4 ab Spielstart sind im Median nicht später.

## Decisions

### Zusätzliche Kennzahl (2026-12-30, User)

Der Bericht weist beides aus: ab S1 und ab Spielstart. Verworfen: Balance ändern (kein Balance-Fehler); nur ab Spielstart (frühere Messungen wären nicht mehr vergleichbar).

### Dev-Modell (2026-12-30, PO)

sonnet: eine Spalte im Bericht und eine Doku-Korrektur.

## Open Questions

None

## Acceptance Criteria

- [x] Die Tabelle je Galaxie und die Zusammenfassung von `run.php` zeigen S1, S3 und S4 als Tick ab Spielstart, zusätzlich zu "Ticks bis S3 / S4" ab S1 (Ausgabe eines Laufs).
- [x] Ein nicht erreichtes Ziel erscheint in den neuen Spalten wie bisher als nicht erreicht und zählt nicht in den Median (Code-Review).
- [x] Handbuch oder `playthroughs.md` sagen, dass Versionen über die Werte ab Spielstart verglichen werden.
- [x] Die Aussage "langsamer als 0.5.0" ist auf der Messseite vom 2026-12-29 und im Index richtiggestellt, mit den Werten ab Spielstart.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Änderungen an Spielbalance oder Spielstrategie des Skripts | kein Balance-Fehler |

## Affected Tests

| Test | What is added |
|------|---------------|
| keine (`tests/Playthrough` gehört nicht zur Suite) | Lauf als Nachweis |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-31 · dev · pitfall · Report.php takes medians only over galaxies every scenario finished; take numbers for measurement pages from the report output, never by hand.
- 2026-12-31 · dev · aha · Re-measure old states: git archive <sha> into scratchpad, lay the new Report.php over it, docker run with vendor mounted read-only (no symlink).
- 2026-12-31 · dev · fit · right: small report change
- 2026-12-31 · qa · pitfall · tests/Playthrough/run.php takes over 3 minutes now (handbook says 1.5); start it in the background.
- 2026-12-31 · qa · fit · right: small report change

## Progress Log

- 2026-12-29 15:42 · created as Draft
- 2026-12-30 10:36 · Messung 2026-12-30: Sprung kommt allein aus 357 (84d4f5c = 56c66e3, 7038082 = eda4b7b). Spalte zaehlt ab S1 (Report.php:146); ab Spielstart ist der Median nach 357 nirgends langsamer: S1 333->312, S3 A 379->371, B 386->385, C 375->360; S4 A 436->428, B 450->448, C 454->453. Einzelne Spiele hoechstens 2 Ticks spaeter. Altes Skript laeuft auf neuem Stand nicht (0 Aktionen).
- 2026-12-30 11:04 · Draft → Ready · User: so umschreiben und mitliefern
- 2026-12-30 12:31 · Richtigstellung und Werte ab Spielstart fuer 0.6.0/0.7.0 schon auf den Messseiten (Lauf 2026-12-30); offen: Spalte im Bericht, Vergleichsregel.
- 2026-12-31 10:17 · base cf57897
- 2026-12-31 10:17 · Ready → In Progress · delivery started
- 2026-12-31 10:28 · dev done: column 'Ab Spielstart', comparison rule, 2026-12-29 page corrected; evidence run exit 0, A 276/347/405
- 2026-12-31 10:28 · In Progress → In QA
- 2026-12-31 10:40 · PO: Spalte 'ab Spielstart' in 'Leistung je Version' beim Messlauf am Ende nachtragen (QA should-fix)
- 2026-12-31 10:40 · In QA → In Acceptance · QA pass: run.php, Zahlen nachgemessen
- 2026-12-31 10:40 · In Acceptance → Done
