---
title: "Handel"
date: 2026-12-31
description: "Spielersicht: Handelsrouten zwischen deinen eigenen Planeten, Stand heute"
---

# Handel

Eine Handelsroute füllt einen deiner Planeten von einem anderen aus auf, von allein und immer wieder. So versorgst du eine neue Kolonie mit [[Wasser]] und [[Nahrung]], ohne jeden Flug selbst zu starten. Eine Route gehört immer zu genau einem [[Transportschiff]], und das Schiff bleibt an sie gebunden, solange die Route besteht.

## Route anlegen

Im Web auf der Seite Handel. Du wählst:

| Angabe | Bedeutung |
|--------|-----------|
| Quelle und Ziel | Zwei deiner eigenen Planeten |
| Schiff | Ein fertiger Transporter ohne [[Flotte]], der an der Quelle liegt |
| Waren | Bis zu 3 für die Hinfahrt und bis zu 3 für die Rückfahrt. Dieselbe Ware geht nur in eine Richtung |
| Zielmenge | Bis zu diesem Bestand füllt die Route den Planeten auf, zu dem sie die Ware bringt |
| Mindestbestand | So viel bleibt dort liegen, wo die Ware geladen wird |

Lässt du den Mindestbestand leer, bleibt bei Wasser, Nahrung und auf [[Planet|Welten ohne Atemluft]] Sauerstoff, was die Einwohner in einem Tag (96 [[Tick]]s) verbrauchen, bei allem anderen nichts. Höchstens ist es aber die halbe Lagergrenze dieses [[Planet]]en, damit die Route auch bei großen Kolonien fährt. Der Wert steht dann fest. Wächst die [[Bevölkerung]] stark, leg die Route mit einem höheren neu an.

Eine Route geht nur zu einem Ziel, das dein Schiff erreichen kann, notfalls mit Zwischenstopps auf deinen Planeten. Dabei zählt auch der Weg zurück: Reicht der Vorrat für Hin- und Rückfahrt nicht zusammen mit der Fracht, legt das Spiel die Route nicht an und sagt, warum.

### Tankstopps

Eine Route tankt nur auf Planeten, die alles, was dem Schiff dort fehlt ([[Wasser]], [[Nahrung]], [[Sauerstoff]]), im Lager haben oder selbst herstellen. Herstellen heißt: mehr, als die Einwohner dort verbrauchen. Was das Schiff als Ware an Bord hat und was andere Routen dorthin bringen, zählt nicht.

Gibt es keinen solchen Weg, legt das Spiel die Route nicht an. Eine laufende Route wartet. In beiden Fällen nennt die Meldung den Planeten und den fehlenden Vorrat. Dann hilft eines davon:

- Bring den Vorrat auf diesen Planeten.
- Bau dort ein Gebäude, das ihn herstellt, und zwar mehr, als die Einwohner verbrauchen.

Fehlt Vorrat nur an der Quelle, wird die Route angelegt und wartet dort. Leert sich ein Stopp erst, während das Schiff unterwegs ist, sucht es dort einen anderen versorgten Weg. Gibt es keinen, wartet es am Stopp. Flüge, die du selbst startest, halten sich nicht an diese Regel, siehe [[Flotte]].

## Wann sie fährt

Mit jedem Tick schaut die Route, was am Ziel bis zur Zielmenge fehlt und was an der Quelle über dem Mindestbestand liegt. Für alle Routen gilt dieselbe Regel. Sie startet, wenn

- mindestens 10 % des Laderaums zusammenkommen, für die Hinfahrt oder für die Rückfahrt, oder
- der letzte Abflug einen Tag (96 Ticks) her ist. Dann nimmt sie mit, was da ist, auch wenn es nur ein Stück ist.

Sonst wartet sie. Gibt es gar nichts zu laden, fliegt sie nicht. Beim Warten verbraucht das Schiff keinen Vorrat. Eine neue Route fliegt gleich los, sobald etwas zu laden ist.

Fehlt Vorrat, und wartet das Schiff einen Tag lang darauf, fliegt es leer nach Hause, zur Quelle der Route. Die Ware an Bord ist dann verloren. Mehr dazu unter [[Flotte]].

