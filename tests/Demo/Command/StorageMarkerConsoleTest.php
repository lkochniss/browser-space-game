<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\ValueObject\BuildingType;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-385: "über Lagergrenze" steht nur dort, wo Bestand fehlt. Kohle und Eisenerz haben die Grenze 0,
 * Eisenbarren 13. Beide Fälle unterscheiden sich nur im Bestand.
 */
final class StorageMarkerConsoleTest extends ConsoleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach ([BuildingType::SHIPYARD, BuildingType::PROBE_LAB, BuildingType::RESEARCH_LAB, BuildingType::IRON_MINE, BuildingType::HUB] as $type) {
            $this->building($this->home, $type);
        }
        foreach (ResourceType::cases() as $type) {
            $this->home->ensureResource($type)->setAmount(5000);
        }
        $this->home->setStorageLimitPercent(ResourceType::IRON_BAR, 1);
        BulkShares::set($this->home, []);
        $this->em->flush();
    }

    /** @return iterable<string, array{list<string>, string, ResourceType, string}> Weg, Eintrag, fehlender Stoff, Kennzeichen */
    public static function menus(): iterable
    {
        yield 'Bau' => [['Gebäude bauen', '0'], 'Hub (', ResourceType::COAL, 'Kohle 0'];
        yield 'Ausbau' => [['Gebäude ausbauen', '0'], 'Hub → Stufe 2', ResourceType::COAL, 'Kohle 0'];
        yield 'Schiff' => [['Schiff bauen', '0'], 'Kolonieschiff (', ResourceType::IRON_BAR, 'Eisenbarren 13'];
        yield 'Sonde' => [['Sonde bauen', '0'], 'Systemsonde (', ResourceType::IRON_BAR, 'Eisenbarren 13'];
        yield 'Forschung' => [['Forschung', '', '0'], 'Grundlagen-Bergbau Stufe 1 (', ResourceType::IRON_ORE, 'Eisenerz 0'];
    }

    /** @param list<string> $path */
    #[DataProvider('menus')]
    public function test_stock_that_covers_the_cost_shows_no_marker(array $path, string $entry, ResourceType $resource, string $marker): void
    {
        $output = $this->play([...$path, 'Beenden']);

        // T-398: Nur dieser Eintrag, die großen Kampfschiffe kosten auch mit vollem Bestand mehr als die Grenze.
        self::assertMatchesRegularExpression('/' . preg_quote($entry, '/') . '/u', $output);
        self::assertDoesNotMatchRegularExpression('/' . preg_quote($entry, '/') . '[^\n]*über Lagergrenze/u', $output);
    }

    /** @param list<string> $path */
    #[DataProvider('menus')]
    public function test_missing_stock_above_the_limit_keeps_the_marker(array $path, string $entry, ResourceType $resource, string $marker): void
    {
        $this->home->getResource($resource)->setAmount(0);
        $this->em->flush();

        $output = $this->play([...$path, 'Beenden']);

        self::assertMatchesRegularExpression(
            '/' . preg_quote($entry, '/') . '[^\n]* \[über Lagergrenze: ' . preg_quote($marker, '/') . '\]/u',
            $output,
        );
    }
}
