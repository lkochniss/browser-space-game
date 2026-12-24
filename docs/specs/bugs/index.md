---
title: "Bug-Tickets"
date: 2026-12-24
description: "Ticket-Index bugs: Status und Abhängigkeiten"
---

# Bug-Tickets

| File | Type | Epic | Domain | Status | Blocked By | Summary |
|------|------|------|--------|--------|------------|---------|
| [082f-demo-action-log-details.md](082f-demo-action-log-details.md) | Bug | Demo CLI | Demo | Done | None | Action-Log liefert pro Action konkrete Params (building_type, ship_type, fleet_id, etc.) |
| [168-demo-cli-env-preflight.md](168-demo-cli-env-preflight.md) | Bug | Tech-Debt & Cleanup | Demo | Done | None | `app:demo:run` Auto-Re-Exec in demo-Env via Symfony\Process — kein --env=demo mehr nötig |
| [169-demo-reset-action-bug.md](169-demo-reset-action-bug.md) | Bug | Tech-Debt & Cleanup | Demo | Done | None | Reset-Action zentralisiert via bootstrapFreshPlayer + pendingPlayerSwap; Buff+Galaxy konsistent, Loop schwenkt um |
| [222-spielstart-ohne-demo-guthaben-ist-unspielbar.md](222-spielstart-ohne-demo-guthaben-ist-unspielbar.md) | Bug | Game Integrity | Player | Done | None | B1: kein Strom, keine Kohle, kein Eisen; die Bevölkerung stirbt nach wenigen Ticks |
| [223-tick-reihenfolge-ist-alphabetisch-statt-fachlich.md](223-tick-reihenfolge-ist-alphabetisch-statt-fachlich.md) | Bug | Game Integrity | Tick | Done | None | Verbrauch läuft vor Produktion, Refining vor Mining |
| [224-app-demo-run-ohne-env-demo-ruft.md](224-app-demo-run-ohne-env-demo-ruft.md) | Bug | Game Integrity | Demo | Draft | None | Der Auto-Switch aus T-168 startet Prozess um Prozess |
| [225-migrationen-brechen-ab-forschungstabellen-fehlen.md](225-migrationen-brechen-ab-forschungstabellen-fehlen.md) | Bug | Game Integrity | Research | Draft | None | Keine Migration legt active_research und player_research an |
| [226-plastikharz-und-tritium-minen-produzieren-nie.md](226-plastikharz-und-tritium-minen-produzieren-nie.md) | Bug | Game Integrity | Resource | Draft | None | Kein Planetentyp hat diese Deposits; beide Rohstoffe gibt es nur aus zufälligen Asteroiden |
| [227-fehlende-bestandszeile-bricht-alle-ticks-ab.md](227-fehlende-bestandszeile-bricht-alle-ticks-ab.md) | Bug | Game Integrity | Planet | Done | None | B2/B3: nach Kolonisation fehlt Wasser, Mine auf neuem Deposit hat keinen Bestand; der Tick rollt alles zurück |
| [228-gebundene-bevoelkerung-wird-am-falschen-planeten-freigegeben.md](228-gebundene-bevoelkerung-wird-am-falschen-planeten-freigegeben.md) | Bug | Game Integrity | Ship | Draft | 213 | B4: verhungerte Schiffe und Kolonisation buchen am Liegeplatz, der Tick scheitert dauerhaft |
| [229-schiffe-gehen-beim-abbrechen-oder-aufloesen-verloren.md](229-schiffe-gehen-beim-abbrechen-oder-aufloesen-verloren.md) | Bug | Game Integrity | Fleet | Draft | None | B5/B6: Route im Flug abbrechen verliert das Schiff, Auflösen an fremdem Planeten strandet es |
| [230-kolonisation-ignoriert-den-ort-des-schiffs.md](230-kolonisation-ignoriert-den-ort-des-schiffs.md) | Bug | Game Integrity | Planet | Ready | None | B7: am Ziel unmöglich, vom Heimatplaneten aus sofort und ohne System- oder Erkundungsprüfung |
| [231-ausbau-von-hub-oder-hq-loescht-bevoelkerung.md](231-ausbau-von-hub-oder-hq-loescht-bevoelkerung.md) | Bug | Game Integrity | Planet | Done | None | B8: während des Ausbaus sinkt die Obergrenze und die Bevölkerung wird gekappt |
| [232-exploit-bauen-ausbauen-abbrechen-ergibt-sofortige-level.md](232-exploit-bauen-ausbauen-abbrechen-ergibt-sofortige-level.md) | Bug | Game Integrity | Building | Done | None | E1: sofortiger Bau und Level-Gewinn ohne Wartezeit |
| [233-exploit-bevoelkerung-durch-ein-und-ausladen-verdoppeln.md](233-exploit-bevoelkerung-durch-ein-und-ausladen-verdoppeln.md) | Bug | Game Integrity | Ship | Draft | 213 | E2: Laden und Entladen erzeugt Bevölkerung |
| [234-exploit-gratis-ticks-durch-vorspulen-um-0.md](234-exploit-gratis-ticks-durch-vorspulen-um-0.md) | Bug | Game Integrity | Tick | Ready | 209 | E3: jeder Aufruf produziert, auch ohne vergangene Zeit |
| [235-exploit-salvage-laeuft-nach-dem-wegfliegen-weiter.md](235-exploit-salvage-laeuft-nach-dem-wegfliegen-weiter.md) | Bug | Game Integrity | Ship | Ready | None | E4: ein abgeflogenes Schiff bergt weiter |
| [236-exploit-unfertige-lager-und-kultur-gebaeude-wirken.md](236-exploit-unfertige-lager-und-kultur-gebaeude-wirken.md) | Bug | Game Integrity | Building | Done | None | E5: Volumen und Bonus zählen ab Baubeginn |
| [237-exploit-lager-obergrenze-umgehbar.md](237-exploit-lager-obergrenze-umgehbar.md) | Bug | Game Integrity | Resource | Blocked | 213 | E6: Entladen, Abbruch-Erstattung und Recycling füllen über die Grenze |
| [238-exploit-ein-captain-erlaubt-beliebig-viele-kampfschiffe.md](238-exploit-ein-captain-erlaubt-beliebig-viele-kampfschiffe.md) | Bug | Game Integrity | Ship | Ready | None | E7: der freie Captain wird beim Bau nicht gebunden |
| [239-kampf-eigene-ziele-gebundene-crew-fehlende-reparatur.md](239-kampf-eigene-ziele-gebundene-crew-fehlende-reparatur.md) | Bug | Game Integrity | Battle | Draft | None | Eigene Ziele angreifbar, Crew zerstörter Schiffe bleibt gebunden, Schiffe nicht reparierbar, Flotten im Flug zählen am Start |
| [240-trade-route-fortsetzen-und-volles-ziel.md](240-trade-route-fortsetzen-und-volles-ziel.md) | Bug | Game Integrity | Trade | Ready | None | Eine fortgesetzte Einzelfahrt wird zur Dauerroute, bei vollem Ziel wartet die Route nicht |
| [241-refinement-multiplikator-wird-nicht-angewendet.md](241-refinement-multiplikator-wird-nicht-angewendet.md) | Bug | Game Integrity | Resource | Ready | None | Kultur- und Planetenbonus wirken nicht auf Refineries |
| [242-konsole-behaelt-halbe-aenderungen-und-verschluckt-fehler.md](242-konsole-behaelt-halbe-aenderungen-und-verschluckt-fehler.md) | Bug | Game Integrity | Demo | Done | None | catch Throwable im Menü-Loop, der EntityManager behält den halben Zustand |
| [250-kurzer-lesefehler-kann-den-spielstand-loeschen.md](250-kurzer-lesefehler-kann-den-spielstand-loeschen.md) | Bug | None | None | Done | None | DemoSession wertet jeden Fehler beim Lesen als fehlendes Schema und baut die Datenbank dann neu. |
| [251-forschung-ist-vom-echten-start-aus-unerreichbar.md](251-forschung-ist-vom-echten-start-aus-unerreichbar.md) | Bug | None | None | Done | None | Das Forschungslabor braucht Silizium und Kupfer, deren Minen erst durch Forschung freigeschaltet werden. |
| [252-kupfer-und-silizium-sind-fuer-neue-spieler.md](252-kupfer-und-silizium-sind-fuer-neue-spieler.md) | Bug | None | None | Done | None | Nach dem ersten Labor hängt ein neuer Spieler fest: höhere Labore und advanced_mining brauchen Kupfer und Silizium. |
| [253-reparatur-und-ausbau-abbruch-falsche-exception-und.md](253-reparatur-und-ausbau-abbruch-falsche-exception-und.md) | Bug | None | None | Draft | None | Reparatur eines unbekannten Gebäudes wirft ArgumentCountError; abgebrochener Ausbau lässt volle HP des höheren Levels stehen. |
| [267-verbrauch-rundet-durch-float-fehler-auf.md](267-verbrauch-rundet-durch-float-fehler-auf.md) | Bug | None | None | Draft | None | Bei Planetenfaktor 1,5 verbrauchen 100 Einwohner 16 statt 15 je Tick (0,1 × 1,5 × 100 = 15,000000000000002, dann aufgerundet). |
| [270-alle-einwohner-gebunden-nichts-geht-mehr.md](270-alle-einwohner-gebunden-nichts-geht-mehr.md) | Bug | None | None | Draft | None | Sind am Bevölkerungslimit alle Einwohner in Gebäuden gebunden, lässt sich nichts mehr bauen oder ausbauen und nichts gibt Arbeiter frei, bis Abreißen (261) existiert. |
| [271-gebaeude-produzieren-auch-ohne-menschen.md](271-gebaeude-produzieren-auch-ohne-menschen.md) | Bug | None | None | Draft | None | Die Produktion hängt nicht von der Bevölkerung ab: verhungerte Kolonien fördern weiter, obwohl das Wiki etwas anderes sagt. |
| [272-1-bis-5-einwohner-wachsen-nie.md](272-1-bis-5-einwohner-wachsen-nie.md) | Bug | None | None | Draft | None | Unter 6 Einwohnern rundet das Wachstum auf 0; mit 1 bis 4 lässt sich nichts bauen und neue Siedler kommen nicht. |
| [273-verhungerte-besatzung-bleibt-auf-dem-schiff.md](273-verhungerte-besatzung-bleibt-auf-dem-schiff.md) | Bug | None | None | Draft | None | Hunger tötet gebundene Besatzung und Passagiere, sie bleiben aber an Bord; beim Ausladen entstehen Menschen aus dem Nichts. |
| [274-zeitvorlauf-ist-nicht-unteilbar.md](274-zeitvorlauf-ist-nicht-unteilbar.md) | Bug | None | None | Draft | None | Scheitert ein Schritt nach dem Tick, bleiben die früheren gespeichert. |
| [280-fehlermeldungen-in-der-demo-sind-teils-englisch.md](280-fehlermeldungen-in-der-demo-sind-teils-englisch.md) | Bug | None | None | Draft | None | Meldungen wie 'Insufficient iron_ore' erscheinen in der deutschen Oberfläche. |
| [281-bergung-abbrechen-verliert-den-ertrag-seit-dem.md](281-bergung-abbrechen-verliert-den-ertrag-seit-dem.md) | Bug | None | None | Draft | None | Seit den Welt-Ticks wird Bergung nur je Tick gutgeschrieben; ein Abbruch verliert bis zu 15 Minuten. |
| [289-flotte-am-fremden-planeten-aufloesen-strandet-das.md](289-flotte-am-fremden-planeten-aufloesen-strandet-das.md) | Bug | None | None | Draft | None | Wird eine Flotte an einem fremden oder freien Planeten aufgelöst, kann keine neue gebildet werden, und das Schiff verschwindet aus der Konsole. |
| [290-handelsrouten-laufen-im-spiel-nie.md](290-handelsrouten-laufen-im-spiel-nie.md) | Bug | None | None | Draft | None | TradeRouteProcessor wird weder vom Welt-Tick noch sonst aufgerufen; beim Anschließen zählt eine wartende Route außerdem bei jedem Lauf eine Fahrt. |
| [291-fracht-laden-prueft-keinen-besitzer.md](291-fracht-laden-prueft-keinen-besitzer.md) | Bug | None | None | Draft | None | Ein Schiff an einem fremden Planeten kann über den Command dessen Bestand laden. |
| [296-fracht-wird-beim-gruenden-ausgeladen.md](296-fracht-wird-beim-gruenden-ausgeladen.md) | Bug | None | None | In Progress | None | Was ein Kolonieschiff zusätzlich geladen hat, geht beim Gründen der Kolonie verloren. |
