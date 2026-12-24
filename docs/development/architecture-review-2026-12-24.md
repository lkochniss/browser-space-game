---
title: "Architektur-Review 2026-12-24"
date: 2026-12-24
description: "Domänenschnitt, Fundamente, hybrides Zeitmodell, bekannte Fehler und Exploits"
---

# Architektur-Review 2026-12-24

Ergebnis einer Code-Analyse. Die Befunde sind **aus dem Code abgeleitet und nicht ausgeführt**, außer sie
sind mit *(nachgestellt)* markiert. Jedes Bug-Ticket verlangt deshalb zuerst einen fehlschlagenden Test.

## Urteil

Die Domänen-Ordner sind sinnvoll, `Command` / `Handler` / `Service` ist eine gute Basis, ein Neubau ist
nicht nötig. Es gibt aber keine echten Grenzen: Zyklen zwischen `Planet`, `Building`, `Ship`, `Fleet`,
`Research` und `Battle`. Für neue Inhalte ist der Aufbau erweiterbar, für Multiuser, automatischen Tick und
neue Zeit-Mechaniken noch nicht.

## Fundamente in Reihenfolge

1. **Zeitkern** (siehe unten).
2. Handelnde Spieler-ID an jedem Command, Besitzprüfung, Transaktion, Sperre und EntityManager-Reset im
   `CommandBus`. `Ship` und `Probe` bekommen einen Besitzer.
3. Ein einziger Weg für Abbuchen, Gutschreiben und Umladen: nie negativ, Lager-Obergrenze gilt. Gebundene
   Bevölkerung merkt sich ihren Heimatplaneten.
4. Ausbau als Auftrag mit Ziel-Level, das alte Level arbeitet weiter (entschieden 2026-12-24: ja, ändert T-062).
5. Eine gemeinsame Welt: Galaxie-Erzeugung raus aus dem Start-Claim
   (`ClaimStartPlanetCommandService`, Zeilen 97–122), Welt-Seed (entschieden 2026-12-24: ja).
6. Leitplanken: erlaubte Abhängigkeiten als Test (bestehende Zyklen eingefroren), Vollständigkeit aller
   Gebäude-, Schiffs- und Rohstoff-Configs, Erreichbarkeit vom echten Start ohne Demo-Guthaben,
   Zufalls-Durchlauf mit Seed (nichts negativ, nichts aus dem Nichts, Tick bricht nie ab).
7. Modifier-System später.

**So lassen:** Ordner, Doctrine-Entities, eigener `CommandBus`, Balancing in PHP, UUIDs, kein Event
Sourcing und kein CQRS. Messenger-Events (T-057) erst, wenn es einen echten Abnehmer gibt.

## Zeitmodell (Ziel, noch nicht gebaut)

