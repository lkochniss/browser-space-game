---
title: "Frontend-Guideline"
date: 2026-12-31
description: "Regeln für das Web-Frontend mit Twig und Stimulus"
---

# Frontend-Guideline

Regeln für das Web-Frontend. Gebaut sind die Startseite (`HomeController`), die Forschungsseite (`ResearchController`, `/research`), die Seite Schiffe und Flotten (`FleetController`, `/fleets`), die Galaxie-Seite (`GalaxyController`, `/galaxy`), die Seite Handel (`TradeController`, `/trade`), die Seite Kader (`GovernorController`, `/crew`) und die Seite Sternentor (`StargateController`, `/stargate`), dazu Layout
`templates/base.html.twig`, Flash-Partial. Stack: Symfony AssetMapper mit Importmap,
`symfonycasts/tailwind-bundle` (Version in `config/packages/symfonycasts_tailwind.yaml`) und StimulusBundle.
Befehle im [Handbuch](HANDBOOK.md#befehle).

## Grundsätze

- **Der Server entscheidet.** Jede Spielaktion läuft über denselben Command wie in der Konsole. Das
  Frontend rechnet keine Kosten, Sperren oder Zeiten selbst nach, es zeigt an, was der Server liefert.
- **Erst HTML, dann JavaScript.** Aktionen sind normale Formulare (POST, dann Redirect). Stimulus
  ergänzt Komfort wie Countdown oder Nachladen. So bleibt die erste Demo klein und gut testbar.
- **Kein Node-Build** ohne zwingenden Grund: AssetMapper mit Importmap. Keine Skripte oder Styles von
  fremden Servern, auch kein Polyfill.

## Aufbau

- `templates/base.html.twig` als Layout, je Bereich ein Ordner, wiederholte Teile als Partial.
- Controller bleiben dünn: Request lesen, Command dispatchen, Domain-Exception über `RefusalText` als Flash-Meldung.
- Lesende Daten kommen als vorbereitete View-Objekte aus PHP, nicht aus Logik im Template.
- Stimulus: `assets/controllers/countdown_controller.js` heißt im Template `countdown`. Jeder Controller
  bekommt `/* stimulusFetch: 'lazy' */` vor die Klasse, dann wird er erst geladen, wenn eine Seite ihn nutzt.
- Reine JavaScript-Logik (Formatierung, Restzeit, Formularzustand) in eigene Module ohne Stimulus-Import,
  z. B. `assets/countdown.js`. Die lassen sich mit `node --test` ohne Paketinstallation testen, Tests in `tests/js/`.
- Jede Restzeit im Web läuft über `templates/_remaining.html.twig` mit `seconds` (Restsekunden vom Server)
  und `label` (Text vom Server). Das Partial zählt den Text im Browser herunter. Eine neue Restzeit nicht
  als eigenen Text ausgeben:
  `{% include '_remaining.html.twig' with {seconds: x.remainingSeconds, label: x.remainingLabel} only %}`

## Ablehnungen und Fehlertexte

Alle Texte für Web und Konsole kommen aus `App\GameState\Service\RefusalText::for()`. Dort steht die einzige
Übersetzung von Domain-Exceptions und Sperrgründen in deutsche Sätze mit lesbaren Namen (T-324, T-280).

| Regel | Grund |
|-------|-------|
| Nie `getMessage()` ausgeben | Die Meldung ist englisch und zeigt UUIDs oder Enum-Werte. Sie steht nur in den Logs, die Konsole zeigt den deutschen Text aus `RefusalText`. |
| Unbekannte Exception bekommt `RefusalText::FALLBACK` ("Das geht gerade nicht.") | Die Meldung landet dann im Log, die Seite bleibt lesbar. |
| Lagerplatz-Hinweise hängt der Controller separat an (`storageHints`), nicht `RefusalText` | Sie brauchen Lagerdaten, die der Text nicht kennt. |

Neue Domain-Exception, die das Web erreichen kann:

1. Text im passenden Zweig von `RefusalText` (Gebäude, Forschung, Schiff, Flug, Kolonie, allgemein).
2. Fall in `cases()` von `tests/GameState/Service/RefusalTextTest.php`. Der Test prüft den Text und
   dass keine internen Namen darin stehen.

Wirft sie nur ein Pfad, den weder Web noch Konsole erreichen, kommt sie in `UNREACHABLE` derselben Testklasse,
mit den werfenden Dateien. Wirft eine weitere Datei sie, schlägt der Test fehl. Ein neuer Aufrufer in Web oder
Konsole, der einen Eintrag aus `UNREACHABLE` erreicht, merkt der Test nicht: dann den Eintrag entfernen und den
Text ergänzen.

## Twig-Fallen

| Falle | Stattdessen |
|-------|-------------|
| Den Test `is string` gibt es nicht, die Seite bricht beim Rendern | `is iterable` und `default` kombinieren |
| `in` vergleicht locker (`true` gilt als Element einer String-Liste) | Erlaubte Werte mit `is same as` prüfen |
| Das Argument von `default()` wird immer ausgewertet, auch wenn es nicht gebraucht wird | Vorher mit `if` prüfen, ob die Liste leer ist |
| `include` reicht den ganzen Kontext nach unten | `with {...} only`, Variablen ausdrücklich übergeben |
| `{% for x in liste if ... %}` ist entfernt | `if` innerhalb der Schleife oder in PHP filtern |
| Daten ohne Zeitzone erscheinen in Server-Zeit | Zeitzone an einer Stelle festlegen |
| `strict_variables` ist je Umgebung verschieden | In Tests eingeschaltet lassen |

## Stimulus-Fallen

- Ein leeres PHP-Array wird zu `[]`. Ein `Object`-Value bricht damit ab und der Controller startet nicht.
  Leere Objekte als `{}` ausgeben.
- Zustand, den JavaScript in versteckte Felder schreibt, löst keine Events aus. Abhängige Anzeigen
  ausdrücklich aktualisieren.
- Dynamisch eingefügte Zeilen über `<name>TargetConnected` initialisieren.
- Enter in einem Feld innerhalb eines Formulars sendet das Formular. Bei Such- oder Filterfeldern abfangen.
- Nach einem abgelehnten Submit ist der JavaScript-Zustand weg. Eingaben aus dem Request wieder rendern (Status 422). Auf dieser Antwort
  keinen Countdown zeigen: sein Neuladen schickte das Formular noch einmal ab (Vorlage: `templates/trade/`).
- Timer und Event-Listener in `disconnect()` wieder entfernen.
- Controller lassen sich ohne installierte Pakete nur mit einem Resolve-Hook importieren, der
  `@hotwired/stimulus` ersetzt (`tests/js/countdown-controller.test.mjs`). Logik auslagern (siehe oben).

## Gemerkter Zustand

Der Stimulus-Controller `remember` (am `<main>` im Layout, `assets/controllers/remember_controller.js`, Logik in
`assets/remember.js`) merkt offene Aufklapp-Bereiche und das Ladeformular im `sessionStorage`, je Seite. Das
ist Komfort im Browser und kein Spielzustand: der Server kennt es nicht, Speichern im Spielstand ist verworfen.

| Was | Regel |
|-----|-------|
| Neues `<details>` | Braucht eine stabile, eindeutige `id`, z. B. `cargo-{{ planet.id }}`, `build-{{ planet.id }}`, `limits-{{ planet.id }}` (Lagergrenzen) oder `demolish-{{ building.id }}` (Abriss je Gebäude, T-336). Ohne `id` wird der Zustand nicht gemerkt. |
| Schlüssel | `bsg:<Seitenpfad>:open:<id>`. Zwei Bereiche mit gleicher `id` auf einer Seite teilen sich einen Zustand. |
| Ladeformular | `form[data-cargo-form]` mit `select[name="resource"]` und den Knöpfen `button[name="action"]`. Gemerkt werden Ware und letzte Aktion. |
| Wiederhergestellte Ware | Wird mit `defaultSelected` gesetzt, nicht nur mit `value`. Sonst gilt sie als Eingabe des Nutzers, `isFormBusy()` blockt den Countdown-Reload dauerhaft. |
| Enter im Mengenfeld (`name="amount"`) | Sendet mit dem Knopf der letzten Aktion (Knopf mit `data-last-action`; `aria-description` sagt es dem Screenreader). Ohne gemerkte Aktion bleibt das Standardverhalten: erster Knopf, also "Laden". |
| `toggle` steigt nicht auf | Der Listener hängt in der Capture-Phase. Sonst wird kein Aufklappen gemerkt. |
| Kein Speicher (gesperrt, voll) | Die Seite verhält sich wie ohne Merken. Der Zugriff auf `window.sessionStorage` kann werfen, deshalb läuft er über `createMemory()` mit try/catch. |

## Styling und Zugänglichkeit

- Farben nur als Tokens (Tailwind `@theme` in `assets/styles/app.css`: `space`, `panel`, `line`, `ink`,
  `muted`, `accent`, `success`, `danger`, `warning`), keine Hex-Werte in Templates.
- Bausteine: `card` (Inhaltsblock), `notice` mit `notice-success|error|warning` (Meldung). Knöpfe `btn`,
  Auswahlfelder `field`. Überschriften, Links und Tabellen sind ohne Klassen gestaltet. Breite Tabellen in ein `<div class="overflow-x-auto">`,
  damit die Seite bei 360 px nicht seitlich rollt.
- **Tabelle als Karten unter 640 px (Muster T-323).** Jede Zeile wird eine Karte, darüber bleibt es eine Tabelle.
  Am `<table>` `max-sm:block`, am `<thead>` `max-sm:hidden`, am `<tbody>` `max-sm:block`, an jeder `<tr>` `max-sm:block`
  mit Rahmen. Jede Zelle `max-sm:block`, die Beschriftung kommt per `max-sm:before:content-['Kosten']` (mit
  `max-sm:before:block` in eigener Zeile). Eine Zelle, die nur Leerraum enthält, ist nicht `:empty`: leere Zellen
  in Twig ausblenden (`max-sm:hidden`, bei `plans is empty`). Die Caption bleibt sichtbar.
  Vorlage: `templates/research/index.html.twig`.
- Tailwind durchsucht nur `templates/` und `assets/controllers/`. Klassen aus PHP-Code werden nicht gebaut.
- Keine `style="..."`-Attribute, außer um CSS-Variablen zu setzen (z. B. ein Fortschritt in Prozent).
- Status nie nur über Farbe zeigen (Sperre, Mangel, fertig): zusätzlich Text oder Symbol.
- Kontrast mindestens 4,5:1. Bei mehreren Themes per Test prüfen.
- Aktionen sind `button`, Navigation ist `a`. Ein gesperrter Knopf nennt den Grund als Text.

## Formulare und Sicherheit

- Jede ändernde Aktion ist POST mit CSRF-Token, auch in der Demo ohne Login. Token aus
  `App\Common\Service\CsrfTokens` (nicht `csrf_token()`, das Paket fehlt, siehe [Demo](reference/demo.md#web-aktionen-t-200)).
- IDs aus dem Request serverseitig auf Besitz prüfen. Die Demo hat einen Spieler, später viele.
- Keine Ausgabe mit `|raw` für Werte, die ein Spieler setzen kann (Namen, Notizen).
- Falls Turbo dazukommt: Formulare brauchen Redirect 303 oder Status 422.

## Tests

- Je Seite ein `WebTestCase`: Status, sichtbare Werte, Aktion ausführen, Zustand per Repository prüfen.
- Elemente über `data-*`-Attribute auswählen und auf den Seitenbereich begrenzen. Texte und Klassen
  ändern sich, und das Layout enthält oft dieselben Muster.
- Zahlen exakt prüfen, nicht nur, ob eine Ziffer irgendwo im HTML steht.
- CSRF-Token aus dem gerenderten Formular verwenden.
- Jede Ablehnung testen: Meldung sichtbar und Zustand unverändert.
- Was nur im Browser sichtbar ist (Layout, DOM-Verhalten), bekommt ein `[manual]`-AC.
- Gebaute Assets gehören zum Setup: Ein fehlender CSS-Build darf nicht erst beim Start auffallen.
