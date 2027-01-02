---
title: "Handbuch"
date: 2026-12-31
description: "Setup, Befehle, Projektregeln, Projektkarte"
---

# Handbuch

Browser-Weltraumspiel (Aufbau, Forschung, Flotten). PHP 8.2+ und Symfony 7.3. Spiellogik, Konsolen-Demo und
Web-Demo gibt es. Die Web-Demo hat diese Seiten:

| Route | Inhalt |
|-------|--------|
| `/` | Ziele, Planeten: Status, bauen, ausbauen, abbrechen, abreißen, Lager, Zeit vorspulen, neues Spiel (`POST /demo/reset`, nur Demo) |
| `/research` | Forschen und vormerken |
| `/fleets` | Schiffe bauen, Flotten, Flüge, Fracht, Bergung |
| `/galaxy` | Entdeckte und erkundete Systeme mit bergbaren Feldern, kolonisieren, Systemsonde bauen und losschicken |
| `/trade` | Handelsrouten |
| `/crew` | Gouverneure |
| `/stargate` | Sternentor |

## Projektregeln

### Konsole zuerst

Die Konsolen-Demo (`app:demo:run`) ist der **primäre** Weg für Test und Konzeptläufe. Neue Mechaniken
werden zuerst dort ausprobiert. Web und Konsole nutzen dieselben Spielaktionen und dieselbe Logik:
keine Regel lebt nur in einem Controller, Template oder Konsolen-Command.

### Bestände nur über den StockLedger

