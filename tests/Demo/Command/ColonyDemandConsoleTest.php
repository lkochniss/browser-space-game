<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\GameState\ValueObject\ObjectLabel;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Tests\Planet\ColonyWorld;

/** T-384: Bedarf einer Kolonie in `Galaxie` und die Ablehnung in der Konsole. */
final class ColonyDemandConsoleTest extends ConsoleTestCase
{
    use ColonyWorld;

    public function test_galaxy_shows_demand_and_home_stock_for_free_planets_and_ruins_without_a_colony_ship(): void
    {
        $this->setStocks($this->home, self::HOME_STOCK);
        $desert = $this->freePlanet($this->home, PlanetType::DESERT);
        $ruin = $this->ruin($this->home);
        $foreign = $this->foreignPlanet($this->home);
        $hidden = $this->unexploredPlanet($this->player, $this->home);
        self::assertSame(0, $this->em->getRepository(Ship::class)->count(['type' => \App\Ship\ValueObject\ShipType::COLONY_SHIP]));
        $before = $this->play(['Status', 'Beenden']) === '' ? [] : $this->databaseDump();

        $output = preg_replace('/\s+/', ' ', $this->play(['Galaxie', 'Beenden']));

        foreach ([[$desert, self::DESERT_DEMAND], [$ruin, self::TERRAN_DEMAND]] as [$planet, $demand]) {
            $block = $this->block($output, $planet);
            foreach ($demand as $resource => $amount) {
                self::assertStringContainsString(sprintf('%d %s (%d)', $amount, ResourceType::from($resource)->getLabel(), self::HOME_STOCK[$resource]), $block);
            }
            self::assertStringContainsString('Ohne Tankfüllung, die kommt beim Flug dazu.', $block);
        }
        self::assertStringNotContainsString('Sauerstoff', $this->block($output, $ruin));
        self::assertStringNotContainsString('Bedarf einer Kolonie', $this->block($output, $foreign));
        self::assertStringNotContainsString('Bedarf einer Kolonie', $this->block($output, $this->home));
        self::assertStringNotContainsString(ObjectLabel::planetChoice($hidden), $output);
        self::assertSame($before, $this->databaseDump());
    }

    public function test_the_refusal_names_every_missing_good(): void
    {
        $target = $this->freePlanet($this->home, PlanetType::VOLCANIC);
        $ship = $this->colonyShip($this->home);
        $this->setStocks($this->home, ['water' => 10, 'food' => 20, 'oxygen' => 2000, 'iron_ore' => 900, 'coal' => 3]);

        $output = preg_replace('/\s+/', ' ', $this->play(['Planet kolonisieren', (string) $ship->getId(), (string) $target->getId(), 'Beenden']));

        foreach (['Wasser 2496 nötig, 10 vorhanden', 'Nahrung 2304 nötig, 20 vorhanden', 'Kohle 25 nötig, 3 vorhanden'] as $expected) {
            self::assertStringContainsString($expected, $output);
        }
    }

    private function block(string $output, Planet $planet): string
    {
        $pattern = '/Planet ' . preg_quote(ObjectLabel::planetChoice($planet), '/') . ' \[.*?(?= Planet | POI | System |\[0 *\]|$)/u';
        self::assertMatchesRegularExpression($pattern, $output);
        preg_match($pattern, $output, $match);

        return $match[0];
    }
}
