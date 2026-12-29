<?php

declare(strict_types=1);

namespace App\Governor\ValueObject;

/** T-348: Was einen Gouverneur aufhält. Den Satz liefert `RefusalText::forGovernor()`. */
enum GovernorBlockerReason: string
{
    /** Der Bestand reicht nicht für seine Ausgabengrenze, kann aber noch wachsen. */
    case SAVING = 'saving';
    /** So viel, wie er für die Ausgabengrenze bräuchte, passt nicht ins Lager. */
    case STORAGE_TOO_SMALL = 'storage_too_small';
    /** Der Rohstoff ist für Wichtigeres zurückgelegt. */
    case RESERVED = 'reserved';
    case NO_WORKERS = 'no_workers';
    case NO_TRANSPORTER = 'no_transporter';
    /** T-349: Hier gibt es den Rohstoff nicht, oder das Vorkommen ist fast erschöpft, und kein Rezept erzeugt ihn. */
    case NO_DEPOSIT = 'no_deposit';
    /** T-349: Ein Einsatzstoff der Verarbeitung entsteht hier nicht und liegt nicht hier. */
    case MISSING_INPUT = 'missing_input';
    /** T-349: Die Ware landet am Ziel nur mit Raumhafen. */
    case NO_SPACEPORT = 'no_spaceport';
    /** T-349: Der Spieler hat die Route der Aufgabe beendet, mit diesem Schiff legt er sie nicht wieder an. */
    case ROUTE_ENDED = 'route_ended';
    /** T-349: Das Ziel der Aufgabe gehört dem Spieler nicht mehr. */
    case TARGET_LOST = 'target_lost';
    /** T-349: Über dem Mindestbestand liegt weniger als eine Schiffsladung: mehr als die Produktion gibt es nicht. */
    case SOURCE_LOW = 'source_low';
    /** T-349: Am Ziel ist kaum Platz im Lager. */
    case TARGET_FULL = 'target_full';
    /** T-349: Bis auf einen Rest kam alles an, für den allein die Route nicht startet (Startregel T-353). */
    case REST_TOO_SMALL = 'rest_too_small';
    /** T-349: Nichts hält ihn auf, aber das Schiff schafft nicht genug. */
    case SHIP_TOO_SLOW = 'ship_too_slow';
    /** Die Spielaktion lehnt ab, der Grund steht in `GovernorBlocker::$cause`. */
    case REFUSED = 'refused';
}