**Stand 2026-12-24 (T-209):** Nummerierte Ticks, Nachholen, Seed und `advanceTo` sind gebaut
([tick.md](reference/tick.md#welt-ticks-t-209)). Offen: Bauabschluss als Auftrag, `advanceTo` vor jeder
Spieleraktion, Scheduler, Pause, Gesamtmenge bei Salvage.

Ressourcen laufen in Ticks, Bau, Flug, Forschung und Erkundung in Echtzeit.

| Regel | Inhalt |
|-------|--------|
| Weltuhr | Eine gespeicherte Uhr für die ganze Welt |
| Ticks | Nummeriert, bei `Start + n × 900 s`, jeder genau einmal |
| Aufträge | Jede Echtzeit-Dauer ist ein Auftrag mit Fälligkeit, wirkt ab Fälligkeit, wird genau einmal verarbeitet |
| `advanceTo(now)` | Streng chronologisch. Bei gleicher Zeit Auftrag vor Tick |
| Teil-Ticks | Keine. Vor der Tick-Grenze fertig = voller Ertrag (entschieden 2026-12-24: ja) |
| Nachholen | Verpasste Ticks einzeln, jeder in eigener Transaktion |
| Spieleraktion | Vorher `advanceTo` unter derselben Sperre (zunächst eine Welt-Sperre) |
| Scheduler | Nur ein Wecker. Seitenaufrufe schreiben nichts |
| Offline, Pause | Offline ist normal, Pause verschiebt Fälligkeiten |
| Zeitreise (Demo) | Verschiebt einen gespeicherten Offset |
| Laufende Prozesse | Salvage schreibt Gesamtmenge minus bereits gutgeschriebene Menge gut |
| Zufall | Aus Seed und Tick- bzw. Auftragsnummer |
| Processor-Liste | Fest: Renewables, Mining, Refining, Bevölkerung, Schiffsversorgung, Recycling |

Bauabschluss wird ein Auftrag statt ein Tick-Processor. Der Scheduler (T-044) führt eine Welt-Tick-Nummer
statt `lastTickAt` je System.

**Abnahme:** `1 × 24 h` ergibt dasselbe wie `96 × 15 min`. Ein doppelter Aufruf ändert nichts. Fertigstellung
1 s vor, auf und nach der Tick-Grenze ist getestet. Die Processor-Reihenfolge wird aus dem echten Container
geprüft.

## Ist-Zustand, Probleme

- Processor-Reihenfolge ist alphabetisch *(nachgestellt)*, weicht von der früheren Doku ab, kein Test.
- Kein Nachholen: `+1 Tag` ist ein Tick, Salvage rechnet aber den ganzen Tag. *(behoben mit 209)*
- Der Uhr-Offset der Konsole wird nicht gespeichert. *(behoben mit 199)*
- `BattleResolver` (Zeilen 67 und 128) umgeht die Uhr. *(behoben mit 199, Stellen lagen in `Battle`)*
- `PlayerStartUpScenario` (Zeilen 60–65) tickt, bevor die Zeit vorgestellt wird. *(behoben mit 209)*

## Fehler

| Nr. | Fehler |
|-----|--------|
| B1 | Start ohne Demo-Guthaben unspielbar: HUB braucht Eisen und Kohle, Minen brauchen Strom. Bevölkerung stirbt *(nachgestellt)* |
| B2 | Nach Kolonisation fehlt der Wasser-Bestand, `PopulationConsumptionProcessor` (Zeile 40) wirft, alle Ticks des Spielers werden zurückgerollt |
| B3 | Mine auf Deposit ohne Bestandszeile: derselbe Abbruch (`ResourceProductionProcessor`, Zeile 45) |
| B4 | Verhungerte Schiffe geben Besatzung am Liegeplatz statt am Heimatplaneten frei (`ShipSupplyProcessor` 94–102, auch `ColonizePlanetCommandService` 98), der Tick scheitert dauerhaft |
| B5 | Trade-Route im Flug abbrechen verliert das Schiff |
| B6 | Flotte an fremdem oder freiem Planeten auflösen strandet das Schiff |
| B7 | Kolonieschiff am Ziel kann nicht kolonisieren, von zu Hause aus geht es sofort |
| B8 | Ausbau von HUB oder HQ löscht Bevölkerung (`Population` 98–109) |

## Exploits

| Nr. | Exploit |
|-----|---------|
| E1 | Bauen, ausbauen, abbrechen ergibt sofortigen Bau und Level |
| E2 | Bevölkerung verdoppeln durch Ein- und Ausladen |
| E3 | Gratis-Ticks durch Vorspulen um 0 s |
| E4 | Salvage läuft nach dem Wegfliegen weiter |
| E5 | Unfertige Lager- und Kultur-Gebäude wirken schon |
| E6 | Lager-Obergrenze umgehbar (Entladen, Abbruch-Erstattung, Recycling) |
| E7 | Ein freier Captain erlaubt beliebig viele Kampfschiffe |
| E8 | Fremde Schiffe laden an deinem Planeten, Commands nehmen fremde IDs |

## Weitere Befunde

- Planeten sind nicht eroberbar. Flotten im Flug zählen als noch am Startplaneten.
- Eigene Ziele sind im Kampf nicht ausgeschlossen, es gibt keine Schiffsreparatur, Crew zerstörter Schiffe
  bleibt gebunden (laut Wiki stirbt sie und wächst nach).
- Eine fortgesetzte Einzelfahrt wird zur Dauerroute. Ist das Ziel voll, wartet die Route nicht.
- `catch Throwable` versteckt Fehler. Die Konsole behält nach Fehlern halbe Änderungen.
- Schiffe im Flug verbrauchen keine Vorräte (laut Wiki schon). Der Refinement-Multiplikator wird nicht
  angewendet. Die Bevölkerung verbraucht keinen Sauerstoff.
- Trade, Kampf, Reparatur, Skillpunkte und Crew abziehen fehlen im Konsolen-Menü.
