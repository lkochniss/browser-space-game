<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Tests\Ship\ShuttleWorld;

/** T-397: Pendeln nur mit Menüpunkten starten, zeigen und beenden. */
final class ShuttleConsoleTest extends ConsoleTestCase
{
    use ShuttleWorld;

    public function test_the_console_starts_shows_and_ends_a_shuttle(): void
    {
        $this->prepareHome($this->home);
        $field = $this->farField($this->player, ['iron_bar' => 6000, 'steel' => 300]);
        $ship = $this->salvager($this->home);
        $id = (string) $ship->getId();

        $output = $this->text($this->play([
            'Pendelbergung beenden',
            'Pendelbergung starten', $id, (string) $field->getId(), (string) $this->home->getId(),
            'Status',
            'Zeit vorspulen', '+1 h',
            'Status',
            'Beenden',
        ]));

        self::assertStringContainsString('Kein Schiff pendelt gerade.', $output);
        self::assertStringContainsString('in Fern (Inhalt 6000 Eisenbarren, 300 Stahl)', $output);
        self::assertStringContainsString('pendelt jetzt und bringt alles nach', $output);
        self::assertStringContainsString('macht mit dem nächsten Tick weiter.]', $output);
        self::assertStringContainsString(': fliegt nach', $output);

        $this->em->clear();
        $output = $this->text($this->play([
            'Zeit vorspulen', '+1 Tag',
            'Status',
            'Pendelbergung beenden', $id,
            'Status',
            'Beenden',
        ]));

        self::assertStringContainsString('Pendeln beendet.', $output);
        $this->em->clear();
        self::assertGreaterThan(0, $this->em->find(Planet::class, $this->home->getId())->getResourceAmount(ResourceType::IRON_BAR));
        self::assertFalse($this->em->find(Ship::class, $ship->getId())->isShuttling());
    }

    public function test_the_status_names_what_the_ship_waits_for(): void
    {
        $this->prepareHome($this->home, 0);
        $field = $this->farField($this->player, ['iron_bar' => 600]);
        $ship = $this->salvager($this->home);

        $output = $this->text($this->play([
            'Pendelbergung starten', (string) $ship->getId(), (string) $field->getId(), (string) $this->home->getId(),
            'Status',
            'Beenden',
        ]));

        self::assertMatchesRegularExpression('/pendelt zwischen Trümmerfeld #\S+ und .+?: wartet\. .*Wasser/u', $output);
    }

    private function text(string $output): string
    {
        return (string) preg_replace('/\s+/', ' ', $output);
    }
}
