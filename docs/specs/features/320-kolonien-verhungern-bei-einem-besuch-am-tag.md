---
title: "Kolonien verhungern bei einem Besuch am Tag"
date: 2026-12-25
description: "Ab rund 110 Ticks nach der Gruendung fehlt Versorgung, 90 bis 124 Einwohner nach 2 Tagen (Spiellauf 2026-12-25)."
---

# 320 — Kolonien verhungern bei einem Besuch am Tag

## Type, Epic, Domain

- **Type**: Feature
- **Epic**: None
- **Domain**: planet
- **Blocked By**: None
- **Dev Model**: opus

## Summary

Ein Kolonieschiff nimmt Wasser und Nahrung für 2 Tage (192 Ticks) statt für 1 Tag mit; der Abflugplanet bezahlt.

## Context

Heute 96 Ticks ([Kolonisation](../../development/reference/ships.md#kolonisation-t-014)). Wer einmal am Tag spielt, hat ab etwa 110 Ticks nach Gründung Mangel ([Spielläufe](../../development/playthroughs.md)).

## Decisions

### 2 Tage, die Heimat zahlt (2026-12-25, User)

Die Vorräte verdoppeln sich, der Abflugplanet zahlt alles. Bei Wüstenzielen braucht das teils erst ein größeres
Lager; das ist akzeptiert. Verworfen: zweiter Tag gratis, fertige Versorger, unverändert.

### Dev-Modell (2026-12-25)

opus: Lagergrenzen beim Start und bei der Ankunft, Verlustgefahr.

### Ohne Besuch reichen 1,5 Tage (2026-12-25, User)

Ödland, Vulkan und Wüste haben ab Tick 148 bis 160 Mangel, weil der HUB das Limit auf 200 hebt. Das ist akzeptiert: ein täglicher Besuch genügt. Verworfen: für diese Typen mehr mitnehmen.

## Open Questions

Keine

## Acceptance Criteria

- [x] Vorschau und Start verlangen Wasser und Nahrung für 192 Ticks (bisherige Formel, doppelte Dauer) und ziehen sie vom Abflugplaneten ab (Test, Erdähnlich und Wüste).
- [x] Bei der Ankunft geht davon nichts verloren, auch wenn die Lagergrenze der neuen Kolonie kleiner ist (Test).
- [x] Abbruch gibt die Vorräte wie bisher zurück, ohne Verlust gegenüber heute (Test).
- [x] Kann der Abflugplanet die Menge gar nicht lagern, sagt die Ablehnung in Web und Konsole, dass das Lager zu klein ist (Test).
- [x] Eine Heimatkolonie, die bei Ankunft HUB, Wasseraufbereiter und Agrarkuppel baut und 144 Ticks (1,5 Tage) nicht besucht wird, hat keinen Wasser- oder Nahrungsmangel (Test je Planetentyp).
- [x] Der 7-Tage-Test bleibt grün; `ships.md` und Wiki nennen 2 Tage.

## Manual Verification

None

## Not In This Ticket

| Excluded | Why |
|----------|-----|
| Baumaterial, Zusatzeisen, Vorratsproduktion der Heimat (322), Rundung (325) | eigene Tickets |

## Affected Tests

| Test | What is added |
|------|---------------|
| Kolonie- und Integrationstests | ACs oben |

## Fixtures Needed

None

## Status

`Done`

## Learnings

- 2026-12-25 · dev · gap · Vorräte rechnen mit Limit 100, der HUB hebt es auf 200: 192 Ticks Vorrat sind nicht 192 Ticks ohne Mangel. Typen der Heimatplaneten sind zufällig: jeden Typ einmal erzwingen.
- 2026-12-25 · dev · fit · hard: AC im Konflikt mit der Formel, Simulationen
- 2026-12-25 · doc · fit · right: drei Seiten
- 2026-12-25 · tester · fit · right: 21 Fälle
- 2026-12-25 · qa · fit · right: Simulationen
- 2026-12-25 · qa · gap · Ticket akzeptiert 'erst größeres Lager', nennt aber keine Wartezeit: Wüste braucht ab Schiffsauftrag rund 2,3 Tage (220 Ticks), Vulkan 105.

## Progress Log

- 2026-12-25 05:55 · created as Draft
- 2026-12-25 10:42 · Draft → Ready · vom User entschieden
- 2026-12-25 10:48 · base cbc275f
- 2026-12-25 10:48 · Ready → In Progress · delivery started
- 2026-12-25 11:00 · dev done: 192 ticks; 1577 green; AC5 open: barren t156, volcanic t160, desert t148 first shortage; asking user
- 2026-12-25 11:20 · tests: AC1-6 mapped; 1606 green; desert from home needs 2 depot levels water and 2 cold storage
- 2026-12-25 11:20 · In Progress → In QA
- 2026-12-25 11:25 · In QA → In Acceptance · QA pass: 1606 green
- 2026-12-25 11:25 · In Acceptance → Done · PO accepted