Rohstoffe und Bevölkerung (Planet, Schiff, Station, Vorkommen) ändert nur
`App\Resource\Service\StockLedger`. Er hält Bestände bei mindestens 0, setzt die Lager-Obergrenze durch und
bucht gebundene Bevölkerung am Heimatplaneten. `tests/Resource/Service/StockChangesOnlyInLedgerTest.php`
schlägt bei direkten Änderungen in `src/` fehl. Details: [resources.md](reference/resources.md#bestandsänderungen-t-213).

### Kommazahlen runden nur über Rounding

Wo das Ergebnis eines Produkts mit Kommazahlen auf- oder abgerundet wird und der Gleitkommarest es um eins verschieben kann (Verbrauch, Kosten, Dauer, Volumensummen), läuft das über `App\Common\ValueObject\Rounding::ceil()` und `::floor()`; neue Stellen nehmen immer `Rounding` (T-325: `100 * (0.1 * 1.5)` ergab 15,000000000000002 und damit 16 statt 15).

### Ein Spieler, später viele

Das Spiel wird Multiplayer. Login und Registrierung sind vorerst nicht wichtig, die Demo nutzt immer
denselben Spieler. Trotzdem nichts bauen, das Multiuser blockiert: Aktionen bekommen den Spieler als
Parameter und prüfen den Besitz, kein globaler "der Spieler" in der Spiellogik.

### Streng testen und dokumentieren

Das Spiel soll sehr komplex werden. Dadurch entstehen leicht Sackgassen (Spieler kommt nicht mehr
weiter) und Schlupflöcher (Ressourcen, Zeit oder Fortschritt gratis). Darum gilt für jede Mechanik:

- Tests für Erfolg, jede Ablehnung und "kein Zustand geändert bei Ablehnung".
- Prüfen: Wie kommt man an jede Voraussetzung? Kann ein Zustand entstehen, aus dem keine Aktion mehr
  herausführt? Gibt es eine Schleife, die mehr liefert, als sie kostet?
- Tests gehen vom echten Spielstart aus, nicht nur von Fixtures mit Startguthaben.

Die automatischen Prüfungen dafür sind als Tickets angelegt (Epic `Game Integrity`), noch nicht gebaut.

### Doku-Pflicht: Wiki und Technik

**Verbindlich, Teil der Definition of Done:** Jedes Ticket, das eine Spielmechanik ändert, pflegt

1. die technische Referenz unter [reference](reference/index.md) (Ist-Stand für Entwickler) und
2. die Spiel-Wiki-Notiz unter [docs/wiki](../wiki/index.md) (Spielersicht, Grundlage für ein Wiki).

Beide laufen parallel und werden nicht zusammengelegt. Im Wiki stehen keine Klassen- oder Dateinamen
und keine Ticket-Nummern (Ausnahme: der Changelog). Ist etwas erst geplant, wird es als **geplant** gekennzeichnet.
Jedes Mechanik-Ticket hat dafür ein eigenes AC.

### Versionen und Changelog

Versionen folgen SemVer (`0.MINOR.PATCH`). Jedes gelieferte Ticket steht genau einmal auf der Seite seiner Version
(`docs/wiki/versionen/Version X.Y.Z.md`, mit Ticket-Nummer, auch mit Buchstaben wie 015b), die wichtigsten Features stehen
in `docs/wiki/Changelog.md`, neueste Version oben. Die laufende Nummer steht auf der Wiki-Startseite. Eingetragen wird beim
Abnehmen, nur für Tickets im Status Done.

| Stelle | Wann sie steigt |
|---|---|
| MINOR (0.6.0) | Das erste Ticket, das an einem späteren Tag als dem Datum der neuesten Version auf Done geht. Spätere Features desselben Tages kommen in dieselbe Version |
| PATCH (0.6.1) | Hotfix: Ein späterer Push desselben Tages liefert nur Fehlerbehebungen. Jeder solche Push zählt eins hoch und bekommt eine eigene Unterseite |

**Vor jedem Push gilt: Es könnte der letzte sein.** Changelog, Seite der Version und die Nummer auf der Wiki-Startseite
passen dann zum gepushten Stand. Nichts davon wird auf das Ende eines Laufs oder auf morgen verschoben. Je Tag gibt es
höchstens eine neue MINOR-Version.

**Teil jeder Lieferung, auch bei `/deliver` und `/ticket`:**

- Geschrieben wird beim Abnehmen, im selben Commit wie der Wechsel auf Done, auch wenn ein Ticket erst nach einem
  manuellen Check Done wird. Abgelehnte, geparkte und auf den Check wartende Tickets stehen nicht drin.
- Je Ticket eine Zeile aus Spielersicht (was sich für den Spieler ändert, nicht der Ticket-Titel), unter Neu, Geändert,
  Behoben oder Unter der Haube.
- Die Übersicht ändert sich nur, wenn ein Spieler die Neuerung selbst nennen würde. Kleine Fehlerbehebungen bleiben auf der
  Unterseite.
- Bei einer neuen Version auch die Nummer auf der Wiki-Startseite ändern.
- Zusätzlich am Ende eines Lieferlaufs prüfen, dass jedes dabei auf Done gegangene Ticket genau einmal vorkommt, und die Version im
  Abschlussbericht nennen.

### Versions-Tags

Jede Version bekommt einen annotierten Git-Tag `vX.Y.Z` auf ihrem letzten Stand, mit dem Titel der Versionsseite als
Nachricht. Gesetzt und gepusht wird er am Ende eines Lieferlaufs. Kommen am selben Tag noch Tickets in dieselbe Version,
rückt der Tag nicht nach: er wird erst gesetzt, wenn die nächste Version beginnt oder der Tag vorbei ist.

**Erster Schritt an jedem neuen Tag**, vor jeder anderen Arbeit am Repo (auch bei `/deliver` und `/ticket`): mit `git tag -l`
prüfen, ob jede Version früherer Tage ihren Tag hat, und fehlende auf dem letzten Stand dieser Version setzen und pushen.

### Wiki-Bot

Ein Bot spielt über die Konsole und liest dabei nur das Wiki und die Spielausgaben, Ziel Sternentor Stufe 1 (Ticket 380).
Haben sich an den Features seit zwei, drei Tagen größere Dinge geändert, wird gefragt, ob er wieder laufen soll.

### Spielläufe festhalten

Jeder Spiellauf mit Ergebnis bekommt eine eigene Seite in `docs/development/playthroughs/`
(`JJJJ-MM-TT-kurzname.md`) mit `version` im Frontmatter, Link auf die Versionsseite im Wiki, Stand (Commit), Skript,
Bedingungen, Messwerten und dem nicht Geprüften. Dazu kommt eine Zeile mit Kernzahl im Index
[playthroughs.md](playthroughs.md) unter der Version. Version ist die, zu der der gemessene Stand gehört.

In „Leistung je Version“ kommen nur Zahlen aus demselben Skript unter gleichen Bedingungen. Zu jeder neuen Version läuft
`tests/Playthrough/run.php` einmal und bekommt dort eine Zeile. Frühere Versionen werden nicht nachgemessen.

Versionen werden über die Werte **ab Spielstart** verglichen (Spalte „Ab Spielstart S1 / S3 / S4“ des Berichts). „Ticks bis
S3 / S4“ zählt erst ab S1: Wird S1 früher erreicht, steigt diese Zahl, ohne dass das Spiel langsamer ist.

### Abschluss eines Lieferlaufs

Gehört in diesem Repo zu jedem `/deliver`, vor dem Abschlussbericht, sobald mindestens ein Ticket Done wurde:

1. Changelog prüfen: jedes gelieferte Ticket steht genau einmal auf der Seite seiner Version.
2. `tests/Playthrough/run.php` auf dem gelieferten Stand laufen lassen.
3. Ergebnis als Spiellauf-Seite mit Version ablegen und im Index samt „Leistung je Version“ eintragen. Wurde dieselbe
   Version schon gemessen, kommt eine weitere Zeile mit neuem Stand dazu.
4. Im Abschlussbericht die Version und die Veränderung zur vorigen Messung nennen. Wird das Spiel langsamer oder
   erreicht ein Szenario sein Ziel nicht mehr, ist das ein Befund und bekommt ein Ticket.

## Setup

Alles läuft in Docker, PHP muss nicht lokal installiert sein. Das Image kommt aus
`docker/php/Dockerfile` (PHP 8.3), die Dienste aus `docker-compose.yaml`. Vom Repo-Root:

```bash
docker compose build php
docker compose run --rm --no-deps -u "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer php composer install
```

`composer install` holt auch die JavaScript-Pakete (`assets/vendor/`) und das Tailwind-Programm (ca. 100 MB,
nach `var/tailwind/`) und baut das Stylesheet. Dafür ist Netzzugriff nötig, Node nicht. Danach laufen die
Tests ohne weitere Schritte. Beides liegt nicht im Repo.

## Befehle

Vorweg in jeder Shell:

```bash
run() { docker compose run --rm --no-deps -u "$(id -u):$(id -g)" "$@"; }
```

| Zweck | Befehl |
|-------|--------|
| Alle Tests (parallel, 4 Prozesse, ca. 12 min) | `run -e APP_ENV=test php vendor/bin/paratest --processes=4` |
| Alle Tests seriell (Reihenfolge-Fehler eingrenzen) | `run -e APP_ENV=test php vendor/bin/phpunit` |
| JS-Tests (reine Module in `assets/`, auf dem Host, nicht im Container) | `node --test tests/js/*.test.mjs` |
| Ein Test | `run -e APP_ENV=test php vendor/bin/phpunit --filter <Name>` |
| Spielszenarien fürs Kolonie-Hüpfen (A, B, C in den Galaxien 1 bis 8, ca. 1,5 min) | `run -e APP_ENV=test php php tests/Playthrough/run.php` |
| Sternentor bis Stufe 4, Besuch alle 8 Stunden (Szenario T, Galaxien 1 bis 8, ca. 1,5 min) | `run -e APP_ENV=test php php tests/Playthrough/run.php --scenario=T` |
| Piraten: ohne (A), Militär ab Raumwerft (P), nach den Heimatkolonien (Q) | `run -e APP_ENV=test php php tests/Playthrough/run.php --scenario=A,P,Q` |
| Demo fortsetzen | `run php bin/console app:demo:run --env=demo` |
| Demo neu beginnen | `run php bin/console app:demo:run --env=demo --reset` |
| Assets bauen (Stylesheet, JS-Pakete) | `run php bin/console importmap:install && run php bin/console tailwind:build` |
| Stylesheet beim Entwickeln mitbauen | `run php bin/console tailwind:build --watch` |
| Web-Demo mit Hintergrundlauf (http://localhost:8080) | `run -p 127.0.0.1:8080:8000 php bin/demo` |
| Fällige Ticks einmal buchen (ohne Web-Demo) | `run php bin/console app:world:advance --env=demo` |
| Hintergrundlauf allein, alle 5 s | `run php bin/console app:world:advance --env=demo --loop=5` |
| Lager-Volumen je Rohstoff | `run php bin/console app:debug:resource-volume` |
| Container-Prüfung | `run php bin/console lint:container` |
| Spiel-Wiki lokal bauen (Ergebnis in `site/`, braucht Netz) | `docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD":/src -w /src python:3.12-slim sh -c "pip install -q --user -r docs/wiki-build/requirements.txt && python -m mkdocs build"` |

- `-e APP_ENV=test` ist nötig, weil Compose `APP_ENV=dev` setzt. Ohne schlagen viele Tests fehl.
- `tests/Playthrough/` spielt ganze Spiele per Skript (Speicher-Datenbank, echter Start, nur Spielaktionen) und gehört nicht zur
  Testsuite. `--scenario=A` spielt nur eins, `--seed=3` nur eine Galaxie, `--visit=32` schaut nur alle 32 Ticks vorbei.
  Szenario T läuft nur auf Wunsch. Gleicher Stand, gleiche Zahlen. Ein voller Bericht je Spiel
  (Ereignisse, Bestände, Ablehnungen) landet in `var/playthrough/`, Auswertungen stehen in [playthroughs.md](playthroughs.md).
- `--env=demo` ist nötig, sonst ruft sich die Demo endlos selbst auf.
- Lint- oder Static-Analysis-Werkzeuge sind nicht eingerichtet, eine CI auch nicht. Maßgeblich ist die
  volle Testsuite (rund 2700 Tests, mit paratest ca. 7 bis 10 min). Die Zahl der Assertions schwankt, weil Tests
  zufällige Galaxien erzeugen.
- Versionen: `composer.json` / `composer.lock`, Testkonfiguration `phpunit.dist.xml`. Tests nutzen
  SQLite im Speicher (`.env.test`).

## Demo spielen

Die Demo (`var/demo.db`) startet mit einem Spieler, fünf Sonnensystemen und einem Startguthaben.
Menüpunkte mit Zahl oder Name wählen. Ein sinnvoller erster Lauf:

1. `Status` und `Ziele` ansehen.
2. `Gebäude bauen`: `Wasseraufbereitung`, `Agrarkuppel`, `Atmosphärenprozessor`.
3. `Zeit vorspulen`: die Bauzeit vorspulen.
4. `Gebäude bauen`: `Forschungslabor`, dann `Forschung`: `Grundlagen-Bergbau`.

Je 15 Minuten Spielzeit läuft ein Produktions-Tick: `+1h` sind 4, `+1d` sind 96. Fällige Ticks aus der Zeit seit
dem letzten Tick werden mitgeholt, mit laufender Web-Demo bucht sie der Hintergrundlauf. Auf einmal gehen höchstens 7 Tage. Der Vorsprung
der Uhr wird gespeichert, erst ein Reset setzt ihn auf 0. Aktionen werden in `var/demo-log.jsonl` protokolliert.
Details: [reference/demo.md](reference/demo.md).

## Web und Datenbank

Die Web-Demo (Befehl oben) läuft mit dem eingebauten PHP-Server in der Demo-Umgebung und braucht weder
MySQL noch nginx. Sie nutzt dieselbe `var/demo.db` wie die Konsole, beide sehen denselben Spielstand. Ohne
Spielstand legt die Startseite den Demo-Spieler an. Beenden mit Strg+C.

`bin/demo` startet neben dem Webserver den Hintergrundlauf ([tick.md](reference/tick.md#hintergrundlauf-t-044)): die Welt läuft weiter, auch wenn
niemand spielt, samt Verbrauch und Hunger. War die Demo länger aus, holt er alle verpassten Ticks nach. `WORLD_LOOP` (Sekunden, Vorgabe 5) und `PORT` (im
Container, Vorgabe 8000) lassen sich mit `-e` setzen. Endet der Lauf unerwartet, startet das Skript ihn neu, Fehler stehen in
der Ausgabe. **Nach einem Code-Update `bin/demo` neu starten**, der Lauf behält sonst den alten Code. Die Konsole darf gleichzeitig laufen.

Das `public/index.php` im Serveraufruf (`bin/demo`) ist nötig: ohne liefert der eingebaute Server für `/assets/...`
404, die Seite bleibt ungestaltet. Nach Änderungen an Klassen in Templates muss das Stylesheet neu gebaut
werden (Befehl oben oder `--watch`). Liegt ein kompiliertes `public/assets/` herum (`asset-map:compile`, nur
für Produktion), wird es statt der aktuellen Dateien ausgeliefert: löschen.

`docker compose up` startet nginx (Port 8080), PHP und MySQL (Port 3306) in der Umgebung `dev`. Für die
Demo ist dieser Stack nicht gedacht: ist 3306 belegt, startet er nicht, und die Migrationen laufen
zurzeit nicht durch (siehe [Bug-Tickets](../specs/bugs/index.md)).

Secrets gehören nicht ins Repo (es ist öffentlich): lokale Werte in `.env.local` (gitignored).

## Spiel-Wiki veröffentlichen

Ein Push nach `main`, der `docs/wiki/`, `docs/wiki-build/` oder `mkdocs.yml` ändert, baut und veröffentlicht das Wiki
über `.github/workflows/wiki.yml` (MkDocs Material, GitHub Pages). `docs/wiki-build/wikilinks.py` übersetzt die
Obsidian-Links `[[Seite]]` und `[[Seite|Text]]`. Eine fehlende Zielseite erscheint als normaler Text mit einer Warnung im
Build. In Tabellen wird der senkrechte Strich als `[[Seite\|Text]]` geschrieben.

## Projektkarte

| Pfad | Inhalt |
|------|--------|
| `src/<Domain>/` | Domänen mit `Command/`, `Service/`, `Model/`, `Repository/`, `ValueObject/`, `Exception/` |
| `src/Tick/Service/` | `TimeAdvanceService`: Zeit vorspulen, einziger Einstieg für Konsole und Web |
| `src/Governor/` | Gouverneure: bauen und verschiffen im Welt-Tick für Kolonien ([governor.md](reference/governor.md)) |
| `src/Stargate/` | Sternentor: Stufen, Einliefern, Boni ([stargate.md](reference/stargate.md)) |
| `src/Tick/` | Welt-Ticks mit Nachholen, Hintergrundlauf (`app:world:advance`), Weltsperre für Aktionen, Tick-Engine und Processors |
| `src/GameState/Service/` | Lesende Status-Services für Konsole und Web (`PlayerStatusService`); `RefusalText`: die einzige Stelle, die Ablehnungen für Web und Konsole in deutsche Sätze übersetzt ([Regeln](frontend-guideline.md#ablehnungen-und-fehlertexte)) |
| `src/GameState/` | Spielstand-Kontext (Player + Uhr) und View-Objekte |
| `src/Demo/Service/` | `DemoSession`: Demo-Spieler, Reset, Demo-Buff |
| `src/Demo/` | Konsolen-Demo |
| `src/Controller/` | Web-Controller, dünn (`HomeController` für `/`, `ResearchController` für `/research`, `FleetController` für `/fleets`, `GalaxyController` für `/galaxy`, `TradeController` für `/trade`, `GovernorController` für `/crew`, `StargateController` für `/stargate`, dazu Bau- und Zeit-Controller) |
| `assets/` | `app.js`, `styles/app.css` (Tailwind), Stimulus-Controller in `controllers/`; Pakete in `importmap.php` |
| `tests/` | PHPUnit, je Domäne; `tests/js/` Node-Tests für reine JavaScript-Module; `tests/Playthrough/` Spielszenarien auf Abruf |
| `migrations/` | Doctrine-Migrationen |
| `docs/development/` | technische Doku |
| `docs/wiki/` | Spiel-Wiki (Obsidian-Vault) |
| `docs/wiki-build/`, `mkdocs.yml` | Wiki als Website |
| `docs/specs/` | Tickets |

Neue Spielaktion: Command und `...CommandHandler` in `Command/`, Logik in `Service/`, Aufruf über den
`CommandBus`.

## Quellen der Wahrheit

| Thema | Quelle |
|-------|--------|
| Werte (Kosten, Zeiten, Rezepte) | Config-Klassen in `src/`, die Doku folgt |
| Verhalten | Code und Tests, beschrieben in [reference](reference/index.md) |
| Spielidee und Spielersicht | [docs/wiki](../wiki/index.md) |
| Entscheidungen | [ADR](adr/index.md) |
| Ticket-Status | [docs/specs](../specs/index.md) |
| Web-Frontend | [Frontend-Guideline](frontend-guideline.md) |
