<?php

declare(strict_types=1);

namespace App\Demo\Exception;

/**
 * T-383: Der Spieler hat eine Auswahl mit 0 oder leerer Eingabe verlassen. Zurück ins Hauptmenü, ohne Aktion.
 */
final class SelectionCancelledException extends \RuntimeException
{
}
