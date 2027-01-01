<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\GameState\ValueObject\DurationLabel;
use App\Resource\ValueObject\ResourceType;

/** T-383: Die Ausbauliste zeigt Zielstufe, Kosten, Bauzeit, Sperrgrund und laufende Ausbauten. */
final class UpgradeListConsoleTest extends ConsoleTestCase
{
    /** Gegengeprüft an dem, was der Ausbau danach wirklich abbucht und wie lange er dauert. */
    public function test_an_upgrade_is_listed_with_the_target_level_and_what_it_then_really_costs(): void
    {
        $mine = $this->building($this->home, BuildingType::IRON_MINE, 3);
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(5000);
        $this->em->flush();
        $bound = $this->home->getPopulation()->getFree();

        $line = $this->lineFor($this->play(['Gebäude ausbauen', '0', 'Beenden']), 'Eisenmine → Stufe 4 (');
        self::assertSame(1, preg_match('/^\s*\[(\d+)\s*\] Eisenmine → Stufe 4 \((\d+) Eisenerz, (\d+) Bevölkerung, ([^)]+)\)$/u', $line, $listed), $line);

        $this->play(['Gebäude ausbauen', $listed[1], 'Beenden']);

        $home = $this->fresh($this->home);
        $upgraded = $this->fresh($mine);
        self::assertSame(4, $upgraded->getLevel());
        self::assertSame(5000 - (int) $listed[2], $home->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame($bound - (int) $listed[3], $home->getPopulation()->getFree());
        self::assertSame($listed[4], DurationLabel::fromSeconds($upgraded->getFinishedAt()->getTimestamp() - $this->clock->now()->getTimestamp()));
    }

    public function test_a_blocked_upgrade_shows_the_reason_that_choosing_it_then_reports(): void
    {
        $mine = $this->building($this->home, BuildingType::IRON_MINE, 3);
        $this->home->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $line = $this->lineFor($this->play(['Gebäude ausbauen', '0', 'Beenden']), 'Eisenmine → Stufe 4 (');
        self::assertSame(1, preg_match('/^\s*\[(\d+)\s*\] 🔒 Eisenmine → Stufe 4 \(\d+ Eisenerz, \d+ Bevölkerung, [^)]+\) — (.+)$/u', $line, $listed), $line);
        self::assertStringContainsString('Eisenerz', $listed[2]);

        $output = preg_replace('/\s+/', ' ', $this->play(['Gebäude ausbauen', $listed[1], 'Beenden']));

        self::assertStringContainsString('Fehler: ' . $listed[2], $output);
        self::assertSame(3, $this->fresh($mine)->getLevel());
    }

    public function test_a_building_under_construction_is_marked_and_offers_the_level_after_it(): void
    {
        $this->building($this->home, BuildingType::IRON_MINE, 2, '2030-01-02');
        $this->em->flush();

        $output = $this->play(['Gebäude ausbauen', '0', 'Beenden']);

        self::assertMatchesRegularExpression('/Eisenmine → Stufe 3 \([^)]+\), noch im Bau/u', $output);
        self::assertStringNotContainsString('Eisenmine → Stufe 2', $output);
    }

    /** T-331 und T-383: Die höchste Stufe fehlt erst, wenn sie fertig ist. */
    public function test_the_highest_level_stays_listed_only_while_it_is_being_built(): void
    {
        $complex = $this->building($this->home, BuildingType::INDUSTRIAL_COMPLEX, 4, '2030-01-02');
        $this->em->flush();

        $output = $this->play(['Gebäude ausbauen', '0', 'Beenden']);
        self::assertStringContainsString(BuildingType::INDUSTRIAL_COMPLEX->getLabel() . ' → Stufe 4, im Bau', $output);

        $this->fresh($complex)->setFinishedAt(new \DateTimeImmutable('2000-01-01'));
        $this->em->flush();

        $output = $this->play(['Gebäude ausbauen', '0', 'Beenden']);
        self::assertStringContainsString('Gebäude zum Ausbauen', $output);
        self::assertStringNotContainsString(BuildingType::INDUSTRIAL_COMPLEX->getLabel() . ' → Stufe', $output);
    }

    private function lineFor(string $output, string $needle): string
    {
        foreach (explode("\n", $output) as $line) {
            if (str_contains($line, $needle)) {
                return rtrim($line);
            }
        }
        self::fail(sprintf('Keine Zeile mit "%s" in: %s', $needle, $output));
    }
}
