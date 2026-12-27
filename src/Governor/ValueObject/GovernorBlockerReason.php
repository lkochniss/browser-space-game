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
    /** Die Spielaktion lehnt ab, der Grund steht in `GovernorBlocker::$cause`. */
    case REFUSED = 'refused';
}