Das gilt auch, wenn am Ziel ein Vorrat knapp ist: Kommt an der Quelle nur wenig zusammen, kommt am Ziel auch nur einmal am Tag etwas an. Bau dann an der Quelle mehr davon oder versorg die Kolonie mit eigenen Gebäuden.

- **Laderaum:** Wasser, Nahrung und [[Sauerstoff]] gehen vor, danach zählt die Reihenfolge deiner Liste. Passen nicht einmal die Vorräte ganz hinein, kommt von jedem ein Teil mit.
- **Vorrat für den Flug:** Die Route nimmt an der Quelle den Vorrat für Hin- und Rückfahrt mit, auch unter den Mindestbestand. Was nicht in den Tank passt, belegt Laderaum. Am Ziel nimmt das Schiff nichts. Dem Ziel fehlt dadurch nichts.
- **Volles Lager:** Mehr, als am Ziel ins Lager passt, lädt die Route nicht. Bei Schüttgut zählt dabei der Anteil der Ware, siehe [[Lager]]. Wird es erst unterwegs voll, wartet das Schiff dort mit dem Rest an Bord und lädt ab, sobald wieder Platz ist. Fehlt am Ziel inzwischen ein anderer Vorrat, fährt es mit dem Rest zurück und holt ihn. Findet der Rest auch an der Quelle keinen Platz und füllt er den Laderaum, wartet das Schiff und die Seite nennt die Ware: Schaff dann auf einem der beiden Planeten Platz, oder [[Transportschiff|wirf die Fracht ab]]: Die wartende Route verlinkt dorthin und fährt mit dem nächsten Tick weiter.
- **Ohne [[Raumhafen]] am Ziel:** Es landen nur Grundstoffe, und davon 80 %. Geladen wird in Schritten von 5 Stück, eine Zielmenge unter 5 wird dort also nie beliefert. Waren, die dort gar nicht landen, bleiben an der Quelle.
- **Rückfahrt:** Das Schiff nimmt mit, was am Ziel über dem Mindestbestand liegt. Ist nichts da, fliegt es leer zurück.

## Ansehen, pausieren, beenden

Die Seite zeigt je Route, ob sie läuft, wartet oder pausiert, auf welcher Etappe das Schiff ist und warum es nicht weitergeht.

- **Pausieren** hält die Route an. Ein laufender Flug geht noch bis zu seinem Ziel. Das geht auch, wenn ein [[Gouverneur]] sie schon angehalten hat: Dann setzt er sie nicht mehr fort.
- **Fortsetzen** schickt die Flotte, wenn nötig, erst zum Ziel der laufenden Etappe.
- **Beenden** gibt das Schiff frei, wenn es auf einem deiner Planeten liegt. Sonst bleibt es in seiner Flotte, bis du sie auf einem deiner Planeten auflöst.

Von selbst pausiert eine Route, wenn ihre Flotte nicht ankommt, etwa nach einem Abbruch, wenn der Planet dir nicht mehr gehört oder der Flug nicht mehr möglich ist. Auch ein [[Gouverneur]] hält Routen an, die er selbst angelegt hat, wenn auf seiner Kolonie die Versorgung knapp wird. Schickst du die Flotte weg, während sie an der Quelle wartet, pausiert die Route nicht: Sie wartet, bis du die Flotte auf der Seite Schiffe zurückschickst.

## Siehe auch

- [[Gouverneur]]: legt von seiner Kolonie aus selbst Routen an. Routen seiner Aufgabe haben statt der Zielmenge eine Menge je Tag: Sie liefern sie jeden Tag, egal was am Ziel liegt
- [[Flotte]]: wie die Flotte einer Route auf Abbruch und Fortsetzen reagiert
- [[Raumhafen]]: was beim Entladen auf einem Planeten ankommt

## Ausgestorbene Kolonie

Stirbt eine Kolonie aus, an der oder zu der eine Route läuft, hält die Route an. Der Grund ist, dass der Planet dir nicht mehr gehört. Fortsetzen geht erst, wenn beide Planeten dir gehören, auch nach einer Neubesiedlung.
