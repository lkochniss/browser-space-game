---
title: "Industriewelt an einer Handelsroute"
date: 2026-12-27
description: "Spiellauf vom 2026-12-27, Version 0.4.0"
version: "0.4.0"
---

# Industriewelt an einer Handelsroute

2026-12-27 · [Version 0.4.0](<../../wiki/versionen/Version 0.4.0.md>) · [alle Läufe](../playthroughs.md)

`IndustrialWorldTest`, mit Spielaktionen: Eine erdähnliche Kolonie im Heimatsystem baut den Raumhafen, reißt ihre letzte Eisenmine ab, bekommt
500 Barren und 200 Silizium mit zwei Einzelfahrten und baut den Industriekomplex Stufe 1. Danach pendelt ein großer Transporter: Eisenerz
(Zielmenge 1000) und Kohle (500) hin, Barren zurück. Fixture: ausgebaute Heimat (Versorger, Kohlemine und Hub), Kolonie mit
Eisenhütte Stufe 4 und 300 Einwohnern, Bestände für den Bau, geschenkte Schiffe. Die Heimat verbraucht die Barren alle 6 Stunden.

| 3 Tage (288 Ticks) | ohne Komplex | mit Komplex Stufe 1 |
|---|---|---|
| Barren hergestellt | 3444 | 4305 (+25 %) |
| Barren auf der Heimat angekommen | 3408 | 4260 (+25 %) |
| Fahrten (hin und zurück einzeln) | 192 | 192 |
| Minen auf der Kolonie | 0 | 0 |

## Befunde

1. **Ohne Atmosphärenprozessor bleibt die Route nach 71 Fahrten stehen** (niedrig). Eine erdähnliche Kolonie braucht selbst keinen Sauerstoff, der Transporter
   tankt ihn dort aber für den Rückweg. Die Seite Handel nennt den Grund, ein Atmosphärenprozessor Stufe 1 löst es. Steht im Spielerwiki.
2. **Volles Barrenlager auf der Heimat bremst** (niedrig). Wer die Barren nicht verbraucht, hat nach einem Tag 1300 dort liegen (Lagerhaus ohne Depot), dann stockt die Kette.

## Nicht geprüft

Stufen 2 bis 4 mit Route (je Stufe geprüft in `RefinementBonusTest`), Kolonien in fremden Systemen, Typvergleich (277).
